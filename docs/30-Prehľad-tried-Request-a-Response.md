# Prehľad API frameworku

Táto kapitola je __referenčná príručka__: prehľad tried a metód, ktoré budete pri práci s frameworkom používať, s ich skutočnými
signatúrami. Nemusíte ju čítať od začiatku do konca – vráťte sa k nej vždy, keď si nebudete istí názvom metódy, poradím parametrov alebo tým,
čo metóda vracia. Podrobný popis nájdete v PHPDoc komentároch zdrojových kódov frameworku (adresár `Framework`).

Názvy parametrov sú uvedené presne tak, ako sú v kóde (anglicky), pretože ich môžete použiť ako __pomenované argumenty__ (PHP 8), napr.
`$request->getInt('id', min: 1)` alebo `Post::getAll(orderBy: '`id` DESC', limit: 10)`. Pomenovaný argument s iným názvom skončí chybou.

Obsah:

- [Požiadavka a odpoveď v HTTP](#požiadavka-a-odpoveď-v-http)
- [Request](#request)
- [Response](#response)
- [Pomocné metódy kontroléra (BaseController)](#pomocné-metódy-kontroléra-basecontroller)
- [Model](#model)
- [Premenné dostupné v pohľadoch](#premenné-dostupné-v-pohľadoch)
- [AppUser, Session, Csrf, Flash](#appuser-session-csrf-flash)
- [UploadedFile](#uploadedfile)
- [Validator](#validator)
- [Paginator](#paginator)
- [HttpException a ďalšie triedy](#httpexception-a-ďalšie-triedy)
- [Konfigurácia (Config)](#konfigurácia-config)

## Požiadavka a odpoveď v HTTP

Celá komunikácia medzi prehliadačom a serverom prebieha podľa jednoduchého modelu: klient pošle __požiadavku__ (angl. _request_) a server
na ňu vráti __odpoveď__ (angl. _response_). Framework tento model kopíruje: každá akcia kontroléra dostane požiadavku ako objekt triedy
`Request` a vráti odpoveď ako objekt triedy `Response`. Akcia je teda vlastne funkcia _požiadavka → odpoveď_ (celý životný cyklus
požiadavky opisuje kapitola [Architektúra frameworku](04-Architektúra-frameworku.md)).

Skutočná HTTP požiadavka pri odoslaní formulára a metódy, ktorými sa k jej častiam dostanete:

```http
POST /?c=post&a=save HTTP/1.1
Host: localhost
Content-Type: application/x-www-form-urlencoded
Accept: text/html
Cookie: PHPSESSID=k3j9f0a1...

_token=3f9a1c...&id=5&title=Ahoj&text=Ahoj+svet
```

| Časť požiadavky | Príklad | Metóda triedy `Request` |
|---|---|---|
| HTTP metóda | `POST` | `isPost()`, `isGet()`, `server('REQUEST_METHOD')` |
| Parametre v URL adrese | `c=post`, `a=save` | `getInt()`, `getString()` |
| Telo požiadavky (formulár) | `id=5`, `title=Ahoj` | `postInt()`, `postString()`, celý formulár `post()` (pole `_token` kontroluje framework sám) |
| Telo požiadavky (JSON) | `{"title": "Ahoj"}` | `json()`, surové telo `body()` |
| Hlavičky | `Accept: text/html` | `server('HTTP_ACCEPT')`, `wantsJson()`, `isJson()` |
| Cookies | `PHPSESSID=...` | `cookie('PHPSESSID')` |

## Request

Inštanciu triedy `Framework\Http\Request` dostane každá akcia ako parameter `$request` (v kontroléri je dostupná aj cez
`$this->app->getRequest()`).

### Čítanie parametrov (odporúčané)

Tieto metódy hodnotu rovno overia: nesprávny typ alebo rozsah ukončí požiadavku chybou _400 Bad Request_. Nimi čítajte všetky jednotlivé
parametre.

| Metóda | Vráti |
|---|---|
| `getString(string $key, string $default = ''): string` | GET parameter (z URL) ako text. Ak chýba, `$default`. Ak to nie je text (napr. pole z `?q[]=x`), chyba 400. Hodnotu neorezáva ani inak neoveruje. |
| `postString(string $key, string $default = ''): string` | POST parameter (z formulára) ako text, inak rovnako ako `getString()`. |
| `getInt(string $key, ?int $default = null, ?int $min = null, ?int $max = null): ?int` | GET parameter ako celé číslo. Ak chýba alebo je prázdny, `$default`. Ak to nie je celé číslo (`"abc"`, `"5abc"`, `"1.5"`, pole) alebo je mimo rozsahu `$min`..`$max`, chyba 400. Typicky `getInt('id', min: 1)`. |
| `postInt(string $key, ?int $default = null, ?int $min = null, ?int $max = null): ?int` | POST parameter ako celé číslo, inak rovnako ako `getInt()`. |
| `post(?string $key = null): mixed` | Bez parametra __pole všetkých POST parametrov__ – na odovzdanie celého formulára metóde `fill()` modelu alebo validátoru. S kľúčom surová hodnota (reťazec, pole alebo `null`). |
| `get(?string $key = null): mixed` | Bez parametra pole všetkých GET parametrov, s kľúčom surová hodnota (reťazec, pole alebo `null`). |
| `file(?string $key = null): UploadedFile\|array\|null` | Nahraný súbor ako `UploadedFile`, alebo `null`. Pri viacerých súboroch v jednom poli (`name="photos[]" multiple`) pole objektov `UploadedFile`. Bez parametra všetky nahrané súbory. Pozri [Nahrávanie súborov](21-Nahrávanie-súborov.md). |
| `json(): mixed` | Telo požiadavky dekódované z JSON (objekty ako `stdClass`). Pri neplatnom JSON vyhodí `JsonException`. Dá sa volať opakovane. |
| `body(): string` | Surové telo požiadavky (prázdny reťazec, ak žiadne nie je). |
| `cookie(?string $key = null): mixed` | Hodnota cookie, alebo `null`. Bez parametra pole všetkých cookies. Pozri [Session a cookies](22-Session-a-cookies.md). |
| `server(?string $key = null): mixed` | Hodnota z poľa `$_SERVER`, napr. `server('REQUEST_METHOD')`, `server('REQUEST_URI')`, `server('HTTP_USER_AGENT')`. |
| `hasValue(string $key): bool` | `true`, ak parameter existuje v POST alebo GET (a nie je `null`). |
| `value(string $key): mixed` | Surová hodnota z POST, ak neexistuje, z GET. Neodporúča sa: pri akciách meniacich dáta by sa omylom použila hodnota z URL. |

> __Pozor!__ Surové hodnoty z `get()`, `post()` a `value()` sú reťazce, `null` alebo pole (pri názvoch typu `tags[]`). Pretypovanie `(int)`
> vstup neoverí: `"5abc"` zmení na `5`, pole na `1`. Jednotlivé parametre preto čítajte metódami `getInt()`, `postString()` a pod.
> a formát a rozsah overte validátorom (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md)).

### Informácie o požiadavke

| Metóda | Vráti `true`, ak |
|---|---|
| `isGet(): bool` | požiadavka bola odoslaná metódou GET. |
| `isPost(): bool` | požiadavka bola odoslaná metódou POST. |
| `isJson(): bool` | telo požiadavky je vo formáte JSON (hlavička `Content-Type: application/json`, parametre ako `; charset=utf-8` sa ignorujú). |
| `wantsJson(): bool` | klient chce odpoveď vo formáte JSON (hlavička `Accept` obsahuje `application/json`, aj v zozname). Podľa nej framework posiela chyby ako JSON. |
| `isHttps(): bool` | požiadavka prišla cez HTTPS (premenná `HTTPS`, `REQUEST_SCHEME` alebo port 443). |
| `isAjax(): bool` | požiadavka obsahuje hlavičku `X-Requested-With: XMLHttpRequest` (posiela ju napr. jQuery, funkcia `fetch()` nie). |
| `isFetch(): bool` | požiadavku odoslal skript (`fetch()`, `XMLHttpRequest`), nie navigácia (hlavička `Sec-Fetch-Dest: empty`, ktorú prehliadač posiela len pri HTTPS alebo na `localhost`). |

Ďalšie metódy:

| Metóda | Vráti |
|---|---|
| `getBaseUrl(): string` | Absolútna URL adresa vstupného skriptu, napr. `http://localhost/index.php`. Názov servera je z hlavičky `Host` od klienta; pre odkazy mimo aplikácie použite `$link->url(..., absolute: true)` s nastaveným `APP_URL`. |
| `refererPath(): ?string` | Adresa predchádzajúcej stránky (hlavička `Referer`) bez domény, napr. `/?c=post`, ak je z tejto aplikácie, inak `null`. |

Iná HTTP metóda (PUT, DELETE, ...): `$request->server('REQUEST_METHOD') === 'DELETE'`. Obmedzenie metód akcie však riešte atribútom
`#[AllowedMethods(...)]` (pozri nižšie).

## Response

Každá akcia musí vrátiť inštanciu niektorého potomka triedy `Framework\Http\Responses\Response` (a deklarovať návratový typ `Response`,
inak to nie je akcia):

| Trieda | Vytvorenie v kontroléri | Použitie |
|---|---|---|
| `ViewResponse` | `$this->html($data, $viewName)` | HTML stránka vytvorená z pohľadu a rozloženia. Posiela aj hlavičku _Content-Security-Policy_. |
| `JsonResponse` | `$this->json($data)` | Dáta vo formáte JSON (`Content-Type: application/json; charset=utf-8`, slovenské znaky sa neescapujú). Ak sa dáta nedajú zakódovať (napr. neplatné UTF-8), vznikne chyba _500_. |
| `RedirectResponse` | `$this->redirect($url)` a ďalšie (pozri nižšie) | Presmerovanie (hlavička `Location`, stavový kód _302_). Cieľovú adresu vráti `getRedirectUrl(): string`. |
| `EmptyResponse` | `new EmptyResponse()` | Prázdna odpoveď so stavovým kódom _204 No Content_. |

Metódy spoločné pre všetky odpovede:

| Metóda | Význam |
|---|---|
| `setStatusCode(int $statusCode): Response` | Nastaví HTTP stavový kód a vráti odpoveď, takže volania je možné reťaziť: `return $this->json($data)->setStatusCode(201);` |
| `setCookie(string $name, string $value = "", int\|array $expires_or_options = 0, string $path = "", string $domain = "", bool $secure = false, bool $httponly = false): bool` | Zavolá PHP funkciu `setcookie()` __hneď__ – hlavička `Set-Cookie` sa nepripojí k tejto odpovedi, ale pošle sa s ktoroukoľvek odpoveďou, ktorú akcia vráti. Vráti `bool` (nie odpoveď), preto sa nedá reťaziť. Tretí parameter môže byť pole volieb (`expires`, `path`, `domain`, `secure`, `httponly`, `samesite`), zvyšné parametre sa potom ignorujú. |

Každá odpoveď posiela aj hlavičky `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN` a
`Referrer-Policy: strict-origin-when-cross-origin`. Ak akcia niečo vypíše (`echo`), odoslanie odpovede skončí chybou _500_.

> __Poznámka:__ Chyby nevracajte ako odpoveď, ale vyhoďte výnimku `Framework\Http\HttpException` so stavovým kódom, napr.
> `throw new HttpException(404);`, alebo použite `abortUnless()`. Framework z nej vytvorí chybovú stránku alebo JSON (pozri
> [Ošetrovanie chýb](23-Ošetrovanie-chýb.md)).

## Pomocné metódy kontroléra (BaseController)

Trieda `Framework\Core\BaseController`, z ktorej dedia všetky kontroléry:

| Metóda | Význam |
|---|---|
| `html(array $data = [], string\|array\|null $viewName = null): ViewResponse` | Vytvorí `ViewResponse`. Bez názvu pohľadu sa použije pohľad s názvom akcie (`App/Views/<Kontrolér>/<akcia>.view.php`), reťazec je pohľad aktuálneho kontroléra (`'form'`), pole `['Post', 'form']` pohľad iného kontroléra. Kľúče v `$data` nesmú byť vyhradené názvy (`user`, `link`, `csrf`, `flash`, `view`, `contentHTML`, `this`), inak výnimka `LogicException`. |
| `json(mixed $data): JsonResponse` | Vytvorí `JsonResponse`. |
| `redirect(string $redirectUrl): RedirectResponse` | Presmeruje na adresu, typicky `$this->redirect($this->url('post.index'))`. |
| `redirectBack(string $defaultUrl): RedirectResponse` | Presmeruje na predchádzajúcu stránku aplikácie (hlavička `Referer`), ak je neznáma alebo z iného webu, na `$defaultUrl`. |
| `redirectLocal(mixed $url, string $defaultUrl): RedirectResponse` | Presmeruje na adresu od používateľa (napr. parameter `back`), ale len ak vedie do tejto aplikácie, inak na `$defaultUrl` (ochrana pred _open redirect_). |
| `redirectToIntended(string $defaultUrl): RedirectResponse` | Presmeruje na stránku, ktorú chcel používateľ otvoriť pred presmerovaním na prihlásenie, inak na `$defaultUrl`. Používa sa po prihlásení (pozri [Autentifikácia](25-Autentifikácia.md#návrat-na-pôvodnú-stránku-po-prihlásení)). |
| `url(string\|array $destination, array $parameters = [], bool $absolute = false, bool $appendParameters = false): string` | Vytvorí URL adresu akcie, rovnako ako `$link->url()` (pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md)). |
| `flash(string $type, string $message): void` | Uloží jednorazovú správu (typ `'success'`, `'danger'`, `'warning'`, `'info'`), ktorú rozloženie zobrazí na ďalšej stránke. Typicky pred presmerovaním. |
| `abortUnless(bool $condition, int $statusCode = 403, ?string $message = null): void` | Ak podmienka neplatí, ukončí akciu výnimkou `HttpException`. Typicky kontrola vlastníka: `$this->abortUnless($post->getUserId() === $this->user->getId());` |
| `authorize(Request $request, string $action): bool` | Rozhoduje, či sa akcia môže vykonať; volá sa pred každou akciou. Predvolene `$this->user->isLoggedIn()`. Prekrývate ju (pozri [Autorizácia](26-Autorizácia.md)). |
| `requiresCsrfToken(string $action): bool` | Rozhoduje, či akcia vyžaduje CSRF token. Predvolene `true`. Prekryte ju len pre akcie volané inými službami (pozri [Tvorba Web API](28-Tvorba-Web-API.md)). |
| `index(Request $request): Response` | Abstraktná – každý kontrolér musí mať akciu `index`. |
| `getName(): string`, `getClassName(): string` | Názov kontroléra bez prípony `Controller` (napr. `Post`), resp. krátky názov triedy. |

Vlastnosti a atribút:

| Vlastnosť / atribút | Význam |
|---|---|
| `$this->user` | Aktuálny používateľ (`AppUser`, pozri nižšie). |
| `$this->app` | Inštancia aplikácie (`Framework\Core\App`): `getRequest()`, `getSession()`, `getCsrf()`, `getFlash()`, `getAuthenticator()`, `getAppUser()`, `getLinkGenerator()`, `getRouter()`, `getConfig()` (konfigurácia, napr. `$this->app->getConfig()->sessionIdleTimeout`). |
| `#[AllowedMethods('POST')]` | Atribút nad akciou obmedzí povolené HTTP metódy (napr. `'GET', 'POST'`), pri inej metóde framework vráti _405_. Povolenie `GET` povolí aj `HEAD`. Vyžaduje riadok `use Framework\Http\AllowedMethods;`, bez neho framework skončí chybou (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md)). |

## Model

Trieda `Framework\Core\Model`, z ktorej dedia všetky modely (pozri [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md)). Vlastnosti
modelu, ktoré zodpovedajú stĺpcom tabuľky, musia byť `protected` (alebo `public`), súkromná vlastnosť je chyba.

### Statické metódy (čítanie z databázy)

| Metóda | Význam |
|---|---|
| `getAll(?string $whereClause = null, array $whereParams = [], ?string $orderBy = null, ?int $limit = null, ?int $offset = null): array` | Pole modelov. Podmienka s parametrami `?`, napr. `Post::getAll('`userId` = ?', [$id], orderBy: '`createdAt` DESC', limit: 10)`. `$orderBy` smie obsahovať len stĺpce tabuľky s `ASC`/`DESC` oddelené čiarkou alebo `RAND()`, inak výnimka. |
| `getOne(mixed $id): ?static` | Model podľa primárneho kľúča, alebo `null` (aj pre `$id === null`). |
| `getOneOrFail(mixed $id): static` | Model podľa primárneho kľúča. Ak neexistuje (alebo `$id` je `null`), vyhodí `ModelNotFoundException`, ktorú framework zmení na chybu _404_. Typicky `Post::getOneOrFail($request->getInt('id', min: 1))`. |
| `getCount(?string $whereClause = null, array $whereParams = []): int` | Počet záznamov, voliteľne s podmienkou. |
| `executeRawSQL(string $sql, array $bindParams = []): array` | Vykoná ľubovoľný SQL dopyt s parametrami (`?` alebo `:nazov`) a vráti pole asociatívnych polí. Parametre sa viažu podľa typu PHP, takže `LIMIT ?` s číslom funguje. Pozri [Zložitejšie SQL dopyty](18-Zložitejšie-SQL-dopyty.md). |

### Metódy inštancie

| Metóda | Význam |
|---|---|
| `fill(array $data, ?array $fields = null): array` | Nastaví vlastnosti z poľa (typicky `$request->post()`), len tie z `$fields` (alebo zo statickej `$fillable`). Hodnoty prevedie podľa typu vlastnosti, prázdne pole nastaví `null` pri `?int`/`?float`. Povolená vlastnosť typu `bool`, ktorá v dátach chýba (nezaškrtnutý checkbox), dostane `false`. Primárny kľúč nenastaví nikdy. Vráti názvy vlastností, ktorých hodnota nezodpovedala typu (tie nenastaví). Používajte len v akciách s `#[AllowedMethods('POST')]`. |
| `save(): void` | Nový model vloží (`INSERT`, stĺpce s `null` vynechá, aby databáza použila hodnoty `DEFAULT`, a načíta ich späť), načítaný model aktualizuje (`UPDATE`). Po vložení nastaví primárny kľúč. |
| `delete(): void` | Zmaže záznam. Ak už neexistuje, vyhodí `ModelNotFoundException` (→ _404_). Model, ktorý nebol uložený, nezmaže nič. |
| `getOneRelated(string $modelClass, ?string $refColumn = null): mixed` | Záznam, na ktorý model odkazuje cudzím kľúčom (vzťah N:1), napr. `$post->getOneRelated(User::class)` cez stĺpec `userId`. |
| `getAllRelated(string $modelClass, ?string $refColumn = null, ?string $where = null, array $whereParams = []): array` | Záznamy, ktoré odkazujú na tento model (vzťah 1:N), voliteľne s ďalšou podmienkou, napr. `$user->getAllRelated(Post::class, where: '`published` = ?', whereParams: [1])`. Pozri [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md). |
| `setFromRequest(Request $request, ?array $fields = null): array` | __Zastarané__ (od verzie 4). Obal nad `fill($request->post(), $fields)`, pri inej metóde ako POST chyba 405. V novom kóde používajte `fill()`. |
| `jsonSerialize(): array` | Volá ju `json_encode()` a `$this->json($model)`: pole vlastností zo zoznamu `$visible`. Bez neho chyba `LogicException` (pozri nižšie). |

### Statické vlastnosti a konštanty (nastavenie v modeli)

| Deklarácia | Význam |
|---|---|
| `protected static ?string $tableName = null;` | Vlastný názov tabuľky (inak sa odvodí z názvu triedy: `Post` → `posts`). |
| `protected static ?string $primaryKey = null;` | Vlastný názov stĺpca primárneho kľúča (inak `id`). |
| `protected static array $columnsMap = [];` | Mapovanie stĺpec → vlastnosť, napr. `['created_at' => 'createdAt']`. |
| `protected static ?array $fillable = null;` | Zoznam vlastností, ktoré smie nastaviť `fill()`, ak mu nedáte `$fields`. Framework zoznam vyžaduje (`modelRequireFillable`). |
| `protected static ?array $visible = null;` | Zoznam jediných vlastností, ktoré sa dostanú do JSON. Framework ho vyžaduje (`modelRequireVisible`). |
| `protected static ?array $hidden = null;` | Ďalšie vlastnosti vynechané z JSON, platí len pri `modelRequireVisible: false`. |
| `Model::SENSITIVE_NAME_PATTERN` | Regulárny výraz `'/password\|passwd\|pwd\|heslo\|token\|secret\|hash\|api_?key\|private_?key/i'`: v ladiacom výpise SQL sa hodnoty takých parametrov maskujú. Pri `modelRequireVisible: false` sa vlastnosti s takým názvom nedostanú do JSON (okrem uvedených vo `$visible`). |

## Premenné dostupné v pohľadoch

Framework odovzdá každému pohľadu tieto premenné. Kontrolér ich názvy nesmie použiť vo svojich dátach. Pohľad nevidí `$this` ani nič iné
z kontroléra – len svoje dáta a tieto premenné.

| Premenná | Typ | Metódy a význam |
|---|---|---|
| `$user` | `Framework\Auth\AppUser` | Aktuálny používateľ: `isLoggedIn()`, `getId()`, `getName()`, `getIdentity()` a metódy identity (pozri nižšie). |
| `$link` | `Framework\Support\LinkGenerator` | `url(string\|array $destination, array $parameters = [], bool $absolute = false, bool $appendParameters = false): string` – adresa akcie, napr. `$link->url('post.edit', ['id' => 5])` → `?c=post&a=edit&id=5`. `asset(string $path, bool $absolute = false): string` – adresa súboru v `public`, napr. `$link->asset('css/styl.css')`. `isCurrent(string $destination): bool` – či ide o aktuálnu stránku (`'home.contact'`, `'post.*'`, `'edit'`), na zvýraznenie položky menu. |
| `$csrf` | `Framework\Http\Csrf` | `field(): string` – skryté pole s tokenom do každého formulára s `method="post"`. `meta(): string` – značka `<meta name="csrf-token">` do rozloženia (pre `fetch()`). `token(): string` – samotný token. |
| `$flash` | `Framework\Http\Flash` | Jednorazové správy: `pull()` vráti pole dvojíc `[typ, text]` a zmaže ich, `has()`. Vzorové rozloženia ich už zobrazujú. |
| `$view` | `Framework\Support\View` | `setLayout(?string $name): void` – iné rozloženie (`'auth'`), `null` = bez rozloženia. `setTitle(string $title): void` – titulok stránky. `getTitle(string $default = ''): string` – titulok (v rozložení). |
| `$contentHTML` | `string` | __Len v rozložení:__ HTML vykresleného pohľadu. Vypisuje sa bez `e()`: `<?= $contentHTML ?>`. |
| ďalšie | podľa dát | Prvky poľa, ktoré kontrolér poslal metóde `html()`, napr. `$posts`, `$errors`. |

Pohľad sa vykreslí skôr ako rozloženie, preto titulok nastavený v pohľade cez `$view->setTitle()` rozloženie už pozná. Rozloženie však
nedostane dáta z kontroléra. V pohľadoch (aj v celej aplikácii) je dostupná funkcia `e(mixed $value): string`, ktorá hodnotu ošetrí na
bezpečný výpis do HTML (`null` vypíše ako prázdny reťazec). Hodnotu prevádza na text, takže pole alebo objekt bez `__toString()` skončí
chybou – vypisujte jednotlivé hodnoty.

## AppUser, Session, Csrf, Flash

### AppUser (`$this->user`, `$user`)

| Metóda | Prihlásený | Neprihlásený |
|---|---|---|
| `isLoggedIn(): bool` | `true` | `false` |
| `getId(): mixed` | identifikátor (pri modeli `User` jeho `id`) | `null` |
| `getName(): ?string` | meno (pri modeli `User` login) | `null` |
| `getIdentity(): ?IIdentity` | objekt identity (model `User`) | `null` |
| iná metóda, napr. `isAdmin()` | prepošle sa identite | výnimka `BadMethodCallException` |

Ak identita volanú metódu nemá, `AppUser` vyhodí `BadMethodCallException` (_„Method ... does not exist on current identity.“_). Prihlásenie
a odhlásenie robí autentifikátor: `$this->app->getAuthenticator()->login($username, $password)` (vráti `bool`, pri príliš veľa pokusoch
vyhodí `TooManyLoginAttemptsException`) a `->logout()`. Pozri [Autentifikácia](25-Autentifikácia.md).

### Session (`$this->app->getSession()`)

Trieda `Framework\Http\Session` (pozri [Session a cookies](22-Session-a-cookies.md)):

| Metóda | Význam |
|---|---|
| `get(string $key, mixed $default = null): mixed` | Hodnota zo session, alebo `$default`. |
| `set(string $key, mixed $value): void` | Uloží hodnotu do session. |
| `pull(string $key, mixed $default = null): mixed` | Prečíta hodnotu a zo session ju zmaže (jednorazové hodnoty). |
| `hasKey(string $key): bool` | Či kľúč existuje (a nie je `null`). |
| `remove(string $key): void` | Zmaže hodnotu. |
| `clear(): bool` | Zmaže všetky údaje session (session zostane). |
| `regenerateId(): bool` | Nový identifikátor session pri zachovaní údajov (framework ho volá pri prihlásení a odhlásení). |
| `destroy(): bool` | Zruší celú session aj jej cookie. |
| `getExpiredData(): ?array` | Údaje session, ktorá v tejto požiadavke vypršala pre nečinnosť, inak `null`. |

### Csrf (`$csrf`, `$this->app->getCsrf()`)

`token(): string`, `field(): string`, `meta(): string` (pozri vyššie), `regenerate(): void` (zahodí token, nový vznikne pri ďalšom použití;
framework ho volá pri prihlásení a odhlásení), `isValid(Request $request): bool` (kontrolu robí framework sám),
`Csrf::isProtectedMethod(Request $request): bool` (či metóda požiadavky vyžaduje token – všetky okrem GET, HEAD, OPTIONS). Konštanty:
`Csrf::FIELD_NAME` (`'_token'`), `Csrf::HEADER_NAME` (`'X-CSRF-Token'`).

### Flash (`$flash`, `$this->app->getFlash()`)

`add(string $type, string $message): void` (v kontroléri skratka `$this->flash()`), `has(): bool`, `pull(): array` (pole dvojíc
`[typ, text]`, správy sa tým zmažú).

## UploadedFile

Trieda `Framework\Http\UploadedFile`, objekt vráti `$request->file('name')` (pozri [Nahrávanie súborov](21-Nahrávanie-súborov.md)):

| Metóda | Význam |
|---|---|
| `isOk(): bool` | Súbor bol nahraný bez chyby (pri nevybranom súbore `false`). |
| `getError(): int`, `getErrorMessage(): ?string` | Kód chyby PHP (`UPLOAD_ERR_...`) a jeho popis (anglicky), `null` bez chyby. |
| `getName(): string` | Pôvodný názov súboru od klienta – nikdy ho nepoužívajte ako názov na disku. |
| `getType(): string` | Typ MIME, ktorý poslal prehliadač (nedôveryhodný). |
| `getMimeType(): ?string` | Skutočný typ MIME zistený z obsahu súboru. |
| `getSize(): int`, `getFileTempPath(): string` | Veľkosť v bajtoch, dočasná cesta k súboru. |
| `validate(array $allowedTypes = self::IMAGE_TYPES, ?int $maxSize = null): ?string` | Overí nahratie, skutočný typ a veľkosť; vráti popis problému (anglicky) alebo `null`. |
| `storeSafely(string $directory, array $allowedTypes = self::IMAGE_TYPES, ?int $maxSize = null): string` | Overí súbor a uloží ho pod náhodným názvom s príponou podľa typu; vráti nový názov (ten uložte do databázy). Pri chybe `RuntimeException`. |
| `store(string $fileName): bool` | Presunie súbor bez kontroly pod zadaný názov – radšej použite `storeSafely()`. |
| `UploadedFile::IMAGE_TYPES` | Povolené typy obrázkov: `['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp']`. |

## Validator

Trieda `Framework\Support\Validator` overí hodnoty formulára a zbiera chyby pre jednotlivé polia (použitie v kapitole
[Spracovanie formulárov](20-Spracovanie-formulárov.md)):

```php
$validator = new Validator($request->post(), ['title' => 'Nadpis', 'price' => 'Cena']);
$validator->required('title')->maxLength('title', 100)->number('price', min: 0);
if ($validator->fails()) {
    $errors = $validator->errors();   // ['title' => ['Pole „Nadpis“ je povinné.'], ...]
}
```

Konštruktor: `new Validator(array $data, array $labels = [])` – `$labels` sú názvy polí v správach (inak sa použije názov poľa). Pravidlá
vracajú validátor, takže sa dajú reťaziť. Každé pravidlo má posledný voliteľný parameter `?string $message` s vlastnou správou (`%s` sa
nahradí názvom poľa). Pre každé pole sa zapamätá len __prvá__ chyba. Všetky pravidlá okrem `required()` a `check()` prejdú pri prázdnej
hodnote (nepovinné pole). Pole hodnôt (napr. `title[]=x`) je pre každé pravidlo chyba _„Pole „…“ má neplatnú hodnotu.“_

| Pravidlo | Hodnota musí | Predvolená správa |
|---|---|---|
| `required(string $field, ?string $message = null)` | byť vyplnená (nie len medzery) | Pole „%s“ je povinné. |
| `minLength(string $field, int $min, ?string $message = null)` | mať aspoň `$min` znakov (správne aj s diakritikou) | Pole „%s“ musí mať aspoň N znakov. |
| `maxLength(string $field, int $max, ?string $message = null)` | mať najviac `$max` znakov | Pole „%s“ môže mať najviac N znakov. |
| `integer(string $field, ?int $min = null, ?int $max = null, ?string $message = null)` | byť celé číslo, voliteľne v rozsahu | Pole „%s“ musí byť celé číslo [od … do … / aspoň … / najviac …]. |
| `number(string $field, int\|float\|null $min = null, int\|float\|null $max = null, ?string $message = null)` | byť číslo (desatinná bodka aj čiarka), voliteľne v rozsahu | Pole „%s“ musí byť číslo [rozsah]. |
| `email(string $field, ?string $message = null)` | byť e-mailová adresa | Pole „%s“ musí byť platná e-mailová adresa. |
| `url(string $field, ?string $message = null)` | byť adresa začínajúca `http://` alebo `https://` | Pole „%s“ musí byť webová adresa začínajúca http:// alebo https://. |
| `date(string $field, string $format = 'Y-m-d', ?string $message = null)` | byť platný dátum vo formáte (predvolene ako `<input type="date">`) | Pole „%s“ musí byť platný dátum. |
| `in(string $field, array $allowed, ?string $message = null)` | byť jedna z povolených hodnôt (porovnáva sa ako text), napr. možnosti `<select>` | Pole „%s“ obsahuje nepovolenú hodnotu. |
| `pattern(string $field, string $regex, ?string $message = null)` | zodpovedať regulárnemu výrazu | Pole „%s“ nemá správny formát. |
| `same(string $field, string $otherField, ?string $message = null)` | byť rovnaká ako hodnota iného poľa (potvrdenie hesla) | Pole „%s“ sa musí zhodovať s poľom „…“. |
| `check(string $field, bool $condition, string $message)` | – vlastné pravidlo: chyba, ak `$condition` je `false` (napr. jedinečnosť cez `User::getCount(...) === 0`); podmienka sa vyhodnotí vždy | (povinná) |
| `addError(string $field, string $message)` | – pridá chybu priamo (napr. chyba pri ukladaní) | – |
| `addInvalid(array $fields, ?string $message = null)` | – pridá chybu každému poľu zo zoznamu, ktorý vrátil `Model::fill()` (hodnota sa nezmestila do typu) | Pole „%s“ má neplatnú hodnotu. |

Výsledok: `fails(): bool`, `passes(): bool`, `errors(): array` (pole `pole => [správy]`). Validátor hodnoty nemení – prevod typov urobí
`fill()` modelu.

## Paginator

Trieda `Framework\Support\Paginator` vypočíta stránkovanie dlhého zoznamu (dáta nenačítava):

```php
$paginator = new Paginator(Post::getCount(), 10, $request->getInt('page', 1, min: 1));
$posts = Post::getAll(orderBy: '`createdAt` DESC', limit: $paginator->limit(), offset: $paginator->offset());
```

| Metóda | Význam |
|---|---|
| `__construct(int $total, int $perPage, ?int $page = 1)` | Počet všetkých záznamov, počet na stránku (aspoň 1), požadovaná stránka. Stránku mimo rozsahu zmení na najbližšiu existujúcu. |
| `page(): int`, `pageCount(): int`, `total(): int` | Aktuálna stránka (od 1), počet stránok (aspoň 1), počet záznamov. |
| `limit(): int`, `offset(): int` | Hodnoty pre `getAll(limit: ..., offset: ...)`. |
| `hasPrevious(): bool`, `hasNext(): bool` | Či existuje predchádzajúca / ďalšia stránka. |
| `pages(int $around = 2): array` | Čísla stránok na navigáciu: aktuálna a najviac `$around` na každú stranu, napr. `[3, 4, 5, 6, 7]`. |

Záznamy vždy zoraďte (`orderBy`), inak databáza nezaručí poradie a rovnaký záznam sa môže objaviť na dvoch stránkach.

## HttpException a ďalšie triedy

| Trieda / funkcia | Význam |
|---|---|
| `new HttpException(int $statusCode, ?string $message = null, ?Throwable $previous = null)` | Ukončí požiadavku chybou s HTTP kódom. Bez správy použije štandardný text (napr. _Not Found_). `HttpException::from(Throwable $exception, int $statusCode = 500)` zabalí inú výnimku (`ModelNotFoundException` na 404). |
| `Framework\Core\ModelNotFoundException` | Vyhodí ju `getOneOrFail()` a `delete()`; framework z nej urobí _404_. |
| `Framework\Auth\TooManyLoginAttemptsException` | Potomok `HttpException` (429) z `login()`, vlastnosť `retryAfter` (sekundy). |
| `Framework\Support\Env` | Premenné prostredia zo súboru `.env`: `Env::get(string $key, ?string $default = null): ?string`, `Env::getBool(string $key, bool $default = false): bool`, `Env::require(string $key): string` (chýbajúca premenná je chyba). |

## Konfigurácia (Config)

Konfiguráciu frameworku vytvára metóda `App\Configuration::framework()` ako objekt `Framework\Core\Config` s pomenovanými argumentmi. Všetky
parametre majú predvolené hodnoty, šablóna aplikácie však kvôli prehľadnosti uvádza takmer všetky:

| Parameter | Predvolená hodnota (`Config`) | Šablóna (`App/Configuration.php`) | Význam |
|---|---|---|---|
| `authClass` | `null` | `DbAuthenticator::class` | Trieda autentifikátora (`IAuthenticator`), `null` = bez prihlasovania. |
| `loginUrl` | `null` | `self::LOGIN_URL` (`'?c=auth&a=login'`) | Kam presmerovať neprihláseného používateľa; `null` = chyba 403. |
| `errorHandlerClass` | `ErrorHandler::class` | `ErrorHandler::class` | Trieda spracovania chýb (`IHandleError`). |
| `dbConventionsClass` | `DefaultConventions::class` | `DefaultConventions::class` | Pomenovanie tabuliek a stĺpcov (`IDbConvention`), alternatíva `SnakeConventions`. |
| `rootLayout` | `'root'` | `'root'` | Predvolené rozloženie `App/Views/Layouts/<názov>.layout.view.php`. |
| `showSqlQuery` | `false` | `false` | Výpis vykonaných SQL dopytov pod stránkou (len na ladenie). |
| `showExceptionDetails` | `false` | `$debug` (`APP_DEBUG` z `.env`) | Detaily chýb na chybovej stránke; na serveri musí byť vypnuté. |
| `modelRequireFillable` | `true` | `true` | `fill()` vyžaduje zoznam povolených polí. |
| `modelRequireVisible` | `true` | `true` | Model v JSON vyžaduje zoznam povolených vlastností `$visible`. |
| `csrfProtection` | `true` | `true` | Kontrola CSRF tokenu pri POST, PUT, PATCH, DELETE. |
| `contentSecurityPolicy` | `null` | pravidlá pre vlastné skripty, Bootstrap 5.3.2 a OpenStreetMap | Hlavička _Content-Security-Policy_ pri HTML odpovediach, `null` = žiadna. |
| `contentSecurityPolicyReportOnly` | `true` | `false` | `true` = CSP len hlási porušenia, `false` = vynucuje (pozri [Bezpečnosť](27-Bezpečnosť.md#content-security-policy)). |
| `controllerNamespace` | `'App\\Controllers'` | – | Menný priestor kontrolérov. |
| `viewsPath` | adresár `App/Views` | – | Adresár s pohľadmi. |
| `appUrl` | `null` | `Env::get('APP_URL') ?: null` | Verejná adresa aplikácie pre absolútne odkazy; `null` = z hlavičky `Host`. |
| `sessionIdleTimeout` | `3600` | `3600` | Odhlásenie po nečinnosti (sekundy), `0` = bez limitu. |
| `loginMaxAttempts` | `5` | `5` | Pokusy o prihlásenie na login + IP adresu, `0` = bez limitu. |
| `loginLockoutSeconds` | `300` | `300` | Časové okno pokusov a dĺžka blokovania (aspoň 1). |
| `loginMaxAttemptsPerIp` | `50` | `50` | Pokusy z jednej IP adresy na všetky účty, `0` = bez limitu. |
| `loginMaxAttemptsPerAccount` | `0` | `0` | Pokusy na jeden účet zo všetkých adries, `0` = vypnuté. |

Chybnú hodnotu (neexistujúcu triedu, záporný limit, neplatnú `appUrl`) ohlási konštruktor hneď pri štarte výnimkou `InvalidArgumentException`.
Vlastné nastavenia aplikácie (`APP_NAME`, `LOGIN_URL`, `UPLOAD_DIR`, `UPLOAD_URL`) sú konštanty triedy `App\Configuration`, heslá a iné tajné
údaje sú v súbore `.env` (`APP_DEBUG`, `APP_URL`, `DB_HOST`, `MARIADB_DATABASE`, `MARIADB_USER`, `MARIADB_PASSWORD`, `MARIADB_ROOT_PASSWORD`).
