# Tpay OpenAPI library

Library for all methods available via OpenAPI [Tpay](https://openapi.tpay.com/).

[![Latest stable version](https://img.shields.io/packagist/v/tpay-com/tpay-openapi-php.svg?label=current%20version)](https://packagist.org/packages/tpay-com/tpay-openapi-php)
[![PHP version](https://img.shields.io/packagist/php-v/tpay-com/tpay-openapi-php.svg)](https://php.net)
[![License](https://img.shields.io/github/license/tpay-com/tpay-openapi-php.svg)](LICENSE)
[![CI status](https://github.com/tpay-com/tpay-openapi-php/actions/workflows/ci.yaml/badge.svg?branch=master)](https://github.com/tpay-com/tpay-openapi-php/actions)
[![Type coverage](https://shepherd.dev/github/tpay-com/tpay-openapi-php/coverage.svg)](https://shepherd.dev/github/tpay-com/tpay-openapi-php)

[Polish version :poland: wersja polska](./README_PL.md)

## Installation

Install via [Composer](https://getcomposer.org):
```console
composer require tpay-com/tpay-openapi-php
```

Install via [Git](https://git-scm.com) over SSH:
```console
git clone git@github.com:tpay-com/tpay-openapi-php.git
```

Install via [Git](https://git-scm.com) over HTTPS:
```php
git clone https://github.com/tpay-com/tpay-openapi-php.git
```

Manual download:
https://github.com/tpay-com/tpay-openapi-php/archive/master.zip

The library works on PHP 7.1 and newer. On PHP 7.1 it needs `psr/http-message` `1.0.x`: Composer picks it there by
itself, but a package that supports PHP 7.1 and is built on a newer PHP (e.g. a plugin shipped with its `vendor/`
directory) has to pin `psr/http-message` `1.0.1` in its `composer.lock`. On PHP 7.2 and newer every supported version
works. The minimum PHP version will be raised to 7.2 in the next major release.

The classes in `Tpay\OpenApi\Http\Psr7` and `Tpay\OpenApi\Http\Psr7Factory` are internal (`@internal`): they are not
covered by the backward compatibility promise. Use your own PSR-7 / PSR-17 implementation if you need one.

## Configuration

The only thing you need to do is to set your [OAuth](https://oauth.net) credentials like in example config file ([see example](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/ExamplesConfig.php)).
You can generate access keys in [Tpay's merchant panel](https://panel.tpay.com).

Classes are loaded by the Composer autoloader (`vendor/autoload.php`).

All methods described in [Tpay OpenAPI documentation](https://openapi.tpay.com) can be easily executed by running one of the library methods like:
```php
$cache = Cache::fromPsr16($psr16Cache); // or Cache::fromPsr6($psr6Pool)
$tpayApi = new TpayApi($cache,'12345-132123', '456');
$transactions = $tpayApi->transactions()->getTransactions();
```
##### Credentials

All currently available API methods have an example usage in [`Examples`](https://github.com/tpay-com/tpay-openapi-php/tree/master/examples) directory.
You can obtain sandbox credentials by registering on https://register.sandbox.tpay.com/ website.

### Examples of usage

##### Frontend forms and payment handlers:

[Payment method choice form](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/TransactionsApi/BankSelectionForm.php), [BLIK method form](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/TransactionsApi/BlikPayment.php), [simple credit card form](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/TransactionsApi/CardGate.php), [extended credit card form](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/TransactionsApi/CardGateExtended.php), [recurrent payment example](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/TransactionsApi/RecurrentPayment.php), [payment notification webhook](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/Notifications/PaymentNotificationExample.php).

##### Merchant accounts registration (for partners only)

[Example of usages](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/AccountsApi/AccountsApiExample.php).

## Logs

The library passes API requests and responses, failed API requests and rejected webhook notifications to a
[PSR-3](https://www.php-fig.org/psr/psr-3/) logger, as a message with a context array (an exception is under the
`exception` key). Sensitive values (credentials, card and payment tokens, BLIK aliases, payer data) are masked before
they are logged.

Nothing is logged until you set your implementation of `Psr\Log\LoggerInterface`:
```php
Logger::setLogger($logger);
```

You can disable logging again by command:
```php
Logger::disableLogging();
```

The library does not write log files itself (the built-in file logger was removed in version 3.0).

## HTTP client

Requests are sent through a [PSR-18](https://www.php-fig.org/psr/psr-18/) client. You do not have to configure anything:
[Guzzle](https://github.com/guzzle/guzzle) (`guzzlehttp/guzzle` 7) is used when it is installed, otherwise the built-in
cURL client. Both verify TLS certificates, do not follow redirects and use a 5 second timeout (3 seconds to connect).

To use your own client (and, optionally, your own PSR-17 factories), pass a `Transport` object:
```php
use Tpay\OpenApi\Http\Transport;

$transport = new Transport($psr18Client, $requestFactory, $streamFactory); // every argument is optional
$tpayApi = new TpayApi($cache, '12345-132123', '456', true, null, null, $transport);
```
Your client must verify TLS certificates and must not follow redirects.

To change only the timeouts of the built-in client:
```php
$transport = new Transport(null, null, null, 15, 5); // default client with own timeout and connect timeout (seconds)
$transport = Transport::curl(15, 5); // always the built-in cURL client
```

## Notifications

Notifications are verified with their JWS signature ([see example](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/Notifications/PaymentNotificationExample.php)).
The signing certificate is downloaded from the address given in the notification (`x5u`), which must be an `https`
address on `secure.tpay.com` (`secure.sandbox.tpay.com` for the sandbox), and it must be issued by the Tpay root
CA. The root CA is downloaded by the library from a fixed address (`https://secure.tpay.com/x509/tpay-jws-root.pem`,
for the sandbox `https://secure.sandbox.tpay.com/x509/tpay-jws-root.pem`) and kept in the cache for 2 hours.

You can pass the root CA (a PEM with one or more certificates) yourself. It is then used instead of the downloaded one
and the library does not download the root CA at all:
```php
$certificateProvider = new CacheCertificateProvider($cache, file_get_contents('/path/to/tpay-jws-root.pem'));
```
Both certificates are downloaded with the same HTTP client as API requests; a custom one is the third argument:
`new CacheCertificateProvider($cache, null, $transport)`.

## Upgrading from 2.x to 3.0

The full list of changes is in the [changelog](CHANGELOG.md).

##### Logging

`FileLogger`, `Logger::enableFileLogging()`, `Logger::setLogPath()`, `Logger::$loggingEnabled` and
`Logger::$customLogPatch` were removed, together with the `src/Logs` directory. Pass a PSR-3 logger instead, for example
[Monolog](https://github.com/Seldaek/monolog) writing to a file outside the web root:
```php
// before
Logger::setLogPath('/my/own/path/Logs/');

// after
$logger = new \Monolog\Logger('tpay');
$logger->pushHandler(new \Monolog\Handler\StreamHandler('/my/own/path/Logs/tpay.log'));
Logger::setLogger($logger);
```
An entry is a short message with a PSR-3 context array, for example `Tpay API request` with `method`, `url`, `fields` and
`headers`, `Tpay API response` with `status` and `body`, or `Tpay notification rejected: ...` with the exception under
the `exception` key. It was a JSON string with the fields `ip`, `title`, `date`, `message` and `logLevel`: update log
parsers and alerts that depend on it. Old log files (`log_YYYY-MM-DD.php`) are not removed by the library - delete them
when they are no longer needed.

If you call `Logger::log()` yourself, the signature is now `Logger::log($level, $message, array $context = [])`
(it was `log($title, $text, $logLevel = 'info')`). `Logger::withSerializePrecision()` was removed.

##### Exceptions

- `TpayException` is no longer logged when it is created and its message has no `in file X line: N` suffix. Code that
  parses the message, or relies on every exception being logged, must be updated: the library logs a failed API
  request, a failed authorization and a rejected notification, other exceptions are for your code to log.
- Every exception of the library implements `Tpay\OpenApi\Exception\TpayThrowable`:
  ```php
  try {
      $tpayApi->transactions()->createTransaction($fields);
  } catch (TpayThrowable $exception) {
      // TpayException, ApiException and the invalid argument / unexpected value / runtime exceptions of the library
  }
  ```
  The new `Tpay\OpenApi\Exception\InvalidArgumentException`, `UnexpectedValueException` and `RuntimeException`
  extend the SPL classes, so `catch (\UnexpectedValueException $e)` still works.

##### HTTP client

`Tpay\OpenApi\Curl\Curl`, `Tpay\OpenApi\Curl\CurlOptions`, the `ApiAction::$Curl` property, `ApiAction::enableVerbose()`
and `ApiAction::disableVerbose()` were removed. Code that only calls `TpayApi` needs no change. If you changed the cURL
options (in a class extending one of the `*Api` classes), configure a PSR-18 client instead and pass it in a `Transport`
object as described in [HTTP client](#http-client). The new packages `psr/http-client`, `psr/http-factory` and
`psr/http-message` are installed by Composer.

A request that could not be sent now throws `TpayException` with the message `HTTP request failed: ...`
(it was `Unknown error response code 0`); the exception of the HTTP client is available from `getPrevious()`.

`Transport` is `final`. To always use the built-in cURL client, use `Transport::curl()`, optionally with the timeouts
(`new Transport(new CurlClient())` still works). If you call `ApiAction::run()` or `download()` with your own headers,
pass them as a `name => value` map:
```php
// before
$api->run(ApiAction::GET, '/transactions', [], null, ['X-Custom: value']);

// after
$api->run(ApiAction::GET, '/transactions', [], null, ['X-Custom' => 'value']);
```
`SensitiveDataMasker::maskHeaders()` takes and returns the same map.

##### API requests

- The API URL must use `https`. If you pass your own URL of a test environment served over `http`, allow it explicitly:
  ```php
  $tpayApi = new TpayApi($cache, $clientId, $clientSecret, false, 'http://tpay-mock.local', null, null, true);
  $api->overrideApiUrl('http://tpay-mock.local', true); // a single *Api object
  ```
  Never use it with the production credentials: they would be sent as plain text.
- `TpayApi::setCustomToken()` now works: the token you pass is used until it expires (`issued_at` + `expires_in`),
  then the library requests a new one. Before 3.0 the call had no effect. If you keep tokens in your own storage,
  remove them when the API credentials or the environment change.
- An error response throws `Tpay\OpenApi\Exception\ApiException`, which extends `TpayException`, so existing `catch`
  blocks work. The HTTP status and the response body are available:
  ```php
  try {
      $tpayApi->transactions()->getTransactionById($transactionId);
  } catch (ApiException $exception) {
      $exception->getStatusCode();   // e.g. 500
      $exception->getResponseBody(); // raw body, may be empty
  }
  ```
  As before, a `4xx` response with a body is returned as an array and is not thrown.
- Field validation is stricter and the same on every PHP version: a `pattern` must match the whole value and `enum`
  values are compared strictly. Text length limits count characters, so a text with multi-byte characters is no longer
  rejected too early.

##### Notifications

- `JWSVerifiedPaymentNotification` and `new CacheCertificateProvider($cache)` are used as before.
- The root CA is still downloaded from Tpay and cached (`trusted_*`), see [Notifications](#notifications). You can
  pass your own root CA as the second argument of `CacheCertificateProvider`.
- Your own implementation of `CertificateProvider` must be updated: the second argument of `provide()` is now the
  environment (`true` for production, `false` for sandbox) and not the URL of the root CA:
  ```php
  public function provide(string $certificatePath, bool $productionMode);
  ```
  On PHP 7.1 the parameter types must be declared as above; on PHP 7.2 and newer they may be left out.
- A class implementing `NotificationOwnershipVerifierInterface` declares `verify(Objects $notification, ?int $merchantId)`.
- `CacheCertificateProvider::clearCachedCerts()` takes only the certificate URL.
- The constants `JWSVerifiedPaymentNotification::X5U_ALLOWED_CERTIFICATES` and `X5U_PATH_PATTERN` were removed: the file
  name of the signing certificate in `x5u` is no longer restricted to a list. Do not add your own list of names -
  the name changes when the certificate is rotated.
- The signing certificate address in `x5u` must be `https://secure.tpay.com/x509/<file>.pem` (sandbox:
  `secure.sandbox.tpay.com`), without `/./`, `/../` or `//`.
- A certificate address that failed (download or validation) is not requested again for a minute. Other URLs passed
  to `CacheCertificateProvider::provide()` are also limited to 5 failed downloads per minute in total.
- When a signature does not verify with the cached certificate, the certificate is downloaded again, at most once a
  minute: a certificate replaced under the same name is accepted without waiting for the cache to expire.
- `ServerValidator` uses `X-Forwarded-For` only for requests from proxies passed as its fourth argument
  (`new ServerValidator(true, true, $tpayIps, ['10.0.0.0/8'])`).

##### Payment forms

`new PaymentForms('pl')` no longer changes the language for the whole process: it applies to that object only. If your
code reads translations with `Lang::get()` and relied on that side effect, call `Lang::setLang('pl')` yourself.
`Lang::get()` returns the key itself when there is no translation.

## Custom templates and static files path

You can set your own templates path, so you can copy and modify the `phtml` template files from this library.
```php
$paymentForms = new PaymentForms('en', null, '/my/own/templates/path/');
// or for every PaymentForms object:
Util::$customTemplateDirectory = '/my/own/templates/path/';
```
Custom templates must encode every dynamic value for its output context, like the library templates do:
`Util::escapeHtml()` (HTML text and attributes), `Util::escapeJs()` (JavaScript string literal) and `Util::sanitizeUrl()`
(allows only relative and `http(s)` URLs). Templates copied from older versions of the library should be updated.

You can set your own static files path (the URL of the `src/` directory of the library), so you can copy and modify
the `css` and `js` files from this library. By default it is `../../`, relative to the URL of the page with the form.
```php
$paymentForms = new PaymentForms('en', '/my/own/path/');
// or for every PaymentForms object:
Util::$libraryPath = '/my/own/path/';
```

## Language

The library supports two languages (English and Polish). Default language is English.
Change language example:
```php
// The language of the forms is passed to the PaymentForms constructor
$paymentForms = new PaymentForms('pl');
// The forms of this object (labels, buttons etc.) are rendered in Polish; the global language is not changed

// If you want to access translations manually, use:
Lang::setLang('pl'); // for setting language
Lang::get('pay'); // to get a translated key (the key itself when there is no translation)
Lang::lang('pay'); // to echo a translated key
```

## License

This library is released under the [MIT License](http://www.opensource.org/licenses/MIT).
