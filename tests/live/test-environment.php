<?php
declare(strict_types=1);

use Redsys\{Client, Environment, Gateway, Merchant, RedsysException, ThreeDsInfo, TransactionType};
use Redsys\Dto\{Emv3ds, Parameters};
use Redsys\Tests\Support;
use SDKClient\{Client as HttpClient, ContentType};

require __DIR__ . '/../../vendor/autoload.php';
require_once __DIR__ . '/../Support.php';

// Only the public Redsys test merchant and cards. Never read credentials from the environment.
$base = 'https://sis-t.redsys.es:25443';
$merchant = new Merchant('999008881', 1, Support::KEY, Environment::Test);
if (Client::serverUrl($merchant->environment->serverName()) !== $base) {
    throw new LogicException('Expected the Redsys sandbox.');
}
$gateway = new Gateway($merchant);

$payment = new Parameters();
$payment->order = (string) random_int(100000000000, 999999999999);
$payment->amount = 145;
$form = $gateway->redirectForm($payment);
if ($form->action !== $base . '/sis/realizarPago') {
    throw new LogicException('Unexpected payment form destination.');
}
$page = (new HttpClient($base))->post($form->action, $form->fields, ContentType::FORM);
$html = (string) $page->getBody();
if ($page->status() !== 200 || !str_contains($html, $payment->order)
    || !preg_match('/\b1[,.]45\b/', $html) || !str_contains($html, '<form')) {
    throw new UnexpectedValueException('The payment page did not show the expected order and amount.');
}
echo "Hosted payment page OK\n";

$authorise = in_array('--authorise', $argv, true);
$payment->order = (string) random_int(100000000000, 999999999999);
$payment->cardNumber = $authorise ? '4548814479727229' : '4548810000000003';
$payment->cardExpiryDate = '4912';
$payment->cvv2 = '123';

try {
    $init = $gateway->init($payment);
    $config = $init->emv3ds ?? null;
    if (($init->order ?? null) !== $payment->order || empty($config->protocolVersion) || empty($config->threeDSServerTransID)) {
        throw new UnexpectedValueException('Missing 3-D Secure data or mismatched order.');
    }
    echo "Signed 3-D Secure configuration OK, protocol $config->protocolVersion\n";
    if (!$authorise) {
        exit(0);
    }

    if (!empty($config->threeDSMethodURL)) {
        throw new UnexpectedValueException('This test requires a card without a 3DS Method URL.');
    }
    $auth = new Emv3ds();
    $auth->threeDSInfo = ThreeDsInfo::AuthenticationData->value;
    $auth->protocolVersion = $config->protocolVersion;
    $auth->threeDSServerTransID = $config->threeDSServerTransID;
    $auth->threeDSCompInd = 'N';
    $auth->browserAcceptHeader = 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8';
    $auth->browserUserAgent = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36';
    $auth->browserJavaEnabled = false;
    $auth->browserJavascriptEnabled = true;
    $auth->browserLanguage = 'es-ES';
    $auth->browserColorDepth = '24';
    $auth->browserScreenHeight = '1080';
    $auth->browserScreenWidth = '1920';
    $auth->browserTZ = '-60';
    $auth->notificationURL = 'https://shop.example/3ds';
    $payment->emv3ds = $auth;
    $result = $gateway->authorise($payment);
    if (!$result->authorised() || ($result->order ?? null) !== $payment->order
        || ($result->transactionType ?? null) !== TransactionType::Authorisation->value
        || ($result->amount ?? null) !== (string) $payment->amount || ($result->currency ?? null) !== '978'
        || ($result->merchantCode ?? null) !== $merchant->code || (int) ($result->terminal ?? 0) !== $merchant->terminal) {
        throw new UnexpectedValueException('The signed result did not confirm the expected test purchase.');
    }
    echo "Signed sandbox authorization OK\n";
} catch (RedsysException $error) {
    fwrite(STDERR, 'Redsys refused the test operation: ' . ($error->errorCode ?? $error::class) . "\n");
    exit(2);
}
