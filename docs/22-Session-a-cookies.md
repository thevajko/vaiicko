# Session a cookies

Protokol HTTP je bezstavový, každá požiadavka je spracovaná samostatne a aplikácia si medzi požiadavkami nič nepamätá. Ak potrebujete uchovať nejaké
údaje o používateľovi medzi jednotlivými požiadavkami (napr. obsah nákupného košíka, oznámenie po presmerovaní, nastavenia), môžete použiť _session_
alebo _cookies_.

* __Session__ – údaje sú uložené na serveri, prehliadač má len identifikátor session (v cookie). Používateľ ich nemôže čítať ani meniť. Zaniknú po
  zatvorení prehliadača, po odhlásení alebo po čase nečinnosti.
* __Cookies__ – údaje sú uložené v prehliadači a posielajú sa na server s každou požiadavkou. Používateľ ich môže čítať aj meniť. Môžu mať dlhú platnosť.

V tejto kapitole sa dozviete:

- čo znamená, že HTTP je bezstavový protokol, a ako sa to obchádza,
- ako fungujú cookies a session „pod kapotou“,
- ako vo Vaííčku ukladať údaje do session a ako ich čítať,
- ako zobraziť jednorazové oznámenie po presmerovaní (flash správu),
- ako nastaviť, prečítať a zmazať cookie,
- kedy použiť session, kedy cookie a čo do nich nikdy neukladať.

## Prečo HTTP potrebuje pomoc

Každá HTTP požiadavka je pre server úplne nová. Server (a teda aj PHP skript) po odoslaní odpovede „zabudne“ všetko, čo počas požiadavky zistil –
všetky premenné, objekty aj načítané dáta zaniknú. Ak teda používateľ v jednej požiadavke pridá tovar do košíka a v ďalšej si otvorí stránku
košíka, server bez ďalšej pomoci nevie, že ide o toho istého človeka. Rovnako by nefungovalo ani prihlásenie – server by pri každej požiadavke
nevedel, kto ju poslal.

### Čo je cookie

Riešením je __cookie__ – malý kúsok textu, ktorý server pošle prehliadaču v hlavičke odpovede `Set-Cookie`. Prehliadač si ho uloží a pri
__každej ďalšej požiadavke__ na ten istý server ho automaticky pošle späť v hlavičke `Cookie`:

```http
HTTP/1.1 200 OK
Set-Cookie: theme=dark; Expires=Fri, 26 Oct 2027 10:00:00 GMT; Path=/
```

```http
GET /?c=home HTTP/1.1
Host: localhost
Cookie: theme=dark
```

Okrem názvu a hodnoty má cookie aj ďalšie vlastnosti, ktoré zodpovedajú parametrom metódy `setCookie()`:

| Vlastnosť | Význam |
|---|---|
| `expires` | Čas zániku (Unix timestamp). Hodnota `0` znamená, že cookie zanikne po zatvorení prehliadača. |
| `path` | Pre ktoré cesty na serveri sa cookie posiela. Hodnota `/` znamená celý web. |
| `domain` | Pre ktorú doménu (a jej subdomény) sa cookie posiela. |
| `secure` | Cookie sa pošle len cez šifrované spojenie HTTPS. |
| `httponly` | Cookie sa posiela len v HTTP požiadavkách, JavaScript na stránke ju nemôže prečítať. |
| `samesite` | Či sa cookie pošle aj pri požiadavke, ktorú vyvolala iná stránka: `Strict` (nikdy), `Lax` (len pri bežnej navigácii odkazom, nie pri odoslaní formulára metódou POST z cudzej stránky) alebo `None` (vždy, vyžaduje `secure`). Je to doplnková ochrana pred útokom CSRF (pozri [Bezpečnosť](27-Bezpečnosť.md)). |

### Čo je session

