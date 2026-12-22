# Upgrade guide: tpay-openapi-php 2.6.0 → 3.0.0

[English](#english) · [Polski](#polski)

## English

### Summary

- Version `3.0.0` is a major release of the library `tpay-com/tpay-openapi-php`. It removes deprecated code and changes parts of the public API. The full list of changes is in [CHANGELOG.md](CHANGELOG.md).
- **Breaking - logging.** The built-in file logger is gone. In `2.6.0` the library wrote log files by itself when no logger was set; in `3.0.0` nothing is logged until you call `Logger::setLogger()` with a PSR-3 logger. The format of a log entry changed as well.
- **Breaking - notifications.** `JWSVerifiedPaymentNotification` now binds every notification to your merchant account. BLIK alias notifications need the new `$merchantId` constructor argument. Tokenization, token update, marketplace transaction and recurring notifications are rejected unless you pass your own `NotificationOwnershipVerifierInterface`. An empty merchant secret is rejected. The notification is read only from the raw request body.
- **Breaking - HTTP client.** `Tpay\OpenApi\Curl\Curl` and `Tpay\OpenApi\Curl\CurlOptions` were removed. Requests go through a PSR-18 client wrapped in `Tpay\OpenApi\Http\Transport`. Code that only calls `TpayApi` needs no change.
- **Breaking - exceptions and validation.** `TpayException` no longer logs itself and no longer rewrites its message. Field validation is stricter. An API URL must use `https`. An identifier that cannot be a single URL path segment is rejected instead of being silently shortened.
- **Not breaking, but worth knowing.** New helpers `Cache::fromPsr6()`, `Cache::fromPsr16()`, `Objects::fill()`, new `ApiException`, new `PaymentForms` constructor arguments, bundled jQuery updated from `3.2.1` to `3.7.1`.

### Requirements

| Requirement | `2.6.0` | `3.0.0` |
|---|---|---|
| PHP | `>=7.1` | `>=7.1` (unchanged) |
| PHP extensions | `ext-curl`, `ext-fileinfo`, `ext-json` | unchanged |
| `phpseclib/phpseclib` | `^2 \|\| ^3` | `^2.0.57 \|\| ^3.0.59` |
| `psr/cache` | `^1 \|\| ^2 \|\| ^3` | unchanged |
| `psr/simple-cache` | `^1 \|\| ^2 \|\| ^3` | unchanged |
| `psr/log` | `^1 \|\| ^2 \|\| ^3` | unchanged |
| `psr/http-client` | not required | `^1.0` (new) |
| `psr/http-factory` | not required | `^1.0` (new) |
| `psr/http-message` | not required | `^1.0 \|\| ^2.0` (new) |
| `guzzlehttp/guzzle` | not used | optional (`^7.0`); used as the default HTTP client when installed |
| `phpunit/phpunit` (development only) | `^5.7 \|\| ^7.5 \|\| ^8.5 \|\| ^9.5` | `^7.5 \|\| ^8.5 \|\| ^9.5` |

Notes:

- On PHP 7.1 the library needs `psr/http-message` `1.0.x`. Composer selects it by itself when it runs on PHP 7.1. If you build a package on a newer PHP and ship it with its `vendor/` directory to PHP 7.1 servers, pin `psr/http-message` `1.0.1` in your `composer.lock`.
- If your project pins `phpseclib/phpseclib` below `2.0.57` (2.x line) or below `3.0.59` (3.x line), Composer will refuse the upgrade until you raise that constraint.
- The `examples/` directory (namespace `Tpay\Example\`) is no longer part of the production autoloader. Do not load classes from it in your application.

### Before you start

1. Make a backup of your application code, of `composer.json` and of `composer.lock`.
2. Note the installed version with `composer show tpay-com/tpay-openapi-php`. You need it for a rollback.
3. Check the constraint for `tpay-com/tpay-openapi-php` in your `composer.json`. `3.0.0` is a new major version, so a constraint such as `^2.6` or `~2.0` will not pick it up: `composer update` stays on the `2.x` line. You must change the constraint to `^3.0` explicitly (step 1). If another package that you use requires `tpay-com/tpay-openapi-php` `^2`, it must be upgraded to a version that allows `^3.0` first, otherwise Composer refuses the upgrade.
4. Have your **merchant (seller) id** in Tpay at hand if you receive BLIK alias notifications. It is the numeric value that Tpay sends in the `id` field of a payment notification. The new version needs it as a constructor argument.
5. Have your **notification security code** (the merchant secret that you already pass to `JWSVerifiedPaymentNotification`) at hand and check that the value in your configuration is not empty.
6. Choose a PSR-3 logger (for example Monolog) if you want to keep logs. Decide where it writes; choose a place outside the web root.
7. Search your code for the removed or changed elements listed below, so you know the scope before you start:
   `Logger::setLogPath`, `Logger::$loggingEnabled`, `Logger::$customLogPatch`, `Logger::log(`, `Logger::withSerializePrecision`, `FileLogger`, `Tpay\OpenApi\Curl`, `->Curl`, `->Token`, `->Manager`, `enableVerbose`, `disableVerbose`, `CertificateProvider`, `clearCachedCerts`, `overrideApiUrl`, `setCustomToken`, `->run(`, `->download(`, `maskHeaders`, `new PaymentForms`.
8. Plan the upgrade on the sandbox environment first. Notifications that are rejected during the upgrade are sent again by Tpay, but you should not test on production.

### Upgrade steps for developers and integrators

1. **Update the package.**

   ```console
   composer require tpay-com/tpay-openapi-php:^3.0
   ```

   This changes the constraint in your `composer.json` to `^3.0`; `composer update` with the old `^2.x` constraint does not install `3.0.0`. Composer installs the new packages `psr/http-client`, `psr/http-factory` and `psr/http-message`.

2. **Replace the file logger with a PSR-3 logger.**

   What changed: `Tpay\OpenApi\Utilities\FileLogger`, `Logger::setLogPath()`, `Logger::$loggingEnabled`, `Logger::$customLogPatch` and the `src/Logs` directory were removed. In `2.6.0` the library wrote `log_YYYY-MM-DD.php` files (by default into `src/Logs`) whenever no logger was set. In `3.0.0` nothing is logged until you set a logger.

   Who is affected: everyone who relied on the default log files or called `Logger::setLogPath()`.

   ```php
   // before (2.6.0)
   Logger::setLogPath('/my/own/path/Logs/');

   // after (3.0.0)
   $logger = new \Monolog\Logger('tpay');
   $logger->pushHandler(new \Monolog\Handler\StreamHandler('/my/own/path/Logs/tpay.log'));
   Logger::setLogger($logger);
   ```

   What to do: call `Logger::setLogger()` once during the start of your application. Delete the old `log_YYYY-MM-DD.php` files when you no longer need them; the library does not remove them.

3. **Update log parsers and your own `Logger::log()` calls.**

   What changed: a log entry was one JSON string with the fields `ip`, `title`, `date`, `message` and `logLevel`. It is now a short message with a PSR-3 context array, for example `Tpay API request` (context `method`, `url`, `fields`, `headers`), `Tpay API response` (context `status`, `body`), `Tpay API request failed: ...`, `Tpay authorization failed` and `Tpay notification rejected: ...` (the exception is under the `exception` key). Sensitive values in the context are masked. The signature of `Logger::log()` changed and `Logger::withSerializePrecision()` was removed.

   Who is affected: code that calls `Logger::log()` and tools that parse the log.

   ```php
   // before (2.6.0)
   Logger::log('My title', 'My text', 'info');

   // after (3.0.0)
   Logger::log(\Psr\Log\LogLevel::INFO, 'My message', ['key' => 'value']);
   ```

   What to do: change the calls and update log parsers and alerts.

4. **Pass the merchant id and an ownership verifier to `JWSVerifiedPaymentNotification`.**

   What changed: the constructor has two new optional arguments, `$merchantId` and `$ownershipVerifier`:

   ```php
   public function __construct(
       CertificateProvider $certificateProvider,
       string $merchantSecret,
       ?bool $productionMode = true,
       ?RequestParser $requestParser = null,
       $merchantId = null,
       ?NotificationOwnershipVerifierInterface $ownershipVerifier = null
   )
   ```

   The behaviour of `getNotification()` per notification type:

   | Notification object | `2.6.0` | `3.0.0` |
   |---|---|---|
   | `BasicPayment` | `md5sum` checked | `md5sum` checked; when `$merchantId` is set, the `id` field must equal it too |
   | `BlikAliasRegister`, `BlikAliasUnregister`, `BlikAliasUpdated`, `BlikAliasExpired` | accepted with a valid signature | accepted only when `$merchantId` is set and equals the `id` of the notification |
   | `Tokenization`, `TokenUpdate`, `MarketplaceTransaction`, `Recurring` | accepted with a valid signature | accepted only when your `NotificationOwnershipVerifierInterface` returns `true`; the default verifier rejects them |

   In addition, an empty `$merchantSecret` throws `TpayException` in the constructor, and a `$merchantId` that is not a positive integer (an `int` or a string of digits) throws `TpayException` too.

   Who is affected: every integration that receives notifications other than plain payment notifications, and every integration with an empty merchant secret in its configuration.

   ```php
   // before (2.6.0)
   $notification = (new JWSVerifiedPaymentNotification($provider, $merchantSecret, $isProd))->getNotification();

   // after (3.0.0) - payment and BLIK alias notifications
   $notification = (new JWSVerifiedPaymentNotification(
       $provider,
       $merchantSecret,
       $isProd,
       null,
       $merchantId
   ))->getNotification();
   ```

   To accept `Tokenization`, `TokenUpdate`, `MarketplaceTransaction` or `Recurring` notifications, write a verifier that confirms that the notification belongs to your account, for example by fetching the resource from the API with your own credentials and comparing it with your records:

   ```php
   use Tpay\OpenApi\Model\Objects\NotificationBody\Recurring;
   use Tpay\OpenApi\Model\Objects\Objects;
   use Tpay\OpenApi\Webhook\NotificationOwnershipVerifierInterface;

   final class MyOwnershipVerifier implements NotificationOwnershipVerifierInterface
   {
       private $tpayApi;

       public function __construct(\Tpay\OpenApi\Api\TpayApi $tpayApi)
       {
           $this->tpayApi = $tpayApi;
       }

       public function verify(Objects $notification, ?int $merchantId)
       {
           if ($notification instanceof Recurring) {
               $recurring = $this->tpayApi->recurring()->getRecurringById($notification->recurringId->getValue());

               // compare $recurring with your own subscription records here and return true only when they match
               return false;
           }

           return false;
       }
   }

   $notification = (new JWSVerifiedPaymentNotification(
       $provider,
       $merchantSecret,
       $isProd,
       null,
       $merchantId,
       new MyOwnershipVerifier($tpayApi)
   ))->getNotification();
   ```

   What to do: add `$merchantId`; add a verifier if you use the four notification types above; never return `true` unconditionally. Only a strict `true` accepts the notification. A complete example is in [examples/Notifications/AllNotificationsExample.php](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/Notifications/AllNotificationsExample.php).

5. **Check how your application delivers the notification request to the library.**

   What changed: the notification is parsed only from the raw request body (`php://input`), which is the data covered by the signature. `$_POST` is not used any more. An empty body is rejected with `Empty notification body`, a `multipart/*` request is rejected with `Unsupported notification content type`, and a JWS header that does not have exactly three segments is rejected with `Invalid JWS header`. The signature is verified before the body is parsed. Exception messages no longer contain the request payload.

   Who is affected: applications in which `php://input` is not available to the library (for example a test harness that fills only `$_POST`), and code that reads the payload from an exception message.

   What to do: make sure the endpoint receives the original request body. In tests, pass your own `RequestParser` as the fourth constructor argument.

6. **Update your own `CertificateProvider` and calls of `clearCachedCerts()`.**

   What changed: the second argument of `CertificateProvider::provide()` is now the environment (`true` for production, `false` for sandbox) instead of the URL of the root CA. `CacheCertificateProvider::clearCachedCerts()` takes only the certificate URL. The constructor is now `CacheCertificateProvider::__construct(Cache $cache, ?string $rootCa = null, ?Transport $transport = null)`.

   Who is affected: classes that implement `CertificateProvider` and code that calls `clearCachedCerts()`. `new CacheCertificateProvider($cache)` works as before.

   ```php
   // before (2.6.0)
   public function provide($certificatePath, $rootCa)

   // after (3.0.0)
   public function provide(string $certificatePath, bool $productionMode)
   ```

   ```php
   // before (2.6.0)
   $provider->clearCachedCerts($x5u, $rootCaUrl);

   // after (3.0.0)
   $provider->clearCachedCerts($x5u);
   ```

   What to do: change the signature. On PHP 7.1 the parameter types must be declared exactly as above.

7. **Review the root CA and certificate download behaviour.**

   What changed:
   - The Tpay root CA is always downloaded from a fixed address: `CacheCertificateProvider::PRODUCTION_ROOT_CA_URL` (`https://secure.tpay.com/x509/tpay-jws-root.pem`) or `CacheCertificateProvider::SANDBOX_ROOT_CA_URL` (`https://secure.sandbox.tpay.com/x509/tpay-jws-root.pem`). It is cached for `CacheCertificateProvider::CACHE_TTL` (7200 seconds).
   - The certificate address from the notification (`x5u`) must be `https://secure.tpay.com/x509/<file>.pem` (sandbox: `secure.sandbox.tpay.com`), without dot-segments or empty segments, otherwise the notification is rejected with `Wrong x5u url`.
   - The signing certificate must be within its validity period (`Signing certificate is expired or not yet valid`).
   - Certificates are downloaded with the HTTP client of the library (see step 8), which does not follow redirects. A certificate larger than `CacheCertificateProvider::MAX_CERTIFICATE_SIZE` (65536 bytes) is rejected.
   - An address that failed is not requested again for `FAILURE_TTL` (60 seconds). Addresses other than Tpay signing certificate addresses (for example your own URL passed to `provide()`) are also limited to `CacheCertificateProvider::FAILURE_LIMIT` (5) failed downloads per `FAILURE_TTL` in total.
   - An invalid signature no longer removes the certificate from the cache. It downloads the certificate again, at most once per `CacheCertificateProvider::REFRESH_INTERVAL` (60 seconds), and the new certificate replaces the cached one only when it is valid.
   - `ServerValidator` with `$validateForwardedIP = true` uses `X-Forwarded-For` only when `REMOTE_ADDR` is one of the proxies passed as the new fourth argument `$trustedProxies` (IP or CIDR), and takes the right-most address of the header that is not one of them. Without `$trustedProxies` the header is ignored: pass your reverse proxy, for example `new ServerValidator(true, true, $tpayIps, ['10.0.0.0/8'])`.

   Who is affected: servers with restricted outbound traffic and integrations that want to pin the root CA.

   What to do: allow outbound HTTPS to `secure.tpay.com` (and `secure.sandbox.tpay.com` for the sandbox). Optionally pass the root CA yourself; the library then does not download it:

   ```php
   $provider = new CacheCertificateProvider($cache, file_get_contents('/path/to/tpay-jws-root.pem'));
   ```

8. **Replace `Curl` / `CurlOptions` customisations with a `Transport`.**

   What changed: `Tpay\OpenApi\Curl\Curl`, `Tpay\OpenApi\Curl\CurlOptions`, the property `ApiAction::$Curl`, `ApiAction::enableVerbose()` and `ApiAction::disableVerbose()` were removed. Requests are sent by a PSR-18 client held by the `final` class `Tpay\OpenApi\Http\Transport`. The default client is Guzzle when `guzzlehttp/guzzle` `^7` is installed in your project, otherwise the built-in `Tpay\OpenApi\Http\CurlClient`. Both verify TLS certificates, do not follow redirects and use a 5 second timeout (3 seconds to connect). The new constructor signatures are:

   ```php
   TpayApi::__construct(Cache $cache, string $clientId, string $clientSecret, bool $productionMode = false, ?string $apiUrlOverride = null, ?string $clientName = null, ?Transport $transport = null, bool $allowInsecureApiUrl = false)
   ApiAction::__construct(Token $Token, bool $productionMode, ?Transport $transport = null)
   ```

   Who is affected: code that used the removed classes or methods, and projects that have Guzzle 7 installed (the library starts to use it).

   ```php
   use Tpay\OpenApi\Http\Transport;

   // your own PSR-18 client and, optionally, PSR-17 factories (every argument is optional)
   $transport = new Transport($psr18Client, $requestFactory, $streamFactory);

   // or: the default client with your own timeouts (seconds)
   $transport = new Transport(null, null, null, 15, 5);

   // or: always the built-in cURL client, even when Guzzle is installed
   $transport = Transport::curl(15, 5);

   $tpayApi = new TpayApi($cache, $clientId, $clientSecret, true, null, null, $transport);
   $provider = new CacheCertificateProvider($cache, null, $transport);
   ```

   What to do: move cURL options to the configuration of your PSR-18 client. A client that you pass must verify TLS certificates and must not follow redirects. The classes in `Tpay\OpenApi\Http\Psr7` and `Tpay\OpenApi\Http\Psr7Factory` are `@internal`; do not use them in your code.

9. **Update classes that extend `ApiAction` or one of the `*Api` classes.**

   What changed: `ApiAction::$Manager` (was public) and `ApiAction::$Token` (was protected) are now private. The headers argument of `ApiAction::run()` and `ApiAction::download()` is a `name => value` map instead of a list of `"Name: value"` strings. `Content-Type` is sent only with a request body. The fields of a `PUT` request are sent as a JSON body. `SensitiveDataMasker::maskHeaders()` takes and returns the same map.

   Who is affected: code that extends the API classes or calls `run()` / `download()` directly.

   ```php
   // before (2.6.0)
   $api->run(ApiAction::GET, '/transactions', [], null, ['X-Custom: value']);

   // after (3.0.0)
   $api->run(ApiAction::GET, '/transactions', [], null, ['X-Custom' => 'value']);
   ```

   What to do: change the headers format; use the protected `$transport` property or the public methods instead of `$Curl`, `$Token` and `$Manager`; use `setToken(Token $token)` to replace the token of an API object.

10. **Check the identifiers that you pass to the API methods.**

    What changed: identifiers placed in the URL path (for example in `getTransactionById()`, `createRefundByTransactionId()`, `getRecurringById()`, `getAlias()`, `getReportFile()`) are validated and encoded with `ApiAction::encodePathSegment()`. A value that is empty, is `.` or `..`, is neither a string nor an integer, or contains `/`, `\`, `?`, `#` or a control character throws `TpayException` with the message `Invalid path segment parameter`. In `2.6.0` most of these methods silently kept only the last part of such a value (`basename()`). A raw path passed to `run()` / `download()` is checked as well (`Invalid API path`), and only `GET`, `POST`, `PUT` and `DELETE` are allowed (`HTTP method is not allowed`).

    Who is affected: code that passes identifiers taken from user input or from a URL.

    What to do: validate identifiers before the call and handle the exception.

11. **Review your exception handling.**

    What changed:
    - `TpayException` is a plain exception. It is not logged when it is created. Its message is no longer rewritten: in `2.6.0` the message was `<code> : <message> in file <file> line: <line>`, in `3.0.0` it is just `<message>`. It accepts a `$previous` exception.
    - The library logs an exception only where it leaves the library: a failed API request, a failed authorization and a rejected notification.
    - Every exception of the library implements `Tpay\OpenApi\Exception\TpayThrowable`.
    - An error response of the API throws `Tpay\OpenApi\Exception\ApiException` (it extends `TpayException`) with `getStatusCode()` and `getResponseBody()`. As before, an error response with a non-empty body is returned as an array and is not thrown.
    - The exception `Unknown error response code ...` now has the HTTP status as its code (it was `0`).
    - A request that cannot be sent (timeout, DNS, TLS) throws `TpayException` with the message `HTTP request failed: ...`; the exception of the HTTP client is available from `getPrevious()`. In `2.6.0` the message was `Unknown error response code 0`.
    - Validation errors throw `Tpay\OpenApi\Exception\InvalidArgumentException` and `Tpay\OpenApi\Exception\UnexpectedValueException`; an invalid API URL throws `Tpay\OpenApi\Exception\RuntimeException`. They extend the SPL classes of the same name, so existing `catch (\InvalidArgumentException $e)` blocks still work.

    Who is affected: code that parses exception messages or relies on every exception being logged.

    ```php
    use Tpay\OpenApi\Exception\ApiException;
    use Tpay\OpenApi\Exception\TpayThrowable;

    try {
        $tpayApi->transactions()->getTransactionById($transactionId);
    } catch (ApiException $exception) {
        $status = $exception->getStatusCode();
        $body = $exception->getResponseBody();
    } catch (TpayThrowable $exception) {
        // every other exception of the library
    }
    ```

    What to do: stop parsing messages, use the exception classes and their methods, and log the exceptions that you catch.

12. **Check the values that you send against the stricter field validation.**

    What changed:
    - A `pattern` must match the whole value (a trailing new line is rejected too).
    - An `enum` value is compared strictly as a string (for example `'1abc'` is no longer accepted for `[1, 2, 3]`).
    - `maxLength` and `minLength` count UTF-8 characters instead of bytes.
    - `Field::setValue(null)` skips the `minimum`, `maximum`, `minLength` and `maxLength` checks.
    - The message of a validation exception changed: several errors are joined with `; ` and the allowed `enum` values are listed as `one, two`.
    - `ApiAction::run()` and `download()` called with fields but without a request body model send the fields without validation (in `2.6.0` this ended with a PHP `Error`).

    Who is affected: integrations that sent values accepted only because of the loose checks, and code that parses validation messages.

    What to do: run your test payments on the sandbox and fix the values that are now rejected.

13. **Use `https` for a custom API URL.**

    What changed: the API URL passed to `TpayApi` (`$apiUrlOverride`) or to `ApiAction::overrideApiUrl()` must use `https`, otherwise `Tpay\OpenApi\Exception\RuntimeException` with the message `API URL must use https: ...` is thrown.

    Who is affected: test environments that use a mock API served over `http`.

    ```php
    // test environments only
    $tpayApi = new TpayApi($cache, $clientId, $clientSecret, false, 'http://tpay-mock.local', null, null, true);
    $api->overrideApiUrl('http://tpay-mock.local', true); // a single *Api object
    ```

    What to do: allow `http` explicitly as shown, and never with production credentials.

14. **Check `TpayApi::setCustomToken()` and your cache adapter.**

    What changed:
    - `TpayApi::setCustomToken()` now has an effect: the given token is used for as long as it is valid (`issued_at` + `expires_in`), then a new one is requested. In `2.6.0` the token was always read from the cache or requested.
    - The access token is stored in the cache as an array of scalars (`issued_at`, `scope`, `expires_in`, `token_type`, `client_id`, `access_token`) instead of a `Token` object. A `Token` object left in the cache by `2.6.0` is still read.
    - `TpayApi` returns the same `*Api` object on every call and gives it the current token, so a renewed token is used by long-running processes.

    Who is affected: code that calls `setCustomToken()`, and cache adapters with their own serialization of `Token`.

    What to do: if you keep tokens in your own storage, remove them when the API credentials or the environment change. Custom serialization of `Token` in a cache adapter is no longer needed. Clearing the cache is not required.

15. **Update the use of `PaymentForms` and of custom templates.**

    What changed:
    - The constructor is `PaymentForms::__construct($language = 'en', ?string $libraryPath = null, ?string $templateDirectory = null)`. The language applies to that object only; `new PaymentForms('pl')` no longer changes `Lang::$currentLanguage` for the whole process.
    - `Lang::get()` returns the key itself for an unknown key.
    - `Util::parseTemplate()` takes the same two optional arguments. `Util::$libraryPath` and `Util::$customTemplateDirectory` still work as defaults.
    - The library templates encode every dynamic value with the new helpers `Util::escapeHtml()`, `Util::escapeJs()` and `Util::sanitizeUrl()`. A URL that is neither relative nor `http(s)` is replaced with an empty string.
    - The bundled `src/View/JS/jquery.min.js` is jQuery `3.7.1` (it was `3.2.1`).
    - `PaymentForms::getOnSiteCardForm()` has a new sixth argument `$loadJquery = true`. Pass `false` when your page already loads jQuery (`3.5.0` or newer) and the form must not load the bundled copy.

    Who is affected: code that relied on the global language side effect, projects with copied templates (`Util::$customTemplateDirectory`) and projects with copied static files (`Util::$libraryPath`).

    ```php
    // before (2.6.0)
    Util::$libraryPath = '/my/own/path/';
    Util::$customTemplateDirectory = '/my/own/templates/path/';
    $paymentForms = new PaymentForms('pl');
    echo Lang::get('pay'); // Polish, as a side effect of the constructor

    // after (3.0.0)
    $paymentForms = new PaymentForms('pl', '/my/own/path/', '/my/own/templates/path/');
    Lang::setLang('pl'); // only if you read translations yourself
    echo Lang::get('pay');
    ```

    What to do: call `Lang::setLang()` yourself if you read translations outside the forms. Copy the templates from `src/View/Templates` again and re-apply your changes, keeping the encoding helpers. Copy the files from `src/View/JS` again if you serve your own copy.

16. **Optionally adopt the new helpers.** `new Cache($pool)` and `new Cache(null, $cache)` still work; `Cache::fromPsr6($pool)` and `Cache::fromPsr16($cache)` do the same. `$object->fill($values)` replaces `$object->setObjectValues($object, $values)`, which still works.

### Verify the upgrade

Run these checks on the sandbox first, then on production.

- [ ] `composer show tpay-com/tpay-openapi-php` reports version `3.0.0` or newer in the `3.x` line.
- [ ] An API call works, for example `$tpayApi->transactions()->getTransactions()` returns an array.
- [ ] A test transaction can be created and paid.
- [ ] The payment notification for that transaction is accepted: `getNotification()` returns a `BasicPayment` object and your endpoint answers as before.
- [ ] If you use them: a BLIK alias notification is accepted with your `$merchantId`, and a tokenization, marketplace or recurring notification is accepted by your ownership verifier.
- [ ] A refund of the test transaction works (`createRefundByTransactionId()`).
- [ ] Your PSR-3 logger receives the entries `Tpay API request` and `Tpay API response`, and they contain no unmasked credentials.
- [ ] A notification with a changed body is rejected and a `Tpay notification rejected: ...` entry appears in the log.
- [ ] Payment forms render correctly, in the expected language, and the card form works (if you use `PaymentForms`).
- [ ] No new log files appear in the `src/Logs` directory of the library (the directory no longer exists in the package).

### Rollback

1. Restore the code changes that you made for `3.0.0` (logger setup, notification constructor arguments, custom `CertificateProvider`, headers format, templates).
2. Install the previous version:

   ```console
   composer require tpay-com/tpay-openapi-php:2.6.0
   ```

   Alternatively, restore the saved `composer.json` and `composer.lock` and run `composer install`.
3. No data migration is needed. Version `2.6.0` ignores an access token stored by `3.0.0` (an array) and requests a new one. Cached certificates are plain PEM strings in both versions.
4. Remember that after the rollback the library writes log files by itself again when no logger is set.

### Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| No Tpay log entries after the upgrade | The file logger was removed; nothing is logged without a logger | Call `Logger::setLogger()` with a PSR-3 logger (step 2) |
| `Call to undefined method ...Logger::setLogPath()` or `Class ...FileLogger not found` | Removed API | Step 2 |
| `Class "Tpay\OpenApi\Curl\Curl" not found`, `Call to undefined method ...::enableVerbose()` | Removed API | Step 8 |
| `TpayException`: `Merchant secret (notification security code) must not be empty` | Empty `$merchantSecret` | Set the notification security code in your configuration |
| `TpayException`: `Merchant id must be a positive integer` | `$merchantId` is `0`, negative or not numeric | Pass your merchant id as a positive integer or a string of digits |
| `TpayException`: `Merchant id must be configured in JWSVerifiedPaymentNotification to verify BLIK alias notifications` | BLIK alias notification received without `$merchantId` | Pass `$merchantId` as the fifth constructor argument (step 4) |
| `TpayException`: `Notification merchant id does not match the configured merchant id` | Wrong `$merchantId`, or the notification is for another account | Check the configured id; reject the notification if the id is correct |
| `TpayException`: `Notification ... does not contain merchant-bound data and cannot be verified to belong to this merchant. ...` | No ownership verifier for a tokenization, token update, marketplace or recurring notification | Pass your `NotificationOwnershipVerifierInterface` (step 4) |
| `TpayException`: `Notification ... was rejected by the ownership verifier` | Your verifier did not return a strict `true` | Check the verifier; it must return the boolean `true` only for confirmed notifications |
| `TpayException`: `Empty notification body` or `Unsupported notification content type` | The raw request body is not available, or the request is `multipart/*` | Step 5 |
| `TpayException`: `Wrong x5u url` | The certificate address is not on the Tpay host of the configured environment | Check that `$productionMode` matches the environment that sends the notification |
| `TpayException`: `Unable to download certificate`, `Certificate download failed recently, retry later` or `Too many failed certificate downloads, retry later` | The server cannot download the certificate or the root CA; further attempts are paused for 60 seconds | Allow outbound HTTPS to `secure.tpay.com` / `secure.sandbox.tpay.com`, or pass the root CA yourself (step 7). Tpay sends the notification again |
| PHP fatal error: declaration of `provide()` must be compatible with `CertificateProvider::provide(string $certificatePath, bool $productionMode)` | Your own provider has the old signature | Step 6 |
| `RuntimeException`: `API URL must use https: ...` | A custom API URL uses `http` | Step 13 |
| `TpayException`: `HTTP request failed: ...` | The request could not be sent (timeout, DNS, TLS) | Read `getPrevious()`; raise the timeouts with a `Transport` if needed (step 8) |
| A custom header passed to `run()` / `download()` does not reach the API | The header is still in the old `"Name: value"` list format, so it is sent under a numeric name | Pass headers as a `name => value` map (step 9) |
| `TpayException`: `Invalid HTTP request (URL or header)` | A header name or value contains characters that are not allowed (for example a line break) | Fix the header that you pass (step 9) |
| `TpayException`: `Invalid path segment parameter` or `Invalid API path` | An identifier contains `/`, `\`, `?`, `#`, a control character, or is empty | Step 10 |
| `InvalidArgumentException` for a value that was accepted before | Stricter `pattern` / `enum` validation | Step 12 |
| `Cannot access private property ...::$Manager` or `Undefined property: ...::$Token` / `...::$Curl` in a class extending an `*Api` class | The properties are private or removed | Step 9 |
| Forms or `Lang::get()` output in English instead of Polish | `new PaymentForms('pl')` no longer sets the global language | Call `Lang::setLang('pl')` (step 15) |
| HTTP behaviour changed (proxy, timeouts) although you changed nothing | Guzzle 7 is installed and is now the default client | Use `Transport::curl()` or pass a configured client (step 8) |
| The card form breaks other scripts on the page | The form loads the bundled jQuery `3.7.1` | Pass `false` as the sixth argument of `getOnSiteCardForm()` if the page already loads jQuery `3.5.0` or newer |

## Polski

### Podsumowanie

- Wersja `3.0.0` to nowe duże wydanie biblioteki `tpay-com/tpay-openapi-php`. Usuwa przestarzały kod i zmienia część publicznego API. Pełna lista zmian jest w pliku [CHANGELOG.md](CHANGELOG.md).
- **Zmiana niekompatybilna - logowanie.** Wbudowany logger plikowy został usunięty. W `2.6.0` biblioteka sama zapisywała pliki logów, jeśli nie ustawiono loggera; w `3.0.0` nic nie jest logowane, dopóki nie wywołasz `Logger::setLogger()` z loggerem PSR-3. Zmienił się też format wpisu.
- **Zmiana niekompatybilna - powiadomienia.** `JWSVerifiedPaymentNotification` wiąże teraz każde powiadomienie z Twoim kontem sprzedawcy. Powiadomienia o aliasach BLIK wymagają nowego argumentu konstruktora `$merchantId`. Powiadomienia o tokenizacji, aktualizacji tokenu, transakcji marketplace i płatnościach cyklicznych są odrzucane, jeśli nie przekażesz własnej implementacji `NotificationOwnershipVerifierInterface`. Pusty sekret sprzedawcy jest odrzucany. Powiadomienie jest odczytywane wyłącznie z surowej treści żądania.
- **Zmiana niekompatybilna - klient HTTP.** Klasy `Tpay\OpenApi\Curl\Curl` i `Tpay\OpenApi\Curl\CurlOptions` zostały usunięte. Żądania wysyła klient PSR-18 opakowany w `Tpay\OpenApi\Http\Transport`. Kod, który korzysta tylko z `TpayApi`, nie wymaga zmian.
- **Zmiana niekompatybilna - wyjątki i walidacja.** `TpayException` nie loguje się już sam i nie zmienia swojego komunikatu. Walidacja pól jest ściślejsza. Adres API musi używać `https`. Identyfikator, który nie może być pojedynczym segmentem ścieżki URL, jest odrzucany, a nie po cichu skracany.
- **Bez wpływu na zgodność, ale warto wiedzieć.** Nowe metody pomocnicze `Cache::fromPsr6()`, `Cache::fromPsr16()`, `Objects::fill()`, nowy `ApiException`, nowe argumenty konstruktora `PaymentForms`, dołączone jQuery zaktualizowane z `3.2.1` do `3.7.1`.

### Wymagania

| Wymaganie | `2.6.0` | `3.0.0` |
|---|---|---|
| PHP | `>=7.1` | `>=7.1` (bez zmian) |
| Rozszerzenia PHP | `ext-curl`, `ext-fileinfo`, `ext-json` | bez zmian |
| `phpseclib/phpseclib` | `^2 \|\| ^3` | `^2.0.57 \|\| ^3.0.59` |
| `psr/cache` | `^1 \|\| ^2 \|\| ^3` | bez zmian |
| `psr/simple-cache` | `^1 \|\| ^2 \|\| ^3` | bez zmian |
| `psr/log` | `^1 \|\| ^2 \|\| ^3` | bez zmian |
| `psr/http-client` | niewymagany | `^1.0` (nowy) |
| `psr/http-factory` | niewymagany | `^1.0` (nowy) |
| `psr/http-message` | niewymagany | `^1.0 \|\| ^2.0` (nowy) |
| `guzzlehttp/guzzle` | nieużywany | opcjonalny (`^7.0`); jeśli jest zainstalowany, staje się domyślnym klientem HTTP |
| `phpunit/phpunit` (tylko do rozwoju) | `^5.7 \|\| ^7.5 \|\| ^8.5 \|\| ^9.5` | `^7.5 \|\| ^8.5 \|\| ^9.5` |

Uwagi:

- Na PHP 7.1 biblioteka wymaga `psr/http-message` `1.0.x`. Composer uruchomiony na PHP 7.1 wybierze tę wersję sam. Jeśli budujesz paczkę na nowszym PHP i dostarczasz ją razem z katalogiem `vendor/` na serwery z PHP 7.1, przypnij `psr/http-message` `1.0.1` w swoim `composer.lock`.
- Jeśli Twój projekt przypina `phpseclib/phpseclib` poniżej `2.0.57` (linia 2.x) lub poniżej `3.0.59` (linia 3.x), Composer odmówi aktualizacji, dopóki nie podniesiesz tego ograniczenia.
- Katalog `examples/` (przestrzeń nazw `Tpay\Example\`) nie należy już do produkcyjnego autoloadera. Nie ładuj z niego klas w swojej aplikacji.

### Zanim zaczniesz

1. Zrób kopię zapasową kodu aplikacji oraz plików `composer.json` i `composer.lock`.
2. Zapisz zainstalowaną wersję, którą pokazuje `composer show tpay-com/tpay-openapi-php`. Będzie potrzebna przy wycofaniu zmian.
3. Sprawdź ograniczenie wersji `tpay-com/tpay-openapi-php` w swoim `composer.json`. `3.0.0` to nowa wersja główna (major), więc ograniczenie takie jak `^2.6` czy `~2.0` jej nie obejmie: `composer update` pozostanie na linii `2.x`. Musisz jawnie zmienić ograniczenie na `^3.0` (krok 1). Jeśli inny używany przez Ciebie pakiet wymaga `tpay-com/tpay-openapi-php` `^2`, najpierw zaktualizuj go do wersji dopuszczającej `^3.0`, w przeciwnym razie Composer odmówi aktualizacji.
4. Przygotuj swój **identyfikator sprzedawcy (merchant id)** w Tpay, jeśli odbierasz powiadomienia o aliasach BLIK. To wartość liczbowa, którą Tpay przesyła w polu `id` powiadomienia o płatności. Nowa wersja wymaga jej jako argumentu konstruktora.
5. Przygotuj **kod bezpieczeństwa powiadomień** (sekret sprzedawcy, który już przekazujesz do `JWSVerifiedPaymentNotification`) i sprawdź, czy wartość w Twojej konfiguracji nie jest pusta.
6. Wybierz logger PSR-3 (na przykład Monolog), jeśli chcesz zachować logi. Zdecyduj, dokąd ma pisać; wybierz miejsce poza katalogiem publicznym serwera WWW.
7. Wyszukaj w swoim kodzie usunięte lub zmienione elementy z listy poniżej, żeby znać zakres prac:
   `Logger::setLogPath`, `Logger::$loggingEnabled`, `Logger::$customLogPatch`, `Logger::log(`, `Logger::withSerializePrecision`, `FileLogger`, `Tpay\OpenApi\Curl`, `->Curl`, `->Token`, `->Manager`, `enableVerbose`, `disableVerbose`, `CertificateProvider`, `clearCachedCerts`, `overrideApiUrl`, `setCustomToken`, `->run(`, `->download(`, `maskHeaders`, `new PaymentForms`.
8. Zaplanuj aktualizację najpierw w środowisku sandbox. Powiadomienia odrzucone w trakcie aktualizacji Tpay wyśle ponownie, ale nie testuj na produkcji.

### Kroki dla programistów i integratorów

1. **Zaktualizuj pakiet.**

   ```console
   composer require tpay-com/tpay-openapi-php:^3.0
   ```

   To polecenie zmienia ograniczenie w Twoim `composer.json` na `^3.0`; `composer update` ze starym ograniczeniem `^2.x` nie zainstaluje `3.0.0`. Composer zainstaluje nowe pakiety `psr/http-client`, `psr/http-factory` i `psr/http-message`.

2. **Zastąp logger plikowy loggerem PSR-3.**

   Co się zmieniło: usunięto `Tpay\OpenApi\Utilities\FileLogger`, `Logger::setLogPath()`, `Logger::$loggingEnabled`, `Logger::$customLogPatch` oraz katalog `src/Logs`. W `2.6.0` biblioteka zapisywała pliki `log_YYYY-MM-DD.php` (domyślnie w `src/Logs`) zawsze, gdy nie ustawiono loggera. W `3.0.0` nic nie jest logowane, dopóki nie ustawisz loggera.

   Kogo dotyczy: wszystkich, którzy polegali na domyślnych plikach logów lub wywoływali `Logger::setLogPath()`.

   ```php
   // przed (2.6.0)
   Logger::setLogPath('/my/own/path/Logs/');

   // po (3.0.0)
   $logger = new \Monolog\Logger('tpay');
   $logger->pushHandler(new \Monolog\Handler\StreamHandler('/my/own/path/Logs/tpay.log'));
   Logger::setLogger($logger);
   ```

   Co zrobić: wywołaj `Logger::setLogger()` raz, przy starcie aplikacji. Stare pliki `log_YYYY-MM-DD.php` usuń, gdy nie będą już potrzebne; biblioteka ich nie usuwa.

3. **Zaktualizuj parsery logów i własne wywołania `Logger::log()`.**

   Co się zmieniło: wpis w logu był jednym ciągiem JSON z polami `ip`, `title`, `date`, `message` i `logLevel`. Teraz jest krótkim komunikatem z tablicą kontekstu PSR-3, na przykład `Tpay API request` (kontekst `method`, `url`, `fields`, `headers`), `Tpay API response` (kontekst `status`, `body`), `Tpay API request failed: ...`, `Tpay authorization failed` i `Tpay notification rejected: ...` (wyjątek jest pod kluczem `exception`). Wrażliwe wartości w kontekście są maskowane. Zmieniła się sygnatura `Logger::log()`, a `Logger::withSerializePrecision()` usunięto.

   Kogo dotyczy: kodu wywołującego `Logger::log()` i narzędzi, które parsują log.

   ```php
   // przed (2.6.0)
   Logger::log('My title', 'My text', 'info');

   // po (3.0.0)
   Logger::log(\Psr\Log\LogLevel::INFO, 'My message', ['key' => 'value']);
   ```

   Co zrobić: popraw wywołania oraz zaktualizuj parsery logów i alerty.

4. **Przekaż identyfikator sprzedawcy i weryfikator przynależności do `JWSVerifiedPaymentNotification`.**

   Co się zmieniło: konstruktor ma dwa nowe, opcjonalne argumenty, `$merchantId` i `$ownershipVerifier`:

   ```php
   public function __construct(
       CertificateProvider $certificateProvider,
       string $merchantSecret,
       ?bool $productionMode = true,
       ?RequestParser $requestParser = null,
       $merchantId = null,
       ?NotificationOwnershipVerifierInterface $ownershipVerifier = null
   )
   ```

   Zachowanie `getNotification()` dla poszczególnych typów powiadomień:

   | Obiekt powiadomienia | `2.6.0` | `3.0.0` |
   |---|---|---|
   | `BasicPayment` | sprawdzane `md5sum` | sprawdzane `md5sum`; gdy ustawiono `$merchantId`, pole `id` też musi być z nim zgodne |
   | `BlikAliasRegister`, `BlikAliasUnregister`, `BlikAliasUpdated`, `BlikAliasExpired` | przyjmowane przy poprawnym podpisie | przyjmowane tylko wtedy, gdy ustawiono `$merchantId` i jest on równy `id` z powiadomienia |
   | `Tokenization`, `TokenUpdate`, `MarketplaceTransaction`, `Recurring` | przyjmowane przy poprawnym podpisie | przyjmowane tylko wtedy, gdy Twoja implementacja `NotificationOwnershipVerifierInterface` zwróci `true`; domyślny weryfikator je odrzuca |

   Dodatkowo pusty `$merchantSecret` powoduje `TpayException` już w konstruktorze, a `$merchantId`, który nie jest dodatnią liczbą całkowitą (typu `int` lub ciągiem cyfr), również kończy się `TpayException`.

   Kogo dotyczy: każdej integracji, która odbiera powiadomienia inne niż zwykłe powiadomienia o płatności, oraz każdej integracji z pustym sekretem sprzedawcy w konfiguracji.

   ```php
   // przed (2.6.0)
   $notification = (new JWSVerifiedPaymentNotification($provider, $merchantSecret, $isProd))->getNotification();

   // po (3.0.0) - powiadomienia o płatnościach i aliasach BLIK
   $notification = (new JWSVerifiedPaymentNotification(
       $provider,
       $merchantSecret,
       $isProd,
       null,
       $merchantId
   ))->getNotification();
   ```

   Aby przyjmować powiadomienia `Tokenization`, `TokenUpdate`, `MarketplaceTransaction` lub `Recurring`, napisz weryfikator, który potwierdzi, że powiadomienie należy do Twojego konta, na przykład pobierając zasób z API przy użyciu własnych danych dostępowych i porównując go ze swoimi danymi:

   ```php
   use Tpay\OpenApi\Model\Objects\NotificationBody\Recurring;
   use Tpay\OpenApi\Model\Objects\Objects;
   use Tpay\OpenApi\Webhook\NotificationOwnershipVerifierInterface;

   final class MyOwnershipVerifier implements NotificationOwnershipVerifierInterface
   {
       private $tpayApi;

       public function __construct(\Tpay\OpenApi\Api\TpayApi $tpayApi)
       {
           $this->tpayApi = $tpayApi;
       }

       public function verify(Objects $notification, ?int $merchantId)
       {
           if ($notification instanceof Recurring) {
               $recurring = $this->tpayApi->recurring()->getRecurringById($notification->recurringId->getValue());

               // tutaj porównaj $recurring z własnymi danymi subskrypcji i zwróć true tylko przy zgodności
               return false;
           }

           return false;
       }
   }

   $notification = (new JWSVerifiedPaymentNotification(
       $provider,
       $merchantSecret,
       $isProd,
       null,
       $merchantId,
       new MyOwnershipVerifier($tpayApi)
   ))->getNotification();
   ```

   Co zrobić: dodaj `$merchantId`; dodaj weryfikator, jeśli korzystasz z czterech typów powiadomień wymienionych wyżej; nigdy nie zwracaj `true` bezwarunkowo. Powiadomienie jest przyjmowane tylko przy ścisłym `true`. Pełny przykład znajdziesz w [examples/Notifications/AllNotificationsExample.php](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/Notifications/AllNotificationsExample.php).

5. **Sprawdź, jak Twoja aplikacja przekazuje żądanie powiadomienia do biblioteki.**

   Co się zmieniło: powiadomienie jest parsowane wyłącznie z surowej treści żądania (`php://input`), czyli z danych objętych podpisem. `$_POST` nie jest już używane. Pusta treść jest odrzucana z komunikatem `Empty notification body`, żądanie `multipart/*` z komunikatem `Unsupported notification content type`, a nagłówek JWS, który nie ma dokładnie trzech segmentów, z komunikatem `Invalid JWS header`. Podpis jest weryfikowany przed parsowaniem treści. Komunikaty wyjątków nie zawierają już treści żądania.

   Kogo dotyczy: aplikacji, w których `php://input` nie jest dostępne dla biblioteki (na przykład środowiska testowego, które wypełnia tylko `$_POST`), oraz kodu, który odczytywał treść żądania z komunikatu wyjątku.

   Co zrobić: upewnij się, że endpoint otrzymuje oryginalną treść żądania. W testach przekaż własny `RequestParser` jako czwarty argument konstruktora.

6. **Zaktualizuj własną implementację `CertificateProvider` i wywołania `clearCachedCerts()`.**

   Co się zmieniło: drugi argument `CertificateProvider::provide()` to teraz środowisko (`true` dla produkcji, `false` dla sandboxa), a nie adres URL głównego certyfikatu (root CA). `CacheCertificateProvider::clearCachedCerts()` przyjmuje tylko adres certyfikatu. Konstruktor ma postać `CacheCertificateProvider::__construct(Cache $cache, ?string $rootCa = null, ?Transport $transport = null)`.

   Kogo dotyczy: klas implementujących `CertificateProvider` i kodu wywołującego `clearCachedCerts()`. `new CacheCertificateProvider($cache)` działa jak dotąd.

   ```php
   // przed (2.6.0)
   public function provide($certificatePath, $rootCa)

   // po (3.0.0)
   public function provide(string $certificatePath, bool $productionMode)
   ```

   ```php
   // przed (2.6.0)
   $provider->clearCachedCerts($x5u, $rootCaUrl);

   // po (3.0.0)
   $provider->clearCachedCerts($x5u);
   ```

   Co zrobić: zmień sygnaturę. Na PHP 7.1 typy parametrów muszą być zadeklarowane dokładnie tak jak wyżej.

7. **Przejrzyj obsługę root CA i pobierania certyfikatów.**

   Co się zmieniło:
   - Root CA Tpay jest zawsze pobierany ze stałego adresu: `CacheCertificateProvider::PRODUCTION_ROOT_CA_URL` (`https://secure.tpay.com/x509/tpay-jws-root.pem`) albo `CacheCertificateProvider::SANDBOX_ROOT_CA_URL` (`https://secure.sandbox.tpay.com/x509/tpay-jws-root.pem`). Jest przechowywany w cache przez `CacheCertificateProvider::CACHE_TTL` (7200 sekund).
   - Adres certyfikatu z powiadomienia (`x5u`) musi mieć postać `https://secure.tpay.com/x509/<plik>.pem` (sandbox: `secure.sandbox.tpay.com`), bez segmentów `.`, `..` i pustych; w przeciwnym razie powiadomienie jest odrzucane z komunikatem `Wrong x5u url`.
   - Certyfikat podpisujący musi być w okresie ważności (`Signing certificate is expired or not yet valid`).
   - Certyfikaty pobiera klient HTTP biblioteki (patrz krok 8), który nie podąża za przekierowaniami. Certyfikat większy niż `CacheCertificateProvider::MAX_CERTIFICATE_SIZE` (65536 bajtów) jest odrzucany.
   - Adres, którego pobranie się nie powiodło, nie jest odpytywany ponownie przez `FAILURE_TTL` (60 sekund). Adresy inne niż adresy certyfikatów podpisujących Tpay (np. własny adres przekazany do `provide()`) mają dodatkowo łączny limit `CacheCertificateProvider::FAILURE_LIMIT` (5) nieudanych pobrań na `FAILURE_TTL`.
   - Niepoprawny podpis nie usuwa już certyfikatu z cache. Powoduje ponowne pobranie certyfikatu, najwyżej raz na `CacheCertificateProvider::REFRESH_INTERVAL` (60 sekund), a nowy certyfikat zastępuje ten z cache tylko wtedy, gdy jest poprawny.
   - `ServerValidator` z `$validateForwardedIP = true` korzysta z `X-Forwarded-For` tylko wtedy, gdy `REMOTE_ADDR` jest jednym z proxy podanych w nowym czwartym argumencie `$trustedProxies` (IP lub CIDR), i bierze z nagłówka skrajny prawy adres, który nie jest takim proxy. Bez `$trustedProxies` nagłówek jest ignorowany: podaj swoje reverse proxy, np. `new ServerValidator(true, true, $tpayIps, ['10.0.0.0/8'])`.

   Kogo dotyczy: serwerów z ograniczonym ruchem wychodzącym oraz integracji, które chcą przypiąć root CA.

   Co zrobić: zezwól na wychodzący ruch HTTPS do `secure.tpay.com` (oraz `secure.sandbox.tpay.com` dla sandboxa). Opcjonalnie przekaż root CA samodzielnie; biblioteka nie będzie go wtedy pobierać:

   ```php
   $provider = new CacheCertificateProvider($cache, file_get_contents('/path/to/tpay-jws-root.pem'));
   ```

8. **Zastąp modyfikacje `Curl` / `CurlOptions` obiektem `Transport`.**

   Co się zmieniło: usunięto `Tpay\OpenApi\Curl\Curl`, `Tpay\OpenApi\Curl\CurlOptions`, właściwość `ApiAction::$Curl` oraz metody `ApiAction::enableVerbose()` i `ApiAction::disableVerbose()`. Żądania wysyła klient PSR-18 przechowywany w klasie `final` `Tpay\OpenApi\Http\Transport`. Domyślnym klientem jest Guzzle, jeśli w projekcie zainstalowano `guzzlehttp/guzzle` `^7`, a w przeciwnym razie wbudowany `Tpay\OpenApi\Http\CurlClient`. Oba weryfikują certyfikaty TLS, nie podążają za przekierowaniami i mają limit czasu 5 sekund (3 sekundy na połączenie). Nowe sygnatury konstruktorów:

   ```php
   TpayApi::__construct(Cache $cache, string $clientId, string $clientSecret, bool $productionMode = false, ?string $apiUrlOverride = null, ?string $clientName = null, ?Transport $transport = null, bool $allowInsecureApiUrl = false)
   ApiAction::__construct(Token $Token, bool $productionMode, ?Transport $transport = null)
   ```

   Kogo dotyczy: kodu, który używał usuniętych klas lub metod, oraz projektów z zainstalowanym Guzzle 7 (biblioteka zacznie z niego korzystać).

   ```php
   use Tpay\OpenApi\Http\Transport;

   // własny klient PSR-18 i, opcjonalnie, fabryki PSR-17 (każdy argument jest opcjonalny)
   $transport = new Transport($psr18Client, $requestFactory, $streamFactory);

   // albo: domyślny klient z własnymi limitami czasu (w sekundach)
   $transport = new Transport(null, null, null, 15, 5);

   // albo: zawsze wbudowany klient cURL, nawet gdy Guzzle jest zainstalowany
   $transport = Transport::curl(15, 5);

   $tpayApi = new TpayApi($cache, $clientId, $clientSecret, true, null, null, $transport);
   $provider = new CacheCertificateProvider($cache, null, $transport);
   ```

   Co zrobić: przenieś opcje cURL do konfiguracji swojego klienta PSR-18. Przekazany klient musi weryfikować certyfikaty TLS i nie może podążać za przekierowaniami. Klasy z `Tpay\OpenApi\Http\Psr7` oraz `Tpay\OpenApi\Http\Psr7Factory` są oznaczone jako `@internal`; nie używaj ich we własnym kodzie.

9. **Zaktualizuj klasy dziedziczące po `ApiAction` lub po jednej z klas `*Api`.**

   Co się zmieniło: `ApiAction::$Manager` (wcześniej publiczna) i `ApiAction::$Token` (wcześniej chroniona) są teraz prywatne. Argument z nagłówkami w `ApiAction::run()` i `ApiAction::download()` to mapa `nazwa => wartość`, a nie lista ciągów `"Nazwa: wartość"`. Nagłówek `Content-Type` jest wysyłany tylko razem z treścią żądania. Pola żądania `PUT` są wysyłane jako treść JSON. `SensitiveDataMasker::maskHeaders()` przyjmuje i zwraca taką samą mapę.

   Kogo dotyczy: kodu, który rozszerza klasy API lub bezpośrednio wywołuje `run()` / `download()`.

   ```php
   // przed (2.6.0)
   $api->run(ApiAction::GET, '/transactions', [], null, ['X-Custom: value']);

   // po (3.0.0)
   $api->run(ApiAction::GET, '/transactions', [], null, ['X-Custom' => 'value']);
   ```

   Co zrobić: zmień format nagłówków; zamiast `$Curl`, `$Token` i `$Manager` używaj chronionej właściwości `$transport` lub metod publicznych; token obiektu API podmieniaj metodą `setToken(Token $token)`.

10. **Sprawdź identyfikatory przekazywane do metod API.**

    Co się zmieniło: identyfikatory wstawiane do ścieżki URL (na przykład w `getTransactionById()`, `createRefundByTransactionId()`, `getRecurringById()`, `getAlias()`, `getReportFile()`) są walidowane i kodowane metodą `ApiAction::encodePathSegment()`. Wartość pusta, równa `.` lub `..`, niebędąca ciągiem znaków ani liczbą całkowitą albo zawierająca `/`, `\`, `?`, `#` lub znak sterujący powoduje `TpayException` z komunikatem `Invalid path segment parameter`. W `2.6.0` większość tych metod po cichu zostawiała tylko ostatnią część takiej wartości (`basename()`). Surowa ścieżka przekazana do `run()` / `download()` też jest sprawdzana (`Invalid API path`), a dozwolone są tylko metody `GET`, `POST`, `PUT` i `DELETE` (`HTTP method is not allowed`).

    Kogo dotyczy: kodu, który przekazuje identyfikatory pochodzące od użytkownika lub z adresu URL.

    Co zrobić: waliduj identyfikatory przed wywołaniem i obsłuż wyjątek.

11. **Przejrzyj obsługę wyjątków.**

    Co się zmieniło:
    - `TpayException` jest zwykłym wyjątkiem. Nie jest logowany w chwili utworzenia. Jego komunikat nie jest już przepisywany: w `2.6.0` miał postać `<kod> : <komunikat> in file <plik> line: <linia>`, w `3.0.0` to po prostu `<komunikat>`. Przyjmuje wyjątek poprzedzający (`$previous`).
    - Biblioteka loguje wyjątek tylko tam, gdzie opuszcza on bibliotekę: przy nieudanym żądaniu API, nieudanej autoryzacji i odrzuconym powiadomieniu.
    - Każdy wyjątek biblioteki implementuje `Tpay\OpenApi\Exception\TpayThrowable`.
    - Odpowiedź API z błędem powoduje `Tpay\OpenApi\Exception\ApiException` (dziedziczy po `TpayException`) z metodami `getStatusCode()` i `getResponseBody()`. Tak jak dotąd odpowiedź z błędem i niepustą treścią jest zwracana jako tablica, bez wyjątku.
    - Wyjątek `Unknown error response code ...` ma teraz jako kod status HTTP (wcześniej `0`).
    - Żądanie, którego nie udało się wysłać (limit czasu, DNS, TLS), powoduje `TpayException` z komunikatem `HTTP request failed: ...`; wyjątek klienta HTTP jest dostępny przez `getPrevious()`. W `2.6.0` komunikat brzmiał `Unknown error response code 0`.
    - Błędy walidacji zgłaszają `Tpay\OpenApi\Exception\InvalidArgumentException` i `Tpay\OpenApi\Exception\UnexpectedValueException`, a niepoprawny adres API - `Tpay\OpenApi\Exception\RuntimeException`. Dziedziczą one po klasach SPL o tych samych nazwach, więc istniejące bloki `catch (\InvalidArgumentException $e)` nadal działają.

    Kogo dotyczy: kodu, który parsuje komunikaty wyjątków lub zakłada, że każdy wyjątek trafia do logu.

    ```php
    use Tpay\OpenApi\Exception\ApiException;
    use Tpay\OpenApi\Exception\TpayThrowable;

    try {
        $tpayApi->transactions()->getTransactionById($transactionId);
    } catch (ApiException $exception) {
        $status = $exception->getStatusCode();
        $body = $exception->getResponseBody();
    } catch (TpayThrowable $exception) {
        // każdy inny wyjątek biblioteki
    }
    ```

    Co zrobić: przestań parsować komunikaty, korzystaj z klas wyjątków i ich metod, a przechwycone wyjątki loguj samodzielnie.

12. **Sprawdź wysyłane wartości pod kątem ściślejszej walidacji pól.**

    Co się zmieniło:
    - Wzorzec (`pattern`) musi pasować do całej wartości (końcowy znak nowej linii też jest odrzucany).
    - Wartość `enum` jest porównywana ściśle, jako ciąg znaków (na przykład `'1abc'` nie jest już akceptowane dla `[1, 2, 3]`).
    - `maxLength` i `minLength` liczą znaki UTF-8, a nie bajty.
    - `Field::setValue(null)` pomija sprawdzenia `minimum`, `maximum`, `minLength` i `maxLength`.
    - Zmienił się komunikat wyjątku walidacji: kilka błędów jest łączonych separatorem `; `, a dozwolone wartości `enum` są wypisywane jako `one, two`.
    - `ApiAction::run()` i `download()` wywołane z polami, ale bez modelu treści żądania, wysyłają pola bez walidacji (w `2.6.0` kończyło się to błędem PHP `Error`).

    Kogo dotyczy: integracji, które wysyłały wartości akceptowane tylko dzięki luźnym sprawdzeniom, oraz kodu parsującego komunikaty walidacji.

    Co zrobić: wykonaj płatności testowe w sandboxie i popraw wartości, które są teraz odrzucane.

13. **Używaj `https` we własnym adresie API.**

    Co się zmieniło: adres API przekazany do `TpayApi` (`$apiUrlOverride`) lub do `ApiAction::overrideApiUrl()` musi używać `https`; w przeciwnym razie zgłaszany jest `Tpay\OpenApi\Exception\RuntimeException` z komunikatem `API URL must use https: ...`.

    Kogo dotyczy: środowisk testowych z atrapą API dostępną po `http`.

    ```php
    // tylko środowiska testowe
    $tpayApi = new TpayApi($cache, $clientId, $clientSecret, false, 'http://tpay-mock.local', null, null, true);
    $api->overrideApiUrl('http://tpay-mock.local', true); // pojedynczy obiekt *Api
    ```

    Co zrobić: zezwól na `http` jawnie, jak wyżej, i nigdy z produkcyjnymi danymi dostępowymi.

14. **Sprawdź `TpayApi::setCustomToken()` i swój adapter cache.**

    Co się zmieniło:
    - `TpayApi::setCustomToken()` faktycznie działa: przekazany token jest używany, dopóki jest ważny (`issued_at` + `expires_in`), a potem biblioteka pobiera nowy. W `2.6.0` token był zawsze odczytywany z cache lub pobierany.
    - Token dostępowy jest zapisywany w cache jako tablica wartości skalarnych (`issued_at`, `scope`, `expires_in`, `token_type`, `client_id`, `access_token`), a nie jako obiekt `Token`. Obiekt `Token` pozostawiony w cache przez `2.6.0` jest nadal odczytywany.
    - `TpayApi` zwraca przy każdym wywołaniu ten sam obiekt `*Api` i przekazuje mu aktualny token, dzięki czemu długo działające procesy korzystają z odnowionego tokenu.

    Kogo dotyczy: kodu wywołującego `setCustomToken()` oraz adapterów cache z własną serializacją obiektu `Token`.

    Co zrobić: jeśli przechowujesz tokeny we własnym magazynie, usuwaj je przy zmianie danych dostępowych API lub środowiska. Własna serializacja `Token` w adapterze cache nie jest już potrzebna. Czyszczenie cache nie jest wymagane.

15. **Zaktualizuj użycie `PaymentForms` i własne szablony.**

    Co się zmieniło:
    - Konstruktor ma postać `PaymentForms::__construct($language = 'en', ?string $libraryPath = null, ?string $templateDirectory = null)`. Język dotyczy tylko tego obiektu; `new PaymentForms('pl')` nie zmienia już `Lang::$currentLanguage` dla całego procesu.
    - `Lang::get()` zwraca sam klucz, gdy nie ma tłumaczenia.
    - `Util::parseTemplate()` przyjmuje te same dwa opcjonalne argumenty. `Util::$libraryPath` i `Util::$customTemplateDirectory` nadal działają jako wartości domyślne.
    - Szablony biblioteki kodują każdą dynamiczną wartość nowymi metodami `Util::escapeHtml()`, `Util::escapeJs()` i `Util::sanitizeUrl()`. Adres URL, który nie jest ani względny, ani `http(s)`, jest zastępowany pustym ciągiem.
    - Dołączony plik `src/View/JS/jquery.min.js` to jQuery `3.7.1` (wcześniej `3.2.1`).
    - `PaymentForms::getOnSiteCardForm()` ma nowy, szósty argument `$loadJquery = true`. Przekaż `false`, jeśli Twoja strona już ładuje jQuery (`3.5.0` lub nowsze) i formularz nie powinien ładować dołączonej kopii.

    Kogo dotyczy: kodu, który polegał na globalnej zmianie języka, projektów ze skopiowanymi szablonami (`Util::$customTemplateDirectory`) i projektów ze skopiowanymi plikami statycznymi (`Util::$libraryPath`).

    ```php
    // przed (2.6.0)
    Util::$libraryPath = '/my/own/path/';
    Util::$customTemplateDirectory = '/my/own/templates/path/';
    $paymentForms = new PaymentForms('pl');
    echo Lang::get('pay'); // po polsku, jako efekt uboczny konstruktora

    // po (3.0.0)
    $paymentForms = new PaymentForms('pl', '/my/own/path/', '/my/own/templates/path/');
    Lang::setLang('pl'); // tylko jeśli samodzielnie odczytujesz tłumaczenia
    echo Lang::get('pay');
    ```

    Co zrobić: jeśli odczytujesz tłumaczenia poza formularzami, wywołaj `Lang::setLang()` samodzielnie. Skopiuj ponownie szablony z `src/View/Templates` i nanieś na nie swoje zmiany, zachowując metody kodujące. Skopiuj ponownie pliki z `src/View/JS`, jeśli serwujesz własną kopię.

16. **Opcjonalnie skorzystaj z nowych metod pomocniczych.** `new Cache($pool)` i `new Cache(null, $cache)` nadal działają; `Cache::fromPsr6($pool)` i `Cache::fromPsr16($cache)` robią to samo. `$object->fill($values)` zastępuje `$object->setObjectValues($object, $values)`, które nadal działa.

### Sprawdzenie aktualizacji

Wykonaj te sprawdzenia najpierw w sandboxie, potem na produkcji.

- [ ] `composer show tpay-com/tpay-openapi-php` pokazuje wersję `3.0.0` lub nowszą z linii `3.x`.
- [ ] Wywołanie API działa, na przykład `$tpayApi->transactions()->getTransactions()` zwraca tablicę.
- [ ] Da się utworzyć i opłacić transakcję testową.
- [ ] Powiadomienie o płatności dla tej transakcji jest przyjmowane: `getNotification()` zwraca obiekt `BasicPayment`, a Twój endpoint odpowiada tak jak dotąd.
- [ ] Jeśli z nich korzystasz: powiadomienie o aliasie BLIK jest przyjmowane z Twoim `$merchantId`, a powiadomienie o tokenizacji, transakcji marketplace lub płatności cyklicznej jest przyjmowane przez Twój weryfikator przynależności.
- [ ] Zwrot dla transakcji testowej działa (`createRefundByTransactionId()`).
- [ ] Twój logger PSR-3 otrzymuje wpisy `Tpay API request` i `Tpay API response` i nie ma w nich niezamaskowanych danych dostępowych.
- [ ] Powiadomienie ze zmienioną treścią jest odrzucane, a w logu pojawia się wpis `Tpay notification rejected: ...`.
- [ ] Formularze płatności wyświetlają się poprawnie i we właściwym języku, a formularz karty działa (jeśli używasz `PaymentForms`).
- [ ] W katalogu `src/Logs` biblioteki nie pojawiają się nowe pliki logów (tego katalogu nie ma już w pakiecie).

### Wycofanie zmian

1. Przywróć zmiany w kodzie wprowadzone na potrzeby `3.0.0` (konfiguracja loggera, argumenty konstruktora powiadomień, własny `CertificateProvider`, format nagłówków, szablony).
2. Zainstaluj poprzednią wersję:

   ```console
   composer require tpay-com/tpay-openapi-php:2.6.0
   ```

   Możesz też przywrócić zapisane pliki `composer.json` i `composer.lock` i uruchomić `composer install`.
3. Migracja danych nie jest potrzebna. Wersja `2.6.0` pomija token dostępowy zapisany przez `3.0.0` (tablicę) i pobiera nowy. Certyfikaty w cache to w obu wersjach zwykłe ciągi PEM.
4. Pamiętaj, że po wycofaniu biblioteka znów sama zapisuje pliki logów, jeśli nie ustawiono loggera.

### Rozwiązywanie problemów

| Objaw | Przyczyna | Rozwiązanie |
|---|---|---|
| Brak wpisów Tpay w logach po aktualizacji | Logger plikowy został usunięty; bez loggera nic nie jest logowane | Wywołaj `Logger::setLogger()` z loggerem PSR-3 (krok 2) |
| `Call to undefined method ...Logger::setLogPath()` lub `Class ...FileLogger not found` | Usunięte API | Krok 2 |
| `Class "Tpay\OpenApi\Curl\Curl" not found`, `Call to undefined method ...::enableVerbose()` | Usunięte API | Krok 8 |
| `TpayException`: `Merchant secret (notification security code) must not be empty` | Pusty `$merchantSecret` | Ustaw kod bezpieczeństwa powiadomień w konfiguracji |
| `TpayException`: `Merchant id must be a positive integer` | `$merchantId` to `0`, liczba ujemna lub wartość nienumeryczna | Przekaż identyfikator sprzedawcy jako dodatnią liczbę całkowitą lub ciąg cyfr |
| `TpayException`: `Merchant id must be configured in JWSVerifiedPaymentNotification to verify BLIK alias notifications` | Odebrano powiadomienie o aliasie BLIK bez ustawionego `$merchantId` | Przekaż `$merchantId` jako piąty argument konstruktora (krok 4) |
| `TpayException`: `Notification merchant id does not match the configured merchant id` | Błędny `$merchantId` albo powiadomienie dotyczy innego konta | Sprawdź skonfigurowany identyfikator; jeśli jest poprawny, powiadomienie słusznie zostało odrzucone |
| `TpayException`: `Notification ... does not contain merchant-bound data and cannot be verified to belong to this merchant. ...` | Brak weryfikatora przynależności dla powiadomienia o tokenizacji, aktualizacji tokenu, transakcji marketplace lub płatności cyklicznej | Przekaż własną implementację `NotificationOwnershipVerifierInterface` (krok 4) |
| `TpayException`: `Notification ... was rejected by the ownership verifier` | Twój weryfikator nie zwrócił ścisłego `true` | Sprawdź weryfikator; ma zwracać wartość logiczną `true` tylko dla potwierdzonych powiadomień |
| `TpayException`: `Empty notification body` lub `Unsupported notification content type` | Surowa treść żądania nie jest dostępna albo żądanie ma typ `multipart/*` | Krok 5 |
| `TpayException`: `Wrong x5u url` | Adres certyfikatu nie wskazuje na host Tpay skonfigurowanego środowiska | Sprawdź, czy `$productionMode` odpowiada środowisku, które wysyła powiadomienie |
| `TpayException`: `Unable to download certificate`, `Certificate download failed recently, retry later` lub `Too many failed certificate downloads, retry later` | Serwer nie może pobrać certyfikatu lub root CA; kolejne próby są wstrzymane na 60 sekund | Zezwól na wychodzący ruch HTTPS do `secure.tpay.com` / `secure.sandbox.tpay.com` albo przekaż root CA samodzielnie (krok 7). Tpay wyśle powiadomienie ponownie |
| Błąd krytyczny PHP: deklaracja `provide()` musi być zgodna z `CertificateProvider::provide(string $certificatePath, bool $productionMode)` | Własny provider ma starą sygnaturę | Krok 6 |
| `RuntimeException`: `API URL must use https: ...` | Własny adres API używa `http` | Krok 13 |
| `TpayException`: `HTTP request failed: ...` | Żądania nie udało się wysłać (limit czasu, DNS, TLS) | Odczytaj `getPrevious()`; w razie potrzeby zwiększ limity czasu przez `Transport` (krok 8) |
| Własny nagłówek przekazany do `run()` / `download()` nie dociera do API | Nagłówek ma nadal stary format listy `"Nazwa: wartość"`, więc jest wysyłany pod nazwą liczbową | Przekaż nagłówki jako mapę `nazwa => wartość` (krok 9) |
| `TpayException`: `Invalid HTTP request (URL or header)` | Nazwa lub wartość nagłówka zawiera niedozwolone znaki (na przykład znak nowej linii) | Popraw przekazywany nagłówek (krok 9) |
| `TpayException`: `Invalid path segment parameter` lub `Invalid API path` | Identyfikator zawiera `/`, `\`, `?`, `#`, znak sterujący albo jest pusty | Krok 10 |
| `InvalidArgumentException` dla wartości, która wcześniej była akceptowana | Ściślejsza walidacja `pattern` / `enum` | Krok 12 |
| `Cannot access private property ...::$Manager` lub `Undefined property: ...::$Token` / `...::$Curl` w klasie dziedziczącej po klasie `*Api` | Właściwości są prywatne lub usunięte | Krok 9 |
| Formularze lub `Lang::get()` zwracają teksty po angielsku zamiast po polsku | `new PaymentForms('pl')` nie ustawia już języka globalnie | Wywołaj `Lang::setLang('pl')` (krok 15) |
| Zmieniło się zachowanie HTTP (proxy, limity czasu), choć nic nie było zmieniane | Zainstalowany jest Guzzle 7 i stał się domyślnym klientem | Użyj `Transport::curl()` lub przekaż skonfigurowanego klienta (krok 8) |
| Formularz karty psuje inne skrypty na stronie | Formularz ładuje dołączone jQuery `3.7.1` | Przekaż `false` jako szósty argument `getOnSiteCardForm()`, jeśli strona już ładuje jQuery `3.5.0` lub nowsze |
