# Redsys SDK

Accept Redsys TPV Virtual payments in PHP 8.4 or later. Send a shopper to the hosted page or integrate
REST and 3-D Secure directly. The same gateway verifies signed answers and notifications for one merchant.

This hand-written SDK uses [SDK Runtime 5](https://github.com/sdk-generator/sdk-runtime) for typed models
and [SDK Client](https://github.com/sdk-generator/sdk-client) for HTTP. Payment signatures, transaction types
and Redsys field names belong to this package.

```sh
composer require "sdk-generator/redsys-sdk:^0.5.0"
```

Upgrading from 0.4.0? See the [migration guide](#migrating-from-040) and the
[previous API](https://github.com/sdk-generator/redsys-sdk/blob/v0.4.0/README.md).

> If the test terminal returns `SIS0754`, see the [sandbox verification notes](#sandbox-authorization-on-29-december-2026).

## Pay by redirection

```php
use Redsys\{Gateway, Merchant};
use Redsys\Dto\Parameters;

$gateway = new Gateway(Merchant::fromApiKey($apiKey));   // the API key of the Redsys portal: merchant, terminal, key, environment

$payment = new Parameters();
$payment->amount = 145;                      // 1.45 EUR: the last two digits are cents
$payment->order = '1446117555';              // up to 12 characters, the first four digits
$payment->merchantUrl = 'https://shop.example/redsys/notification';
$payment->urlOk = 'https://shop.example/paid';
$payment->urlKo = 'https://shop.example/failed';

echo $gateway->redirectForm($payment)->html();   // sends the payer to Redsys
```

The merchant code, the terminal and the currency (euros) are filled in. A value that breaks the manual
(`$payment->order = 'abc'`, a negative amount, a terminal of four digits) is refused at that line, not later by Redsys's
server with `SIS0431`.

## Verify the payment notification

Use the signed server notification to settle the order. The browser redirect alone cannot confirm payment.
The following example assumes a sale in euros. The shop supplies `findOrder()` and `markAsPaidOnce()`.
The latter must update the order atomically so a repeated notification cannot cause a second fulfilment.

```php
use Redsys\{InvalidSignatureException, TransactionType};

try {
    $result = $gateway->notification($_POST);
} catch (InvalidSignatureException $error) {
    http_response_code(400);
    exit;
}

$order = findOrder($result->order);
if ($order !== null
    && ($result->transactionType ?? null) === TransactionType::Authorisation->value
    && ($result->merchantCode ?? null) === $gateway->merchant->code
    && (int) ($result->terminal ?? 0) === $gateway->merchant->terminal
    && ($result->currency ?? null) === '978'
    && ($result->amount ?? null) === (string) $order->amountInCents
    && $result->authorised()
) {
    markAsPaidOnce($order);
}
```

`authorised()` reports the outcome of the requested operation. A successful refund or cancellation can
also return true. Check the operation type before recording a sale.

## Pay by REST

Start with the same merchant and order as in the redirection example. In the following example the shop
supplies `$browser`, an `Emv3ds` DTO populated with the payer's browser data, and an HTTPS challenge
callback URL. If Redsys supplies a 3DS Method URL, perform the browser step described in the
[Redsys authorization guide](https://pagosonline.redsys.es/desarrolladores-inicio/documentacion-operativa/autorizacion/)
before sending the second request. Set `$methodCompleted` to false when no Method URL was supplied.

```php
use Redsys\ThreeDsInfo;

$payment->cardNumber = $card;
$payment->cardExpiryDate = $expiryYYMM;
$payment->cvv2 = $cvv;
$init = $gateway->init($payment);

// Continue after the browser step if the card requires one.
$browser->threeDSInfo = ThreeDsInfo::AuthenticationData->value;
$browser->protocolVersion = $init->emv3ds->protocolVersion;
$browser->threeDSServerTransID = $init->emv3ds->threeDSServerTransID;
$browser->threeDSCompInd = $methodCompleted ? 'Y' : 'N';
$browser->notificationURL = $challengeCallback;
$payment->emv3ds = $browser;
$result = $gateway->authorise($payment);

if (isset($result->emv3ds->acsURL, $result->emv3ds->creq)) {
    // Save the order and protocol version in the shop's challenge session.
    echo $gateway->challengeForm($result)->html();
    exit;
}
```

Only call `challengeResponse()` in the callback that receives the issuer's response. Retrieve the order
and protocol version from the corresponding server-side session. For either path, match the final result
to the expected purchase before recording payment.

```php
$result = $gateway->challengeResponse($orderNumber, $protocolVersion, $_POST['cres']);
```

The gateway supports `authorise`, `preauthorise`, `confirmPreauthorisation`, `partiallyConfirm`, `refund`,
`void`, `cancel`, `authenticate`, `confirmAuthentication` and `operate($parameters, $type)`.

A Redsys refusal with an `errorCode` raises a `RedsysException`. An unexpected HTTP status or an unreadable
REST envelope raises an `SDKRuntime\ApiException`. A failed signature raises an `InvalidSignatureException`.

## Configure REST per merchant

The merchant's environment selects the REST server and the hosted payment URL. To customize REST, pass a
connector as the second argument. A connector supplies its own base URL, timeouts, transport and middleware.
Each gateway keeps its own connection. Creating a second gateway leaves the first one unchanged.

```php
use Redsys\{Client, Gateway, Merchant};
use SDKRuntime\Connector;

$merchant = Merchant::fromApiKey($apiKey);
$gateway = new Gateway($merchant, configuration: new Connector(
    base_uri: Client::serverUrl($merchant->environment->serverName()),
    timeout: 15,
    connect_timeout: 5,
));
```

A connector override affects REST only. The redirect form still points to the environment selected by the
merchant. The SDK reads the REST envelope as JSON, including when Redsys returns it with a `text/plain` header.

## The signature scheme

Requests are signed with `HMAC_SHA512_V2` by default. Use the following option for a terminal configured for the older scheme.

```php
use Redsys\{Gateway, SignatureVersion};

$gateway = new Gateway($merchant, signatureVersion: SignatureVersion::HmacSha256V1);
```

Select the scheme configured for your terminal. The gateway verifies replies and notifications using
the scheme in the signed envelope. Check your merchant settings before retrying a refused operation.

## Tests and verification

The [manual test](tests/live/test-environment.php) uses only the [public Redsys sandbox merchant and
cards](https://pagosonline.redsys.es/desarrolladores-inicio/integrate-con-nosotros/tarjetas-y-entornos-de-prueba/).
Run these commands from a checkout with Composer dependencies installed.

```sh
php tests/live/test-environment.php
php tests/live/test-environment.php --authorise
```

The first command posts the signed form, checks the order and amount on the hosted payment page, and verifies
a separate signed 3-D Secure response including its order, protocol and transaction ID. The second uses
the frictionless test card and additionally requires a successful sandbox authorization matching the merchant,
terminal, order, amount, currency and operation type. A refusal fails that test even if the HTTP status is 200.
The manual GitHub workflow offers the same option. Neither command uses live merchant credentials.

- **Offline**. The test suite checks both REST operations with simulated responses, signed forms, notifications,
  errors, validation and two alternating merchant connections. It also checks that a successful HTTP status
  cannot turn an invalid signature or an HTML page into a successful payment.
- **The signature**, all three schemes: the unit tests compare it with values produced by Redsys's own PHP library
  (`redsys-lib` 2.0.1, which this SDK does not use) for the same input.
- **The parameters and their limits**: the manual *Integración utilizando HMAC SHA256* (Annex 8.1) for the length and format of
  the common ones; the others are typed but not constrained. The names come from Redsys's library and manuals.
- **Not covered yet**: the operation query API (`apis.redsys.es`), InSite, Bizum flows beyond the parameters, and the
  descriptions of every response code (the common ones are described; see Redsys's table).

### Sandbox authorization on 29 December 2026

The hosted test page displayed the expected order and amount. `iniciaPeticionREST` returned signed
3-D Secure configurations for protocols 2.1.0 and 2.2.0. The next step, `trataPeticionREST`, returned
`SIS0754` with the public test merchant. We reproduced the refusal with both 0.4.0 and 0.5.0 using
different order numbers. The cause remains unconfirmed.

Treat this response as a failed operation. To repeat the authorization check, run
`php tests/live/test-environment.php --authorise`. The check requires a signed approval matching the
test purchase. We could not verify a complete authorization in the simulator. We did not use production.

## Requirements

Use PHP 8.4 or later with OpenSSL, cURL and JSON. Composer installs SDK Runtime 5, SDK Client 0.2
and Typed Array 2. From this checkout run the following commands.

```sh
composer install
vendor/bin/phpunit
```

## Migrating from 0.4.0

Keep the existing gateway operations and your signature scheme. Replace a custom
`SDKGenerator\Runtime\Configuration` with the [connector above](#configure-rest-per-merchant).
Catch `SDKRuntime\ApiException` for HTTP or decoding failures.

For decoded JSON, use the field names from the Redsys manual. The existing `new Parameters($object)`
constructor remains available. For new code, `hydrate()` constructs the typed object directly.

```php
use Redsys\Dto\Parameters;

$payment = Parameters::hydrate((object) [
    'DS_MERCHANT_ORDER' => '1446117555',
    'DS_MERCHANT_AMOUNT' => 145,
]);
$payment->DS_MERCHANT_CUSTOM = 'value';
$fields = $payment->parameters();
```

Native properties replace `setAdditionalProperty()` and `getAdditionalProperty()`. Read an extra answer field
as `$result->DS_SOMETHINGNEW ?? null`. Top-level result keys are normalized to uppercase. Nested 3-D Secure
fields keep their original spelling. Use `parameters()` for merchant fields ready to sign and `payload()`
for the wire object. Avoid encoding a DTO directly with `json_encode()` when you need Redsys wire names.

Assignments still reject invalid amounts, order numbers and constrained strings. A missing order number
raises `SDKRuntime\Models\ValidationException` when preparing the operation, before it reaches the transport.
