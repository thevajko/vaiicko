# Prehľad tried Request a Response

Táto kapitola slúži ako prehľad metód, ktoré budete pri práci s frameworkom používať najčastejšie. Podrobný popis nájdete v PHPDoc komentároch
zdrojových kódov frameworku. Nemusíte ju čítať od začiatku do konca – vráťte sa k nej vždy, keď si nebudete istí názvom metódy alebo tým, čo
presne vracia.

## Žiadosť a odpoveď v HTTP

Celá komunikácia medzi prehliadačom a serverom prebieha podľa jednoduchého modelu: klient pošle __žiadosť__ (angl. _request_) a server na ňu
vráti __odpoveď__ (angl. _response_). Framework Vaííčko tento model kopíruje aj vo svojom návrhu: každá akcia kontroléra dostane žiadosť ako
objekt triedy `Request` a vráti odpoveď ako objekt triedy `Response`. Akcia je teda vlastne funkcia _žiadosť → odpoveď_.

Pozrite sa, ako vyzerá skutočná HTTP žiadosť pri odoslaní formulára a ktorými metódami sa k jej častiam dostanete:

```http
POST /?c=post&a=save&id=5 HTTP/1.1
Host: localhost
Content-Type: application/x-www-form-urlencoded
Accept: text/html
Cookie: PHPSESSID=k3j9f0a1...

_token=3f9a1c...&text=Ahoj+svet
```

| Časť žiadosti | Príklad | Metóda triedy `Request` |
|---|---|---|
| HTTP metóda | `POST` | `isPost()`, `isGet()`, `server('REQUEST_METHOD')` |
| Parametre v URL adrese | `c=post`, `a=save`, `id=5` | `getInt('id')`, `getString('q')`; surová hodnota `get('id')`, `value('id')` |
| Telo žiadosti (formulár) | `text=Ahoj svet` | `postString('text')`, `postInt('id')`; surová hodnota `post('text')`, `value('text')` (pole `_token` s CSRF tokenom kontroluje framework sám) |
| Telo žiadosti (JSON) | `{"text": "Ahoj svet"}` | `json()` |
| Hlavičky | `Accept: text/html` | `server('HTTP_ACCEPT')`, `wantsJson()`, `isJson()` |
| Cookies | `PHPSESSID=...` | `cookie('PHPSESSID')` |

Odpoveď má rovnakú štruktúru – stavový kód, hlavičky a telo. Rôzne triedy odpovedí sa líšia práve tým, čo do hlavičiek a tela zapíšu: `ViewResponse`
pošle HTML, `JsonResponse` dáta vo formáte JSON s hlavičkou `Content-Type: application/json`, `RedirectResponse` hlavičku `Location`
a `EmptyResponse` len stavový kód.

> __Prečo nepoužívať priamo `$_GET` a `$_POST`?__ Trieda `Request` údaje z týchto polí len prevezme, no prístup cez jej metódy má výhody: pri
> neexistujúcom kľúči dostanete `null` namiesto varovania PHP, kód je čitateľnejší (`$request->postString('text')`), typ hodnoty sa overí a akcia dostane všetky vstupy
> pekne na jednom mieste ako parameter. Podobne odpovede: namiesto volaní `echo`, `header()` a `http_response_code()` roztrúsených v kóde
> akcia vráti jeden objekt, ktorý framework odošle až na konci.

## Request

Inštanciu triedy `Framework\Http\Request` dostane každá akcia kontroléra ako parameter `$request`. Obsahuje všetky údaje o žiadosti.

### Údaje zo žiadosti

