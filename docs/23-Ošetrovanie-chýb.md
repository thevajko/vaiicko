# Ošetrovanie chýb

Počas vývoja aplikácie, ale aj počas jej behu môže vzniknúť mnoho rôznych chýb. Niektoré spôsobíte vy ako vývojári (preklep v názve metódy),
iné prostredie (databázový server nebeží) a ďalšie používateľ (v URL adrese zmení identifikátor na neexistujúci). Úlohou aplikácie nie je
chybám za každú cenu zabrániť – to sa ani nedá – ale __rozumne na ne zareagovať__: vývojárovi poskytnúť čo najviac informácií na opravu a
používateľovi zrozumiteľnú správu so správnym HTTP stavovým kódom, bez prezradenia interných detailov.

V tejto kapitole sa dozviete:

- aké typy chýb môžu v aplikácii vzniknúť,
- ako framework zachytáva chyby a výnimky a ako z nich vytvorí chybovú stránku,
- ako v akcii ohlásiť chybu so správnym HTTP stavovým kódom (napr. 404 alebo 403),
- kedy má zmysel výnimku zachytiť a ošetriť sami,
- ako upraviť vzhľad chybovej stránky alebo celý spôsob spracovania chýb.

## Typy chýb

Chyby je možné rozdeliť do niekoľkých základných skupín:

* chyby pri vývoji aplikácie,
* chyby pri behu aplikácie,
* logické chyby.

Okrem toho môžu vzniknúť aj varovania a upozornenia, ktoré majú rozdielne správanie sa oproti chybám.

### Chyby pri vývoji aplikácie

Ak je chyba priamo v zdrojovom kóde, prejaví sa hneď tým, že aplikácie preruší spracovanie aktuálnej akcie a vypíše chybu, ktorú musí vývojár opraviť, ak
chce, aby aplikácia bola schopná danú akciu dokončiť. Jazyk PHP nie je _kompilovaný_, preto na chybu webový server narazí až vo chvíli, keď nastane. Ak je
aplikácia dobre otestovaná, jej používateľ by na takúto chybu ani nemal naraziť.

### Chyby pri behu aplikácie

Ak nastane nejaká behová chyba, aplikácia opäť preruší svoje spracovanie a činnosť ukončí. Chyba môže byť spôsobená napr. tým, že sa nepodarí pripojiť k DB
serveru, pretože nie je spustený, alebo prístup k súboru bol zamietnutý, pretože webový server nemá právo na prístup k súboru a pod. V takýchto prípadoch by mala aplikácia vypísať chybu a notifikovať vývojára, že v aplikácii nastala chyba. Medzi tento typ chýb je možné započítať aj chyby, ktoré spôsobí
používateľ tým, že sa pokúsi poslať neplatnú požiadavku, napr. zmení parameter id, ktorý slúži ako identifikácia modelu a záznam sa v databáze nenájde.

### Logické chyby

Posledný typ chýb sú chyby logické. Tento typ chýb sa odhaľuje najťažšie, pretože je spôsobený tým, že algoritmus nebol správne navrhnutý, alebo nebol
otestovaný dostatočne a v nejakej konkrétnej situácii zlyhal. Takúto chybu aplikácia nijako neoznámi, len nebudú zobrazené očakávané informácie. O nápravu
sa musí postarať vývojár opravou zdrojového kódu a jeho opätovným dôkladným otestovaním.

### Varovania a upozornenia

Niektoré operácie nie sú priamo chybou, ale môžu vyvolať nejaké oznámenia jazyka PHP (napr. sa pokúšate pristúpiť na prvok poľa, ktorý nie je definovaný,
pristupujete k premennej, ktorá nebola inicializovaná a pod.). Samotné PHP pri takejto situácii aplikáciu nezastaví, len vypíše nejaký oznam (varovanie,
alebo upozornenie) a pokračuje v činnosti ďalej. Framework však všetky varovania a upozornenia premení na výnimku, takže sa s nimi zaobchádza rovnako ako
s chybami (pozri nižšie). Vývojár ich tak nemôže prehliadnuť a musí ich odstrániť.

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

Framework chyby ošetruje podobne ako PHP. Výnimku, ktorú PHP vyhodí, framework zachytí, pridá detailné informácie a všetko vypíše. Použije na to pohľad
`error.view.php` z adresára `App/Views/_Error`. Týka sa to všetkých chýb, ktoré v aplikácii nastanú, vrátane varovaní a upozornení PHP.

### Čo sa deje pod kapotou

