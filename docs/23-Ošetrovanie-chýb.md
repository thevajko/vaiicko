# Ošetrovanie chýb

Počas vývoja aplikácie, ale aj počas jej behu môže vzniknúť mnoho rôznych chýb. Niektoré spôsobíte vy ako vývojári (preklep v názve metódy),
iné prostredie (databázový server nebeží) a ďalšie používateľ (v URL adrese zmení identifikátor na neexistujúci). Úlohou aplikácie nie je
chybám za každú cenu zabrániť – to sa ani nedá – ale __rozumne na ne zareagovať__: vývojárovi poskytnúť čo najviac informácií na opravu a
používateľovi zrozumiteľnú správu so správnym HTTP stavovým kódom, bez prezradenia interných detailov.

V tejto kapitole sa dozviete:

- aké typy chýb môžu v aplikácii vzniknúť,
- ako framework zachytáva chyby a výnimky a ako z nich vytvorí chybovú stránku,
- ktoré chyby (400, 401, 403, 404, 405, 413, 429, 500) vracia framework sám,
- ako v akcii ohlásiť chybu so správnym HTTP stavovým kódom,
- kedy má zmysel výnimku zachytiť a ošetriť sami,
- ako upraviť vzhľad chybovej stránky alebo celý spôsob spracovania chýb.

Ak hľadáte riešenie konkrétneho chybového hlásenia, pozrite si kapitolu [Časté chyby a ich riešenie](35-Časté-chyby-a-ich-riešenie.md).

## Typy chýb

* __Chyby pri vývoji__ – chyba priamo v zdrojovom kóde (preklep, volanie neexistujúcej metódy, chýbajúci `use`). PHP nie je kompilovaný jazyk,
  preto sa takáto chyba prejaví až vtedy, keď sa chybný riadok vykoná. Dobre otestovaná aplikácia by ju používateľovi nemala ukázať.
* __Chyby pri behu__ – kód je v poriadku, ale niečo v prostredí nie: databázový server nebeží, web server nemá právo zapisovať do adresára,
  používateľ poslal neplatnú požiadavku (neexistujúce `id`, cudzí príspevok).
* __Logické chyby__ – algoritmus je navrhnutý zle a v nejakej situácii dá nesprávny výsledok. Aplikácia ich nijako neoznámi, len nezobrazí
  očakávané údaje. Odhaľujú sa najťažšie, pomáha ladenie (pozri [Ladenie aplikácie](24-Ladenie-aplikácie.md)) a testy.
* __Varovania a upozornenia__ – PHP pri niektorých operáciách (prístup k neexistujúcemu prvku poľa, nedefinovaná premenná) samo nepreruší
  beh, len vypíše oznam. Framework však každé varovanie a upozornenie premení na výnimku, takže ho nemôžete prehliadnuť.

## Výnimky v PHP – krátke pripomenutie

Moderné PHP oznamuje väčšinu chýb pomocou __výnimiek__, podobne ako Java alebo C#. Výnimka je objekt, ktorý sa „vyhodí“ príkazom `throw` a
okamžite preruší vykonávanie aktuálnej metódy. Výnimka potom „prebubláva“ smerom hore cez všetky volajúce metódy, kým ju niekto nezachytí blokom
`try`/`catch`:

```php
try {
    $result = $this->doSomething();      // ak tu vznikne výnimka...
    $this->doSomethingElse();            // ...tento riadok sa už nevykoná
} catch (\Exception $e) {
    // ...a pokračuje sa tu, v $e je objekt výnimky
    $message = $e->getMessage();
}
```

Všetky výnimky a chyby v PHP implementujú rozhranie `Throwable`. Delia sa na dve vetvy: `Exception` (výnimky, ktoré vyhadzuje aplikácia alebo
knižnice, napr. `PDOException` pri chybe databázy) a `Error` (chyby jazyka, napr. `TypeError` pri zlom type parametra alebo volanie neexistujúcej
metódy). Každá výnimka nesie správu (`getMessage()`), kód (`getCode()`), súbor a riadok, kde vznikla (`getFile()`, `getLine()`), zásobník volaní
(`getTraceAsString()`) a prípadne aj pôvodnú výnimku, z ktorej vznikla (`getPrevious()`).

## Ošetrovanie chýb vo frameworku

Celé spracovanie požiadavky v metóde `App::run()` je obalené blokom `try`/`catch`, ktorý zachytí ľubovoľný `Throwable`. Ak kdekoľvek
v kontroléri, modeli alebo pohľade vznikne výnimka, framework:

