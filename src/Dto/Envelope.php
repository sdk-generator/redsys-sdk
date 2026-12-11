<?php
declare(strict_types=1);

namespace Redsys\Dto;

use SDKGenerator\Runtime\DTO;
use SDKGenerator\Runtime\Wire;
use Redsys\Signature;
use Redsys\SignatureVersion;

/**
 * What travels to and from the REST endpoints and in notifications: the parameters in Base64, their signature and
 * the version of the signature scheme. An answer that is a failure carries only `errorCode`.
 */
final class Envelope extends DTO
{
    protected const array REQUIRED_FIELDS = ['signatureVersion', 'merchantParameters', 'signature'];

    private const string SIGNATURE_VERSION_FIELD = 'Ds_SignatureVersion';
    private const string MERCHANT_PARAMETERS_FIELD = 'Ds_MerchantParameters';
    private const string SIGNATURE_FIELD = 'Ds_Signature';

    #[Wire(self::SIGNATURE_VERSION_FIELD)]
    public string $signatureVersion;
    #[Wire(self::MERCHANT_PARAMETERS_FIELD)]
    public string $merchantParameters;
    #[Wire(self::SIGNATURE_FIELD)]
    public string $signature;
    public ?string $errorCode;

    /**
     * Signs the parameters of an operation (the values of {@see Parameters::parameters()}, completed) with the merchant's key.
     *
     * With `HMAC_SHA512_V2` the parameters and the signature are written in URL-safe Base64 without padding. With
     * `HMAC_SHA256_V1` they are written as the integrations of the 2016 manual write them, and as Redsys's own examples
     * send them: standard Base64, padded. That is the form live terminals have always accepted for that scheme.
     *
     * @param array<string, mixed> $values
     */
    public static function sign(array $values, #[\SensitiveParameter] string $merchantKey, SignatureVersion $version = SignatureVersion::HmacSha512V2): self
    {
        $order = $values['DS_MERCHANT_ORDER'] ?? throw new \InvalidArgumentException('An operation needs its order number (the `order` parameter).');
        $json = base64_encode(json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $classic = $version === SignatureVersion::HmacSha256V1;
        $encoded = $classic ? $json : rtrim(strtr($json, '+/', '-_'), '=');
        $signature = Signature::sign($encoded, (string) $order, $merchantKey, $version);
        $envelope = new self();
        $envelope->signatureVersion = $version->value;
        $envelope->merchantParameters = $encoded;
        $envelope->signature = $classic ? strtr($signature, '-_', '+/') : $signature;
        return $envelope;
    }

    /** The envelope as an array of fields, as it is posted in a form. */
    public static function fromFields(array $fields): self
    {
        $envelope = new self();
        foreach ([self::SIGNATURE_VERSION_FIELD => 'signatureVersion', self::MERCHANT_PARAMETERS_FIELD => 'merchantParameters', self::SIGNATURE_FIELD => 'signature'] as $name => $property) {
            if (isset($fields[$name]) && is_string($fields[$name])) {
                $envelope->{$property} = $fields[$name];
            }
        }
        return $envelope;
    }
}
