<?php

namespace Tpay\OpenApi\Forms;

use Tpay\OpenApi\Locale\Lang;
use Tpay\OpenApi\Utilities\Util;

/** @psalm-api */
class PaymentForms
{
    const PAYMENT_FORM = 'paymentForm';
    const TPAY_TERMS_OF_SERVICE_URL = 'https://secure.tpay.com/regulamin.pdf';

    /** @var string */
    private $language;

    /** @var null|string */
    private $libraryPath;

    /** @var null|string */
    private $templateDirectory;

    /**
     * The settings apply to this object only (the global Lang and Util settings are not changed).
     *
     * @param string      $language          'en' or 'pl'
     * @param null|string $libraryPath       URL of the SDK static files, default: Util::$libraryPath
     * @param null|string $templateDirectory directory with own templates, default: Util::$customTemplateDirectory
     */
    public function __construct($language = 'en', ?string $libraryPath = null, ?string $templateDirectory = null)
    {
        $current = Lang::$currentLanguage;
        Lang::setLang($language); // throws for an unsupported language
        Lang::$currentLanguage = $current;
        $this->language = $language;
        $this->libraryPath = $libraryPath;
        $this->templateDirectory = $templateDirectory;
    }

    /**
     * Create HTML form for payment with BLIK code
     *
     * @param string $formActionUrl the form will be submitted to this url
     *
     * @return string
     */
    public function getBlikCodeForm($formActionUrl)
    {
        $data = [
            'regulation_url' => static::TPAY_TERMS_OF_SERVICE_URL,
            'action_url' => $formActionUrl,
        ];

        return $this->render('blikForm', $data);
    }

    /**
     * Create HTML form allowing the client to choose his payment method
     *
     * @param array  $groupsList      list of bank groups downloaded with GET /transactions/bank-groups
     * @param bool   $smallList       type of bank selection - icons grid or small select
     * @param bool   $showRegulations show accept regulations input
     * @param string $actionURL       sets non default action URL of form
     * @param bool   $isSimple        set true to do not show header and payment button.
     *                                You can use this to code your own handling of bank choice
     *
     * @see https://openapi.tpay.com/#/transactions/get_transactions_bank_groups
     *
     * @return string HTML form
     */
    public function getBankSelectionForm(
        $groupsList,
        $smallList = false,
        $showRegulations = true,
        $actionURL = '',
        $isSimple = false
    ) {
        $data = [
            'action_url' => $actionURL,
            'show_regulations_checkbox' => $showRegulations,
            'regulation_url' => static::TPAY_TERMS_OF_SERVICE_URL,
            'groups_list' => $groupsList,
            'small_list' => $smallList,
            'is_simple' => $isSimple,
        ];

        return $this->render('bankSelection', $data);
    }

    /**
     * Get HTML form for direct sale gate. Using for payment in merchant shop
     *
     * @param string $RsaKey              from merchant panel used for credit card encryption
     * @param string $paymentRedirectPath payment redirect path
     * @param bool   $cardSaveAllowed     set true if your want to display the save card checkbox
     * @param bool   $payerFields         set true if you want to display the name and email fields in card form.
     *                                    Otherwise you will need to get those values from your DataBase.
     * @param array  $savedCards          list of user saved cards. Must contain id (or cardId), shortCode and vendor parameters
     * @param bool   $loadJquery          set false if your page already loads jQuery (>= 3.5.0) and the form must not
     *                                    replace the page's window.jQuery with the copy bundled in the SDK
     *
     * @return string
     */
    public function getOnSiteCardForm(
        $RsaKey,
        $paymentRedirectPath = '',
        $cardSaveAllowed = true,
        $payerFields = true,
        $savedCards = [],
        $loadJquery = true
    ) {
        $data = [
            'rsa_key' => $RsaKey,
            'payment_redirect_path' => $paymentRedirectPath,
            'card_save_allowed' => $cardSaveAllowed,
            'showPayerFields' => $payerFields,
            'userCards' => $savedCards,
            'regulation_url' => static::TPAY_TERMS_OF_SERVICE_URL,
            'load_jquery' => (bool) $loadJquery,
        ];
        $data['new_card_form'] = $this->render('gate', $data);

        return $this->render('savedCardForm', $data);
    }

    /**
     * @param string $template
     *
     * @return string
     */
    private function render($template, array $data)
    {
        $current = Lang::$currentLanguage;
        Lang::$currentLanguage = $this->language;

        try {
            return Util::parseTemplate($template, $data, $this->libraryPath, $this->templateDirectory);
        } finally {
            Lang::$currentLanguage = $current;
        }
    }
}
