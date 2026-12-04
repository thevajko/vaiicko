# Vytvorenie vlastnej stránky

V predchádzajúcej kapitole ste videli, ako framework spracuje žiadosť: z URL adresy zistí kontrolér a akciu, spustí ju a výsledok vloží do
rozloženia stránky. Teraz je čas tento postup využiť a vytvoriť si __prvú vlastnú stránku__. Hoci bude zatiaľ zobrazovať len statický text,
prejdete pri nej všetkými krokmi, ktoré budete pri tvorbe semestrálnej práce opakovať stále dokola – pri každom zozname, formulári aj detaile
záznamu.

V tejto kapitole sa dozviete:

- ako pridať novú stránku (akciu) do existujúceho kontroléra,
- ako vytvoriť úplne nový kontrolér,
- ako framework z URL adresy nájde triedu kontroléra, metódu akcie a súbor pohľadu,
- prečo na veľkých a malých písmenách v názvoch záleží a aké chyby sa pri tom najčastejšie robia.

## Tri kúsky jednej stránky

Každá stránka vo frameworku Vaííčko vzniká spoluprácou troch častí, ktoré musia mať navzájom zladené názvy:

| Časť | Kde sa nachádza | Príklad |
|------|-----------------|---------|
| __URL adresa__ | parametre `c` (kontrolér) a `a` (akcia) | `?c=Home&a=myPage` |
| __Akcia__ | verejná metóda triedy kontroléra v adresári `App/Controllers`, ktorá vracia `Response` | `HomeController::myPage()` |
| __Pohľad__ | súbor v adresári `App/Views/<Kontrolér>/` | `App/Views/Home/myPage.view.php` |

Framework si tieto väzby __odvodzuje z názvov__ – nikde ich nekonfigurujete. Tomuto prístupu sa hovorí _konvencia pred konfiguráciou_
(angl. _convention over configuration_) a používa ho väčšina moderných frameworkov (Laravel, Ruby on Rails, ASP.NET MVC). Výhodou je, že
napíšete menej kódu. Nevýhodou je, že preklep v názve sa neprejaví chybou pri písaní, ale až keď stránku otvoríte v prehliadači.
Prehľad všetkých konvencií nájdete v kapitole [Štruktúra projektu a konvencie](03-Štruktúra-projektu-a-konvencie.md).

## Vytvorenie stránky s použitím existujúceho kontroléra

Ak chcete pridať vlastnú stránku do svojho projektu, môžete vytvoriť novú akciu v rámci existujúceho kontroléra. Postup je nasledovný:

1. Vytvorte novú metódu v triede kontroléra, napr. v súbore `App/Controllers/HomeController.php` vytvorte metódu `myPage()`. Kontrolér
   `HomeController` má metódu `authorize()` prepísanú tak, že vracia `true`, preto bude aj nová akcia dostupná všetkým, aj neprihláseným
   používateľom.

```php
public function myPage(Request $request): Response
{
    return $this->html();
}
```

> __Pozor!__ Nezabudnite, že každá metóda, ktorá je akciou, musí byť verejná (`public`), ako parameter dostane inštanciu triedy `Request` a musí vracať
> návratovú hodnotu typu `Response`!

Metóda `html()` bez parametrov znamená: _„Zobraz pohľad, ktorý sa volá rovnako ako táto akcia.“_ Framework zostaví cestu k pohľadu z názvu
kontroléra a akcie, v našom prípade `App/Views/Home/myPage.view.php`. Ako pohľadu poslať dáta a ako zvoliť iný pohľad, sa dozviete v kapitolách
[Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md) a [Tvorba zložitejších pohľadov](11-Tvorba-zložitejších-pohľadov.md).

2. Na zobrazenie nejakého obsahu ako odpovede pre používateľa, vytvorte pohľad `myPage.view.php` v adresári `App/Views/Home/`. Pozor na správne uvedenie veľkých
   a malých písmen v názvoch súborov. Obsah súboru môže vyzerať takto:

```php
<h1>
    Hello World!
</h1>
```

Všimnite si, že pohľad neobsahuje značky `<html>`, `<head>` ani `<body>`. Tie dodá __rozloženie stránky__ (_layout_), do ktorého framework
obsah pohľadu vloží. Preto bude mať aj vaša nová stránka rovnaké menu a štýly ako úvodná stránka frameworku. Viac v kapitole
[Rozloženie celej stránky](12-Rozloženie-celej-stránky.md).

