<?php
declare(strict_types=1);

namespace Redsys\Dto;

use Redsys\TransactionType;
use SDKRuntime\Attributes\{Length, Pattern, Range, Required, Validator, Wire};
use SDKRuntime\Models\{DTO, ValidationException};
use stdClass;

/** Merchant data for a TPV Virtual operation. Assign extra fields by their Redsys names. */
final class Parameters extends DTO
{
    /** Keep the object constructor used by existing shops. New code can call Parameters::hydrate() directly. */
    public function __construct(?object $json = null)
    {
        if ($json !== null) {
            $data = $json instanceof stdClass ? $json : (object) get_object_vars($json);
            foreach ((array) self::hydrate($data) as $field => $value) {
                $this->$field = $value;
            }
        }
    }

    /**
     * @template T of int|string|null
     * @param T $value
     * @return T
     */
    private static function checked(string $field, int|string|null $value, Validator $validator): int|string|null
    {
        if ($value !== null && ($error = $validator->validate($value)) !== null) {
            throw new ValidationException(self::class, $field, $error);
        }
        return $value;
    }

    /** FUC code of the merchant (up to 9 digits). The gateway fills it from the merchant. */
    #[Wire('DS_MERCHANT_MERCHANTCODE')]
    public ?string $merchantCode {
        set => self::checked(__PROPERTY__, $value, new Pattern('^[0-9]{1,9}$'));
    }

    /** Terminal number (up to 3 digits). The gateway fills it from the merchant. */
    #[Wire('DS_MERCHANT_TERMINAL')]
    public ?string $terminal {
        set => self::checked(__PROPERTY__, $value, new Pattern('^[0-9]{1,3}$'));
    }

    /** What the terminal is asked to do. The gateway methods (`authorise()`, `refund()`…) set it. */
    #[Wire('DS_MERCHANT_TRANSACTIONTYPE')]
    public ?TransactionType $transactionType;

    /** In the smallest unit of the currency: for euros the last two digits are cents (145 = 1.45 EUR). */
    #[Wire('DS_MERCHANT_AMOUNT')]
    public ?int $amount {
        set => self::checked(__PROPERTY__, $value, new Range(min: 0, max: 999999999999));
    }

    /** ISO 4217 numeric code: 978 euros (the default), 840 dollars, 826 pounds, 392 yen. */
    #[Wire('DS_MERCHANT_CURRENCY')]
    public ?string $currency {
        set => self::checked(__PROPERTY__, $value, new Pattern('^[0-9]{1,4}$'));
    }

    /** Order number: up to 12 characters, the first four digits, the rest letters or digits. A confirmation must repeat the number of the operation it confirms. */
    #[Required, Wire('DS_MERCHANT_ORDER')]
    public ?string $order {
        set => self::checked(__PROPERTY__, $value, new Pattern('^[0-9]{4}[0-9A-Za-z]{0,8}$'));
    }

    /** Where Redsys posts the on-line notification. */
    #[Wire('DS_MERCHANT_MERCHANTURL')]
    public ?string $merchantUrl {
        set => self::checked(__PROPERTY__, $value, new Length(max: 250));
    }

    /** Where the payer returns after a successful payment. */
    #[Wire('DS_MERCHANT_URLOK')]
    public ?string $urlOk {
        set => self::checked(__PROPERTY__, $value, new Length(max: 250));
    }

    /** Where the payer returns after a failed payment. */
    #[Wire('DS_MERCHANT_URLKO')]
    public ?string $urlKo {
        set => self::checked(__PROPERTY__, $value, new Length(max: 250));
    }

    /** Shown to the payer on the confirmation page. */
    #[Wire('DS_MERCHANT_PRODUCTDESCRIPTION')]
    public ?string $productDescription {
        set => self::checked(__PROPERTY__, $value, new Length(max: 125));
    }

    /** Name of the cardholder, shown on the confirmation page. */
    #[Wire('DS_MERCHANT_TITULAR')]
    public ?string $cardholderName {
        set => self::checked(__PROPERTY__, $value, new Length(max: 60));
    }