| Metóda | Návratová hodnota |
|---|---|
| `getString($kľúč, $default = '')` | GET parameter ako text. Ak chýba, `$default`. Ak to nie je text (napr. pole z `?q[]=x`), chyba 400. |
| `postString($kľúč, $default = '')` | POST parameter ako text, inak rovnako ako `getString()`. |
| `getInt($kľúč, $default = null, $min = null, $max = null)` | GET parameter ako celé číslo. Ak chýba alebo je prázdny, `$default`. Ak to nie je celé číslo (`"abc"`, `"5abc"`, `"1.5"`, pole) alebo je mimo rozsahu `$min`..`$max`, chyba 400. |
| `postInt($kľúč, $default = null, $min = null, $max = null)` | POST parameter ako celé číslo, inak rovnako ako `getInt()`. |
| `value($kľúč)` | Hodnota parametra z POST, ak neexistuje, tak z GET. `null`, ak parameter neexistuje. |
| `hasValue($kľúč)` | `true`, ak parameter existuje v POST alebo GET. |
| `get($kľúč)` | Hodnota GET parametra (z URL adresy). Bez parametra vráti pole všetkých GET parametrov. |
| `post($kľúč)` | Hodnota POST parametra (z formulára). Bez parametra vráti pole všetkých POST parametrov. |
| `file($kľúč)` | Nahraný súbor ako `UploadedFile`, alebo `null`. Pri viacerých súboroch v jednom poli formulára (`name="photos[]" multiple`) pole objektov `UploadedFile`. Bez parametra vráti všetky nahrané súbory. Pozri [Nahrávanie súborov](21-Nahrávanie-súborov.md). |
| `cookie($kľúč)` | Hodnota cookie, alebo `null`. Pozri [Session a cookies](22-Session-a-cookies.md). |
| `json()` | Telo žiadosti dekódované z JSON (objekty ako `stdClass`). Pri neplatnom JSON vyhodí `JsonException`. |
| `server($kľúč)` | Hodnota z poľa `$_SERVER`, napr. `server('REQUEST_METHOD')`, `server('REQUEST_URI')`, `server('HTTP_USER_AGENT')`. |
| `getBaseUrl()` | Absolútna URL adresa vstupného skriptu, napr. `http://localhost/index.php` (pri HTTPS začína `https://`). Názov servera je z hlavičky `Host` od klienta; pre odkazy mimo aplikácie použite `$link->url(..., absolute: true)` s nastaveným `APP_URL`. |
| `refererPath()` | Adresa predchádzajúcej stránky (hlavička `Referer`) bez domény, napr. `/?c=post`, ak je z tejto aplikácie, inak `null`. |

### Informácie o žiadosti

| Metóda | Vráti `true`, ak |
|---|---|
| `isGet()` | žiadosť bola odoslaná metódou GET. |
| `isPost()` | žiadosť bola odoslaná metódou POST. |
| `isJson()` | telo žiadosti je vo formáte JSON (hlavička `Content-Type: application/json`, parametre ako `; charset=utf-8` sa ignorujú). |
| `wantsJson()` | klient chce odpoveď vo formáte JSON (hlavička `Accept` obsahuje `application/json`, aj v zozname, napr. `application/json, text/plain`). |
| `isHttps()` | žiadosť prišla cez šifrované spojenie HTTPS. |
| `isAjax()` | žiadosť obsahuje hlavičku `X-Requested-With: XMLHttpRequest` (posiela ju napr. knižnica jQuery, funkcia `fetch()` nie). |
| `isFetch()` | žiadosť odoslal skript (`fetch()`, `XMLHttpRequest`), nie navigácia v prehliadači (hlavička `Sec-Fetch-Dest: empty`, ktorú prehliadač posiela len pri HTTPS alebo na `localhost`). |

Zistenie inej HTTP metódy (PUT, DELETE, ...): `$request->server('REQUEST_METHOD') === 'DELETE'`.

> __Kedy `value()` a kedy `get()` / `post()`?__ Metóda `value()` je pohodlná, keď vám nezáleží na tom, odkiaľ hodnota prišla (napr. `id`, ktoré
> môže byť v odkaze aj v skrytom poli formulára). Ak však akcia mení dáta, je presnejšie čítať ich metódou `post()` – hodnota z URL adresy
> sa potom omylom nepoužije. Ak parameter s rovnakým názvom existuje v POST aj v GET, `value()` vráti hodnotu z POST.