1. zahodí všetok výstup, ktorý sa dovtedy vygeneroval (napr. polovicu vykresleného pohľadu),
2. ak výnimka nie je typu `HttpException`, zabalí ju do `HttpException` so stavovým kódom __500__ (výnimku `ModelNotFoundException` so
   stavovým kódom __404__). Pôvodná výnimka je dostupná cez `getPrevious()`,
3. chyby 500 zapíše do logu web servera (s predponou `Vaiicko:`, aj s pôvodnou výnimkou a zásobníkom volaní),
4. vytvorí obsluhu chýb, ktorej triedu určuje parameter `errorHandlerClass` v konfigurácii (štandardne `Framework\Core\ErrorHandler`),
5. obsluha vráti odpoveď – HTML stránku z pohľadu `App/Views/_Error/error.view.php`, alebo JSON – so stavovým kódom podľa výnimky.

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant A as App::run()
    participant C as Kontrolér
    participant E as ErrorHandler
    P->>A: HTTP požiadavka
    A->>C: zavolanie akcie
    C-->>A: výnimka (napr. HttpException 404)
    A->>E: handleError(app, HttpException)
    E-->>A: ViewResponse (_Error/error) alebo JsonResponse
    A-->>P: chybová stránka so stavovým kódom (404, 500...)
