<?php

namespace Tpay\OpenApi\Utilities;

use Throwable;
use Tpay\OpenApi\Locale\Lang;
use Tpay\OpenApi\Model\Fields\FieldTypes;

/** @psalm-api */
class Util
{
    /**
     * Override to set your own path to files required to include in templates.
     * Prefer passing $libraryPath to new PaymentForms() or Util::parseTemplate() to avoid shared static state.
     *
     * @var null|string
     */
    public static $libraryPath;

    /**
     * Override to set your own templates directory. You can modify the library templates copied to your custom path.
     * Prefer passing $templateDirectory to new PaymentForms() or Util::parseTemplate() to avoid shared static state.
     *
     * @var null|string
     */
    public static $customTemplateDirectory;

    /**
     * Parse template file
     *
     * @param string      $templateFileName  filename
     * @param array       $data
     * @param null|string $libraryPath       default: Util::$libraryPath
     * @param null|string $templateDirectory default: Util::$customTemplateDirectory
     *
     * @return string
     *
     * @psalm-suppress PossiblyUnusedParam $data is read by the included template, which psalm does not follow
     */
    public static function parseTemplate($templateFileName, $data = [], ?string $libraryPath = null, ?string $templateDirectory = null)
    {
        if (!is_string($templateFileName) || 1 !== preg_match('/^[A-Za-z0-9_-]+$/D', $templateFileName)) {
            throw new TpayException('Invalid template file name');
        }
        $staticFilesUrl = $libraryPath ?? static::$libraryPath ?? '../../';
        $data['static_files_url'] = '' === $staticFilesUrl ? '' : rtrim($staticFilesUrl, '/').'/';
        $baseDir = $templateDirectory ?? static::$customTemplateDirectory ?? __DIR__.'/../View/Templates/';
        $template = rtrim($baseDir, '/\\').'/'.$templateFileName.'.phtml';
        if (!is_file($template)) {
            return '';
        }
        ob_start();
        try {
            // `include` (not `include_once`): the same form can be rendered more than once per request.
            include $template;
        } catch (Throwable $exception) {
            ob_end_clean();

            throw $exception;
        }

        return (string) ob_get_clean();
    }

    /**
     * Get casted value by cast type.
     *
     * @param string $value
     * @param string $type  variable type
     *
     * @throws TpayException
     *
     * @return bool|float|int|string
     */
    public static function cast($value, $type)
    {
        if (FieldTypes::INT === $type) {
            $value = (int) $value;
        } elseif (FieldTypes::NUMBER === $type) {
            $value = (float) $value;
        } elseif (FieldTypes::STRING === $type) {
            $value = (string) $value;
        } elseif (FieldTypes::BOOL === $type) {
            $value = (bool) $value;
        } else {
            throw new TpayException(sprintf('Undefined variable type %s', $type));
        }

        return $value;
    }

    /**
     * @param float|int $number
     * @param int       $decimals
     *
     * @return string
     */
    public static function numberFormat($number, $decimals = 2)
    {
        return number_format($number, $decimals, '.', '');
    }

    /**
     * Encodes a value for an HTML text node or a quoted HTML attribute value.
     *
     * @param mixed $value
     */
    public static function escapeHtml($value): string
    {
        return htmlspecialchars(self::toTemplateString($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Encodes a value as a complete JavaScript string literal (quotes included), safe inside a <script> block.
     * Inside an HTML event-handler attribute additionally wrap the result in escapeHtml().
     *
     * @param mixed $value
     */
    public static function escapeJs($value): string
    {
        $flags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $encoded = json_encode(self::toTemplateString($value), $flags);

        return false === $encoded ? '""' : $encoded;
    }

    /**
     * Returns the URL unchanged when it is relative to the current host or uses the http(s) scheme, otherwise an
     * empty string (blocks e.g. javascript:, data: and vbscript: URLs, and protocol-relative URLs such as
     * //example.com, which point to another host). The result still has to be encoded for its context.
     *
     * @param mixed $url
     */
    public static function sanitizeUrl($url): string
    {
        $url = self::toTemplateString($url);
        $probe = (string) preg_replace('/[\x00-\x20\x7F]+/', '', $url);
        if (1 === preg_match('/^([a-z][a-z0-9+.\-]*):/i', $probe, $matches)
            && !in_array(strtolower($matches[1]), ['http', 'https'], true)
        ) {
            return '';
        }
        // browsers read a backslash as a slash
        if (1 === preg_match('~^[/\\\\]{2}~', $probe)) {
            return '';
        }

        return $url;
    }

    /** @param string $language */
    public static function setLanguage($language)
    {
        Lang::setLang($language);
    }

    /**
     * @param mixed $value
     *
     * @return string
     */
    private static function toTemplateString($value)
    {
        if (null === $value || is_scalar($value)) {
            return (string) $value;
        }
        if (is_object($value) && method_exists($value, '__toString')) {
            return (string) $value;
        }

        return '';
    }
}
