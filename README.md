# Axis

**Minimalistický PHP 8.3 API framework bez jediné runtime závislosti.**

Axis tě dostane od `composer create-project` k funkčnímu API za minuty — bez Laravelu, Symfonf nebo jiných megaframeworků. Žádné `vendor/` balíčky v produkci, žádná magie. Jen čisté PHP 8.3.

Přitom obsahuje vše, co reálné API potřebuje:

- **Filesystem routing** — endpoint = soubor, žádná registrace rout
- **Automatický binding vstupů** — `#[FromRoute]`, `#[FromQuery]`, `#[FromBody]`, `#[FromHeader]` + typová koerce + validace
- **Middleware** — Auth (Bearer token), Rate limiting (sliding window, file-based)
- **Autentizace** — opaque tokeny s refresh flow, TOCTOU-safe rotace
- **Databáze** — PDO wrapper s dibi-style placeholdery (`%i`, `%s`, `%b`), transakce, migrace
- **OpenAPI** — auto-generovaná spec přímo z atributů handlerů
- **HTTP klienti** — curl (`ApiConnector`) i in-memory (`InternalApiConnector`)
- **Logování** — strukturované JSON logy, audit trail, `X-Request-ID` propagace
- **Typované výjimky** — `NotFoundException`, `ForbiddenException` a další → automaticky JSON response

## Obsah