Cookie má dve nevýhody: používateľ ju môže ľubovoľne meniť a jej veľkosť je obmedzená (približne 4 KB). Preto sa údaje, ktorým musí aplikácia
dôverovať, ukladajú do __session__. Údaje session sú uložené __na serveri__ (v PHP štandardne v súbore) a prehliadač dostane len náhodný, ťažko
uhádnuteľný identifikátor session v cookie s názvom `PHPSESSID`. Pri každej požiadavke podľa neho PHP nájde a načíta správne údaje:

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant S as Server (PHP)
    participant F as Úložisko session
    P->>S: GET ?c=product (bez cookie)
    S->>F: vytvor session s ID "a3f9..."
    S-->>P: zoznam produktov + Set-Cookie: PHPSESSID=a3f9...
    P->>S: POST ?c=cart&a=addToCart (id=7), Cookie: PHPSESSID=a3f9...
    S->>F: načítaj session "a3f9...", ulož cart = [7 => 1]
    S-->>P: presmerovanie na ?c=cart
    P->>S: GET ?c=cart, Cookie: PHPSESSID=a3f9...
    S->>F: načítaj session "a3f9..."
    F-->>S: cart = [7 => 1]
    S-->>P: stránka s obsahom košíka
```

Používateľ teda vidí len identifikátor, nie samotné údaje, a nemôže ich zmeniť. Kto však identifikátor session získa (napr. odpočúvaním
nešifrovaného spojenia), môže sa za používateľa vydávať. Preto sa na verejnom serveri používa HTTPS (pozri [Bezpečnosť](27-Bezpečnosť.md)).

> __Tip:__ Cookies, ktoré má prehliadač uložené pre vašu aplikáciu, si môžete pozrieť vo vývojárskych nástrojoch (F12) na záložke _Application_
> (Chrome) alebo _Storage_ (Firefox). Nájdete tam aj cookie `PHPSESSID`. Skúste ju zmazať a obnoviť stránku – aplikácia vás „zabudne“
> (napr. sa odhlásite a košík bude prázdny).

## Session

Objekt na prácu so _session_ získate v kontroléri volaním `$this->app->getSession()`. Ponúka tieto metódy:

| Metóda | Význam |
|---|---|
| `set(string $key, mixed $value)` | Uloží hodnotu (aj pole). |
| `get(string $key, mixed $default = null)` | Vráti uloženú hodnotu, alebo `$default`, ak kľúč neexistuje. |
| `pull(string $key, mixed $default = null)` | Vráti uloženú hodnotu (alebo `$default`) a zároveň ju zo session odstráni. Hodí sa pre jednorazové údaje. |
| `hasKey(string $key)` | Zistí, či je hodnota uložená. |
| `remove(string $key)` | Odstráni hodnotu. |
| `clear()` | Odstráni všetky hodnoty, aj tie, ktoré používa framework (prihláseného používateľa, CSRF token). |
| `regenerateId()` | Vygeneruje nový identifikátor session a údaje v nej ponechá. Framework ho volá sám pri prihlásení a odhlásení (ochrana pred útokom _session fixation_, pozri [Bezpečnosť](27-Bezpečnosť.md)). |
| `destroy()` | Zruší celú session aj jej cookie. Framework ju sám nepoužíva. |

Cookie session (`PHPSESSID`) framework nastavuje ako `httponly` (JavaScript ju neprečíta) a so `samesite=Lax` (prehliadač ju nepošle pri požiadavke
POST z cudzej stránky). PHP navyše odmietne identifikátor session, ktorý nevygeneroval server. Cookie platí len pre adresár aplikácie
(napr. `/~student/projekt/public`), takže aplikácie v rôznych adresároch jedného servera nezdieľajú prihlásenie. Dva projekty spustené
naraz na `localhost` (napr. na rôznych portoch) však session zdieľajú, lebo cookie nezávisí od portu – ak sa vám pri prechode medzi
projektmi „prenáša“ prihlásenie, preto.

### Príklad: nákupný košík

Do košíka sa ukladajú identifikátory produktov a ich počet. Košík má fungovať aj pre neprihláseného návštevníka. Predvolená metóda
`authorize()` však pustí k akciám len prihláseného používateľa (neprihláseného presmeruje na prihlásenie), preto ju kontrolér musí prepísať.
Pridanie do košíka mení stav aplikácie, preto ho používateľ vykoná tlačidlom vo formulári s metódou POST a CSRF tokenom, nie odkazom
(podrobne v kapitole [Spracovanie formulárov](20-Spracovanie-formulárov.md#obmedzenie-http-metódy-akcie)):

```php
<form method="post" action="<?= $link->url('cart.addToCart') ?>">
    <?= $csrf->field() ?>
    <input type="hidden" name="id" value="<?= e($product->getId()) ?>">
    <button type="submit" class="btn btn-primary">Do košíka</button>
