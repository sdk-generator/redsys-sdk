<?php
declare(strict_types=1);

namespace Redsys\Dto;

use Redsys\ResponseCodes;
use SDKRuntime\Attributes\Wire;
use SDKRuntime\Models\DTO;

/** Verified REST result or notification. Extra fields retain their uppercase Redsys names. */
final class Result extends DTO
{
    /** Order number. */
    #[Wire('DS_ORDER')]
    public ?string $order;

    /** Amount in the smallest unit of the currency, as Redsys writes it. */
    #[Wire('DS_AMOUNT')]
    public ?string $amount;

    /** ISO 4217 numeric currency code. */
    #[Wire('DS_CURRENCY')]
    public ?string $currency;

    /** FUC code of the merchant. */
    #[Wire('DS_MERCHANTCODE')]
    public ?string $merchantCode;

    /** Terminal number. */
    #[Wire('DS_TERMINAL')]
    public ?string $terminal;

    /** Type of operation that was made. */
    #[Wire('DS_TRANSACTIONTYPE')]
    public ?string $transactionType;

    /** Response code: 0000 to 0099 is an authorised payment or preauthorisation; 900 a refund or confirmation; 400 a cancellation; anything else a refusal. */
    #[Wire('DS_RESPONSE')]
    public ?string $response;

    /** Authorisation code the card issuer gave. */
    #[Wire('DS_AUTHORISATIONCODE')]
    public ?string $authorisationCode;

    /** Date of the operation (dd/mm/yyyy). */
    #[Wire('DS_DATE')]
    public ?string $date;

    /** Time of the operation (HH:mm). */
    #[Wire('DS_HOUR')]
    public ?string $hour;

    /** The free data of the request, unchanged. */
    #[Wire('DS_MERCHANTDATA')]
    public ?string $merchantData;

    /** `1` when the payer was authenticated. */
    #[Wire('DS_SECUREPAYMENT')]
    public ?string $securePayment;

    /** Language of the payer. */
    #[Wire('DS_CONSUMERLANGUAGE')]
    public ?string $consumerLanguage;

    /** Masked card number. */
    #[Wire('DS_CARD_NUMBER')]
    public ?string $cardNumber;

    /** Expiry of the card. */
    #[Wire('DS_EXPIRYDATE')]
    public ?string $cardExpiryDate;

    /** Card brand. */
    #[Wire('DS_CARD_BRAND')]
    public ?string $cardBrand;

    /** Country of issue of the card (ISO 3166 numeric). */
    #[Wire('DS_CARD_COUNTRY')]
    public ?string $cardCountry;

    /** `C` credit, `D` debit. */
    #[Wire('DS_CARD_TYPE')]
    public ?string $cardType;

    /** Whether the card is subject to PSD2. */
    #[Wire('DS_CARD_PSD2')]
    public ?string $cardPsd2;

    /** Typology of the card. */
    #[Wire('DS_CARD_TYPOLOGY')]
    public ?string $cardTypology;

    /** Issuer of the card. */
    #[Wire('DS_CARD_ISSUER')]
    public ?string $cardIssuer;

    /** Whether the card is a token. */
    #[Wire('DS_CARD_TOKEN_INDICATOR')]
    public ?string $cardTokenIndicator;

    /** Treatment of the card. */
    #[Wire('DS_CARD_TREATMENT')]
    public ?string $cardTreatment;

    /** Product type of the card. */
    #[Wire('DS_CARD_PRODUCTTYPE')]
    public ?string $cardProductType;

    /** Reference of the stored card. */
    #[Wire('DS_MERCHANT_IDENTIFIER')]
    public ?string $tokenizedCard;

    /** Credential on file: identifier of the operation. */
    #[Wire('DS_MERCHANT_COF_TXNID')]
    public ?string $cofTxnId;

    /** Dynamic currency conversion. */
    #[Wire('DS_DCC')]
    public ?string $dcc;

    /** Amount in the payer's currency. */
    #[Wire('DS_AMOUNT_DCC')]
    public ?string $dccAmount;

    /** The payer's currency. */
    #[Wire('DS_CURRENCY_DCC')]
    public ?string $dccCurrency;

    /** Amount in euros. */
    #[Wire('DS_AMOUNT_EURO')]
    public ?string $amountEuro;

    /** Exemption from strong customer authentication that was applied. */
    #[Wire('DS_EXCEP_SCA')]
    public ?string $excepSca;

    /** Real-time settlement. */
    #[Wire('DS_RTS')]
    public ?string $rts;

    /** Electronic commerce indicator of the 3-D Secure authentication. */
    #[Wire('DS_ECI')]
    public ?string $eci;

    /** Payment method that processed the operation. */
    #[Wire('DS_PROCESSEDPAYMETHOD')]
    public ?string $processedPayMethod;

    /** Address of the payment page of a two-step payment. */
    #[Wire('DS_URLPAGO2FASES')]
    public ?string $paymentLinkUrl;

    /** Bizum: status. */
    #[Wire('DS_BIZUMIDSTATUS')]
    public ?string $bizumIdStatus;

    /** Bizum: response code. */
    #[Wire('DS_BIZUMIDRESPONSE')]
    public ?string $bizumIdResponse;

    /** Bizum: description. */
    #[Wire('DS_BIZUMIDDESCRIPTION')]
    public ?string $bizumIdDescription;

    /** Description of the response code, when Redsys sends it. */
    #[Wire('DS_RESPONSE_DESCRIPTION')]
    public ?string $responseDescription;

    /** Error code of the operation. */
    #[Wire('DS_ERRORCODE')]
    public ?string $errorCode;

    /** Code of the answer. */
    #[Wire('CODIGO')]
    public ?string $code;

    /** The 3-D Secure data of the answer: the verification the card needs, or the challenge the payer must pass. */
    #[Wire('DS_EMV3DS')]
    public ?Emv3ds $emv3ds;

    /** Whether the operation was carried out: response 0000 to 0099 (payment, preauthorisation), 900 (refund, confirmation) or 400 (cancellation). */
    public function authorised(): bool
    {
        if (!isset($this->response) || !ctype_digit($this->response)) {
            return false;
        }
        $code = (int) $this->response;
        return $code <= 99 || $code === 900 || $code === 400;
    }

    /** What the response code means, in English, for the codes shops meet most; null for the others (see Redsys's table). */
    public function describeResponse(): ?string
    {
        return isset($this->response) ? ResponseCodes::describe($this->response) : null;
    }
}