    /** Merchant name for the payer's receipt. */
    #[Wire('DS_MERCHANT_MERCHANTNAME')]
    public ?string $merchantName {
        set => self::checked(__PROPERTY__, $value, new Length(max: 25));
    }

    /** Free data the notification returns unchanged. */
    #[Wire('DS_MERCHANT_MERCHANTDATA')]
    public ?string $merchantData {
        set => self::checked(__PROPERTY__, $value, new Length(max: 1024));
    }

    /** 0 unknown; 1 Spanish, 2 English, 3 Catalan, 4 French, 5 German, 6 Dutch, 7 Italian, 8 Swedish, 9 Portuguese, 10 Valencian, 11 Polish, 12 Galician, 13 Basque. */
    #[Wire('DS_MERCHANT_CONSUMERLANGUAGE')]
    public ?string $consumerLanguage {
        set => self::checked(__PROPERTY__, $value, new Pattern('^[0-9]{1,3}$'));
    }

    /** Payment methods offered on the payment page (`z` is Bizum). */
    #[Wire('DS_MERCHANT_PAYMETHODS')]
    public ?string $payMethods;

    /** Card number, in the REST connection. Never log it. */
    #[Wire('DS_MERCHANT_PAN')]
    public ?string $cardNumber {
        set => self::checked(__PROPERTY__, $value, new Pattern('^[0-9]{8,19}$'));
    }

    /** Expiry of the card as YYMM (the reverse of what is printed on it). */
    #[Wire('DS_MERCHANT_EXPIRYDATE')]
    public ?string $cardExpiryDate {
        set => self::checked(__PROPERTY__, $value, new Pattern('^[0-9]{4}$'));
    }

    /** Card security code, in the REST connection. Never log it. */
    #[Wire('DS_MERCHANT_CVV2')]
    public ?string $cvv2 {
        set => self::checked(__PROPERTY__, $value, new Pattern('^[0-9]{3,4}$'));
    }

    /** Reference of a card the merchant has stored with Redsys (one-click payments). */
    #[Wire('DS_MERCHANT_IDENTIFIER')]
    public ?string $tokenizedCard;

    /** Credential on file: `S` when this operation stores the card. */
    #[Wire('DS_MERCHANT_COF_INI')]
    public ?string $cofIni;

    /** Credential on file: kind of operation (`I` instalments, `R` recurring, `H` reauthorisation, `E` resubmission, `D` delayed, `M` incremental, `N` no show, `C` other). */
    #[Wire('DS_MERCHANT_COF_TYPE')]
    public ?string $cofType;

    /** Credential on file: identifier of the first operation. */
    #[Wire('DS_MERCHANT_COF_TXNID')]
    public ?string $cofTxnId;

    /** Exemption from strong customer authentication that is asked for. */
    #[Wire('DS_MERCHANT_EXCEP_SCA')]
    public ?string $excepSca;

    /** Dynamic currency conversion. */
    #[Wire('DS_MERCHANT_DCC')]
    public ?string $dcc;

    /** Real-time settlement. */
    #[Wire('DS_MERCHANT_RTS')]
    public ?string $rts;

    /** `true` for a payment without the payer's authentication; `moto` for mail and telephone orders. */
    #[Wire('DS_MERCHANT_DIRECTPAYMENT')]
    public ?string $directPayment;

    /** Group of the card reference. */
    #[Wire('DS_MERCHANT_GROUP')]
    public ?string $group;

    /** Identifier of an operation started with InSite. */
    #[Wire('DS_MERCHANT_IDOPER')]
    public ?string $idOper;

    /** Authorisation code, for operations that confirm another. */
    #[Wire('DS_MERCHANT_AUTHORISATIONCODE')]
    public ?string $authorisationCode;

    /** Date of the operation that is being confirmed or cancelled. */
    #[Wire('DS_MERCHANT_TRANSACTIONDATE')]
    public ?string $transactionDate;