Celé spracovanie žiadosti v metóde `App::run()` je obalené jedným veľkým blokom `try`/`catch`, ktorý zachytí ľubovoľný `Throwable`. Ak kdekoľvek
v kontroléri, modeli alebo pohľade vznikne výnimka, framework:

1. zahodí všetok výstup, ktorý sa dovtedy vygeneroval (napr. polovicu vykresleného pohľadu),
2. ak výnimka nie je typu `HttpException`, zabalí ju do `HttpException` so stavovým kódom __500__ (pôvodná výnimka je dostupná cez `getPrevious()`),
3. vytvorí obsluhu chýb, ktorej triedu určuje parameter `errorHandlerClass` v konfigurácii frameworku (štandardne `Framework\Core\ErrorHandler`),
4. obsluha vráti odpoveď – HTML stránku z pohľadu `_Error/error`, alebo JSON – so stavovým kódom podľa výnimky a framework ju odošle.

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant A as App::run()
    participant C as Kontrolér
    participant E as ErrorHandler
    P->>A: HTTP žiadosť
    A->>C: zavolanie akcie
    C-->>A: výnimka (napr. HttpException 404)
    A->>E: handleError(app, HttpException)
    E-->>A: ViewResponse (_Error/error) alebo JsonResponse
    A-->>P: chybová stránka so stavovým kódom (404, 500...)
```

Okrem výnimiek framework zachytáva aj klasické chyby PHP. Pri štarte zaregistruje vlastnú obsluhu chýb (funkcia `set_error_handler()`), ktorá
každé varovanie alebo upozornenie premení na výnimku `ErrorException`. Výnimkou sú chyby potlačené operátorom `@` a chyby, ktoré vylučuje
nastavenie `error_reporting`. Pre fatálne chyby, ktoré sa zachytiť nedajú (napr. vyčerpanie pamäte), zaregistruje funkciu, ktorá sa spustí pri
ukončení skriptu (`register_shutdown_function()`), a aj z nich vytvorí chybovú stránku 500.

> __Poznámka:__ Ak klient v žiadosti uvedie hlavičku `Accept: application/json` (napr. pri volaní z JavaScriptu), framework chybu nevráti ako HTML stránku,
> ale ako JSON objekt s atribútmi `code`, `status` a (ak sú detaily povolené) `stack`.

### Vývojové a behové chyby

Ak framework narazí na nejakú chybu, a je to jedno, či je to chyba, ktorá vznikla pri vývoji (napr. syntaktická chyba, volanie neexistujúcej funkcie, atď.)
alebo behová chyba (pokus o otvorenie neexistujúceho súboru, delenie nulou, atď) vyhodí __výnimku__ _500 - Internal Server Error_ s popisom chyby a detailnými
informáciami o tom, kde chyba vznikla:

![500 - Internal server error](images/chyba_500.png)

> __Poznámka:__ Zobrazovanie detailov výnimky (napr. v ktorom súbore a na ktorom riadku nastala) určuje parameter `showExceptionDetails`
> v metóde `framework()` triedy `App\Configuration`. Šablóna aplikácie ho nastavuje podľa premennej `APP_DEBUG` v súbore `.env`:
>
> ```php
> public static function framework(): Config
> {
>     $debug = Env::getBool('APP_DEBUG');
>     return new Config(
>         // ...
>         showExceptionDetails: $debug,
>     );
> }
> ```
>
> Pri vývoji máte v `.env` riadok `APP_DEBUG=true` a detaily vidíte. Na verejnom serveri nastavte `APP_DEBUG=false`, zobrazí sa len chyba
> bez detailov. Ak premenná v `.env` chýba, detaily sa nezobrazujú. Výhodou je, že pri nasadení meníte len `.env` na serveri, nie kód.
>
> Chyby 500 framework vždy zapíše do logu web servera (aj s detailmi), aj keď sa používateľovi nezobrazia. Na serveri ich teda
> nájdete tam (pozri [Ladenie aplikácie](24-Ladenie-aplikácie.md)). To isté platí pre chyby pri štarte aplikácie, ešte pred spustením
> frameworku (napr. chybná hodnota v `.env` alebo v `App\Configuration`): súbor `public/index.php` ich podrobne vypíše len pri
> `APP_DEBUG=true`, inak zobrazí len všeobecnú správu _Internal Server Error_.
>
> Samotný framework má predvolenú hodnotu `false` (bezpečnú voľbu pre server). Šablóna aplikácie ju však pre pohodlie pri vývoji nastavuje na
> `true`. Na serveri, kde aplikáciu používajú skutoční používatelia, musí byť nastavená na `false` (pozri [Bezpečnosť](27-Bezpečnosť.md)).

### Neexistujúca stránka

Ak používateľ zadá URL adresu s neexistujúcim kontrolérom alebo akciou (alebo s neplatným názvom, napr. so špeciálnymi znakmi), framework automaticky
vráti chybu _404 - Not Found_. Nie je potrebné to nijako ošetrovať. Ak je zapnuté zobrazovanie detailov chýb (`showExceptionDetails`), pod
chybou sa zobrazí aj dôvod (napr. „Controller class App\Controllers\PostController was not found (expected in file ...).“), čo pomáha pri vývoji.
Používateľ s vypnutými detailmi uvidí len samotnú chybu 404.

Chybu 404 vráti framework aj vtedy, ak parameter `a` obsahuje názov metódy, ktorá nie je akciou: metódy predka `BaseController` (napr.
`setApp` alebo `authorize`), statické a „magické“ metódy (`__construct` a pod.) a tiež názov s inou veľkosťou písmen, než má metóda (napr.
`?a=MYPAGE` pre akciu `myPage`).

### Používateľské chyby

Na chyby, ktoré vzniknú zásahom používateľa (napr. v URL adrese prepíše spomínaný parameter `id`), by aplikácia mala nejako reagovať. Nemala by nechať túto
situáciu neošetrenú, ale vyhodiť vlastnú výnimku. Vo frameworku je to jednoduché (napr. príspevok s týmto `id` neexistuje):

```php
use Framework\Http\HttpException;

