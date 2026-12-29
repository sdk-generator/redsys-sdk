<?php
declare(strict_types=1);

namespace Redsys\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Redsys\Dto\{Emv3ds, Envelope, Parameters};
use Redsys\{Client, Environment, Gateway, InvalidSignatureException, Merchant, RedsysException};
use Redsys\{Signature, SignatureVersion, ThreeDsInfo, TransactionType};
use SDKClient\Transport\Transport;
use SDKRuntime\{ApiException, Connector};
use SDKRuntime\Models\ValidationException;

/** Needs PHP 8.4. The HTTP side is a mock: what is checked is what the gateway sends and how it reads what comes back. */
final class GatewayTest extends TestCase
{
    /** @var list<RequestInterface> */
    private array $sent = [];

    private function gateway(Response ...$answers): Gateway
    {
        return $this->gatewaySigningWith(SignatureVersion::HmacSha512V2, ...$answers);
    }

    private function gatewaySigningWith(SignatureVersion $version, Response ...$answers): Gateway
    {
        $merchant = new Merchant('999008881', 1, Support::KEY, Environment::Test);
        return new Gateway($merchant, $this->connection(Client::serverUrl($merchant->environment->serverName()), ...$answers), $version);
    }

    private function connection(string $base, Response ...$answers): Connector
    {
        $transport = $this->createStub(Transport::class);
        $transport->method('send')->willReturnCallback(function (RequestInterface $request) use (&$answers): Response {
            $this->sent[] = $request;
            return array_shift($answers) ?? throw new \LogicException('Unexpected HTTP request.');
        });
        return new Connector($base, transport: $transport);
    }

    private static function json(array $body, string $type = 'application/json;charset=UTF-8'): Response
    {
        return new Response(200, ['Content-Type' => $type], json_encode($body, JSON_THROW_ON_ERROR));
    }

    private static function payment(): Parameters
    {
        $payment = new Parameters();
        $payment->order = '1446117555';
        $payment->amount = 145;
        return $payment;
    }