</form>
```

```php
<?php

namespace App\Controllers;

use Framework\Core\BaseController;
use Framework\Http\AllowedMethods;
use Framework\Http\Request;
use Framework\Http\Responses\Response;

class CartController extends BaseController
{
    // košík používa aj neprihlásený návštevník
    public function authorize(Request $request, string $action): bool
    {
        return true;
    }

    public function index(Request $request): Response
    {
        $cart = $this->app->getSession()->get('cart', []);   // [id produktu => počet kusov]
        return $this->html(['cart' => $cart]);
    }

    #[AllowedMethods('POST')]   // mení stav, preto len POST (GET nekontroluje CSRF token)
    public function addToCart(Request $request): Response
    {
        $productId = $request->postInt('id', min: 1);
        $this->abortUnless($productId !== null, 400);
        $session = $this->app->getSession();

        $cart = $session->get('cart', []);
        $cart[$productId] = ($cart[$productId] ?? 0) + 1;
        $session->set('cart', $cart);

        $this->flash('success', 'Produkt bol pridaný do košíka.');
        return $this->redirect($this->url('cart.index'));
    }
}
```

V košíku sú len identifikátory. Názvy a ceny produktov načítajte v akcii `index` z databázy, aby sa zobrazovali aktuálne údaje (a aby si
používateľ nemohol cenu nijako zmeniť).

> __Pozor!__ V pohľadoch _session_ dostupná nie je. Údaje, ktoré potrebujete zobraziť, načítajte v kontroléri a pošlite ich do pohľadu.

> __Pozor!__ Pri odhlásení framework zo session zmaže __všetky__ údaje (aj obsah košíka) a vygeneruje nový identifikátor session aj nový
> CSRF token. Samotná session zostane, takže flash správa „Boli ste odhlásení.“ sa na ďalšej stránke zobrazí.

### Vypršanie session

Údaje session sú uložené na serveri, kým ich PHP nezmaže. Framework navyše sleduje čas poslednej požiadavky: ak používateľ dlhšie ako hodinu
nič neurobí, framework pri jeho ďalšej požiadavke všetky údaje session zahodí (používateľ bude odhlásený a napr. jeho košík bude prázdny)
a vygeneruje nový identifikátor session. Prihlásenému používateľovi zároveň zobrazí flash správu „Boli ste odhlásení po 60 minútach
nečinnosti. Prihláste sa znova.“ Čas v sekundách nastavíte parametrom `sessionIdleTimeout` v `App\Configuration::framework()`, hodnota `0`
limit vypne.

Spolu so session sa zahodí aj CSRF token. Čo sa stane s formulárom, ktorý bol otvorený pred vypršaním, vysvetľuje kapitola
[Spracovanie formulárov](20-Spracovanie-formulárov.md#kedy-token-prestane-platiť).

### Čo si v session ukladá framework

Session nepoužíva len vaša aplikácia, ale aj framework. Ukladá do nej najmä:

- __čas poslednej požiadavky__ – pod kľúčom `Session::LAST_ACTIVITY_KEY`, kvôli vypršaniu session pri nečinnosti,
- __identifikátor prihláseného používateľa__ (nie celý objekt) – pod kľúčom z konštanty
  `Framework\Auth\SessionAuthenticator::IDENTITY_SESSION_KEY` (pozri [Autentifikácia](25-Autentifikácia.md)),
- __CSRF token__ – náhodný reťazec, ktorý framework vkladá do formulárov (`<?= $csrf->field() ?>`) a pri každej požiadavke POST ho porovnáva
  s hodnotou v session (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md#csrf-token-vo-formulári)),
- __flash správy__, kým sa nezobrazia,
- __adresu stránky__, ktorú chcel neprihlásený používateľ otvoriť, aby ho po prihlásení mohol na ňu vrátiť (pozri
  [Autentifikácia](25-Autentifikácia.md)).

Po úspešnom prihlásení framework vygeneruje __nový identifikátor session__ (metóda `regenerateId()`) aj __nový CSRF token__. Údaje uložené
v session (napr. košík) sa pritom zachovajú. Kľúče, ktoré používa framework (začínajú `fw.` alebo `__`), nepoužívajte na iné účely a nemažte ich;
metódu `clear()` preto používajte opatrne – zmaže aj ich.

## Oznámenia po presmerovaní (flash správy)

Po uložení formulára sa používateľ presmeruje na inú stránku (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md#postredirectget-a-flash-správy)).
Ak mu tam chcete zobraziť správu „Príspevok bol uložený.“, musíte ju preniesť do ďalšej požiadavky – presmerovanie je nová požiadavka a premenné
z predchádzajúcej zanikli. Správa sa preto uloží do _session_ a stránka, ktorá ju zobrazí, ju zo session hneď odstráni, aby sa zobrazila len raz.
Takejto správe sa hovorí _flash správa_.

Framework na to má metódu `flash()` kontroléra. Prvý parameter je typ správy (`success`, `danger`, `warning` alebo `info`, zodpovedajú triedam
_alert_ v Bootstrape), druhý jej text:

```php
        $this->flash('success', 'Príspevok bol uložený.');
        return $this->redirect($this->url('post.index'));