```

Okrem výnimiek framework zachytáva aj klasické chyby PHP. Pri štarte zaregistruje vlastnú obsluhu chýb (funkcia `set_error_handler()`), ktorá
každé varovanie alebo upozornenie premení na výnimku `ErrorException`. Výnimkou sú chyby potlačené operátorom `@` a chyby, ktoré vylučuje
nastavenie `error_reporting`. Pre fatálne chyby, ktoré sa zachytiť nedajú (napr. vyčerpanie pamäte), zaregistruje funkciu, ktorá sa spustí pri
ukončení skriptu (`register_shutdown_function()`), a aj z nich vytvorí chybovú stránku 500. Chyby, ktoré vzniknú ešte pred spustením
frameworku (napr. chýbajúci súbor `.env` alebo chybná hodnota v `App\Configuration`), ošetrí priamo súbor `public/index.php`.

> __Poznámka:__ Ak klient v požiadavke uvedie hlavičku `Accept: application/json` (napr. pri volaní z JavaScriptu), framework chybu nevráti ako
> HTML stránku, ale ako JSON objekt s kľúčmi `code`, `status` a (ak sú detaily povolené) `stack`.

### Detaily chýb a APP_DEBUG

Chybová stránka má nadpis v tvare _kód - text_, napr. _500 - Internal Server Error_ alebo _404 - Not Found_. Či sa pod ním zobrazia aj
__detaily__ (trieda a správa pôvodnej výnimky, súbor, riadok a zásobník volaní), určuje parameter `showExceptionDetails` konfigurácie. Šablóna
aplikácie ho nastavuje podľa premennej `APP_DEBUG` v súbore `.env`:

```php
$debug = Env::getBool('APP_DEBUG');
return new Config(
    // ...
    showExceptionDetails: $debug,
);
```

![500 - Internal server error](images/chyba_500.png)

* Šablóna `.env.example` má __`APP_DEBUG=false`__, takže kópia nasadená na server detaily nikdy neukáže. Pri vývoji si vo svojom `.env`
  nastavte `APP_DEBUG=true`. Ak premenná chýba, platí `false`. Výhodou je, že pri nasadení meníte len `.env` na serveri, nie kód.
* Pri `APP_DEBUG=false` uvidíte pri chybe 500 len nadpis _500 - Internal Server Error_ bez akejkoľvek informácie o príčine. Ak sa vám to stane
  pri vývoji, zapnite `APP_DEBUG=true`, alebo si príčinu nájdite v logu (pozri [Ladenie aplikácie](24-Ladenie-aplikácie.md)).
* Chyby pri štarte aplikácie (pred spustením frameworku) vypíše `public/index.php` podrobne len pri `APP_DEBUG=true`, inak len „Internal Server
  Error. The details are in the server log.“
* Na verejnom serveri musí byť `APP_DEBUG=false`. Výpis súborov, riadkov a SQL dopytov pomáha útočníkovi (pozri [Bezpečnosť](27-Bezpečnosť.md)).

## Chyby, ktoré vracia framework sám

Mnohé chybové stavy framework rozpozná a ohlási sám, väčšinou ešte predtým, ako sa zavolá vaša akcia, alebo pri volaní pomocných metód:

| Kód | Kedy ho framework vráti |
|-----|-------------------------|
| `400` _Bad Request_ | Metódy `$request->getInt()`, `postInt()`, `getString()` a `postString()` dostali hodnotu nesprávneho typu: text namiesto celého čísla, číslo mimo rozsahu `min`/`max`, pole namiesto textu (napr. „Parameter "id" must be a whole number in the range 1 to ….“). |
| `401` _Unauthorized_ | Metóda `authorize()` akciu nepovolila, používateľ nie je prihlásený a požiadavka prišla z JavaScriptu (`fetch()`, AJAX) alebo očakáva JSON. Presmerovanie na prihlásenie by tu nemalo zmysel – JavaScript by namiesto dát dostal HTML prihlasovacej stránky. Adresa sa v tomto prípade na návrat po prihlásení nezapamätá. Pozri [JavaScript a AJAX](29-JavaScript-a-AJAX.md). |
| `403` _Forbidden_ | Metóda `authorize()` akciu nepovolila a používateľ je prihlásený (alebo nie je nastavená prihlasovacia stránka, parameter `loginUrl`). Ďalej vtedy, ak požiadavka POST (PUT, PATCH, DELETE) neobsahuje platný CSRF token (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md#csrf-token-vo-formulári)), a pri nesplnenej podmienke `abortUnless()`. |
| `404` _Not Found_ | Neexistujúci alebo neplatný kontrolér či akcia (pozri nižšie) a záznam, ktorý neexistuje: `Model::getOneOrFail()` alebo `delete()` už zmazaného záznamu vyhodí `ModelNotFoundException` a framework ju premení na 404. |
| `405` _Method Not Allowed_ | Akcia s atribútom `#[AllowedMethods(...)]` bola zavolaná inou HTTP metódou, napr. odkaz (GET) na akciu `logout`, ktorá prijíma len POST (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md#obmedzenie-http-metódy-akcie)). |
| `413` _Payload Too Large_ | Požiadavka bola väčšia ako limit PHP `post_max_size`, takže PHP zahodilo všetky odoslané údaje (typicky pri nahrávaní veľkého súboru, pozri [Nahrávanie súborov](21-Nahrávanie-súborov.md)). |
| `429` _Too Many Requests_ | Príliš veľa neúspešných pokusov o prihlásenie (výnimka `TooManyLoginAttemptsException`). Akcia `AuthController::login` ju zachytí a zobrazí vo formulári hlásenie „Príliš veľa neúspešných pokusov o prihlásenie. Skúste to znova o N s.“ so stavovým kódom 429. Pozri [Autentifikácia](25-Autentifikácia.md). |
| `500` _Internal Server Error_ | Akákoľvek nezachytená výnimka alebo chyba PHP, napr. aj `LogicException` pri atribúte `#[AllowedMethods]` bez riadku `use` alebo pri vyhradenom názve premennej pohľadu. |

Neprihláseného používateľa, ktorému `authorize()` akciu nepovolí, framework pri bežnej požiadavke z prehliadača nepresmeruje na chybovú stránku,
ale na prihlasovaciu stránku (parameter `loginUrl`) a po prihlásení ho vráti späť. Pozri [Autorizácia](26-Autorizácia.md).

### Neexistujúca stránka

Ak URL adresa obsahuje neexistujúci kontrolér alebo akciu (alebo neplatný názov, napr. so špeciálnymi znakmi), framework vráti chybu
_404 - Not Found_. Nie je potrebné to nijako ošetrovať. Pri zapnutých detailoch sa pod chybou zobrazí aj dôvod, napr.:

- „Controller class App\Controllers\PostController was not found (expected in file ...).“ – chýba súbor kontroléra alebo je v ňom preklep,
- „Controller App\Controllers\BlogpostController was not found, the class is named App\Controllers\BlogPostController. ...“ (na
  Linuxe namiesto neho predchádzajúce hlásenie, lebo súbor `BlogpostController.php` neexistuje) – veľkosť písmen v parametri `c` sa musí
  zhodovať s názvom triedy (`?c=blogPost` pre `BlogPostController`, len prvé písmeno môže byť malé), a to na každom operačnom systéme. URL adresy preto vytvárajte
  metódou `$link->url()`, ktorá ich vytvorí správne,