    /** @return array<string, mixed> The parameters of the request that was sent, once its signature has been checked. */
    private function sentParameters(int $index = 0): array
    {
        $body = json_decode((string) $this->sent[$index]->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $decoded = json_decode(base64_decode(strtr($body['Ds_MerchantParameters'], '-_', '+/'), true), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('HMAC_SHA512_V2', $body['Ds_SignatureVersion']);
        self::assertTrue(Signature::verify($body['Ds_Signature'], $body['Ds_MerchantParameters'], $decoded['DS_MERCHANT_ORDER'], Support::KEY, SignatureVersion::HmacSha512V2));
        return $decoded;
    }

    public function testAnAuthorisationIsSignedFilledInAndSentToTheTestServer(): void
    {
        $gateway = $this->gateway(self::json(Support::signed(['Ds_Order' => '1446117555', 'Ds_Amount' => '145', 'Ds_Response' => '0000', 'Ds_AuthorisationCode' => '123456'])));
        $result = $gateway->authorise(self::payment());

        self::assertSame('POST', $this->sent[0]->getMethod());
        self::assertSame('https://sis-t.redsys.es:25443/sis/rest/trataPeticionREST', (string) $this->sent[0]->getUri());
        self::assertEqualsCanonicalizing([
            'DS_MERCHANT_ORDER' => '1446117555', 'DS_MERCHANT_AMOUNT' => '145', 'DS_MERCHANT_MERCHANTCODE' => '999008881',
            'DS_MERCHANT_TERMINAL' => '1', 'DS_MERCHANT_CURRENCY' => '978', 'DS_MERCHANT_TRANSACTIONTYPE' => '0',
        ], $this->sentParameters());
        self::assertTrue($result->authorised());
        self::assertSame('123456', $result->authorisationCode);
        self::assertSame('145', $result->amount);
    }

    public function testTwoMerchantsKeepTheirOwnConnectionsAndKeys(): void
    {
        $merchant = new Merchant('999008882', 2, base64_encode(str_repeat('b', 24)), Environment::Integration);
        $answer = ['Ds_Order' => '1446117555', 'Ds_Response' => '0000'];
        $first = $this->gateway(self::json(Support::signed($answer)), self::json(Support::signed($answer)));
        $second = new Gateway($merchant, $this->connection('https://second.example/api', self::json(Support::signed($answer, $merchant->key))));
        foreach ([$first, $second, $first] as $gateway) {
            self::assertTrue($gateway->authorise(self::payment())->authorised());
        }
        $test = 'https://sis-t.redsys.es:25443/sis/rest/trataPeticionREST';
        self::assertSame([$test, 'https://second.example/api/sis/rest/trataPeticionREST', $test],
            array_map(static fn (RequestInterface $r): string => (string) $r->getUri(), $this->sent));
        self::assertSame('application/json', $this->sent[1]->getHeaderLine('Content-Type'));
        self::assertSame('999008881', $this->sentParameters(2)['DS_MERCHANT_MERCHANTCODE']);
    }

    public function testAnIncompletePaymentNeverReachesTheTransport(): void
    {
        try {
            $this->gateway()->authorise(new Parameters());
            self::fail('An order number is required.');
        } catch (ValidationException $error) {
            self::assertSame('order', $error->field);
            self::assertSame([], $this->sent);
        }
    }

    public function testWhatTheCallerSetWinsOverWhatTheGatewayFillsIn(): void
    {
        $gateway = $this->gateway(self::json(Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '0000'])));
        $payment = self::payment();
        $payment->currency = '840';
        $payment->terminal = '2';
        $gateway->authorise($payment);
        $sent = $this->sentParameters();
        self::assertSame('840', $sent['DS_MERCHANT_CURRENCY']);
        self::assertSame('2', $sent['DS_MERCHANT_TERMINAL']);
    }