> __Pozor!__ Všetky hodnoty z `get()`, `post()` a `value()` sú reťazce (alebo `null`, prípadne pole pri názvoch parametrov typu `tags[]`).
> Najskôr overte typ – metódy `getString()`, `postString()`, `getInt()` a `postInt()` nesprávny typ odmietnu chybou 400 –, potom formát
> a rozsah (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md)). Pretypovanie `(int)` vstup neoverí: `"5abc"` zmení na `5`, pole
> na `1`.

## Response

Každá akcia musí vrátiť inštanciu niektorého potomka triedy `Framework\Http\Responses\Response`:

| Trieda | Vytvorenie v kontroléri | Použitie |
|---|---|---|
| `ViewResponse` | `$this->html($dáta, $pohľad)` | HTML stránka vytvorená z pohľadu a rozloženia. |
| `JsonResponse` | `$this->json($dáta)` | Dáta vo formáte JSON (slovenské znaky sa neescapujú). Ak sa dáta nedajú zakódovať, napr. kvôli neplatnému UTF-8, vznikne chyba _500_. Modely vynechajú atribúty z `$hidden`. |
| `RedirectResponse` | `$this->redirect($url)`, `$this->redirectBack($url)`, `$this->redirectLocal($adresa, $url)`, `$this->redirectToIntended($url)` | Presmerovanie na inú URL adresu (stavový kód _302_). Cieľovú adresu vráti metóda `getRedirectUrl()`. |
| `EmptyResponse` | `new EmptyResponse()` | Prázdna odpoveď so stavovým kódom _204 No Content_. |

Metódy spoločné pre všetky odpovede:

| Metóda | Význam |
|---|---|
| `setStatusCode($kód)` | Nastaví HTTP stavový kód odpovede a vráti odpoveď, takže volania je možné reťaziť: `return $this->json($post)->setStatusCode(201);` |
| `setCookie($názov, $hodnota, $platnosť, $cesta, ...)` | Nastaví cookie (parametre ako PHP funkcia `setcookie()`). Namiesto platnosti môže tretí parameter obsahovať pole volieb (`expires`, `path`, `domain`, `secure`, `httponly`, `samesite`). Vráti `bool`, nie odpoveď. |

> __Poznámka:__ `RedirectResponse` štandardne používa stavový kód _302 Found_ (dočasné presmerovanie, ktoré si prehliadač nezapamätá). Ak chcete
> iný kód, napr. významovo presný _303 See Other_ po spracovaní formulára, nastavte ho: `return $this->redirect($this->url('post.index'))->setStatusCode(303);`

> __Poznámka:__ Chyby nevracajte ako odpoveď, ale vyhoďte výnimku `Framework\Http\HttpException` s HTTP stavovým kódom, napr.
> `throw new HttpException(404);`. Framework z nej vytvorí chybovú stránku alebo JSON (pozri [Ošetrovanie chýb](23-Ošetrovanie-chýb.md)).
> Pre známe kódy doplní štandardný text (napr. _Not Found_), vlastný text uvediete druhým parametrom: `throw new HttpException(404, 'Príspevok neexistuje');`.

## Pomocné metódy kontroléra

Trieda `Framework\Core\BaseController`, z ktorej dedia všetky kontroléry, poskytuje tieto metódy a atribúty:

