# Changelog

## [0.5.0] — 2026-12-29

- Migrate the hand-written SDK to SDK Runtime 5 and SDK Client 0.2. Each gateway keeps its own REST
  connector. Custom HTTP configuration now uses `SDKRuntime\Connector` and HTTP exceptions use the SDKRuntime namespace.
- Keep the payment methods, the Parameters object constructor and assignment-time checks. Read and write
  extra fields directly on DTOs. See the [migration guide](README.md#migrating-from-040).
- Prepare the signed parameters without a JSON round trip. Read signed JSON envelopes even when the
  TPV returns plain text as the media type.
- Check the signed form against the hosted sandbox page, verify the 3-D Secure order and transaction ID
  and optionally test a frictionless authorization. Document the difference between authorizing a sale
  and confirming a refund or cancellation.
- [Sandbox verification](README.md#sandbox-authorization-on-29-december-2026). The hosted page and signed
  3-D Secure initialization passed. The test terminal returned `SIS0754` during authorization on both
  0.4.0 and 0.5.0. The cause remains unconfirmed.

## [0.4.0] — 2026-12-11

Requires sdk-runtime 3. Redsys field names are declared on each PHP property and used both when reading JSON and when
serializing the signed request. The REST client sends the envelope as the separate request body. The gateway continues
to sign and verify envelopes with the selected scheme. When hydrating `Parameters` from JSON, use the Redsys wire names.

## [0.3.0] — 2026-12-09

**The signature scheme of requests can be chosen**: `new Gateway($merchant, signatureVersion: SignatureVersion::HmacSha256V1)`.
The default stays `HMAC_SHA512_V2`, so code that does not pass it is unchanged. A live terminal was seen refusing
`HMAC_SHA512_V2` with `SIS0042` (error in the signature) while Redsys's test environment accepted it for the same merchant;
`HMAC_SHA256_V1` is the scheme that terminal accepted. With `HMAC_SHA256_V1`, `Ds_MerchantParameters` and `Ds_Signature` are
sent in standard, padded Base64, as integrations of the 2016 manual send them. Answers and notifications are verified with
the scheme they carry, whatever the gateway signs with.

## [0.2.0] — 2026-12-04

**Breaking: the runtime namespace is now `SDKGenerator\Runtime`** (it was `Dmorenof\SdkRuntime`). Requires `sdk-generator/sdk-runtime` `^2.0.0`. The SDK's own namespace (`Redsys\`) and its classes are unchanged, so code that only uses them keeps working. Code that names runtime classes directly (for example `ApiException`, `Security\SecurityCredentials` or `Transport\RetryPolicy`) changes `Dmorenof\SdkRuntime\` to `SDKGenerator\Runtime\`. No behavior change. The gateway code is written by hand; only its references to the runtime change.

## [0.1.1] — 2026-12-03

New package name: `sdk-generator/redsys-sdk`. The repository moved to the [sdk-generator](https://github.com/sdk-generator) organization; install it with `composer require sdk-generator/redsys-sdk`. The package declares `replace: dmorenof/redsys-sdk`, and `dmorenof/redsys-sdk` is abandoned in favour of the new name. Requires `sdk-generator/sdk-runtime` `^1.15.0` (the new name of `dmorenof/sdk-runtime`). The namespace and the code are unchanged.

## [0.1.0]

First release. Redsys TPV Virtual for PHP 8.4 on `dmorenof/sdk-runtime` ^1.12.0:

- Redirection payments (`RedirectForm`) and REST payments with 3-D Secure (`Gateway`: `iniciaPeticionREST` and `trataPeticionREST`).
- Signed requests (HMAC_SHA512_V2, plus the older HMAC_SHA256_V1 and SHA256_V1 versions) and verified answers (`InvalidSignatureException`).
- Typed parameters and results (`Dto\Parameters`, `Dto\Result`, `Dto\Emv3ds`), environments (development, integration, test, live) and response codes.
- Verified against the real Redsys test environment (see the README for what that covers and what it does not).
