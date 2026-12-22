# Tpay OpenAPI library

Biblioteka dla wszystkich metod dostępnych przez OpenAPI [Tpay](https://openapi.tpay.com/).

[![Najnowsza stabilna wersja](https://img.shields.io/packagist/v/tpay-com/tpay-openapi-php.svg?label=obecna%20wersja)](https://packagist.org/packages/tpay-com/tpay-openapi-php)
[![Wersja PHP](https://img.shields.io/packagist/php-v/tpay-com/tpay-openapi-php.svg?label=wersja%20PHP)](https://php.net)
[![Licencja](https://img.shields.io/github/license/tpay-com/tpay-openapi-php.svg?label=licencja)](LICENSE)
[![CI status](https://github.com/tpay-com/tpay-openapi-php/actions/workflows/ci.yaml/badge.svg?branch=master)](https://github.com/tpay-com/tpay-openapi-php/actions)
[![Pokrycie typami](https://shepherd.dev/github/tpay-com/tpay-openapi-php/coverage.svg)](https://shepherd.dev/github/tpay-com/tpay-openapi-php)

[English version :gb: wersja angielska](./README.md)

## Instalacja

Instalacja poprzez [Composer](https://getcomposer.org):
```console
composer require tpay-com/tpay-openapi-php
```

Instalacja poprzez [Git](https://git-scm.com) z SSH:
```console
git clone git@github.com:tpay-com/tpay-openapi-php.git
```

Instalacja poprzez [Git](https://git-scm.com) z HTTPS:
```php
git clone https://github.com/tpay-com/tpay-openapi-php.git
```

Ręczne pobieranie:
https://github.com/tpay-com/tpay-openapi-php/archive/master.zip

Biblioteka działa na PHP 7.1 i nowszym. Na PHP 7.1 wymaga `psr/http-message` `1.0.x`: Composer sam wybierze tę wersję,
ale paczka obsługująca PHP 7.1 i budowana na nowszym PHP (np. wtyczka dostarczana z katalogiem `vendor/`) musi
przypiąć `psr/http-message` `1.0.1` w swoim `composer.lock`. Na PHP 7.2 i nowszym działa każda obsługiwana wersja.
Minimalna wersja PHP zostanie podniesiona do 7.2 w kolejnym wydaniu głównym.

Klasy z `Tpay\OpenApi\Http\Psr7` oraz `Tpay\OpenApi\Http\Psr7Factory` są wewnętrzne (`@internal`): nie obejmuje
ich obietnica zgodności wstecznej. Jeśli potrzebujesz implementacji PSR-7 / PSR-17, użyj własnej.

## Konfiguracja

Jedyne, co musisz zrobić, to ustawić dane uwierzytelniające [OAuth](https://oauth.net), tak jak w przykładowym pliku konfiguracyjnym ([zobacz przykład](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/ExamplesConfig.php)).
Klucze dostępu możesz wygenerować w [panelu sprzedawcy Tpay](https://panel.tpay.com).

Klasy ładuje autoloader Composera (`vendor/autoload.php`).

Wszystkie metody opisane w [dokumentacji Tpay OpenAPI](https://openapi.tpay.com) można łatwo wykonać, uruchamiając jedną z metod z tej biblioteki, takie jak:
```php
$cache = Cache::fromPsr16($psr16Cache); // albo Cache::fromPsr6($psr6Pool)
$tpayApi = new TpayApi($cache,'12345-132123', '456');
$transactions = $tpayApi->transactions()->getTransactions();
```


Wszystkie obecnie dostępne metody API mają przykładowe użycie w katalogu [`Examples`](https://github.com/tpay-com/tpay-openapi-php/tree/master/examples).

### Przykładowe dane uwierzytelniające

#### dla wszystkich wywołań API:
```
  Client id: 1010-e5736adfd4bc5d8c
  Client secret: 493e01af815383a687b747675010f65d1eefaeb42f63cfe197e7b30f14a556b7
```

#### dla sprawdzania poprawności powiadomień:
```
  Confirmation code: demo
```

#### dla szyfrowania kart kredytowych:
```
  Public Key: LS0tLS1CRUdJTiBQVUJMSUMgS0VZLS0tLS0NCk1JR2ZNQTBHQ1NxR1NJYjNEUUVCQVFVQUE0R05BRENCaVFLQmdRQ2NLRTVZNU1Wemd5a1Z5ODNMS1NTTFlEMEVrU2xadTRVZm1STS8NCmM5L0NtMENuVDM2ekU0L2dMRzBSYzQwODRHNmIzU3l5NVpvZ1kwQXFOVU5vUEptUUZGVyswdXJacU8yNFRCQkxCcU10TTVYSllDaVQNCmVpNkx3RUIyNnpPOFZocW9SK0tiRS92K1l1YlFhNGQ0cWtHU0IzeHBhSUJncllrT2o0aFJDOXk0WXdJREFRQUINCi0tLS0tRU5EIFBVQkxJQyBLRVktLS0tLQ==
```

### Przykłady użycia

##### Formularze frontendowe i moduły obsługi płatności:

[Formularz wyboru metody płatności](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/TransactionsApi/BankSelectionForm.php), [Formularz metody BLIK](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/TransactionsApi/BlikPayment.php), [Prosty formularz karty kredytowej](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/TransactionsApi/CardGate.php), [Rozszerzony formularz karty kredytowej](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/TransactionsApi/CardGateExtended.php), [Przykład płatności cyklicznej](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/TransactionsApi/RecurrentPayment.php), [Webhook z powiadomieniem o płatności](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/Notifications/PaymentNotificationExample.php).

##### Rejestracja kont handlowców (tylko dla partnerów)

[Przykład użycia](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/AccountsApi/AccountsApiExample.php).

## Logi

Biblioteka przekazuje żądania i odpowiedzi API, nieudane żądania API oraz odrzucone powiadomienia webhook do loggera
[PSR-3](https://www.php-fig.org/psr/psr-3/), jako komunikat z tablicą kontekstu (wyjątek jest pod kluczem `exception`).
Dane wrażliwe (dane uwierzytelniające, tokeny kart i płatności, aliasy BLIK, dane płatnika) są maskowane przed zapisem.

Dopóki nie ustawisz własnej implementacji `Psr\Log\LoggerInterface`, nic nie jest zapisywane:
```php
Logger::setLogger($logger);
```

Logowanie możesz ponownie wyłączyć za pomocą polecenia:
```php
Logger::disableLogging();
```

Biblioteka sama nie zapisuje plików logów (wbudowany logger plikowy został usunięty w wersji 3.0).

## Klient HTTP

Żądania są wysyłane przez klienta [PSR-18](https://www.php-fig.org/psr/psr-18/). Nie musisz niczego konfigurować:
jeśli zainstalowany jest [Guzzle](https://github.com/guzzle/guzzle) (`guzzlehttp/guzzle` 7), biblioteka użyje go,
a w przeciwnym razie wbudowanego klienta cURL. Oba weryfikują certyfikaty TLS, nie podążają za przekierowaniami
i mają limit czasu 5 sekund (3 sekundy na połączenie).

Aby użyć własnego klienta (i opcjonalnie własnych fabryk PSR-17), przekaż obiekt `Transport`:
```php
use Tpay\OpenApi\Http\Transport;

$transport = new Transport($psr18Client, $requestFactory, $streamFactory); // każdy argument jest opcjonalny
$tpayApi = new TpayApi($cache, '12345-132123', '456', true, null, null, $transport);
```
Własny klient musi weryfikować certyfikaty TLS i nie może podążać za przekierowaniami.

Aby zmienić tylko limity czasu wbudowanego klienta:
```php
$transport = new Transport(null, null, null, 15, 5); // domyślny klient z własnym limitem czasu żądania i połączenia (sekundy)
$transport = Transport::curl(15, 5); // zawsze wbudowany klient cURL
```

## Powiadomienia

Powiadomienia są weryfikowane podpisem JWS ([zobacz przykład](https://github.com/tpay-com/tpay-openapi-php/blob/master/examples/Notifications/PaymentNotificationExample.php)).
Certyfikat podpisujący jest pobierany z adresu podanego w powiadomieniu (`x5u`), który musi być adresem `https`
na `secure.tpay.com` (dla sandboxa `secure.sandbox.tpay.com`), i musi być wystawiony przez główny urząd certyfikacji
(root CA) Tpay. Root CA biblioteka pobiera ze stałego adresu (`https://secure.tpay.com/x509/tpay-jws-root.pem`,
dla sandboxa `https://secure.sandbox.tpay.com/x509/tpay-jws-root.pem`) i przechowuje w cache przez 2 godziny.

Możesz też samodzielnie przekazać root CA (plik PEM z jednym lub kilkoma certyfikatami). Biblioteka użyje go zamiast
pobranego i w ogóle nie pobiera wtedy root CA:
```php
$certificateProvider = new CacheCertificateProvider($cache, file_get_contents('/path/to/tpay-jws-root.pem'));
```
Oba certyfikaty są pobierane tym samym klientem HTTP co żądania API. Własnego klienta podajesz w trzecim
argumencie: `new CacheCertificateProvider($cache, null, $transport)`.

## Aktualizacja z wersji 2.x do 3.0

Pełna lista zmian znajduje się w [dzienniku zmian](CHANGELOG.md).

##### Logowanie

Usunięto `FileLogger`, `Logger::enableFileLogging()`, `Logger::setLogPath()`, `Logger::$loggingEnabled`
i `Logger::$customLogPatch` oraz katalog `src/Logs`. Zamiast nich przekaż logger PSR-3, na przykład
[Monolog](https://github.com/Seldaek/monolog) zapisujący do pliku poza katalogiem publicznym serwera WWW:
```php
// przed
Logger::setLogPath('/my/own/path/Logs/');

// po
$logger = new \Monolog\Logger('tpay');
$logger->pushHandler(new \Monolog\Handler\StreamHandler('/my/own/path/Logs/tpay.log'));
Logger::setLogger($logger);
```
Wpis to krótki komunikat z tablicą kontekstu PSR-3, na przykład `Tpay API request` z `method`, `url`, `fields`
i `headers`, `Tpay API response` ze `status` i `body` albo `Tpay notification rejected: ...` z wyjątkiem pod kluczem
`exception`. Wcześniej był to tekst JSON z polami `ip`, `title`, `date`, `message` i `logLevel`: zaktualizuj parsery
logów i alerty, które od niego zależą. Biblioteka nie usuwa starych plików logów (`log_YYYY-MM-DD.php`) - usuń je, gdy nie
będą już potrzebne.

Jeśli sam wywołujesz `Logger::log()`, sygnatura to teraz `Logger::log($level, $message, array $context = [])`
(wcześniej `log($title, $text, $logLevel = 'info')`). Usunięto `Logger::withSerializePrecision()`.

##### Wyjątki

- `TpayException` nie jest już logowany przy tworzeniu, a jego komunikat nie ma dopisku `in file X line: N`. Kod, który
  analizuje komunikat albo zakłada, że każdy wyjątek trafia do logu, trzeba zaktualizować: biblioteka loguje nieudane
  żądanie API, nieudaną autoryzację i odrzucone powiadomienie, pozostałe wyjątki loguje Twój kod.
- Każdy wyjątek biblioteki implementuje `Tpay\OpenApi\Exception\TpayThrowable`:
  ```php
  try {
      $tpayApi->transactions()->createTransaction($fields);
  } catch (TpayThrowable $exception) {
      // TpayException, ApiException oraz wyjątki biblioteki dla błędnego argumentu, nieoczekiwanej wartości i błędu wykonania
  }
  ```
  Nowe `Tpay\OpenApi\Exception\InvalidArgumentException`, `UnexpectedValueException` i `RuntimeException` dziedziczą
  po klasach SPL, więc `catch (\UnexpectedValueException $e)` nadal działa.

##### Klient HTTP

Usunięto `Tpay\OpenApi\Curl\Curl`, `Tpay\OpenApi\Curl\CurlOptions`, właściwość `ApiAction::$Curl` oraz metody
`ApiAction::enableVerbose()` i `ApiAction::disableVerbose()`. Kod, który korzysta tylko z `TpayApi`, nie wymaga zmian.
Jeśli zmieniałeś opcje cURL (w klasie dziedziczącej po jednej z klas `*Api`), skonfiguruj klienta PSR-18 i przekaż go
w obiekcie `Transport`, jak opisano w sekcji [Klient HTTP](#klient-http). Nowe pakiety `psr/http-client`,
`psr/http-factory` i `psr/http-message` zainstaluje Composer.

Żądanie, którego nie udało się wysłać, zgłasza teraz `TpayException` z komunikatem `HTTP request failed: ...`
(wcześniej `Unknown error response code 0`); wyjątek klienta HTTP jest dostępny przez `getPrevious()`.

`Transport` jest klasą `final`. Aby zawsze używać wbudowanego klienta cURL, użyj `Transport::curl()`, opcjonalnie
z limitami czasu (`new Transport(new CurlClient())` nadal działa). Jeśli wywołujesz `ApiAction::run()` lub `download()`
z własnymi nagłówkami, przekaż je jako mapę `nazwa => wartość`:
```php
// przed
$api->run(ApiAction::GET, '/transactions', [], null, ['X-Custom: value']);

// po
$api->run(ApiAction::GET, '/transactions', [], null, ['X-Custom' => 'value']);
```
`SensitiveDataMasker::maskHeaders()` przyjmuje i zwraca taką samą mapę.

##### Żądania API

- Adres API musi zaczynać się od `https`. Jeśli podajesz własny adres środowiska testowego dostępnego po `http`,
  zezwól na to jawnie:
  ```php
  $tpayApi = new TpayApi($cache, $clientId, $clientSecret, false, 'http://tpay-mock.local', null, null, true);
  $api->overrideApiUrl('http://tpay-mock.local', true); // pojedynczy obiekt *Api
  ```
  Nigdy nie używaj tego z produkcyjnymi danymi dostępowymi: zostałyby wysłane otwartym tekstem.
- `TpayApi::setCustomToken()` teraz działa: przekazany token jest używany do końca ważności
  (`issued_at` + `expires_in`), potem biblioteka pobiera nowy. Przed wersją 3.0 wywołanie nie miało żadnego skutku.
  Jeśli przechowujesz tokeny we własnym magazynie, usuwaj je przy zmianie danych dostępowych API lub środowiska.
- Odpowiedź z błędem zgłasza `Tpay\OpenApi\Exception\ApiException`. Klasa dziedziczy po `TpayException`, więc
  dotychczasowe bloki `catch` działają. Dostępny jest status HTTP i treść odpowiedzi:
  ```php
  try {
      $tpayApi->transactions()->getTransactionById($transactionId);
  } catch (ApiException $exception) {
      $exception->getStatusCode();   // np. 500
      $exception->getResponseBody(); // surowa treść, może być pusta
  }
  ```
  Tak jak dotychczas odpowiedź `4xx` z treścią jest zwracana jako tablica, bez wyjątku.
- Walidacja pól jest ściślejsza i taka sama na każdej wersji PHP: `pattern` musi pasować do całej wartości, a wartości
  `enum` są porównywane ściśle. Limity długości tekstu liczą znaki, więc tekst ze znakami wielobajtowymi nie jest już
  odrzucany za wcześnie.

##### Powiadomienia

- `JWSVerifiedPaymentNotification` i `new CacheCertificateProvider($cache)` używa się tak jak dotychczas.
- Root CA jest nadal pobierany z Tpay i przechowywany w cache (`trusted_*`), zobacz [Powiadomienia](#powiadomienia).
  Własny root CA możesz podać w drugim argumencie `CacheCertificateProvider`.
- Własną implementację `CertificateProvider` trzeba zaktualizować: drugi argument `provide()` to teraz środowisko
  (`true` dla produkcji, `false` dla sandboxa), a nie adres root CA:
  ```php
  public function provide(string $certificatePath, bool $productionMode);
  ```
  Na PHP 7.1 typy parametrów trzeba zadeklarować jak wyżej; od PHP 7.2 można je pominąć.
- Klasa implementująca `NotificationOwnershipVerifierInterface` deklaruje `verify(Objects $notification, ?int $merchantId)`.
- `CacheCertificateProvider::clearCachedCerts()` przyjmuje tylko adres certyfikatu.
- Usunięto stałe `JWSVerifiedPaymentNotification::X5U_ALLOWED_CERTIFICATES` i `X5U_PATH_PATTERN`: nazwa pliku certyfikatu
  podpisującego w `x5u` nie jest już ograniczona do listy. Nie dodawaj własnej listy nazw - nazwa zmienia się przy
  wymianie certyfikatu.
- Adres certyfikatu podpisującego w `x5u` musi mieć postać `https://secure.tpay.com/x509/<plik>.pem` (sandbox:
  `secure.sandbox.tpay.com`), bez `/./`, `/../` i `//`.
- Adres certyfikatu, którego pobranie lub weryfikacja się nie powiodły, nie jest odpytywany ponownie przez minutę.
  Inne adresy przekazane do `CacheCertificateProvider::provide()` mają dodatkowo łączny limit 5 nieudanych pobrań na
  minutę.
- Gdy podpis nie zgadza się z certyfikatem z cache, certyfikat jest pobierany ponownie, najwyżej raz na minutę:
  certyfikat wymieniony pod tą samą nazwą działa bez czekania na wygaśnięcie cache.
- `ServerValidator` korzysta z `X-Forwarded-For` tylko dla żądań od proxy podanych w czwartym argumencie
  (`new ServerValidator(true, true, $tpayIps, ['10.0.0.0/8'])`).

##### Formularze płatności

`new PaymentForms('pl')` nie zmienia już języka dla całego procesu: dotyczy tylko tego obiektu. Jeśli Twój kod pobiera
tłumaczenia przez `Lang::get()` i polegał na tym efekcie ubocznym, wywołaj sam `Lang::setLang('pl')`. `Lang::get()`
zwraca sam klucz, gdy brak tłumaczenia.

## Niestandardowa ścieżka szablonów

Możesz ustawić własną ścieżkę szablonów, dzięki czemu możesz kopiować i modyfikować pliki szablonów `phtml` z tej biblioteki.
```php
$paymentForms = new PaymentForms('pl', null, '/my/own/templates/path/');
// albo dla każdego obiektu PaymentForms:
Util::$customTemplateDirectory = '/my/own/templates/path/';
```
Własne szablony muszą kodować każdą wartość dynamiczną zgodnie z kontekstem, tak jak szablony biblioteki:
`Util::escapeHtml()` (tekst i atrybuty HTML), `Util::escapeJs()` (literał tekstowy JavaScript) i `Util::sanitizeUrl()`
(dopuszcza tylko adresy względne oraz `http(s)`). Szablony skopiowane ze starszych wersji biblioteki należy zaktualizować.

Możesz ustawić własną ścieżkę dla plików statycznych (adres katalogu `src/` biblioteki), dzięki czemu możesz kopiować
i modyfikować pliki `css` i `js` z tej biblioteki. Domyślnie jest to `../../` względem adresu strony z formularzem.
```php
$paymentForms = new PaymentForms('pl', '/my/own/path/');
// albo dla każdego obiektu PaymentForms:
Util::$libraryPath = '/my/own/path/';
```

## Język

Obecnie biblioteka obsługuje dwa języki (angielski i polski). Domyślnym językiem jest angielski.
Przykład zmiany języka:
```php
// Język formularzy przekazujesz w konstruktorze PaymentForms
$paymentForms = new PaymentForms('pl');
// Formularze tego obiektu (etykiety, przyciski itp.) będą po polsku; globalny język się nie zmienia

// Jeśli chcesz ręcznie uzyskać dostęp do tłumaczeń, użyj:
Lang::setLang('pl'); // do ustawienia języka
Lang::get('pay'); // aby pobrać przetłumaczony klucz (sam klucz, gdy brak tłumaczenia)
Lang::lang('pay'); // aby wyświetlić przetłumaczony klucz
```

## Licencja

Ta biblioteka jest udostępniana na [licencji MIT](http://www.opensource.org/licenses/MIT).