    /** Tax reference of the merchant. */
    #[Wire('DS_MERCHANT_TAX_REFERENCE')]
    public ?string $taxReference;

    /** Descriptor on the cardholder's statement. */
    #[Wire('DS_MERCHANT_MERCHANTDESCRIPTOR')]
    public ?string $merchantDescriptor;

    /** Code of the customised payment page. */
    #[Wire('DS_MERCHANT_PERSOCODE')]
    public ?string $persoCode;

    /** Matching data. */
    #[Wire('DS_MERCHANT_MATCHINGDATA')]
    public ?string $matchingData;

    /** Result of an external 3-D Secure authentication. */
    #[Wire('DS_MERCHANT_MPIEXTERNAL')]
    public ?string $externalMpi;

    /** Mobile number of the customer (payment by link). */
    #[Wire('DS_MERCHANT_CUSTOMER_MOBILE')]
    public ?string $customerMobile;

    /** E-mail of the customer (payment by link). */
    #[Wire('DS_MERCHANT_CUSTOMER_MAIL')]
    public ?string $customerMail;

    /** Text of the SMS sent to the customer (payment by link). */
    #[Wire('DS_MERCHANT_CUSTOMER_SMS_TEXT')]
    public ?string $customerSmsText;

    /** Expiry of a payment link. */
    #[Wire('DS_MERCHANT_P2F_EXPIRYDATE')]
    public ?string $p2fExpiryDate;

    /** Data of a payment link. */
    #[Wire('DS_MERCHANT_P2F_XMLDATA')]
    public ?string $p2fXmlData;

    /** Financing data. */
    #[Wire('DS_MERCHANT_FINANCING')]
    public ?string $financing;

    /** Online travel agency data. */
    #[Wire('DS_MERCHANT_OTA')]
    public ?string $ota;

    /** IP address of the payer. */
    #[Wire('DS_MERCHANT_CLIENTIP')]
    public ?string $clientIp;

    /** Shipping address (PayPal). */
    #[Wire('DS_MERCHANT_SHIPPINGADDRESSPYP')]
    public ?string $shippingAddressPyp;

    /** Token data. */
    #[Wire('DS_MERCHANT_TOKENDATA')]
    public ?string $tokenData;

    /** Bizum data. */
    #[Wire('DS_MERCHANT_BIZUM_DATA')]
    public ?string $bizumData;

    /** Mobile number of the Bizum payer. */
    #[Wire('DS_MERCHANT_BIZUM_MOBILENUMBER')]
    public ?string $bizumMobileNumber;

    /** Wallet payment type (Apple Pay, Google Pay). */
    #[Wire('DS_XPAYTYPE')]
    public ?string $xPayType;

    /** Origin of a wallet payment. */
    #[Wire('DS_XPAYORIGEN')]
    public ?string $xPayOrigin;

    /** Encrypted data of a wallet payment. */
    #[Wire('DS_XPAYDATA')]
    public ?string $xPayData;

    /** Decrypted data of a wallet payment. */
    #[Wire('DS_XPAYDECODEDDATA')]
    public ?string $xPayDecodedData;

    /** Name of the module that sends the operation. */
    #[Wire('DS_MERCHANT_MODULE')]
    public ?string $module;

    /** The 3-D Secure data of a REST operation. */
    #[Wire('DS_MERCHANT_EMV3DS')]
    public ?Emv3ds $emv3ds;

    /** @return array<array-key, mixed> Merchant parameters ready for signing. */
    public function parameters(): array
    {
        return (array) $this->payload();
    }

    /** Redsys expects strings at the top level and native values inside 3-D Secure data. */
    protected static function write(array &$data, string $field, mixed $value): void
    {
        $value = self::outgoing($value);
        $data[$field] = match (true) {
            $value instanceof stdClass => (array) $value,
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) || $value === null => (string) $value,
            default => $value,
        };
    }
}