> __Pozor!__ V OS Windows Vám pomenovanie súborov bude fungovať bez ohľadu na správne uvedenie veľkých a malých písmen, ale v OS Linux (aj v _Docker_
> kontajneri) pri nepresne uvedenom názve sa súbor nenájde!

3. Do okna prehliadača napíšte URL adresu [http://localhost/?c=Home&a=myPage](http://localhost/?c=Home&a=myPage) a uvidíte výsledok. Kedže `Home` kontrolér sa
   nemusí uvádzať (ak nie je definovaný parameter `c`, použije sa `Home`), je možné URL adresu skrátiť
   na [http://localhost/?a=myPage](http://localhost/?a=myPage). Vaša prvá stránka je hotová!

Podobne platí, že ak v URL adrese chýba parameter `a`, použije sa akcia `index`. Adresa `http://localhost/` je preto len skratkou pre
`http://localhost/?c=Home&a=index`.

## Vytvorenie stránky s novým kontrolérom

Pridávať všetky stránky do kontroléra `HomeController` by nebolo rozumné – kontrolér by sa rýchlo stal neprehľadným. Kontroléry slúžia na
__zoskupenie akcií, ktoré spolu súvisia__. Typicky má každá „agenda“ aplikácie vlastný kontrolér: príspevky spravuje `PostController`,
používateľov `UserController`, objednávky `OrderController`. Akcie v ňom potom zodpovedajú operáciám nad touto agendou (`index` – zoznam,
`add` – formulár na pridanie, `edit` – úprava, `delete` – zmazanie a pod.).

1. Ak chcete použiť vlastný nový kontrolér, musíte ho najskôr vytvoriť. Všetky kontroléry sa musia nachádzať v adresári `App/Controllers/` a v mennom priestore
   `App\Controllers`. Nazvite ho napr. `MyFirstController` (súbor `App/Controllers/MyFirstController.php`). Nezabudnite, že všetky kontroléry musia byť
   potomkom triedy `Framework\Core\BaseController` a musia implementovať akciu `index()`. Ak má byť stránka dostupná aj neprihláseným
   používateľom, musí kontrolér prepísať aj metódu `authorize()` (pozri nižšie).

2. V novom kontroléri vytvorte metódu `myPage()`. Celý kód triedy kontroléra môže vyzerať takto:

```php
<?php

namespace App\Controllers;

use Framework\Core\BaseController;
use Framework\Http\Request;
use Framework\Http\Responses\Response;

class MyFirstController extends BaseController
{
    public function authorize(Request $request, string $action): bool
    {
        return true;
    }

    public function index(Request $request): Response
    {
        return $this->html();
    }

    public function myPage(Request $request): Response
    {
        return $this->html();
    }
}
```

Prejdime si jednotlivé časti kódu:

- `namespace App\Controllers;` – menný priestor musí presne zodpovedať adresáru, v ktorom je súbor uložený. Framework podľa neho hľadá súbor
  triedy (menný priestor `App\Controllers` → adresár `App/Controllers`).
- Príkazy `use` – sprístupňujú triedy z iných menných priestorov pod krátkym názvom. Bez nich by ste museli písať napr.
  `\Framework\Http\Request`. Ak niektorý `use` chýba, PHP nahlási chybu, že trieda neexistuje.
- `extends BaseController` – od predka kontrolér zdedí pomocné metódy `html()`, `redirect()`, `url()` a `json()` a tiež metódu `authorize()`.
- `authorize()` – rozhoduje, kto smie akcie kontroléra spustiť. Zdedená metóda povoľuje akcie __len prihláseným používateľom__. Keďže naša
  stránka má byť verejná, metódu prepíšeme tak, aby vždy vrátila `true`.
- `index()` – predok ju deklaruje ako abstraktnú, takže ju musí mať každý kontrolér. Je to akcia, ktorá sa spustí, ak v URL adrese chýba
  parameter `a`.

3. Vytvorte pohľad `myPage.view.php` v adresári `App/Views/MyFirst/`. Obsah súboru môže byť rovnaký ako v predchádzajúcom príklade. Ak plánujete
   otvárať aj akciu `index`, vytvorte aj pohľad `App/Views/MyFirst/index.view.php`.

4. Do okna prehliadača napíšte URL adresu [http://localhost/?c=MyFirst&a=myPage](http://localhost/?c=MyFirst&a=myPage) a uvidíte výsledok.

> __Pozor!__ Framework zmení na veľké len prvé písmeno parametra `c`. Adresa `?c=myFirst` preto bude fungovať, ale `?c=myfirst` skončí chybou
> _404 - Not Found_, pretože by sa hľadal súbor `MyfirstController.php`.

> __Pozor!__ Kontrolér nesmie nič vypisovať priamo (napr. príkazmi `echo`, `print_r` alebo `var_dump`). Všetok výstup musí ísť cez odpoveď, ktorú akcia
> vráti. Ak kontrolér niečo vypíše, framework zobrazí chybu „It is not allowed to send any output (e.g. echo) from the controller.“ Ako hľadať chyby
> bez výpisov z kontroléra, sa dozviete v článku [Ladenie aplikácie](24-Ladenie-aplikácie.md).

> __Pozor!__ Predok `BaseController` štandardne povoľuje spustenie akcií __len prihláseným používateľom__. Ak v novom kontroléri metódu
> `authorize()` neprepíšete, neprihlásený používateľ bude namiesto vašej stránky presmerovaný na prihlasovaciu stránku. Je to zámer – na
> neverejnú stránku tak nezabudnete pridať kontrolu prihlásenia. Verejnú stránku musíte povoliť explicitne. Ak majú byť verejné len niektoré
> akcie, môžete to v `authorize()` rozlíšiť podľa názvu akcie:
>
> ```php
> public function authorize(Request $request, string $action): bool
> {
>     return $action === 'index' || $this->user->isLoggedIn();
> }
> ```
>
> Viac nájdete v kapitole [Autorizácia](26-Autorizácia.md).

## Čo sa deje pod kapotou

Aby ste vedeli chyby rýchlo nájsť, je užitočné poznať, ako presne framework z adresy `?c=MyFirst&a=myPage` dospeje k zobrazenej stránke:

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant R as Router
    participant L as ClassLoader
    participant C as MyFirstController
    participant V as ViewResponse
    P->>R: GET ?c=MyFirst&a=myPage
    R->>L: trieda MyFirstController?
    L-->>R: súbor nájdený
    R->>C: myPage($request)
    C->>V: html()
    V-->>P: 200 OK, HTML stránka
```

1. __Smerovač__ (trieda `Framework\Core\Router`) prečíta parameter `c`, zmení jeho prvé písmeno na veľké a pridá príponu `Controller`.
   Overí tiež, že názov kontroléra aj akcie obsahuje len písmená bez diakritiky, číslice a podčiarnik – inak hneď vráti chybu 404.
2. __Zavádzač tried__ (`ClassLoader`) premení plný názov triedy `App\Controllers\MyFirstController` na cestu k súboru
   `App/Controllers/MyFirstController.php`. Ak súbor neexistuje, výsledkom je chyba 404.
3. Smerovač overí, že trieda je potomkom `BaseController` a má __verejnú__ metódu s názvom akcie, ktorý sa zhoduje __presne, vrátane
   veľkých a malých písmen__. Súkromná (`private`), chránená (`protected`) ani statická metóda akciou byť nemôže, rovnako ako verejné metódy
   zdedené od predka `BaseController` (napr. `authorize()`) – výsledkom je opäť chyba 404. Akciou je len metóda, ktorá má uvedený
   __návratový typ `Response`__ (alebo jeho potomka, napr. `ViewResponse`). Verejná pomocná metóda bez neho, napr.
   `public function formatPrice(): string`, sa tak z URL adresy omylom zavolať nedá. Pomocné metódy však aj tak píšte ako `private`.
   Všetky akcie aplikácie vypíše príkaz `php tools/routes.php` (pozri [Bezpečnosť](27-Bezpečnosť.md#prehľad-akcií-aplikácie)).
4. Framework zavolá `authorize()` a ak vráti `true`, spustí samotnú akciu. Ak vráti `false`, neprihláseného používateľa presmeruje na
   prihlásenie a prihlásenému zobrazí chybu 403.
5. Metóda `html()` zostaví názov pohľadu z __názvu kontroléra a akcie tak, ako sú zapísané v URL adrese__, a vytvorí odpoveď
   `ViewResponse`, ktorá pohľad vykoná a vloží do rozloženia.

## Časté chyby

| Príznak | Pravdepodobná príčina |
|---------|-----------------------|
| _404 - Not Found_ | Preklep v parametri `c` alebo `a` (aj vo veľkosti písmen akcie), chýbajúca prípona `Controller` v názve triedy alebo súboru, akcia nie je `public`, nesprávny `namespace`. |
| _500_ s hláškou `Failed to open stream` a cestou k súboru `.view.php` | Pohľad neexistuje, je v nesprávnom adresári, alebo sa názov súboru líši vo veľkosti písmen. |
| _500_ s hláškou o abstraktnej metóde | Kontrolér neimplementuje akciu `index()`. |
| _500_ s hláškou `must be of type App\Controllers\Request` | V kontroléri chýba príkaz `use` pre triedu `Request` (podobne pre `Response`), PHP preto názov hľadá v mennom priestore kontroléra. |
| _500_ s hláškou o návratovej hodnote | Akcia nevracia odpoveď, typicky chýba príkaz `return`. |
| Presmerovanie na prihlasovaciu stránku | Kontrolér neprepisuje metódu `authorize()`, a preto je prístupný len prihláseným používateľom. |
| _500_ „It is not allowed to send any output…“ | V kontroléri je `echo`, `var_dump` alebo prázdny riadok pred `<?php`. |

Pozor na veľkosť písmen v názve akcie. Názvy metód v PHP síce __nerozlišujú__ veľké a malé písmená, framework však vyžaduje, aby sa názov
akcie v URL adrese zhodoval s názvom metódy presne. Adresa `?a=MYPAGE` preto skončí chybou 404, hoci metóda `myPage()` existuje. Dôvod je
praktický: podľa názvu akcie sa hľadá aj súbor pohľadu a názvy súborov v Linuxe veľkosť písmen rozlišujú, takže pohľad `MYPAGE.view.php`
by sa aj tak nenašiel. V odkazoch preto vždy píšte názov akcie presne tak, ako je zapísaný v kóde – najlepšie tak, že adresy nebudete písať
ručne, ale necháte ich vygenerovať metódou `url()` (pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md)).

> __Tip:__ Ak máte v konfigurácii zapnuté nastavenie `showExceptionDetails`, framework pod chybovou hláškou zobrazí aj podrobnosti – napríklad
> presnú cestu k súboru, ktorý sa nepodarilo nájsť. Čítajte ich pozorne, väčšinou z nich príčinu vyčítate okamžite.

## Zhrnutie

- Stránku tvorí trojica: URL adresa (`?c=...&a=...`), akcia (verejná metóda kontroléra) a pohľad (`App/Views/<Kontrolér>/<akcia>.view.php`).
- Kontrolér je trieda v mennom priestore `App\Controllers`, jeho názov končí na `Controller`, dedí od `BaseController` a musí mať akciu `index()`.
- Bez prepísania metódy `authorize()` je kontrolér dostupný len prihláseným používateľom. Verejný kontrolér musí v `authorize()` vrátiť `true`.
- Akcia je verejná metóda s parametrom `Request $request` a návratovým typom `Response`, napr. `return $this->html();`. Bez uvedeného
  návratového typu `: Response` metóda akciou nie je (chyba 404).
- Pohľad obsahuje len fragment HTML, celú stránku dotvorí rozloženie.
- Pri názvoch súborov, tried a akcií záleží na veľkých a malých písmenách, aj keď vo Windows sa to nemusí prejaviť.

## Otázky a úlohy na precvičenie

1. Vytvorte v kontroléri `HomeController` akciu `about` s pohľadom, ktorý zobrazí niekoľko viet o vás. Pridajte na ňu odkaz do menu
   v súbore `App/Views/Layouts/root.layout.view.php` (inšpirujte sa odkazom na stránku _Contact_).
2. Vytvorte kontrolér `ProductController` s akciami `index` a `detail` a s pohľadmi, ktoré budú zobrazovať len nadpis. Overte, že obe akcie
   fungujú, a vyskúšajte, čo zobrazí adresa `?c=product` bez parametra `a`.
3. Zmeňte vo svojom kontroléri modifikátor akcie `detail` z `public` na `private`. Akú chybu framework zobrazí a prečo?
4. Premenujte súbor pohľadu tak, aby začínal veľkým písmenom (napr. `Detail.view.php`). Funguje stránka vo vašom prostredí? Ako by sa
   správala na serveri s OS Linux?
5. Vysvetlite, prečo adresa `?c=product` funguje, ale `?c=PRODUCT` v _Docker_ kontajneri skončí chybou 404.
6. Odstráňte z kontroléra `ProductController` metódu `authorize()` a otvorte jeho stránku ako neprihlásený používateľ. Čo sa stane? Upravte
   `authorize()` tak, aby akcia `index` bola verejná a akcia `detail` len pre prihlásených.