- „Action edit was not found in controller App\Controllers\PostController. The public method edit() is not an action, because it does not
  declare the return type Response ...“ – akcia musí mať návratový typ `: Response`.

Chybu 404 vráti framework aj vtedy, ak parameter `a` obsahuje názov metódy, ktorá nie je akciou: metódy predka `BaseController` (napr.
`setApp` alebo `authorize`), statické, súkromné a „magické“ metódy (`__construct` a pod.) a tiež názov s inou veľkosťou písmen, než má metóda
(napr. `?a=MYPAGE` pre akciu `myPage`).

## Ohlásenie chyby v akcii

Na chyby, ktoré vzniknú zásahom používateľa (napr. v URL adrese prepíše parameter `id`), musí aplikácia reagovať správnym stavovým kódom.
Najčastejšie dva prípady majú pripravené metódy:

```php
$post = Post::getOneOrFail($request->getInt('id', min: 1));           // záznam neexistuje → 404
$this->abortUnless($post->getUserId() === $this->user->getId());     // podmienka neplatí → 403
```

Metóda `abortUnless(bool $condition, int $statusCode = 403, ?string $message = null)` kontroléra vyhodí `HttpException`, ak podmienka neplatí.
Stavový kód aj text môžete zmeniť, napr. `$this->abortUnless($post->isPublished(), 404, 'Príspevok neexistuje.');`.

V ostatných prípadoch vyhoďte výnimku `HttpException` sami:

```php
use Framework\Http\HttpException;

// ...

if ($post->isLocked()) {
    throw new HttpException(409, 'Príspevok je uzamknutý a nedá sa upraviť.');
}
```

Bez druhého parametra sa zobrazí štandardný text kódu (pre 404 _Not Found_). S ním bude nadpis chybovej stránky napr. _404 - Príspevok
neexistuje._ Stavový kód odpovede zostane rovnaký, mení sa len zobrazený text. Pri odpovedi vo formáte JSON sa text vráti v kľúči `status`.

![404 - Not found](images/chyba_404.png)

> __Pozor!__ Text chyby sa zobrazí používateľovi aj pri `APP_DEBUG=false`, preto doň nevkladajte interné informácie (napr. SQL dopyt alebo
> cestu k súboru).

Najčastejšie stavové kódy, ktoré budete v akciách používať:

| Kód | Názov | Kedy ho použiť |
|-----|-------|----------------|
| `400` | _Bad Request_ | Požiadavka je nezmyselná a bežný formulár ju poslať nemôže (chybu, ktorú môže urobiť používateľ vo formulári, zobrazte vo formulári). |
| `403` | _Forbidden_ | Používateľ je prihlásený, ale na danú operáciu nemá právo (napr. úprava cudzieho príspevku). |
| `404` | _Not Found_ | Požadovaný záznam neexistuje. |
| `409` | _Conflict_ | Operácia sa nedá vykonať pre aktuálny stav záznamu. |
| `500` | _Internal Server Error_ | Chyba na strane servera. Tento kód framework použije automaticky pre všetky nezachytené výnimky, sami ho nevyhadzujte. |