    public function testTheCallersParametersAreLeftAsTheyWere(): void
    {
        $gateway = $this->gateway(self::json(Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '0000'])));
        $payment = self::payment();
        $gateway->refund($payment);
        self::assertEquals(['DS_MERCHANT_ORDER' => '1446117555', 'DS_MERCHANT_AMOUNT' => '145'], $payment->parameters());
    }

    public function testEachOperationCarriesItsTransactionType(): void
    {
        $answer = Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '0000']);
        $types = [
            'authorise' => '0',
            'preauthorise' => '1',
            'confirmPreauthorisation' => '2',
            'refund' => '3',
            'void' => '9',
            'cancel' => '45',
            'partiallyConfirm' => '48',
            'authenticate' => '7',
            'confirmAuthentication' => '8',
        ];
        $gateway = $this->gateway(...array_map(self::json(...), array_fill(0, count($types), $answer)));
        $payment = self::payment();
        foreach ($types as $method => $expected) {
            $gateway->$method($payment);
            self::assertSame($expected, $this->sentParameters(array_key_last($this->sent))['DS_MERCHANT_TRANSACTIONTYPE'], $method);
        }
        self::assertCount(count($types), $this->sent);
    }

    public function testTheFirstCallOfARestPaymentAsksWhichVerificationTheCardNeeds(): void
    {
        $gateway = $this->gateway(self::json(Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '', 'Ds_EMV3DS' => ['protocolVersion' => '2.2.0', 'threeDSMethodURL' => 'https://acs.example/method']]), 'text/plain'));
        $payment = self::payment();
        $payment->cardNumber = '4548810000000003';
        $payment->cardExpiryDate = '4912';
        $payment->cvv2 = '123';
        $result = $gateway->init($payment);

        self::assertSame('https://sis-t.redsys.es:25443/sis/rest/iniciaPeticionREST', (string) $this->sent[0]->getUri());
        self::assertSame(['threeDSInfo' => 'CardData'], $this->sentParameters()['DS_MERCHANT_EMV3DS']);
        self::assertSame('2.2.0', $result->emv3ds->protocolVersion);
        self::assertSame('https://acs.example/method', $result->emv3ds->threeDSMethodURL);
    }

    public function testTheSecondStepSendsTheServerTransactionIdAndPreservesARefusal(): void
    {
        $gateway = $this->gateway(
            self::json(Support::signed([
                'Ds_Order' => '1446117555',
                'Ds_EMV3DS' => ['protocolVersion' => '2.2.0', 'threeDSServerTransID' => 'test-id'],
            ]), 'text/plain'),
            self::json(['errorCode' => 'SIS0754', 'errorCodeDescription' => 'Authentication failed'], 'text/plain'),
        );
        $payment = self::payment();
        $config = $gateway->init($payment)->emv3ds;
        $payment->emv3ds = new Emv3ds();
        $payment->emv3ds->threeDSInfo = ThreeDsInfo::AuthenticationData->value;
        $payment->emv3ds->protocolVersion = $config->protocolVersion;
        $payment->emv3ds->threeDSServerTransID = $config->threeDSServerTransID;
        $payment->emv3ds->threeDSCompInd = 'N';
        try {
            $gateway->authorise($payment);
            self::fail('A failed authentication must not be accepted.');
        } catch (RedsysException $error) {
            self::assertSame('SIS0754', $error->errorCode);
            self::assertCount(2, $this->sent);
            self::assertEquals([
                'threeDSInfo' => 'AuthenticationData', 'protocolVersion' => '2.2.0',
                'threeDSServerTransID' => 'test-id', 'threeDSCompInd' => 'N',
            ], $this->sentParameters(1)['DS_MERCHANT_EMV3DS']);
        }
    }

    public function testTheChallengeAnswerCarriesTheOrderTheProtocolVersionAndTheIssuersResponse(): void
    {
        $gateway = $this->gateway(self::json(Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '0000'])));
        $result = $gateway->challengeResponse('1446117555', '2.2.0', 'eyJ0aHJlZURTU2VydmVyVHJhbnNJRCI6IngifQ');
        $sent = $this->sentParameters();
        self::assertEquals(['threeDSInfo' => 'ChallengeResponse', 'protocolVersion' => '2.2.0', 'cres' => 'eyJ0aHJlZURTU2VydmVyVHJhbnNJRCI6IngifQ'], $sent['DS_MERCHANT_EMV3DS']);
        self::assertArrayNotHasKey('DS_MERCHANT_TRANSACTIONTYPE', $sent);
        self::assertTrue($result->authorised());
    }

    public function testAStepOfTheFlowThisSdkDoesNotNameIsKept(): void
    {
        $gateway = $this->gateway();
        $result = $gateway->notification(Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '', 'Ds_EMV3DS' => ['threeDSInfo' => 'CardConfiguration', 'protocolVersion' => '2.2.0']]));
        self::assertSame('CardConfiguration', $result->emv3ds->threeDSInfo);
    }

    public function testAnAnswerThatAsksForAChallengeGivesTheFormThatSendsThePayerToTheIssuer(): void
    {
        $gateway = $this->gateway(self::json(Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '', 'Ds_EMV3DS' => ['acsURL' => 'https://acs.example/challenge', 'creq' => 'abc', 'protocolVersion' => '2.2.0']])));
        $result = $gateway->authorise(self::payment());
        $form = $gateway->challengeForm($result);
        self::assertSame('https://acs.example/challenge', $form->action);
        self::assertSame(['CReq' => 'abc'], $form->fields);
        self::assertFalse($result->authorised());
    }

    public function testAnAnswerWithoutAChallengeCannotGiveAChallengeForm(): void
    {
        $gateway = $this->gateway(self::json(Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '0000'])));
        $this->expectException(RedsysException::class);
        $gateway->challengeForm($gateway->authorise(self::payment()));
    }

    public function testARefusalOfRedsysIsAnExceptionWithItsCode(): void
    {
        $gateway = $this->gateway(self::json(['errorCode' => 'SIS0057']));
        try {
            $gateway->authorise(self::payment());
            self::fail('A refusal must be an exception.');
        } catch (RedsysException $error) {
            self::assertSame('SIS0057', $error->errorCode);
            self::assertNotInstanceOf(InvalidSignatureException::class, $error);
        }
    }

    public function testAnAnswerSignedWithAnotherKeyIsNotTrusted(): void
    {
        $gateway = $this->gateway(self::json(Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '0000'], base64_encode(str_repeat('k', 24)))));
        $this->expectException(InvalidSignatureException::class);
        $gateway->authorise(self::payment());
    }

    public function testAnAnswerWhoseParametersWereChangedIsNotTrusted(): void
    {
        $fields = Support::signed(['Ds_Order' => '1446117555', 'Ds_Amount' => '1', 'Ds_Response' => '0000']);
        $fields['Ds_MerchantParameters'] = rtrim(strtr(base64_encode('{"Ds_Order":"1446117555","Ds_Amount":"999","Ds_Response":"0000"}'), '+/', '-_'), '=');
        $gateway = $this->gateway(self::json($fields));
        $this->expectException(InvalidSignatureException::class);
        $gateway->authorise(self::payment());
    }

    public function testPlainTextStillRequiresASignedJsonEnvelope(): void
    {
        $reply = Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '0000']);
        $reply['Ds_Signature'] = 'incorrect';
        $this->expectException(InvalidSignatureException::class);
        $this->gateway(self::json($reply, 'text/plain'))->authorise(self::payment());
    }

    public function testAnInvalidEnvelopePreservesTheHttpResponse(): void
    {
        $html = new Response(200, ['Content-Type' => 'text/html'], '<html>Unavailable</html>');
        try {
            $this->gateway($html)->init(self::payment());
            self::fail('An HTML page is not a payment result.');
        } catch (ApiException $error) {
            self::assertSame($html, $error->response);
            self::assertInstanceOf(\JsonException::class, $error->getPrevious());
            self::assertCount(1, $this->sent);
        }
    }

    public function testAnHttpErrorIsTheRuntimesException(): void
    {
        $gateway = $this->gateway(new Response(503, [], 'unavailable'));
        $this->expectException(ApiException::class);
        $gateway->authorise(self::payment());
    }

    public function testNotificationsAreVerifiedAndNamesInCapitalsReadTheSame(): void
    {
        $gateway = $this->gateway();
        foreach ([['Ds_Order' => '1446117555', 'Ds_Response' => '0000'], ['DS_ORDER' => '1446117555', 'DS_RESPONSE' => '0000', 'DS_AUTHORISATIONCODE' => '77']] as $parameters) {
            $result = $gateway->notification(Support::signed($parameters));
            self::assertSame('1446117555', $result->order);
            self::assertTrue($result->authorised());
        }
        self::assertSame('77', $result->authorisationCode);
    }

    public function testANotificationOfAnOlderSignatureSchemeIsVerifiedToo(): void
    {
        $gateway = $this->gateway();
        $result = $gateway->notification(Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '0101'], Support::KEY, SignatureVersion::HmacSha256V1));
        self::assertFalse($result->authorised());
        self::assertSame('Card expired', $result->describeResponse());
    }

    public function testAnUnknownParameterOfAnAnswerIsKept(): void
    {
        $gateway = $this->gateway();
        $result = $gateway->notification(Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '0000', 'Ds_SomethingNew' => 'x']));
        self::assertSame('x', $result->DS_SOMETHINGNEW);
    }

    public function testNotificationAliasesAndNestedFieldsSurviveHydration(): void
    {
        $fields = Support::signed([
            'Ds_Order' => '1446117555', 'Ds_Response' => '0000', 'Ds_Amount' => 145,
            'Ds_Language' => '1', 'Ds_CardNumber' => '***1234', 'RTS' => 'N', 'ECI' => '05',
            'errorCode' => 'signed-code', 'Ds_EMV3DS' => ['extension' => false],
        ]);
        $result = $this->gateway()->notification($fields + ['errorCode' => 'unsigned-code']);
        self::assertSame('145', $result->amount);
        self::assertSame('1', $result->consumerLanguage);
        self::assertSame('***1234', $result->cardNumber);
        self::assertSame('N', $result->rts);
        self::assertSame('05', $result->eci);
        self::assertSame('signed-code', $result->errorCode);
        self::assertFalse($result->emv3ds->extension);
    }

    public function testAMalformedNotificationIsRefused(): void
    {
        $gateway = $this->gateway();
        foreach ([[], ['Ds_SignatureVersion' => 'HMAC_SHA512_V2'], ['Ds_SignatureVersion' => 'NOPE', 'Ds_MerchantParameters' => 'e30', 'Ds_Signature' => 'x'], ['Ds_SignatureVersion' => 'HMAC_SHA512_V2', 'Ds_MerchantParameters' => '%%%', 'Ds_Signature' => 'x'], ['Ds_SignatureVersion' => 'HMAC_SHA512_V2', 'Ds_MerchantParameters' => 'e30', 'Ds_Signature' => 'x']] as $fields) {
            try {
                $gateway->notification($fields);
                self::fail('A malformed notification must be refused: ' . json_encode($fields));
            } catch (InvalidSignatureException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testTheRedirectFormCarriesTheSignedParametersToTheEnvironmentOfTheMerchant(): void
    {
        $form = $this->gateway()->redirectForm(self::payment());
        self::assertSame('https://sis-t.redsys.es:25443/sis/realizarPago', $form->action);
        self::assertSame(['Ds_SignatureVersion', 'Ds_MerchantParameters', 'Ds_Signature'], array_keys($form->fields));
        $parameters = json_decode(base64_decode(strtr($form->fields['Ds_MerchantParameters'], '-_', '+/'), true), true);
        self::assertSame('0', $parameters['DS_MERCHANT_TRANSACTIONTYPE']);
        self::assertTrue(Signature::verify($form->fields['Ds_Signature'], $form->fields['Ds_MerchantParameters'], '1446117555', Support::KEY));
    }

    public function testTheRedirectFormTakesTheTypeOfTheOperation(): void
    {
        $form = $this->gateway()->redirectForm(self::payment(), TransactionType::Preauthorisation);
        $parameters = json_decode(base64_decode(strtr($form->fields['Ds_MerchantParameters'], '-_', '+/'), true), true);
        self::assertSame('1', $parameters['DS_MERCHANT_TRANSACTIONTYPE']);
    }

    public function testTheHtmlEscapesEveryValueAndCanWaitForTheClick(): void
    {
        $payment = self::payment();
        $payment->productDescription = 'Tom & "Jerry" <b>';
        $form = $this->gateway()->redirectForm($payment);
        self::assertStringNotContainsString('Tom & "Jerry"', $form->html(false));
        self::assertStringNotContainsString('<script>', $form->html(false));
        self::assertStringContainsString('.submit();</script>', $form->html());
    }

    public function testTheLiveEnvironmentIsAnotherServer(): void
    {
        $live = new Gateway(new Merchant('999008881', 1, Support::KEY, Environment::Live));
        self::assertSame('https://sis.redsys.es/sis/realizarPago', $live->redirectForm(self::payment())->action);
        self::assertSame('https://sis-d.redsys.es/sis/realizarPago', Environment::Development->redirectUrl());
        self::assertSame('https://sis-i.redsys.es:25443/sis/realizarPago', Environment::Integration->redirectUrl());
    }

    public function testTheDefaultSchemeIsSha512V2(): void
    {
        self::assertSame(SignatureVersion::HmacSha512V2, $this->gateway()->signatureVersion);
        self::assertSame('HMAC_SHA512_V2', $this->gateway()->redirectForm(self::payment())->fields['Ds_SignatureVersion']);
    }

    /**
     * The older scheme, as integrations of the 2016 manual send it (and as a live terminal that answers SIS0042 to
     * HMAC_SHA512_V2 accepts it): standard Base64, padded, for the parameters and for the signature. The expected
     * signature is computed here the way those integrations compute it, not with {@see Signature}.
     */
    public function testARestRequestCanBeSignedWithSha256V1AsClassicIntegrationsSignIt(): void
    {
        $answer = Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '0000'], Support::KEY, SignatureVersion::HmacSha256V1);
        $gateway = $this->gatewaySigningWith(SignatureVersion::HmacSha256V1, self::json($answer));
        self::assertTrue($gateway->authorise(self::payment())->authorised());

        $body = json_decode((string) $this->sent[0]->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('HMAC_SHA256_V1', $body['Ds_SignatureVersion']);
        self::assertSame(base64_encode(base64_decode($body['Ds_MerchantParameters'], true)), $body['Ds_MerchantParameters'], 'standard, padded Base64');
        self::assertSame(self::classicSignature($body['Ds_MerchantParameters'], '1446117555'), $body['Ds_Signature']);
        $parameters = json_decode(base64_decode($body['Ds_MerchantParameters'], true), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('999008881', $parameters['DS_MERCHANT_MERCHANTCODE']);
        self::assertSame('0', $parameters['DS_MERCHANT_TRANSACTIONTYPE']);
    }

    public function testTheRedirectFormCanBeSignedWithSha256V1(): void
    {
        $form = $this->gatewaySigningWith(SignatureVersion::HmacSha256V1)->redirectForm(self::payment());
        self::assertSame('HMAC_SHA256_V1', $form->fields['Ds_SignatureVersion']);
        self::assertSame(self::classicSignature($form->fields['Ds_MerchantParameters'], '1446117555'), $form->fields['Ds_Signature']);
        self::assertTrue(Signature::verify($form->fields['Ds_Signature'], $form->fields['Ds_MerchantParameters'], '1446117555', Support::KEY, SignatureVersion::HmacSha256V1));
    }

    public function testEnvelopeSha256V1GivesTheBytesOfAClassicIntegration(): void
    {
        $envelope = Envelope::sign(['DS_MERCHANT_AMOUNT' => '145', 'DS_MERCHANT_ORDER' => '1446117555'], Support::KEY, SignatureVersion::HmacSha256V1);
        self::assertSame('eyJEU19NRVJDSEFOVF9BTU9VTlQiOiIxNDUiLCJEU19NRVJDSEFOVF9PUkRFUiI6IjE0NDYxMTc1NTUifQ==', $envelope->merchantParameters);
        self::assertSame('1HvhytwEu25mX4EHfybBcDbrJcysc0JepKbrSxQA83U=', $envelope->signature);
    }

    public function testAGatewaySigningWithSha256V1StillVerifiesAnswersSignedWithSha512V2(): void
    {
        $gateway = $this->gatewaySigningWith(SignatureVersion::HmacSha256V1);
        self::assertTrue($gateway->notification(Support::signed(['Ds_Order' => '1446117555', 'Ds_Response' => '0000']))->authorised());
    }

    /** HMAC SHA-256 keyed with the order number encrypted with 3DES (zero IV, zero padding), in standard Base64. */
    private static function classicSignature(string $encodedParameters, string $order): string
    {
        $key = base64_decode(Support::KEY, true);
        $padded = str_pad($order, (int) (ceil(strlen($order) / 8) * 8), "\0");
        $orderKey = openssl_encrypt($padded, 'des-ede3-cbc', $key, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING, str_repeat("\0", 8));
        return base64_encode(hash_hmac('sha256', $encodedParameters, $orderKey, true));
    }
}