// ...

if (is_null($post)) {
    throw new HttpException(404); // Not found
}
```

Používateľ uvidí túto chybu (na obrázku je zapnuté zobrazovanie detailov, preto je pod nadpisom aj miesto, kde výnimka vznikla):

![404 - Not found](images/chyba_404.png)

Ak zobrazovanie detailov vypnete (parameter `showExceptionDetails`, pozri poznámku vyššie), používateľ uvidí len nadpis _404 - Not Found_.

#### Vlastný text chyby

V predchádzajúcom príklade sa zobrazí štandardný text, ktorý zodpovedá stavovému kódu (pre kód 404 je to _Not Found_). Ak chcete používateľovi
oznámiť, čo presne sa stalo, uveďte vlastný text ako druhý parameter konštruktora:

```php
if (is_null($post)) {
    throw new HttpException(404, 'Príspevok neexistuje');
}
```

Nadpis chybovej stránky potom bude _404 - Príspevok neexistuje_. Stavový kód odpovede zostane 404, mení sa len zobrazený text. Pri odpovedi vo formáte
JSON sa text vráti v atribúte `status`.

> __Pozor!__ Text chyby sa zobrazí používateľovi aj pri vypnutých detailoch, preto doň nevkladajte interné informácie (napr. SQL dopyt alebo
> cestu k súboru).

> __Poznámka:__ Chybu je vhodné spojiť s HTTP stavovým kódom odpovede, ako z príkladu vidno, server vráti chybu _404 - Not found_, keďže záznam sa nenašiel.
> Obdobne, ak sa používateľ pokúša dostať na akciu, ktorú nemá povolenú, mal by dostať stavový kód odpovede _403 - Forbidden_ a pod. [Zoznam HTTP
> stavových kódov](https://developer.mozilla.org/en-US/docs/Web/HTTP/Status) je dostupný na internete. Keďže ide zväčša o chybnú žiadosť od používateľa,
> odporúčame sa zamerať na chyby 4XX.

Najčastejšie stavové kódy, ktoré budete v akciách používať:

| Kód | Názov | Kedy ho použiť |
|-----|-------|----------------|
| `400` | _Bad Request_ | Žiadosť je nezmyselná, napr. chýba povinný parameter alebo má nesprávny formát. |
| `401` | _Unauthorized_ | Používateľ nie je prihlásený. Vo webovom API alebo pri volaní z JavaScriptu (namiesto presmerovania na prihlásenie). |
| `403` | _Forbidden_ | Používateľ je prihlásený, ale na danú operáciu nemá právo (napr. úprava cudzieho príspevku). |
| `404` | _Not Found_ | Požadovaný záznam neexistuje. |
| `405` | _Method Not Allowed_ | Akcia bola zavolaná nesprávnou HTTP metódou (napr. GET namiesto POST). |
| `429` | _Too Many Requests_ | Príliš veľa žiadostí, napr. veľa neúspešných pokusov o prihlásenie. |
| `500` | _Internal Server Error_ | Chyba na strane servera. Tento kód framework použije automaticky pre všetky nezachytené výnimky. |

#### Chyby, ktoré vracia framework sám

Niektoré chybové stavy framework rozpozná a ohlási sám, ešte predtým, ako sa zavolá vaša akcia:

| Kód | Kedy ho framework vráti |
|-----|-------------------------|
| `401` | Metóda `authorize()` akciu nepovolila, používateľ nie je prihlásený a žiadosť prišla z JavaScriptu (`fetch()`, AJAX) alebo očakáva JSON. Presmerovanie na prihlásenie by tu nemalo zmysel – JavaScript by namiesto dát dostal HTML prihlasovacej stránky. Pozri [JavaScript a AJAX](29-JavaScript-a-AJAX.md). |
| `403` | Metóda `authorize()` akciu nepovolila a používateľ je prihlásený (alebo nie je nastavená prihlasovacia stránka, parameter `loginUrl`). Ďalej vtedy, ak žiadosť POST (PUT, PATCH, DELETE) neobsahuje platný CSRF token – pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md#csrf-token-vo-formulári). |
| `404` | Neexistujúci kontrolér alebo akcia (pozri vyššie). |
| `413` | Žiadosť bola väčšia ako limit PHP `post_max_size`, takže PHP zahodilo všetky odoslané údaje (typicky pri nahrávaní veľkého súboru, pozri [Nahrávanie súborov](21-Nahrávanie-súborov.md)). |
| `500` | Akákoľvek nezachytená výnimka alebo chyba PHP. |

Neprihláseného používateľa, ktorému `authorize()` akciu nepovolí, framework pri bežnej žiadosti z prehliadača nepresmeruje na chybovú stránku,
ale na prihlasovaciu stránku (parameter `loginUrl`). Pozri [Autorizácia](26-Autorizácia.md).

Chybu _405 - Method Not Allowed_ vráti framework, ak akciu s atribútom `#[AllowedMethods(...)]` zavoláte inou HTTP metódou. Napríklad akcia
`logout` kontroléra `AuthController` má `#[AllowedMethods('POST')]`, takže odkaz (GET) na odhlásenie skončí chybou 405 (pozri
[Spracovanie formulárov](20-Spracovanie-formulárov.md#obmedzenie-http-metódy-akcie)).

### Kedy výnimku zachytiť sami

Väčšinu výnimiek nemusíte zachytávať – framework ich zachytí a zobrazí za vás. Blok `try`/`catch` má zmysel použiť len vtedy, ak viete na chybu
__rozumne zareagovať__, napr. zobraziť používateľovi zrozumiteľnú správu vo formulári namiesto chybovej stránky. Typickým príkladom je porušenie
unikátneho indexu v databáze (napr. registrácia s e-mailom, ktorý už niekto používa). Model pri chybe dopytu vyhodí výnimku `Exception`, ktorá
v sebe nesie pôvodnú `PDOException`. Tá má pri porušení integritného obmedzenia kód SQLSTATE `23000`:

```php
try {
    $user->save();
} catch (\Exception $e) {
    $pdoException = $e->getPrevious();
    if ($pdoException instanceof \PDOException && $pdoException->getCode() === '23000') {
        $errors[] = 'Používateľ s týmto e-mailom už existuje.';
        return $this->html(['user' => $user, 'errors' => $errors], 'form');
    }
    throw $e; // iné chyby nevieme ošetriť, necháme ich na framework
}
```

Všimnite si posledný riadok: výnimky, ktoré neviete ošetriť, __vyhoďte znova__. Ak by ste ich „zjedli“ prázdnym blokom `catch`, aplikácia by
sa tvárila, že je všetko v poriadku, a chybu by ste hľadali veľmi ťažko.

> __Tip:__ Lepšie ako zachytávať výnimku je často chybe predísť. V uvedenom príklade môžete ešte pred uložením overiť, či používateľ s daným
> e-mailom existuje, a ohlásiť to ako bežnú chybu validácie. Unikátny index v databáze potom slúži ako poistka.

### Úprava spôsobu zobrazovania chýb

Ak vám nevyhovuje, akým spôsobom sa chyby zobrazujú, môžete si vytvoriť vlastný pohľad pre zobrazenie chýb. Stačí prepísať pohľad `App/Views/_Error/error.view.php` podľa vašich predstáv.

Ak potrebujete zmeniť aj samotný spôsob spracovania chýb (napr. zapisovať do logu aj iné chyby ako 500, ktoré framework zapisuje sám), vytvorte vlastnú triedu, ktorá implementuje rozhranie
`Framework\Core\IHandleError` (vzorom môže byť trieda `Framework\Core\ErrorHandler`), a nastavte ju v konfigurácii frameworku v parametri `errorHandlerClass`.

Rozhranie obsahuje jedinú metódu `handleError(App $app, HttpException $exception): Response`. Dostane výnimku (vždy typu `HttpException`,
pôvodná výnimka je v `getPrevious()`) a musí vrátiť odpoveď, ktorú framework odošle. Jednoduchá obsluha, ktorá do logu zapíše aj pokusy o prístup bez
oprávnenia (chyba 403) a zobrazenie prenechá štandardnej obsluhe, môže vyzerať takto:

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
neexistovala alebo neimplementovala rozhranie `IHandleError`, framework to ohlási výnimkou hneď pri štarte. Kde nájdete log web servera, sa
dozviete v článku [Ladenie aplikácie](24-Ladenie-aplikácie.md).

## Časté chyby

- __Zapnuté detaily chýb na produkčnom serveri.__ Výpis súborov, riadkov a zásobníka volaní pomáha útočníkovi spoznať aplikáciu. Pred nasadením
  nastavte v súbore `.env` na serveri `APP_DEBUG=false`. Šablóna `.env.example` má `APP_DEBUG=false`, pri vývoji si ho vo svojom `.env` zapnite (`true`).
- __Prázdny blok `catch`.__ Zachytená a ignorovaná výnimka skryje chybu. Výnimku buď skutočne ošetrite, alebo ju vyhoďte znova.
- __Zachytávanie všetkého.__ Blok `try`/`catch` okolo celej akcie, ktorý pri akejkoľvek chybe zobrazí „Niečo sa pokazilo“, vám zoberie všetky
  informácie potrebné na opravu. Framework to robí lepšie.
- __Nesprávny stavový kód.__ Ak záznam neexistuje, nevracajte prázdnu stránku so stavom 200, ani chybu 500. Použite `HttpException(404)`.
- __Ukončenie skriptu príkazom `die()` alebo `exit`.__ Obídete tým framework – neodošle sa odpoveď, nespracujú sa chyby a nevypíšu sa ladiace
  informácie. Namiesto toho vyhoďte výnimku.
- __Ignorovanie pôvodnej výnimky.__ Pri chybe 500 je skutočná príčina často až v pôvodnej výnimke (napr. `PDOException` s popisom chyby SQL), ktorú
  framework vypíše pod hlavnou chybou. Čítajte celý výpis.

## Zhrnutie

- Chyby môžu byť vývojové, behové a logické. Varovania a upozornenia PHP framework premení na výnimky.
- Framework zachytí každú nezachytenú výnimku, zabalí ju do `HttpException` (štandardne s kódom 500) a zobrazí chybovú stránku alebo JSON.
- Chybu spôsobenú používateľom ohláste príkazom `throw new HttpException(kód, 'správa')` so správnym stavovým kódom (404, 403, 405...).
- Výnimku zachytávajte sami len vtedy, ak na ňu viete rozumne zareagovať. Ostatné nechajte frameworku.
- Framework sám vracia chyby 401, 403 (aj pri chýbajúcom CSRF tokene), 404, 413 a 500.
- Detaily chýb zapína a vypína premenná `APP_DEBUG` v súbore `.env` (na serveri vždy `false`), vzhľad chybovej
  stránky určuje pohľad `App/Views/_Error/error.view.php`.

## Otázky a úlohy na precvičenie

1. Zadajte do prehliadača adresu s neexistujúcim kontrolérom a potom s neexistujúcou akciou. Aký stavový kód vráti server? Overte ho
   v záložke _Network_ vývojárskych nástrojov.
2. Upravte akciu, ktorá zobrazuje detail príspevku, tak, aby pri neexistujúcom `id` vrátila chybu 404 s textom „Príspevok neexistuje“.
3. Nastavte v súbore `.env` `APP_DEBUG=false` a porovnajte, čo uvidí používateľ pri chybe 404 a pri chybe 500.
4. Upravte pohľad `App/Views/_Error/error.view.php` tak, aby chybová stránka používala rozloženie a štýly vašej aplikácie a obsahovala odkaz na
   úvodnú stránku.
5. Pošlite žiadosť na neexistujúcu akciu s hlavičkou `Accept: application/json` (napr. pomocou `curl -H "Accept: application/json" ...`).
   Ako vyzerá odpoveď?
6. Vysvetlite rozdiel medzi chybou 403 a presmerovaním na prihlasovaciu stránku. Kedy framework použije ktorú možnosť?