[Zoznam všetkých HTTP stavových kódov](https://developer.mozilla.org/en-US/docs/Web/HTTP/Status) je dostupný na internete.

## Kedy výnimku zachytiť sami

Väčšinu výnimiek nemusíte zachytávať – framework ich zachytí a zobrazí za vás. Blok `try`/`catch` má zmysel použiť len vtedy, ak viete na chybu
__rozumne zareagovať__, napr. zobraziť používateľovi zrozumiteľnú správu vo formulári namiesto chybovej stránky.

Typickým príkladom je unikátny index v databáze (napr. registrácia s prihlasovacím menom, ktoré už niekto používa). Lepšie ako chybu zachytávať
je jej __predísť__: pred uložením overte jedinečnosť validátorom a chybu zobrazte pri poli (pozri
[Spracovanie formulárov](20-Spracovanie-formulárov.md#vlastné-pravidlá-a-jedinečnosť)):

```php
$validator->check('login', User::getCount('`login` = ?', [$login]) === 0, 'Toto meno už niekto používa.');
```

Unikátny index potom slúži ako poistka pre prípad, že dvaja používatelia odošlú rovnaké meno v tej istej chvíli. Ak chcete aj vtedy zobraziť
chybu vo formulári, zachyťte výnimku pri uložení. Model pri chybe dopytu vyhodí `Exception` („Query failed: ...“), ktorá v `getPrevious()` nesie
pôvodnú `PDOException`. Porušenie unikátneho indexu spoznáte podľa kódu chyby MariaDB __1062__ (_Duplicate entry_) v `errorInfo[1]`:

```php
try {
    $user->save();
} catch (\Exception $e) {
    $pdoException = $e->getPrevious();
    if ($pdoException instanceof \PDOException && ($pdoException->errorInfo[1] ?? null) === 1062) {
        $validator->addError('login', 'Toto meno už niekto používa.');
        return $this->html(['account' => $user, 'errors' => $validator->errors()], 'register');
    }
    throw $e; // iné chyby nevieme ošetriť, necháme ich na framework
}
```

Nepoužívajte na to kód SQLSTATE `23000` (`$pdoException->getCode()`): ten majú všetky porušenia integritných obmedzení, aj chýbajúca povinná
hodnota (`NOT NULL`) alebo neexistujúci cudzí kľúč, a tie by ste nesprávne ohlásili ako obsadené meno.

Všimnite si aj názov premennej pohľadu `account`: názvy `user`, `link`, `csrf`, `flash`, `view`, `contentHTML` a `this` sú vyhradené pre
premenné, ktoré framework posiela do každého pohľadu, a ich použitie skončí výnimkou „The data for the view ... use the reserved name(s) "user"
...“ (pozri [Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md)).

A napokon posledný riadok: výnimky, ktoré neviete ošetriť, __vyhoďte znova__. Ak by ste ich „zjedli“ prázdnym blokom `catch`, aplikácia by
sa tvárila, že je všetko v poriadku, a chybu by ste hľadali veľmi ťažko.

## Úprava spôsobu zobrazovania chýb

Vzhľad chybovej stránky určuje pohľad `App/Views/_Error/error.view.php`, ktorý môžete ľubovoľne upraviť. Dostane premenné `$exception` (objekt
`HttpException`, pôvodná výnimka je v `getPrevious()`) a `$showDetail` (či sa majú zobraziť detaily) a ako každý pohľad aj `$view`, `$link`
a ďalšie. Predvolene vypína rozloženie (`$view->setLayout(null)`), aby sa chyba zobrazila aj vtedy, keď je chyba práve v rozložení. Ak chcete
chybovú stránku v dizajne aplikácie, rozloženie zapnite – ale počítajte s tým, že chyba v rozložení potom skončí jednoduchou stránkou
„Internal Server Error“.

Ak potrebujete zmeniť aj samotný spôsob spracovania chýb (napr. zapisovať do logu aj iné chyby ako 500, ktoré framework zapisuje sám), vytvorte
vlastnú triedu, ktorá implementuje rozhranie `Framework\Core\IHandleError`, a nastavte ju v konfigurácii frameworku v parametri
`errorHandlerClass`. Rozhranie obsahuje jedinú metódu `handleError(App $app, HttpException $exception): Response`. Dostane výnimku (vždy typu
`HttpException`, pôvodná výnimka je v `getPrevious()`) a musí vrátiť odpoveď, ktorú framework odošle.

Najjednoduchšie je zdediť štandardnú triedu `Framework\Core\ErrorHandler` a zobrazenie prenechať jej. Obsluha, ktorá do logu zapíše aj pokusy
o prístup bez oprávnenia (chyba 403), môže vyzerať takto (súbor `App/Core/LoggingErrorHandler.php`):

```php
<?php

namespace App\Core;

use Framework\Core\App;
use Framework\Core\ErrorHandler;
use Framework\Http\HttpException;
use Framework\Http\Responses\Response;

class LoggingErrorHandler extends ErrorHandler
{
    public function handleError(App $app, HttpException $exception): Response
    {
        if ($exception->getCode() === 403) {
            $request = $app->getRequest();
            error_log('Access denied: ' . $request->server('REQUEST_METHOD') . ' ' . $request->server('REQUEST_URI'));
        }
        return parent::handleError($app, $exception);
    }
}
```

V metóde `App\Configuration::framework()` potom nastavte parameter `errorHandlerClass: \App\Core\LoggingErrorHandler::class`. Ak by trieda
neexistovala alebo neimplementovala rozhranie `IHandleError`, framework to hneď pri štarte ohlási výnimkou „Configuration errorHandlerClass:
class ... does not exist or does not implement Framework\Core\IHandleError.“ Kde nájdete log web servera, sa dozviete v kapitole
[Ladenie aplikácie](24-Ladenie-aplikácie.md).

## Časté chyby

- __Zapnuté detaily chýb na produkčnom serveri.__ Pred nasadením skontrolujte, že `.env` na serveri má `APP_DEBUG=false`.
- __Hľadanie príčiny chyby 500 pri `APP_DEBUG=false`.__ Stránka ukáže len nadpis. Zapnite si `APP_DEBUG=true` vo svojom `.env`, alebo sa pozrite
  do logu.
- __Prázdny blok `catch`.__ Zachytená a ignorovaná výnimka skryje chybu. Výnimku buď skutočne ošetrite, alebo ju vyhoďte znova.
- __Zachytávanie všetkého.__ Blok `try`/`catch` okolo celej akcie, ktorý pri akejkoľvek chybe zobrazí „Niečo sa pokazilo“, vám zoberie všetky
  informácie potrebné na opravu. Framework to robí lepšie.
- __Nesprávny stavový kód.__ Ak záznam neexistuje, nevracajte prázdnu stránku so stavom 200, ani chybu 500. Použite `getOneOrFail()`.
- __Rozpoznanie duplicity podľa SQLSTATE `23000`.__ Zachytí aj iné chyby. Použite `errorInfo[1] === 1062`, a hlavne validátor.
- __Ukončenie skriptu príkazom `die()` alebo `exit`.__ Obídete tým framework – neodošle sa odpoveď, nespracujú sa chyby a nevypíšu sa ladiace
  informácie. Namiesto toho vyhoďte výnimku.
- __Ignorovanie pôvodnej výnimky.__ Pri chybe 500 je skutočná príčina často až v pôvodnej výnimke (napr. `PDOException` s popisom chyby SQL), ktorú
  framework vypíše pod hlavnou chybou. Čítajte celý výpis.

## Zhrnutie

- Chyby môžu byť vývojové, behové a logické. Varovania a upozornenia PHP framework premení na výnimky.
- Framework zachytí každú nezachytenú výnimku, zabalí ju do `HttpException` (s kódom 500, pri `ModelNotFoundException` 404), chyby 500 zapíše
  do logu a zobrazí chybovú stránku alebo JSON.
- Framework sám vracia chyby 400 (nesprávny typ parametra), 401, 403 (aj pri chýbajúcom CSRF tokene), 404, 405, 413, 429 a 500.
- V akcii použite `getOneOrFail()` (404), `abortUnless()` (403) alebo `throw new HttpException(kód, 'správa')`.
- Výnimku zachytávajte sami len vtedy, ak na ňu viete rozumne zareagovať. Duplicitu predíďte validátorom, ako poistku rozpoznajte kód 1062.
- Detaily chýb zapína premenná `APP_DEBUG` v súbore `.env` (šablóna má `false`, na serveri vždy `false`), vzhľad chybovej stránky určuje
  pohľad `App/Views/_Error/error.view.php`.

## Otázky a úlohy na precvičenie

1. Zadajte do prehliadača adresu s neexistujúcim kontrolérom, potom s neexistujúcou akciou a potom `?c=HOME`. Aký stavový kód vráti server
   a aký dôvod sa zobrazí pod chybou? Overte stavový kód v záložke _Network_ vývojárskych nástrojov.
2. Otvorte `?c=auth&a=logout` (odkazom, teda metódou GET). Akú chybu dostanete a prečo?
3. Nastavte v súbore `.env` `APP_DEBUG=false` a porovnajte, čo uvidíte pri chybe 404 a pri chybe 500 (chybu 500 vyvolajte napr. dočasným
   `throw new \Exception('test');` v akcii `HomeController::index`). Nájdite túto chybu v logu (`docker compose logs web`).
4. Upravte pohľad `App/Views/_Error/error.view.php` tak, aby chybová stránka obsahovala odkaz na úvodnú stránku a pri chybe 404 vetu „Stránka
   neexistuje.“
5. Pošlite požiadavku na neexistujúcu akciu s hlavičkou `Accept: application/json` (napr. `curl -H "Accept: application/json" "http://localhost/?c=home&a=nic"`).
   Ako vyzerá odpoveď?
6. Vysvetlite rozdiel medzi chybou 403, chybou 401 a presmerovaním na prihlasovaciu stránku. Kedy framework použije ktorú možnosť?
