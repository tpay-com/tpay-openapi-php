<?php

namespace Tpay\OpenApi\Locale;

use Tpay\OpenApi\Utilities\TpayException;
use Tpay\OpenApi\Utilities\Util;

/** @psalm-api */
class Lang extends Keys
{
    public static $currentLanguage = 'en';

    /**
     * Change current language
     *
     * @param string $lang language code
     *
     * @throws TpayException
     */
    public static function setLang($lang)
    {
        if (empty(static::$translations)) {
            self::initializeTranslations();
        }

        if (is_string($lang) && array_key_exists($lang, static::$translations)) {
            static::$currentLanguage = $lang;
        } else {
            throw new TpayException('This language is not supported');
        }
    }

    /**
     * Get and print HTML-escaped translated string
     *
     * @param mixed $key
     */
    public static function lang($key)
    {
        echo Util::escapeHtml(static::get((string) $key));
    }

    /**
     * Get translated string
     *
     * @param string $key
     *
     * @return string the key itself when there is no translation
     */
    public static function get($key)
    {
        if (empty(static::$translations)) {
            self::initializeTranslations();
        }

        return static::$translations[static::$currentLanguage][$key] ?? $key;
    }
}