- [Požadavky](#požadavky)
- [Instalace a konfigurace](#instalace-a-konfigurace)
- [Architektura](#architektura)
- [Handlery a binding vstupů](#handlery-a-binding-vstupů)
- [Middleware](#middleware)
- [Autentizace](#autentizace)
- [Service layer](#service-layer)
- [HTTP klienti](#http-klienti)
- [OpenAPI](#openapi)
- [Monitoring](#monitoring)
- [Response formát a error handling](#response-formát-a-error-handling)
- [Databáze](#databáze)
- [Integrace do existující aplikace](#integrace-do-existující-aplikace)
- [Vývoj](#vývoj)
- [Struktura projektu](#struktura-projektu)

---

## Požadavky

- PHP 8.3+
- Composer
- Apache s `mod_rewrite` nebo jiný webový server

---

## Instalace a konfigurace

Skeleton podporuje dvě varianty použití:

### A) Nový projekt — `composer create-project`

Vytvoří nový projekt ze šablony, automaticky nastaví konfiguraci:

```bash
composer create-project crootcz/axis moje-api
cd moje-api
php -S localhost:8000 -t public/
```

Po spuštění `create-project` se automaticky spustí `skeleton/setup.php`, který:
- zkopíruje `config/app.example.php` → `config/app.php`

### B) Závislost v existující aplikaci — `composer require`

Přidá framework třídy (Router, HandlerResolver, Http, Client) jako závislost. Příklady handlerů, testy ani `public/` se nestahují — pouze čistý framework:

```bash
composer require crootcz/axis
```

```json
// nebo z privátního repozitáře:
"repositories": [
    {"type": "vcs", "url": "git@github.com:crootcz/axis.git"}
],
"require": {
    "crootcz/axis": "^1.0"
}
```

> Co se stahuje při `require` vs `create-project` je řízeno `.gitattributes` (export-ignore). Composer při `require` používá `git archive`, který export-ignore respektuje.

### Konfigurace po instalaci

Oba konfigurační soubory jsou gitignored. Šablony zkopírujte ručně (nebo je vytvoří `skeleton/setup.php` automaticky):

```bash
cp config/app.example.php config/app.php
cp config/secret.example.php config/secret.php
```

| Soubor | Obsah |
|---|---|
| `config/app.php` | API prefix, CORS |
| `config/secret.php` | přihlašovací údaje k databázi |

---

## Architektura

### Filesystem routing

Endpointy jsou mapovány přímo podle adresářové struktury v `src/Api/`. Název třídy handleru se skládá z CamelCase segmentů cesty + HTTP metoda.

```
GET /api/v1/product/list   → src/Api/product/list/ProductListGet.php
GET /api/v1/product/42     → src/Api/product/__id/ProductIdGet.php
POST /api/v1/product/list  → src/Api/product/list/ProductListPost.php
```

### API prefix a verzování

Prefix se nastavuje v `config/app.php` — adresářová struktura handlerů ho nereflektuje:

```php
// config/app.php
return [
    'api' => [
        'prefix' => 'api/v1',
    ],
    // ...
];
```

Přechod na `v2` = změna prefixu + (volitelně) nový adresář handlerů:

```php
'api' => [
    'prefix' => 'api/v2',
],
```

### Dynamické segmenty

Adresáře s prefixem `__` zachytí libovolný URL segment. Hodnota segmentu se naváže přes `#[FromRoute]` (viz níže).

```
src/Api/product/__id/   → zachytí hodnotu jako parametr 'id'
```

Více `__*` adresářů na stejné úrovni není povoleno — Router vyhodí `LogicException`.

### Bezpečnost routování

Router odmítne URL segmenty obsahující nepovolené znaky (povoleno pouze `[a-zA-Z0-9_-]`). Požadavky jako `/api/v1/../config` nebo `/api/v1/product/%2F` vrátí 404 — path traversal není možný.

### `Router::run()` — sdílená pipeline

Veřejná metoda, kterou interně volá `dispatch()` i `InternalApiConnector`. Spustí kompletní pipeline pro danou metodu, cestu a request:

```php
$response = $router->run('GET', '/api/v1/product/42', $request);
```

Middleware (auth, rate limit), validace, `#[Log]` a audit log běží identicky bez ohledu na to, zda byl handler zavolán přes HTTP nebo interně.

---

## Handlery a binding vstupů

Handler třída je **kompletní dokumentace endpointu** — ze samotné třídy je patrné co přijímá (typ, zdroj, required/optional) a co vrací. Binding a validace probíhá automaticky v `HandlerResolver`.

### `#[FromRoute]` — URL segment (pozicový)

```php
final class ProductIdGet implements HandlerInterface
{

   #[FromRoute]
   public int $id;           // coerce z řetězce + validace

   public function handle(Request $request) :Response {
      return Response::ok(['id' => $this->id, 'name' => 'Produkt ' . $this->id]);
   }

}
```

Pořadí `#[FromRoute]` properties musí odpovídat pořadí dynamických segmentů v URL.

### `#[FromQuery]` — query string (`$_GET`)

```php
final class ProductListGet implements HandlerInterface
{

   #[FromQuery]
   public string $sort = 'name';   // optional — má default hodnotu

   #[FromQuery]
   public int $page = 1;           // optional — coerce na int

   public function handle(Request $request) :Response {
      return Response::ok(['sort' => $this->sort, 'page' => $this->page]);
   }

}
```

Property bez default hodnoty je **required** — při absenci vrátí 422.

### `#[FromBody]` — request body

```php
final class ProductPostPost implements HandlerInterface
{

   #[FromBody]
   public string $name;    // required

   #[FromBody]
   public int $price = 0;  // optional

   public function handle(Request $request) :Response {
      return Response::ok(['name' => $this->name]);
   }

}
```

Podporovány jsou JSON body (`Content-Type: application/json`) i form data (`application/x-www-form-urlencoded`). Jiný Content-Type vrátí 415.

### `#[FromHeader]` — HTTP hlavičky

```php
#[FromHeader]
public string $authorization;           // čte hlavičku "authorization" (case-insensitive)

#[FromHeader('X-Api-Key')]
public string $apiKey;                  // explicitní název pro víceslovné hlavičky

#[FromHeader('Accept-Language')]
public string $lang = 'cs';             // optional — má default hodnotu
```

Explicitní název v atributu je volitelný — pokud není zadán, použije se název property. Lookup je **case-insensitive** (`Authorization`, `AUTHORIZATION` i `authorization` jsou ekvivalentní).

Property bez default hodnoty je **required** — při absenci hlavičky vrátí 422.

> **Apache / FastCGI:** Některé konfigurace nepropagují `Authorization` do `$_SERVER['HTTP_AUTHORIZATION']`. `Request::getHeader()` obsahuje automatický fallback na `$_SERVER['REDIRECT_HTTP_AUTHORIZATION']` — není potřeba nic konfigurovat.

### Typová koerce

`HandlerResolver` automaticky převede řetězcové hodnoty na deklarovaný typ:

| PHP typ  | Validace                              |
|----------|---------------------------------------|
| `int`    | `filter_var(FILTER_VALIDATE_INT)`     |
| `float`  | `filter_var(FILTER_VALIDATE_FLOAT)`   |
| `bool`   | `filter_var(FILTER_VALIDATE_BOOLEAN)` |
| `string` | `(string) $value`                     |

### `#[Validate]` — formátová validace

Přidává pravidla na hodnotu property po úspěšné koerci. Kombinuje se s libovolným `From*` atributem:

```php
#[FromBody]
#[Validate(email: true)]
public string $email;           // musí být platná e-mailová adresa

#[FromBody]
#[Validate(min: 8, max: 72)]
public string $password;        // délka 8–72 znaků

#[FromQuery]
#[Validate(min: 1, max: 100)]
public int $page = 1;           // hodnota 1–100
```

**Dostupné parametry:**

| Parametr  | Typy         | Popis |
|-----------|--------------|-------|
| `min`     | string, int, float | string: minimální délka (znaky), číslo: minimální hodnota |
| `max`     | string, int, float | string: maximální délka (znaky), číslo: maximální hodnota |
| `email`   | string       | ověří formát e-mailové adresy |
| `pattern` | string       | ověří shodu s regulárním výrazem (PHP `preg_match`) |

**Required není součástí `#[Validate]`** — povinnost vstupu plyne z PHP typového systému: property bez default hodnoty (`public string $name`) je automaticky required. Property s defaultem (`public string $sort = 'name'`) je optional. Toto pravidlo je konzistentní a nevyžaduje duplikaci v atributu.

Chybná validace vrátí **422** se seznamem chyb per field:

```json
{
    "error": {
        "code": "VALIDATION_ERROR",
        "fields": {
            "email": "Pole 'email' musí být platná e-mailová adresa.",
            "password": "Pole 'password' musí mít alespoň 8 znaků."
        }
    },
    "meta": { "status": 422 }
}
```

---

## Middleware

Middleware se deklaruje PHP atributem přímo na handler třídě:

```php
use Axis\Attribute\Middleware;
use Axis\Middleware\AuthMiddleware;

#[Middleware(class: AuthMiddleware::class)]
final class ProductIdGet implements HandlerInterface { ... }
```

Middleware musí implementovat `MiddlewareInterface`:

```php
final class MyMiddleware implements MiddlewareInterface
{

   public function process(Request $request, callable $next) :Response {
      // logika před handlerem
      $response = $next($request);
      // logika po handleru
      return $response;
   }

}
```

### `AuthMiddleware` — Bearer token + DB lookup

Zahrnutý middleware ověřuje `Authorization: Bearer <token>` hlavičku proti databázi (`auth_tokens`). Při úspěchu naváže `_userId` do parametrů requestu.

**Použití na handleru:**

```php
use Axis\Attribute\Middleware;
use Axis\Middleware\AuthMiddleware;

#[Middleware(class: AuthMiddleware::class)]
final class ProductIdGet implements HandlerInterface
{

   #[FromRoute]
   public int $id;

   public function handle(Request $request) :Response {
      $userId = $request->getParam('_userId'); // ID přihlášeného uživatele
      return Response::ok(['id' => $this->id]);
   }

}
```

Request bez platného tokenu vrátí 401:

```json
{"error": {"code": "UNAUTHORIZED", "message": "Neplatný nebo vypršelý Bearer token."}, "meta": {"status": 401}}
```

### `RateLimitMiddleware` — sliding window rate limiter

Chrání endpoint před brute force útoky. Storage = temp soubory + `flock` (bez závislosti na DB nebo externích službách).

**Použití na handleru:**

```php
use Axis\Attribute\Middleware;
use Axis\Middleware\RateLimitMiddleware;

#[Middleware(class: RateLimitMiddleware::class, options: ['maxAttempts' => 5, 'windowSeconds' => 900, 'key' => 'login'])]
final class AuthLoginPost implements HandlerInterface { ... }
```

**Parametry `options`:**

| Klíč | Výchozí | Popis |
|------|---------|-------|
| `maxAttempts` | `60` | Max pokusů v okně |
| `windowSeconds` | `60` | Délka sliding window v sekundách |
| `key` | `'default'` | Prefix pro oddělení limitů různých endpointů |
| `trustedProxies` | `[]` | Seznam IP adres trusted proxy serverů — povolí čtení `X-Forwarded-For` |

Limit je per IP adresa. Po překročení vrátí 429 s hlavičkou `Retry-After`:

```json
{"error": {"code": "RATE_LIMIT_EXCEEDED", "message": "Příliš mnoho pokusů. Zkuste to znovu za 874 sekund."}, "meta": {"status": 429}}
```

Temp soubory (`/tmp/rl_*`) se čistí probabilisticky — s 1% pravděpodobností při každém requestu jsou smazány soubory starší než `windowSeconds`.

> **Per-instance omezení:** Limiter je file-based — při horizontálním škálování (k8s, více instancí) každá instance počítá requesty samostatně. Reálný limit lze obejít round-robinem mezi instancemi. Pro produkci s více instancemi nahraď storage vrstvou sdílenou napříč instancemi (Redis, DB tabulka).

### `#[Log]` — request logging

Zapíná automatické logování requestu (metoda, cesta, HTTP status, doba zpracování) přímo na handleru:

```php
use Axis\Attribute\Log;

#[Log]
final class ProductListGet implements HandlerInterface { ... }
```

Do logu se zapíše:

```json
{"level": "info", "channel": "request", "method": "GET", "path": "/api/v1/product/list", "status": 200, "duration_ms": 4.2}
```

Logger pracuje **best-effort** — nevalidní UTF-8 v kontextu (binární data, nevalidní DB výstup) se nahradí substitutem. Pokud nelze serializovat ani s náhradou, zapíše se záznam bez kontextu s `"_error": "context not serializable"`. Logovací pokus nikdy nezhodí request.

---

## Autentizace

Skeleton obsahuje kompletní autentizační flow s opaque tokeny uloženými v DB.

### Endpointy

| Metoda | Endpoint | Popis |
|--------|----------|-------|
| `POST` | `/auth/login` | Přihlášení — vrátí access + refresh token |
| `POST` | `/auth/logout` | Odhlášení — revokuje access token |
| `POST` | `/auth/refresh` | Obnoví token pár (rotace refresh tokenu) |

### Příklad přihlášení

```bash
# Login
curl -X POST http://localhost:8000/api/v1/auth/login \
     -H "Content-Type: application/json" \
     -d '{"email":"user@example.com","password":"heslo"}'
# → 200: {"data": {"accessToken": "...", "refreshToken": "...", "expiresIn": 3600}}

# Chráněný endpoint
curl -H "Authorization: Bearer <accessToken>" http://localhost:8000/api/v1/product/42
# → 200: data produktu

# Logout
curl -X POST http://localhost:8000/api/v1/auth/logout \
     -H "Authorization: Bearer <accessToken>"
# → 200: {"data": {"message": "Odhlášení proběhlo úspěšně."}}

# Revokovaný token → 401
curl -H "Authorization: Bearer <accessToken>" http://localhost:8000/api/v1/product/42
# → 401: UNAUTHORIZED

# Refresh — vydá nový pár, starý je zneplatněn
curl -X POST http://localhost:8000/api/v1/auth/refresh \
     -H "Content-Type: application/json" \
     -d '{"refreshToken":"<refreshToken>"}'
# → 200: nový accessToken + refreshToken
```

### Registrace uživatele

Skeleton záměrně neobsahuje registrační endpoint — přidej ho podle potřeb projektu. Uživatele lze vložit přímo do DB:

```sql
INSERT INTO users (email, password_hash)
VALUES ('user@example.com', '$2y$12$...');  -- password_hash('heslo', PASSWORD_BCRYPT)
```

### `TokenService`

Třída `Axis\Auth\TokenService` zajišťuje veškeré operace s tokeny:

```php
// Vydá nový pár tokenů (po přihlášení)
TokenService::issue(int $userId) :TokenPair

// Atomická rotace refresh tokenu — SELECT FOR UPDATE, transakce (TOCTOU safe)
TokenService::rotateRefresh(string $refreshToken) :TokenPair

// Revokuje token (logout)
TokenService::revokeByAccess(string $token) :void

// Najde platný záznam podle refresh tokenu (bez zamykání — pro čtení)
TokenService::findByRefresh(string $token) :?array
```

`rotateRefresh()` zabraňuje race condition: při dvou paralelních refresh requestech se stejným tokenem uspěje jen první — druhý dostane 401, protože `SELECT FOR UPDATE` zamkne řádek v transakci.

`TokenPair` je readonly třída implementující `JsonSerializable`:

```php
$pair = TokenService::issue($userId);
$pair->accessToken;   // string
$pair->refreshToken;  // string
$pair->expiresIn;     // int (sekundy)

return Response::ok($pair);  // serializuje se automaticky přes jsonSerialize()
```

Access token platí **1 hodinu**, refresh token **30 dní**.

---

## Service layer

Pokud více endpointů potřebuje stejná data (např. `/dashboard` agreguje produkty + statistiky),
**nevol endpointy navzájem** přes `InternalApiConnector`. Ten je navržený pro volání
přes aplikační hranici, ne pro intra-handler kompozici.

Správný přístup: extrahovat business logiku do service třídy, kterou volají oba handlery.

Příklad `src/Service/ProductService.php`:

```php
final class ProductService
{

   public function list(string $sort = 'name', int $page = 1) :array { ... }

}
```

`ProductListGet` volá service:

```php
public function handle(Request $request) :Response {
   $items = (new ProductService())->list($this->sort, $this->page);
   return Response::listing(...);
}
```

`DashboardGet` kombinuje více service:

```php
public function handle(Request $request) :Response {
   $products = (new ProductService())->list();
   $stats    = (new StatsService())->summary();
   return Response::ok(['products' => $products, 'stats' => $stats]);
}
```

| | Endpoint composition | Service layer |
|---|---|---|
| Dashboard volá | `/product/list` přes connector | `ProductService::list()` přímo |
| Overhead | routing + reflection + middleware | žádný |
| Data | již naformátovaný JSON envelope | raw PHP pole |
| Coupling | závislost na URL jiného endpointu | závislost na service třídě |

---

## HTTP klienti

Oba klienty implementují `Axis\Contract\HttpClientInterface` — lze je zaměnit nebo mockovat v testech.

`InternalApiConnector` prochází kompletní pipeline — middleware (auth, rate limit), validace i `#[Log]` běží identicky jako při HTTP volání přes `Router::run()`.

```php
use Axis\Contract\HttpClientInterface;

final class MyService
{
   public function __construct(private HttpClientInterface $api) {}

   public function fetchProduct(int $id) :mixed {
      return $this->api->get("/product/$id");
   }
}

// Produkce: $service = new MyService(new ApiConnector(...));
// Test:     $service = new MyService(new InternalApiConnector(...));
```

### `ApiConnector` — vzdálené volání přes HTTP

```php
$api = new Axis\Client\ApiConnector(
    baseUrl: 'http://localhost:8000/api/v1',
    defaultHeaders: ['Authorization: Bearer ' . $token],
);

$products = $api->get('/product/list', ['page' => 2]);
$product  = $api->get('/product/42');
$api->post('/product', ['name' => 'Nový', 'price' => 199]);
```

### `InternalApiConnector` — přímé volání handlerů v paměti

Pro volání vlastních endpointů bez HTTP (ze stejné aplikace, CLI skriptů apod.):

```php
$api = new Axis\Client\InternalApiConnector(
    new Axis\Router(__DIR__ . '/src/Api', 'api/v1'),
);

$product = $api->get('/api/v1/product/42');
$list    = $api->get('/api/v1/product/list', ['page' => 2]);
$api->post('/api/v1/product', ['name' => 'Nový']);
```

Nevzniká žádný HTTP request — handler se zavolá přímo v paměti.

### `ApiException`

Oba klienty vyhazují `Axis\Client\ApiException` při chybové odpovědi:

```php
try {
    $api->get('/api/v1/product/abc');
} catch (Axis\Client\ApiException $e) {
    $e->status;     // 422
    $e->errorCode;  // 'VALIDATION_ERROR'
    $e->fields;     // ['id' => 'Hodnota abc nelze převést na int.']
}
```

---

## OpenAPI

Skeleton auto-generuje **OpenAPI 3.0.3 spec** přímo z From* atributů handlerů — bez ručního psaní YAML.

### Konfigurace

V `config/app.php`:

```php
'openapi' => [
    'title'   => 'Axis API',
    'version' => '1.0.0',
],
```

### Endpoint

`GET /api/v1/openapi` — dostupný **pouze v `dev` prostředí** (jinak 403):

```bash
APP_ENV=dev php -S localhost:8000 -t public
curl http://localhost:8000/api/v1/openapi
```

Vrací kompletní JSON spec se všemi cestami, parametry a request body odvozenými z atributů.

### Co se generuje automaticky

| Atribut | OpenAPI |
|---------|---------|
| `#[FromRoute]` | `parameters[in: path, required: true]` |
| `#[FromQuery]` | `parameters[in: query]` |
| `#[FromBody]` | `requestBody` s JSON schema |
| `#[Validate(min/max/email/pattern)]` | `minLength`, `maxLength`, `format: email`, `pattern` |
| Typ property (`int`, `float`, `bool`) | `type: integer/number/boolean` |

`#[FromHeader]` se do spec nezapisuje (interní hlavičky).

---

## Monitoring

### Health check

`GET /api/v1/health` — veřejný endpoint bez autentizace, vhodný pro monitoring, k8s liveness probe nebo load balancer health check:

```bash
curl http://localhost:8000/api/v1/health
# → 200: {"data": {"status": "ok", "timestamp": "2024-01-01T12:00:00+00:00"}}
```

Endpoint neověřuje stav databáze — slouží pouze k potvrzení, že PHP proces odpovídá. Pokud potřebuješ deep health check (DB, cache…), rozšiř handler v `src/Api/health/HealthGet.php`.

### X-Request-ID

Každý response obsahuje hlavičku `X-Request-ID` — unikátní identifikátor requestu pro korelaci logů napříč systémy:

```
X-Request-ID: 3f2a1b4c8e7d6f5a
```

**Jak to funguje:** `Router::dispatch()` přečte hlavičku `X-Request-ID` z příchozího requestu a validuje ji (`^[a-zA-Z0-9._-]{1,64}$`) — nevalidní hodnota (včetně CR/LF injection pokusu) se zahodí a vygeneruje nové ID. ID se odešle zpět v response headeru a zapíše do všech log záznamů tohoto requestu — `#[Log]`, audit log.

```bash
curl -H "X-Request-ID: my-trace-123" http://localhost:8000/api/v1/product/list
# Response: X-Request-ID: my-trace-123
```

```json
{"level": "info", "channel": "request", "method": "GET", "path": "/api/v1/product/list", "status": 200, "duration_ms": 3.1, "request_id": "my-trace-123"}
```

**Praktické využití:**

**1. Debugging od klienta** — frontend nebo mobilní aplikace generuje UUID pro každý request a posílá ho v hlavičce. Když uživatel nahlásí chybu, stačí request ID a v logu najdeš přesně co se stalo:

```js
// Frontend (JS)
fetch('/api/v1/product/list', {
    headers: { 'X-Request-ID': crypto.randomUUID() }
});
```

**2. Distribuované systémy** — při volání více microservice se stejné ID propaguje dál, takže jeden uživatelský request lze vystopovat napříč všemi službami:

```php
// Propagace do dalšího API volání
$api = new ApiConnector(
    baseUrl: 'https://inventory-service/api',
    defaultHeaders: ['X-Request-ID: ' . $request->getHeader('X-Request-ID')],
);
```

**3. Korelace logu s response** — pokud API vrátí chybu, response header obsahuje request ID. Klient ho zobrazí uživateli nebo pošle do podpory. Podpora podle ID najde celý kontext v logu bez dalšího dotazování:

```json
// Response při chybě — klient vidí X-Request-ID: 3f2a1b4c8e7d6f5a
// Log záznam pro stejný request:
{"level": "info", "channel": "request", "path": "/api/v1/order/42", "status": 422, "request_id": "3f2a1b4c8e7d6f5a"}
```

**4. Rate limiting a detekce opakování** — request ID umožňuje detekovat duplicitní odeslání formuláře nebo síťové retry na straně serveru (idempotency key pattern).

---

## Response formát a error handling

### Formáty odpovědí

#### Úspěch (2xx)

```json
{
    "data": { ... },
    "meta": { "status": 200, "timestamp": "2024-01-01T12:00:00+00:00" }
}
```

#### Chyba (4xx / 5xx)

```json
{
    "error": { "code": "NOT_FOUND", "message": "Endpoint not found" },
    "meta": { "status": 404, "timestamp": "2024-01-01T12:00:00+00:00" }
}
```

#### Validační chyba (422)

```json
{
    "error": {
        "code": "VALIDATION_ERROR",
        "message": "Validace selhala.",
        "fields": {
            "id": "Hodnota 'abc' nelze převést na int.",
            "page": "Query parametr 'page' nelze převést na int."
        }
    },
    "meta": { "status": 422, "timestamp": "2024-01-01T12:00:00+00:00" }
}
```

#### Nepodporovaný Content-Type (415)

```json
{
    "error": {
        "code": "UNSUPPORTED_MEDIA_TYPE",
        "message": "Očekáván Content-Type: application/json nebo application/x-www-form-urlencoded."
    },
    "meta": { "status": 415, "timestamp": "..." }
}
```

#### Neplatný JSON (400)

Pokud klient pošle `Content-Type: application/json` s nevalidním tělem, framework vrátí 400 — nikoliv 422 (validační chyba), protože vstup nelze ani parsovat:

```json
{
    "error": { "code": "INVALID_JSON", "message": "Tělo requestu obsahuje neplatný JSON." },
    "meta": { "status": 400, "timestamp": "..." }
}
```

### Typované HTTP výjimky

Z handleru lze vyhodit typovanou výjimku místo vracení `Response::error()`:

```php
use Axis\Exception\NotFoundException;
use Axis\Exception\ForbiddenException;

public function handle(Request $request) :Response {
    $product = Db::fetch('SELECT * FROM products WHERE id = %i', $this->id);

    if($product === null){
        throw new NotFoundException('Produkt nenalezen.');
    }

    return Response::ok($product);
}
```

Jakákoliv `HttpException` (nebo její potomek) vyhozená kdekoliv v aplikaci — handler i middleware — probublá do `set_exception_handler` v `public/index.php`, který ji převede na JSON response se správným HTTP kódem. Tyto výjimky se **nezapisují do logu** — jsou to očekávané stavy, ne chyby serveru.

| Třída | Kód | HTTP |
|-------|-----|------|
| `NotFoundException` | `NOT_FOUND` | 404 |
| `UnauthorizedException` | `UNAUTHORIZED` | 401 |
| `ForbiddenException` | `FORBIDDEN` | 403 |
| `ConflictException` | `CONFLICT` | 409 |
| `AuthException` | vlastní (např. `INVALID_CREDENTIALS`) | 401 |

Vlastní výjimku lze přidat rozšířením abstraktní `HttpException`.

> **Konvence:** V handlerech a middleware vždy preferuj `throw new XxxException()`. `Response::error()` je rezervováno pro framework internals (Router, HandlerResolver) — v aplikačním kódu by se nemělo vyskytovat.

### Stránkované seznamy — `Response::listing()`

Pro stránkované výpisy použij `Response::listing()` místo `Response::ok()` — response automaticky obsahuje pagination meta.

```php
use Axis\Http\PagedList;
use Axis\Resource\Product\ProductItem;

return Response::listing(
   new PagedList(
      items:   array_map(ProductItem::fromRow(...), $rows),
      page:    $this->page,
      perPage: 20,
      total:   $count,
      filters: ['sort' => $this->sort],
   ),
);
```

Response formát:

```json
{
    "data": {
        "items": [...],
        "pagination": {"page": 1, "perPage": 20, "total": 100, "totalPages": 5},
        "filters": {"sort": "name"}
    },
    "meta": {"status": 200, "timestamp": "..."}
}
```

Items musí implementovat `ResourceItemInterface` (extends `JsonSerializable`) — definuje jak se objekt serializuje do JSON:

```php
final readonly class ProductItem implements ResourceItemInterface
{

   public static function fromRow(array $row) :self {
      return new self((int)$row['id'], (string)$row['name']);
   }

   public function jsonSerialize() :mixed {
      return ['id' => $this->id, 'name' => $this->name];
   }

}
```

### Audit trail — `withAudit()`

Přidá audit záznam do logu při odeslání response — vhodné pro důležité operace (přihlášení, smazání, změny stavu):

```php
return Response::ok($data)->withAudit('product.created', ['id' => $newId, 'name' => $name]);
```

Do logu se zapíše:

```json
{"level": "info", "channel": "audit", "event": "product.created", "context": {"id": 42}, "ip": "...", "status": 200}
```

### CORS

Konfigurace CORS je v `config/app.php`:

```php
'cors' => [
    'allowed_origins' => ['*'],   // nebo ['https://app.example.com']
    'allowed_methods' => 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
    'allowed_headers' => 'Content-Type, Authorization, X-Requested-With',
    'max_age' => 86400,
],
```

OPTIONS preflight requesty jsou odbaveny automaticky (204) bez routování.

Nekachené výjimky jsou zachyceny globálním handlerem a vráceny jako JSON 500 — nikdy nedojde k PHP fatal error výstupu.

---

## Databáze

> **Db je volitelná** — skeleton lze použít čistě jako HTTP/routing vrstvu. Pokud projekt používá vlastní query builder (Dibi, Doctrine, Nette Database…), inicializuj `Bootstrap::init(..., initDb: false)` a `Db` ignoruj. Viz [Použití s vlastním query builderem](#použití-s-vlastním-query-builderem-dibi-doctrine).

### Konfigurace

Přihlašovací údaje patří do `config/secret.php` (gitignored, šablona v `config/secret.example.php`):

```php
return [
    'database' => [
        'driver'   => 'mysql',      // mysql | pgsql | sqlite
        'host'     => 'localhost',
        'port'     => 3306,
        'dbname'   => 'my_database',
        'username' => 'root',
        'password' => 'heslo',
        'charset'  => 'utf8mb4',
    ],
];
```

### `Db` — statická fasáda (doporučeno)

Inicializace jednou v `index.php` (nebo `public/index.php`) — `Db` se postará o lazy připojení:

```php
Axis\Database\Db::setConfigPath(__DIR__ . '/../config/secret.php');
```

Poté lze volat kdekoliv v aplikaci bez předávání instance:

```php
use Axis\Database\Db;

// Jeden řádek (nebo null)
$user = Db::fetch('SELECT * FROM users WHERE id = %i', $id);

// Všechny řádky
$products = Db::fetchAll('SELECT * FROM products WHERE active = %b', true);

// Prvni hodnota (skalár)
$count = Db::fetchSingle('SELECT COUNT(*) FROM orders');

// INSERT / UPDATE / DELETE — vrátí počet ovlivněných řádků
$affected = Db::execute('UPDATE products SET name = %s WHERE id = %i', $name, $id);

// Poslední vložené ID
$newId = Db::lastInsertId();

// Transakce — při výjimce automatický rollback
Db::transaction(function() {
    Db::execute('INSERT INTO orders (user_id) VALUES (%i)', $userId);
    Db::execute('UPDATE stock SET qty = qty - 1 WHERE id = %i', $productId);
});
```

### Placeholdery — validace a přetypování

Každý placeholder validuje vstup a přetypuje ho ještě před odesláním do PDO:

| Placeholder | Typ    | Validace                                              |
|-------------|--------|-------------------------------------------------------|
| `%i`        | `int`  | `filter_var(FILTER_VALIDATE_INT)` — výjimka pokud není číslo |
| `%s`        | `string` | `(string) $value` — vždy projde                    |
| `%f`        | `float` | `filter_var(FILTER_VALIDATE_FLOAT)` — výjimka pokud není číslo |
| `%b`        | `bool`  | přetypuje na `0` / `1`                              |
| `%?`        | mixed  | beze změny, bez validace                              |

Špatný typ vyhodí `\InvalidArgumentException` okamžitě — SQL se ani neodešle:

```php
Db::fetch('SELECT * FROM users WHERE id = %i', 'abc');
// InvalidArgumentException: Hodnota 'abc' není platné celé číslo (použij %i pro int).
```

### Použití v handleru

```php
use Axis\Database\Db;
use Axis\Exception\NotFoundException;

final class ProductIdGet implements HandlerInterface
{

   #[FromRoute]
   public int $id;

   public function handle(Request $request) :Response {
      $product = Db::fetch('SELECT * FROM products WHERE id = %i', $this->id);

      if($product === null){
         throw new NotFoundException('Produkt nenalezen.');
      }

      return Response::ok($product);
   }

}
```

### `Connection` — nízkoúrovňový PDO wrapper

Pokud potřebuješ přímý přístup k instanci (DI container, více databází):

```php
$secret = require __DIR__ . '/../config/secret.php';
$db = Axis\Database\Connection::fromConfig($secret);

// Raw PDO placeholders (bez validace)
$product = $db->fetch('SELECT * FROM products WHERE id = ?', [$id]);
```

### Migrace

Schéma databáze se spravuje SQL soubory v adresáři `migrations/`. Runner sleduje aplikované migrace v tabulce `_migrations`.

```bash
composer migrate          # aplikuje nové migrace
composer migrate:fresh    # smaže _migrations tabulku a spustí vše znovu
```

Soubory se aplikují **abecedně** — pojmenuj je s číselným prefixem:

```
migrations/
├── 001_auth.sql
├── 002_products.sql
└── ...
```

### Podporované databáze

| Driver | DSN formát |
|---|---|
| `mysql` | `mysql:host=...;port=...;dbname=...;charset=utf8mb4` |
| `pgsql` | `pgsql:host=...;port=...;dbname=...` |
| `sqlite` | `sqlite:/cesta/k/souboru.db` (host = cesta) |

---

## Integrace do existující aplikace

### Samostatné nasazení (doporučeno)

API skeleton běží jako samostatný projekt s vlastní doménou nebo subdoménou. Existující aplikace ho volá přes `ApiConnector`:

```php
$api = new Axis\Client\ApiConnector(
    baseUrl: 'https://api.example.com/api/v1',
    defaultHeaders: ['Authorization: Bearer ' . $token],
);
```

### Nasazení jako podadresář

Pokud API sdílí doménu s existující aplikací, skeleton umístěte jako podadresář document rootu (nebo symlink):

```
/var/www/main-app/          ← document root
├── .htaccess               ← hlavní .htaccess aplikace
├── index.php               ← main app entry point
└── _api/                   ← skeleton (podadresář nebo symlink)
    └── public/
        └── index.php
```

Upravte hlavní `.htaccess` — API pravidlo musí být **před** pravidlem main app:

```apache
RewriteEngine On

# API skeleton
RewriteCond %{REQUEST_URI} ^/api/
RewriteRule ^ _api/public/index.php [L,QSA]

# Main app
RewriteCond %{REQUEST_FILENAME} !-f
RewriteRule ^ index.php [L,QSA]
```

### InternalApiConnector — volání bez HTTP

Pokud aplikace sdílí composer autoloading se skeletonem (lokální path dependency nebo monorepo), lze volat handlery přímo v paměti bez HTTP requestu:

```json
// composer.json existující aplikace
"repositories": [
    {"type": "path", "url": "../_cr_api_skeleton"}
],
"require": {
    "crootcz/axis": "*"
}
```

Před prvním voláním inicializuj infrastrukturu přes `Bootstrap::init()` — nastaví Logger a Db připojení:

```php
require_once __DIR__ . '/vendor/autoload.php';

Axis\Bootstrap::init('/var/www/axis/config');

$api = new Axis\Client\InternalApiConnector(
    new Axis\Router('/var/www/axis/src/Api', 'api/v1'),
);

// Volání handleru přímo — žádný HTTP request
$product = $api->get('/api/v1/product/42');
$list    = $api->get('/api/v1/product/list', ['page' => 2]);
$api->post('/api/v1/auth/login', ['email' => 'a@b.cz', 'password' => 'heslo123']);
```

`Bootstrap::init()` vrátí načtený config pro případ, že ho konzument potřebuje:

```php
$config = Axis\Bootstrap::init('/var/www/axis/config');
// $config['api']['prefix'], $config['openapi']['title'], …
```

> `InternalApiConnector` nepotřebuje `public/index.php` ani web server — funguje čistě jako PHP volání. Middleware (auth, rate limit), validace a výjimky fungují identicky jako přes HTTP.

### Použití s vlastním query builderem (Dibi, Doctrine…)

Skeleton lze použít čistě jako **HTTP/routing vrstvu** bez vestavěného `Db`. Handlery pak používají libovolný query builder konzumentské aplikace.

```php
// Projekt používá Dibi — Db skeletu přeskočit
Axis\Bootstrap::init('/var/www/axis/config', initDb: false);

// Dibi inicializovat standardním způsobem konzumentské aplikace
dibi::connect([...]);

$api = new Axis\Client\InternalApiConnector(
    new Axis\Router('/var/www/axis/src/Api', 'api/v1'),
);
```

**Co to znamená pro handlery:** vestavěné auth endpointy (`/auth/login`, `/auth/logout`, `/auth/refresh`) používají `Db::fetch()` — při `initDb: false` je musíš přepsat na vlastní query builder, nebo je nepoužívat a implementovat vlastní auth. Vlastní handlery píšeš rovnou s Dibi/Doctrine od začátku.

Alternativně, pokud chceš Tracy panel nad PDO ale zachovat `Db::fetch()` API:

```php
$pdo = new PDO('mysql:host=localhost;dbname=app', 'user', 'pass');
// Přidej panel do Tracy — $pdo je sdílené
Debugger::getBar()->addPanel(new MyPdoPanel($pdo));

Axis\Bootstrap::init(
    '/var/www/axis/config',
    connection: Axis\Database\Connection::fromPdo($pdo),
);
```

---

## Vývoj

### Přidání nového endpointu

1. Vytvořte adresář: `src/Api/objednavky/`
2. Vytvořte handler: `ObjednavkyGet.php`
3. Implementujte `HandlerInterface`, deklarujte vstupy přes From* atributy

```php
<?php declare(strict_types=1);

namespace Axis\Api;

use Axis\Attribute\FromQuery;
use Axis\Contract\HandlerInterface;
use Axis\Http\Request;
use Axis\Http\Response;

final class ObjednavkyGet implements HandlerInterface
{

   #[FromQuery]
   public int $page = 1;

   public function handle(Request $request) :Response {
      return Response::ok(['page' => $this->page, 'items' => []]);
   }

}
```

Endpoint je okamžitě dostupný na `GET /api/v1/objednavky`.

### Testování

```bash
composer test
composer test:coverage   # HTML report do coverage/
```

### Statická analýza

```bash
composer stan
```

### Refaktoring (Rector)

```bash
composer rector          # náhled změn (dry-run)
composer rector:fix      # aplikuje změny
```

### Code style

```bash
composer cs        # kontrola
composer cs:fix    # oprava
```

### Kompletní check

```bash
composer check
```

---

## Struktura projektu

```
├── bin/
│   └── migrate.php            ← migration runner (composer migrate)
├── config/
│   ├── app.example.php        ← šablona: prefix, CORS (tracked v gitu)
│   ├── app.php                ← aktivní konfigurace (gitignored)
│   ├── secret.example.php     ← šablona: DB přihlašovací údaje (tracked v gitu)
│   └── secret.php             ← aktivní secrets (gitignored)
├── migrations/
│   └── 001_auth.sql           ← tabulky users + auth_tokens
├── public/
│   ├── index.php              ← entry point (exception handler, CORS, Router)
│   └── .htaccess
├── skeleton/
│   └── setup.php              ← post-create-project-cmd: zkopíruje config šablony
├── src/
│   ├── Api/                   ← handlery aplikace (export-ignored při require)
│   │   ├── auth/
│   │   │   ├── login/AuthLoginPost.php
│   │   │   ├── logout/AuthLogoutPost.php
│   │   │   └── refresh/AuthRefreshPost.php
│   │   ├── health/
│   │   │   └── HealthGet.php          ← GET /health (liveness probe, bez auth)
│   │   ├── openapi/
│   │   │   └── OpenapiGet.php         ← GET /openapi (jen v APP_ENV=dev)
│   │   └── product/
│   │       ├── list/ProductListGet.php
│   │       └── __id/ProductIdGet.php
│   ├── Auth/
│   │   ├── TokenService.php           ← issue / revokeByAccess / findByRefresh
│   │   └── TokenPair.php              ← readonly VO: accessToken / refreshToken / expiresIn
│   ├── Attribute/
│   │   ├── FromBody.php
│   │   ├── FromHeader.php             ← binding z HTTP hlaviček
│   │   ├── FromQuery.php
│   │   ├── FromRoute.php
│   │   ├── Log.php                    ← request logging (method/path/status/duration)
│   │   ├── Middleware.php
│   │   └── Validate.php               ← formátová validace (min/max/email/pattern)
│   ├── Exception/
│   │   ├── HttpException.php          ← abstraktní základ
│   │   ├── NotFoundException.php      ← 404 NOT_FOUND
│   │   ├── UnauthorizedException.php  ← 401 UNAUTHORIZED
│   │   ├── ForbiddenException.php     ← 403 FORBIDDEN
│   │   ├── ConflictException.php      ← 409 CONFLICT
│   │   └── AuthException.php          ← 401 s vlastním error code (INVALID_CREDENTIALS, INVALID_TOKEN, …)
│   ├── Client/
│   │   ├── ApiConnector.php           ← HTTP klient (curl)
│   │   ├── ApiException.php           ← sdílená výjimka
│   │   └── InternalApiConnector.php   ← přímé volání handlerů (bez HTTP)
│   ├── Contract/
│   │   ├── HandlerInterface.php
│   │   ├── MiddlewareInterface.php
│   │   └── HttpClientInterface.php    ← společné rozhraní ApiConnector + InternalApiConnector
│   ├── Http/
│   │   ├── PagedList.php              ← stránkovaný seznam (items + pagination + filters)
│   │   ├── PaginationMeta.php         ← page/perPage/total/totalPages
│   │   ├── Request.php                ← superglobals + constructor injection
│   │   └── Response.php               ← ok() / listing() / error() / withAudit()
│   ├── Resource/
│   │   └── Product/
│   │       └── ProductItem.php        ← ukázka ResourceItemInterface implementace
│   ├── Middleware/
│   │   ├── AuthMiddleware.php         ← Bearer token ověření (DB lookup)
│   │   └── RateLimitMiddleware.php    ← sliding window rate limiter (file-based)
│   ├── Database/
│   │   ├── Db.php                     ← statická fasáda s dibi-style placeholdery
│   │   ├── Connection.php             ← PDO wrapper (lazy connect, transakce)
│   │   └── DatabaseConfig.php         ← value object pro DB konfiguraci
│   ├── OpenApi/
│   │   └── Generator.php              ← auto-generuje OpenAPI 3.0.3 spec z From* atributů
│   ├── HandlerResolver.php            ← binding + validace + coerce
│   └── Router.php
└── tests/
    ├── Fixtures/
    │   ├── QueryHandler.php
    │   └── RouteHandler.php
    ├── Integration/                   ← testy vyžadující MySQL (env DB_DSN)
    │   ├── DatabaseTestCase.php       ← základní třída s DB setupem
    │   ├── AuthMiddlewareTest.php
    │   └── TokenServiceTest.php
    ├── Middleware/
    │   ├── AuthMiddlewareTest.php     ← unit testy (bez DB)
    │   └── RateLimitMiddlewareTest.php
    ├── HandlerResolverTest.php
    └── RouterTest.php
```

### Co se stahuje v jaké variantě

| Adresář / soubor | `create-project` | `require` |
|---|:---:|:---:|
| `src/` (framework) | ano | ano |
| `src/Api/` (ukázkové handlery) | ano | ne |
| `config/app.example.php` | ano | ano |
| `public/` | ano | ne |
| `skeleton/` | ano | ne |
| `tests/` | ano | ne |