```

Cieľová akcia nemusí robiť nič. Správy zobrazujú obe rozloženia šablóny (`root` aj `auth`) pomocou premennej `$flash`, ktorá je dostupná vo
všetkých pohľadoch a rozloženiach (objekt triedy `Framework\Http\Flash`):

```php
<?php foreach ($flash->pull() as [$type, $message]) : ?>
    <div class="alert alert-<?= e($type) ?>" role="alert"><?= e($message) ?></div>
<?php endforeach ?>
```

Metóda `pull()` vráti všetky uložené správy a zároveň ich zo session odstráni. Správa teda zostane v session dovtedy, kým ju nejaká stránka
naozaj zobrazí – nestratí sa ani vtedy, ak medzitým prebehne iná požiadavka (napr. volanie `fetch()`). Metóda `has()` zistí, či nejaká správa
čaká na zobrazenie. Flash správa funguje aj po odhlásení (pozri akciu `AuthController::logout`).

> __Poznámka:__ Takto jednoducho by ste si flash správy vedeli naprogramovať aj sami: pred presmerovaním správu uložte metódou
> `$this->app->getSession()->set('message', 'Príspevok bol uložený.')` a v cieľovej akcii ju prečítajte a zmažte metódou
> `$this->app->getSession()->pull('message')`. Trieda `Flash` robí presne to, len umožňuje uložiť viac správ rôznych typov.

## Cookies

Hodnotu cookie prečítate metódou `$request->cookie('názov')` (vráti `null`, ak cookie neexistuje). Cookie nastavíte metódou `setCookie()`, ktorú
majú všetky odpovede (trieda `Response`). Jej parametre sú rovnaké ako pri PHP funkcii [setcookie()](https://www.php.net/manual/en/function.setcookie.php):
`setCookie(string $name, string $value = "", int|array $expires_or_options = 0, string $path = "", string $domain = "", bool $secure = false,
bool $httponly = false): bool`.

Metóda __hneď__ zavolá PHP funkciu `setcookie()` – hlavička `Set-Cookie` sa teda nastaví v okamihu volania a odošle sa s odpoveďou, ktorú akcia
vráti (nezávisle od toho, na ktorom objekte odpovede ste metódu zavolali). Vracia `bool` (či sa hlavičku podarilo nastaviť), nie objekt odpovede,
takže sa nedá reťaziť ako `setStatusCode()`. Volajte ju preto samostatným príkazom:

```php
    #[AllowedMethods('POST')] // zmena nastavenia, preto formulár s CSRF tokenom, nie odkaz
    public function setTheme(Request $request): Response
    {
        $theme = $request->postString('theme') === 'dark' ? 'dark' : 'light';

        $response = $this->redirect($this->url('home.index'));
        $response->setCookie('theme', $theme, time() + 365 * 24 * 60 * 60, '/'); // platnosť 1 rok
        return $response;
    }

    public function index(Request $request): Response
    {
        // cookie posiela prehliadač, používateľ ju môže zmeniť na čokoľvek – do pohľadu pustíme len povolenú hodnotu
        return $this->html(['theme' => $request->cookie('theme') === 'dark' ? 'dark' : 'light']);
    }