| Metóda / atribút | Význam |
|---|---|
| `html($dáta = [], $pohľad = null)` | Vytvorí `ViewResponse`. Bez názvu pohľadu sa použije pohľad s názvom akcie. Pohľad iného kontroléra zadáte poľom, napr. `['Post', 'form']`. |
| `json($dáta)` | Vytvorí `JsonResponse`. |
| `redirect($url)` | Vytvorí `RedirectResponse`. |
| `redirectToIntended($url)` | Vytvorí `RedirectResponse` na stránku, ktorú chcel používateľ otvoriť pred presmerovaním na prihlásenie, inak na `$url`. Používa sa po prihlásení (pozri [Autentifikácia](25-Autentifikácia.md#návrat-na-pôvodnú-stránku-po-prihlásení)). |
| `redirectBack($url)` | Vytvorí `RedirectResponse` na predchádzajúcu stránku aplikácie (hlavička `Referer`), inak na `$url` (pozri [Presmerovanie akcie](10-Presmerovanie-akcie.md#presmerovanie-späť-a-na-adresu-od-používateľa)). |
| `redirectLocal($adresa, $url)` | Vytvorí `RedirectResponse` na `$adresa` od používateľa, ale len ak vedie do tejto aplikácie, inak na `$url` (ochrana pred _open redirect_). |
| `flash($typ, $text)` | Uloží jednorazovú správu pre používateľa, ktorú rozloženie zobrazí na ďalšej stránke, napr. `$this->flash('success', 'Uložené.')` pred presmerovaním (pozri [Session a cookies](22-Session-a-cookies.md#oznámenia-po-presmerovaní-flash-správy)). |
| `url($cieľ, $parametre = [], $absolútna = false, $pripojiťParametre = false)` | Vytvorí URL adresu akcie (pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md)). |
| `authorize($request, $akcia)` | Rozhoduje, či sa akcia môže vykonať (pozri [Autorizácia](26-Autorizácia.md)). Štandardne povolí akcie len prihláseným (`$this->user->isLoggedIn()`). |
| `requiresCsrfToken($akcia)` | Rozhoduje, či akcia vyžaduje CSRF token (pozri [Bezpečnosť](27-Bezpečnosť.md#zmena-dát-metódou-get-a-csrf)). Štandardne vráti `true`. |
| atribút `#[AllowedMethods('POST')]` | Nad akciou obmedzí povolené HTTP metódy, pri inej metóde framework vráti _405_ (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md#obmedzenie-http-metódy-akcie)). |
| `$this->user` | Aktuálny používateľ (`AppUser`): `isLoggedIn()`, `getName()`, `getIdentity()` a metódy identity. |
| `$this->app` | Inštancia aplikácie: `getSession()`, `getAuthenticator()`, `getRequest()`, `getLinkGenerator()`, `getCsrf()` a `getConfig()` (konfigurácia frameworku, napr. `$this->app->getConfig()->showSqlQuery`). |

Objekt `Framework\Http\Session`, ktorý vráti `$this->app->getSession()`, má metódy `get()`, `set()`, `pull()` (prečíta hodnotu a zo session
ju zmaže, vhodné napr. na jednorazové hlásenia), `hasKey()`, `remove()`, `clear()`, `destroy()` a `regenerateId()` (nový identifikátor session pri zachovaní údajov; framework ho volá sám po prihlásení). Pozri
[Session a cookies](22-Session-a-cookies.md).

## Premenné dostupné v pohľadoch

| Premenná | Typ | Význam |
|---|---|---|
| `$user` | `Framework\Auth\AppUser` | Aktuálny používateľ. |
| `$link` | `Framework\Support\LinkGenerator` | Vytváranie URL adries: `url()`, `asset()`. |
| `$csrf` | `Framework\Http\Csrf` | CSRF token: `field()` (skryté pole do každého formulára s `method="post"`), `meta()` (značka pre `fetch()` v rozložení), `token()`. |
| `$view` | `Framework\Support\View` | Nastavenie rozloženia: `setLayout()`. |
| ďalšie | podľa dát | Prvky poľa, ktoré kontrolér poslal metóde `html()`. |

V pohľadoch (aj v celej aplikácii) je dostupná funkcia `e($hodnota)`, ktorá ošetrí hodnotu na bezpečný výpis do HTML (pozri [Bezpečnosť](27-Bezpečnosť.md)).