```

(Kontrolér potrebuje riadok `use Framework\Http\AllowedMethods;`.) Cookie zmažete tak, že ju nastavíte s časom platnosti v minulosti, napr.
`$response->setCookie('theme', '', time() - 3600, '/');`.

### Nastavenie cookie pomocou poľa volieb

Namiesto dlhého zoznamu parametrov môžete ako tretí parameter odovzdať __pole volieb__ s kľúčmi `expires`, `path`, `domain`, `secure`,
`httponly` a `samesite` (zvyšné parametre sa potom ignorujú). Len takto je možné nastaviť vlastnosť `samesite`. Zápis je navyše čitateľnejší,
pretože pri každej hodnote vidíte, čo znamená:

```php
        $response->setCookie('theme', $theme, [
            'expires'  => time() + 365 * 24 * 60 * 60, // platnosť 1 rok
            'path'     => '/',
            'httponly' => true,   // JavaScript cookie neprečíta
            'samesite' => 'Lax',  // cookie sa nepošle pri POST požiadavke z cudzej stránky
        ]);
```

> __Pozor!__ Hodnotu cookie môže používateľ ľubovoľne zmeniť. Neukladajte do nej preto nič, čomu musí aplikácia dôverovať (napr. identifikátor
> prihláseného používateľa alebo jeho rolu), a jej hodnotu vždy kontrolujte rovnako ako ostatné vstupy od používateľa.

Všimnite si, že v príklade sa hodnota cookie neprenáša do aplikácie ako taká, ale prevedie sa na jednu z dvoch povolených hodnôt (`dark` alebo
`light`). Ak by používateľ cookie zmenil na nezmyselnú hodnotu, aplikácia použije predvolenú tému.

> __Poznámka:__ Nastavená cookie sa v `$request->cookie()` objaví až pri __nasledujúcej__ požiadavke. Prehliadač ju totiž dostane až v odpovedi
> a pošle ju späť až s ďalšou požiadavkou. Aj preto je v príklade po nastavení cookie použité presmerovanie.

## Session, alebo cookie?

| Otázka | Session | Cookie |
|---|---|---|
| Kde sú údaje uložené? | Na serveri | V prehliadači |
| Môže ich používateľ meniť? | Nie | Áno |
| Ako dlho platia? | Do zatvorenia prehliadača, odhlásenia alebo vypršania nečinnosti | Podľa nastaveného času, aj roky |
| Veľkosť | Prakticky neobmedzená | Približne 4 KB |
| Typické použitie | Prihlásený používateľ, košík, flash správy | Jazyk, téma vzhľadu, súhlas s cookies |

## Časté chyby

- __Zabudnutá metóda `authorize()`.__ Kontrolér bez nej pustí k akciám len prihláseného používateľa. Neprihlásený návštevník je pri pridaní do
  košíka presmerovaný na prihlásenie. Verejné akcie povoľte v `authorize()`.
- __Citlivé údaje v cookie.__ Rola používateľa, cena tovaru alebo identifikátor používateľa v cookie sú pozvánkou pre útočníka – stačí ich prepísať
  vo vývojárskych nástrojoch.
- __Celé objekty v session.__ Do session sa dá uložiť aj objekt modelu, no ide o kópiu z okamihu uloženia. Ak sa záznam v databáze medzitým zmení,
  v session zostanú staré údaje. Ukladajte len identifikátory (napr. ID produktov v košíku) a dáta načítajte z databázy.
- __Jednorazová hodnota, ktorá nezmizne.__ Ak vlastnú jednorazovú hodnotu v session prečítate metódou `get()` a neodstránite ju, zobrazí sa pri
  každej ďalšej návšteve stránky. Na jednorazové údaje používajte metódu `pull()`, na správy pre používateľa metódu `flash()`.
- __Flash správa sa nezobrazí.__ Vlastné rozloženie stránky musí správy zobraziť (cyklus cez `$flash->pull()`), inak čakajú v session, kým sa
  nezobrazí stránka s rozložením, ktoré to robí.
- __Volanie `clear()` namiesto `remove()`.__ Metóda `clear()` zmaže zo session všetko, aj CSRF token a prihláseného používateľa.
- __Očakávanie cookie v tej istej požiadavke.__ Cookie nastavená v akcii nie je dostupná v `$request->cookie()` v tej istej požiadavke.
- __Reťazenie `setCookie()`.__ `return $this->redirect(...)->setCookie(...)` nefunguje, metóda vracia `bool`. Volajte ju samostatne.
- __Prístup k `$_SESSION` alebo `$_COOKIE` priamo.__ Používajte objekty frameworku (`$this->app->getSession()`, `$request->cookie()`,
  `$response->setCookie()`). Kód je prehľadnejší a ľahšie sa testuje.
- __Zmazanie cookie s inou cestou.__ Cookie zmažete len vtedy, ak pri mazaní uvediete rovnaký parameter `path` (a `domain`), ako pri jej vytvorení.

## Zhrnutie

- HTTP je bezstavový protokol. Na uchovanie údajov medzi požiadavkami slúžia cookies (v prehliadači) a session (na serveri).
- Session je identifikovaná cookie `PHPSESSID`, samotné údaje sú na serveri a používateľ ich nemôže meniť.
- V kontroléri pracujete so session cez `$this->app->getSession()` a metódy `get()`, `set()`, `pull()`, `hasKey()`, `remove()`.
- Flash správu uložíte v kontroléri metódou `$this->flash('success', 'text')` pred presmerovaním. Rozloženie ju zobrazí cez `$flash->pull()`
  a tým ju zo session odstráni.
- Framework v session uchováva prihláseného používateľa, CSRF token a flash správy. Po prihlásení vygeneruje nový identifikátor session aj nový
  token, pri odhlásení navyše zmaže všetky údaje session.
- Cookie nastavíte metódou `setCookie()` objektu odpovede (vlastnosti ako `httponly` či `samesite` najprehľadnejšie poľom volieb) a prečítate
  metódou `$request->cookie()`. Jej hodnote nikdy slepo neverte.

## Otázky a úlohy na precvičenie

1. Prihláste sa do aplikácie (_admin_/_admin_) a vo vývojárskych nástrojoch nájdite cookie `PHPSESSID`. Zmažte ju a obnovte stránku. Čo sa stalo
   a prečo?
2. Prihláste sa, zapamätajte si hodnotu cookie `PHPSESSID` a potom sa odhláste. Zmenila sa hodnota? Prečo sa po odhlásení zobrazila správa
   „Boli ste odhlásení.“, hoci sa údaje session zmazali?
3. Implementujte nákupný košík z príkladu (stačí s pevným zoznamom produktov v poli, bez databázy): akciu na pridanie produktu, akciu na
   zobrazenie košíka a akciu na jeho vyprázdnenie. Akcie, ktoré košík menia, volajte formulárom s metódou POST. Overte, že pri otvorení adresy
   `?c=cart&a=addToCart&id=7` v prehliadači (GET) dostanete chybu _405_. Potom dočasne odstráňte z kontroléra metódu `authorize()`, odhláste
   sa a otvorte tú istú adresu. Prečo teraz nedostanete chybu 405?
4. Dočasne nastavte v `App\Configuration::framework()` parameter `sessionIdleTimeout: 60`, prihláste sa a viac ako minútu nič nerobte. Čo sa
   stane pri ďalšom kliknutí? Hodnotu potom vráťte.
5. Vytvorte prepínač jazyka (slovenčina/angličtina), ktorý si voľbu zapamätá v cookie na 30 dní. Zabezpečte, aby neplatná hodnota cookie
   nespôsobila chybu.
6. Vysvetlite, prečo nie je bezpečné uložiť po prihlásení do cookie hodnotu `user_id=5` a podľa nej určovať, kto je prihlásený.
