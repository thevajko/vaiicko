# Vytvorenie vlastnej stránky

V predchádzajúcej kapitole ste videli, ako framework spracuje požiadavku: z URL adresy zistí kontrolér a akciu, spustí ju a výsledok vloží do
rozloženia stránky. Teraz je čas tento postup využiť a vytvoriť si __prvú vlastnú stránku__. Hoci bude zatiaľ zobrazovať len statický text,
prejdete pri nej všetkými krokmi, ktoré budete pri tvorbe semestrálnej práce opakovať stále dokola – pri každom zozname, formulári aj detaile
záznamu.

V tejto kapitole sa dozviete:

- ako pridať novú stránku (akciu) do existujúceho kontroléra,
- ako vytvoriť úplne nový kontrolér a prečo je nový kontrolér najskôr prístupný len prihláseným používateľom,
- ako framework z URL adresy nájde triedu kontroléra, metódu akcie a súbor pohľadu,
- prečo na veľkých a malých písmenách v názvoch záleží a aké chyby sa pri tom najčastejšie robia.

## Tri kúsky jednej stránky

Každá stránka vo frameworku Vaííčko vzniká spoluprácou troch častí, ktoré musia mať navzájom zladené názvy:

| Časť | Kde sa nachádza | Príklad |
|------|-----------------|---------|
| __URL adresa__ | parametre `c` (kontrolér) a `a` (akcia) | `?c=home&a=myPage` |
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

> __Pozor!__ Každá metóda, ktorá je akciou, musí byť verejná (`public`), ako parameter dostane inštanciu triedy `Request` a musí mať uvedený
> návratový typ `Response`. Metóda bez `: Response` nie je akcia a jej adresa skončí chybou 404.

Metóda `html()` bez parametrov znamená: _„Zobraz pohľad, ktorý sa volá rovnako ako táto akcia.“_ Framework zostaví cestu k pohľadu z názvu
kontroléra a akcie, v našom prípade `App/Views/Home/myPage.view.php`. Ako pohľadu poslať dáta a ako zvoliť iný pohľad, sa dozviete v kapitolách
[Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md) a [Tvorba zložitejších pohľadov](11-Tvorba-zložitejších-pohľadov.md).

2. Na zobrazenie nejakého obsahu ako odpovede pre používateľa vytvorte pohľad `myPage.view.php` v adresári `App/Views/Home/`. Pozor na správne
   uvedenie veľkých a malých písmen v názvoch súborov. Obsah súboru môže vyzerať takto:

```php
<?php

/** @var \Framework\Support\View $view */

$view->setTitle('Moja stránka');
?>

<h1>
    Hello World!
</h1>
```

Všimnite si, že pohľad neobsahuje značky `<html>`, `<head>` ani `<body>`. Tie dodá __rozloženie stránky__ (_layout_), do ktorého framework
obsah pohľadu vloží. Preto bude mať aj vaša nová stránka rovnaké menu a štýly ako úvodná stránka frameworku. Volanie `$view->setTitle()` nastaví
titulok stránky – rozloženie ho zobrazí na karte prehliadača ako _Moja stránka | Vaííčko MVC FW_. Komentár `/** @var ... */` nie je povinný,
pomôže však vývojovému prostrediu (napr. _PhpStorm_) napovedať metódy premennej `$view`. Viac v kapitole
[Rozloženie celej stránky](12-Rozloženie-celej-stránky.md).

> __Pozor!__ Vo Windows bude súbor `myPage.view.php` nájdený, aj keď ho pomenujete `mypage.view.php`. Na serveri s OS Linux, kam budete aplikáciu
> nasadzovať, sa však súbor s iným zápisom nenájde. Názov súboru píšte presne ako názov akcie.

3. Do okna prehliadača napíšte URL adresu [http://localhost/?c=home&a=myPage](http://localhost/?c=home&a=myPage) a uvidíte výsledok. Keďže
   kontrolér `home` sa nemusí uvádzať (ak nie je definovaný parameter `c`, použije sa `home`), je možné URL adresu skrátiť
   na [http://localhost/?a=myPage](http://localhost/?a=myPage). Vaša prvá stránka je hotová!

Podobne platí, že ak v URL adrese chýba parameter `a`, použije sa akcia `index`. Adresa `http://localhost/` je preto len skratkou pre
`http://localhost/?c=home&a=index`.

## Vytvorenie stránky s novým kontrolérom

Pridávať všetky stránky do kontroléra `HomeController` by nebolo rozumné – kontrolér by sa rýchlo stal neprehľadným. Kontroléry slúžia na
__zoskupenie akcií, ktoré spolu súvisia__. Typicky má každá „agenda“ aplikácie vlastný kontrolér: príspevky spravuje `PostController`,
používateľov `UserController`, objednávky `OrderController`. Akcie v ňom potom zodpovedajú operáciám nad touto agendou (`index` – zoznam,
`add` – formulár na pridanie, `edit` – úprava, `delete` – zmazanie a pod.).

1. Ak chcete použiť vlastný nový kontrolér, musíte ho najskôr vytvoriť. Všetky kontroléry sa musia nachádzať v adresári `App/Controllers/` a v mennom priestore
   `App\Controllers`. Nazvite ho napr. `MyFirstController` (súbor `App/Controllers/MyFirstController.php`). Všetky kontroléry musia byť
   potomkom triedy `Framework\Core\BaseController` a musia implementovať akciu `index()`.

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
        return true;   // stránky tohto kontroléra môže vidieť ktokoľvek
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
  `\Framework\Http\Request`. Ak niektorý `use` chýba, PHP hľadá triedu v mennom priestore kontroléra (napr. `App\Controllers\Request`) a skončí
  chybou (pozri [Časté chyby](#časté-chyby)).
- `extends BaseController` – od predka kontrolér zdedí pomocné metódy, napr. `html()`, `redirect()`, `url()` a `json()`, a tiež metódu
  `authorize()`.
- `authorize()` – rozhoduje, kto smie akcie kontroléra spustiť (pozri nasledujúcu časť).
- `index()` – predok ju deklaruje ako abstraktnú, takže ju musí mať každý kontrolér. Je to akcia, ktorá sa spustí, ak v URL adrese chýba
  parameter `a`.

3. Vytvorte pohľad `myPage.view.php` v adresári `App/Views/MyFirst/`. Obsah súboru môže byť rovnaký ako v predchádzajúcom príklade. Ak plánujete
   otvárať aj akciu `index`, vytvorte aj pohľad `App/Views/MyFirst/index.view.php`.

4. Do okna prehliadača napíšte URL adresu [http://localhost/?c=myFirst&a=myPage](http://localhost/?c=myFirst&a=myPage) a uvidíte výsledok.

> __Pozor!__ Framework zmení na veľké len prvé písmeno parametra `c` a výsledok musí presne zodpovedať názvu triedy. Adresa `?c=myFirst` preto
> funguje, ale `?c=myfirst` skončí chybou _404 - Not Found_ (trieda `MyfirstController` neexistuje, v detailoch chyby uvidíte, že sa volá
> `MyFirstController`). Adresy preto nepíšte ručne, ale vytvárajte ich metódou `$link->url('myFirst.myPage')`, ktorá zápis vytvorí vždy správne
> (pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md)).

> __Pozor!__ Kontrolér nesmie nič vypisovať priamo (napr. príkazmi `echo`, `print_r` alebo `var_dump`). Všetok výstup musí ísť cez odpoveď, ktorú akcia
> vráti. Ak kontrolér niečo vypíše, framework zobrazí chybu „It is not allowed to send any output (e.g. echo) from the controller.“ Ako hľadať chyby
> bez výpisov z kontroléra, sa dozviete v kapitole [Ladenie aplikácie](24-Ladenie-aplikácie.md).

## Kto smie stránku vidieť: metóda `authorize()`

Toto je pravidlo, na ktoré začiatočníci narazia najčastejšie:

> __Pozor!__ __Nový kontrolér je predvolene prístupný len prihláseným používateľom.__ Zdedená metóda `authorize()` z `BaseController` vracia
> `true` len pre prihláseného používateľa. Ak ju v novom kontroléri neprepíšete, neprihlásený návštevník bude namiesto vašej stránky
> __presmerovaný na prihlasovaciu stránku__ – hoci v kóde nie je žiadna chyba.

Framework zavolá `authorize()` pred každou akciou kontroléra a dostane názov akcie v parametri `$action`. Ak metóda vráti `true`, akcia sa
vykoná. Ak vráti `false`, neprihláseného používateľa framework presmeruje na prihlásenie a prihlásenému zobrazí chybu _403 - Forbidden_. Je to
zámer, nazýva sa to _predvolené zamietnutie_ (angl. _default deny_): na neverejnú stránku tak nezabudnete pridať kontrolu prihlásenia,
verejnú stránku musíte povoliť explicitne. Typické tvary metódy:

```php
// celý kontrolér je verejný
public function authorize(Request $request, string $action): bool
{
    return true;
}

// akcia index je verejná, ostatné akcie len pre prihlásených
public function authorize(Request $request, string $action): bool
{
    return $action === 'index' || $this->user->isLoggedIn();
}
```

Vlastnosť `$this->user` má každý kontrolér od predka `BaseController` a predstavuje __aktuálneho používateľa__ (objekt triedy `AppUser`).
Metóda `$this->user->isLoggedIn()` vráti `true`, ak je používateľ prihlásený, `$this->user->getId()` vráti jeho ID (pre neprihláseného `null`)
a `$this->user->getName()` jeho meno. Ako prihlásenie funguje, vysvetľuje kapitola [Autentifikácia](25-Autentifikácia.md), ako obmedziť akcie
napr. len na administrátora alebo len na autora záznamu, kapitola [Autorizácia](26-Autorizácia.md). Prihlásiť sa môžete ako používateľ _admin_
s heslom _admin_.

## Čo sa deje pod kapotou

Aby ste vedeli chyby rýchlo nájsť, je užitočné poznať, ako presne framework z adresy `?c=myFirst&a=myPage` dospeje k zobrazenej stránke:

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant A as App
    participant R as Router
    participant C as MyFirstController
    participant V as ViewResponse
    P->>A: GET ?c=myFirst&a=myPage
    A->>R: processURL()
    R-->>A: MyFirstController, akcia myPage (inak 404)
    A->>C: authorize(request, "myPage")
    C-->>A: true (inak presmerovanie na prihlásenie alebo 403)
    A->>C: myPage(request)
    C-->>A: $this->html() → ViewResponse
    A->>V: send()
    V-->>P: 200 OK, pohľad vložený do rozloženia
```

1. __Smerovač__ (trieda `Framework\Core\Router`) prečíta parameter `c`, zmení jeho prvé písmeno na veľké a pridá príponu `Controller`.
   Overí tiež, že názov kontroléra aj akcie obsahuje len písmená bez diakritiky, číslice a podčiarnik – inak hneď vráti chybu 404.
2. __Zavádzač tried__ (`ClassLoader`) premení plný názov triedy `App\Controllers\MyFirstController` na cestu k súboru
   `App/Controllers/MyFirstController.php`. Ak súbor neexistuje alebo sa názov triedy líši vo veľkosti písmen, výsledkom je chyba 404.
3. Smerovač overí, že trieda je potomkom `BaseController` a má __verejnú__ metódu s názvom akcie, ktorý sa zhoduje __presne, vrátane
   veľkých a malých písmen__, a ktorá má __návratový typ `Response`__. Súkromná (`private`), chránená (`protected`) ani statická metóda akciou
   byť nemôže, rovnako ako verejné metódy zdedené od predka `BaseController` (napr. `authorize()`) – výsledkom je opäť chyba 404. Verejná
   pomocná metóda bez návratového typu `Response`, napr. `public function formatPrice(): string`, sa tak z URL adresy omylom zavolať nedá.
4. __Aplikácia__ (trieda `App`) zavolá `authorize()` a ak vráti `true`, spustí samotnú akciu. Ak vráti `false`, neprihláseného používateľa
   presmeruje na prihlásenie a prihlásenému zobrazí chybu 403.
5. Metóda `html()` zostaví názov pohľadu z názvu kontroléra a akcie a vytvorí odpoveď `ViewResponse`. Aplikácia ju odošle: pohľad sa vykoná
   a vloží do rozloženia.

Celý životný cyklus požiadavky (aj s kontrolou metódy HTTP a CSRF tokenu pri formulároch) opisuje kapitola
[Architektúra frameworku](04-Architektúra-frameworku.md#životný-cyklus-požiadavky).

Všetky akcie aplikácie, ich URL adresy a povolené metódy HTTP vypíše nástroj `tools/routes.php`. Spustite ho v kontajneri `web` (v koreňovom
adresári projektu):

```bash
docker compose -f docker/docker-compose.yml exec web php tools/routes.php
```

Ak vaša metóda v zozname chýba, framework ju za akciu nepovažuje (pozri [Bezpečnosť](27-Bezpečnosť.md)).

## Časté chyby

| Príznak | Pravdepodobná príčina |
|---------|-----------------------|
| _404 - Not Found_ | Preklep v parametri `c` alebo `a`, iný zápis veľkých a malých písmen (`?c=myfirst`, `?a=MYPAGE`), chýbajúca prípona `Controller` v názve triedy alebo súboru, akcia nie je `public`, akcia nemá návratový typ `Response`, nesprávny `namespace`. Presný dôvod je v detailoch chyby (pri `APP_DEBUG=true`). |
| Presmerovanie na prihlasovaciu stránku | Kontrolér neprepisuje metódu `authorize()`, a preto je prístupný len prihláseným používateľom. |
| _500_ s hláškou `The view file … was not found` | Pohľad neexistuje, je v nesprávnom adresári, alebo sa názov súboru líši vo veľkosti písmen. V hláške je uvedená presná cesta, kde ho framework hľadal. |
| _500_ s hláškou `Declaration of App\Controllers\MyFirstController::index(App\Controllers\Request $request) … must be compatible with …` | V kontroléri chýba príkaz `use Framework\Http\Request;` (podobne pre `Response`), PHP preto názov hľadá v mennom priestore kontroléra. |
| _500_ s hláškou o abstraktnej metóde (`contains 1 abstract method`) | Kontrolér neimplementuje akciu `index()`. |
| _500_ s hláškou `Return value must be of type …Response, none returned` | Akcia nevracia odpoveď, typicky chýba príkaz `return`. |
| _500_ „It is not allowed to send any output…“ | V kontroléri je `echo`, `var_dump` alebo prázdny riadok pred `<?php`. |

Pozor na veľkosť písmen v názve akcie. Názvy metód v PHP síce __nerozlišujú__ veľké a malé písmená, framework však vyžaduje, aby sa názov
akcie v URL adrese zhodoval s názvom metódy presne. Adresa `?a=MYPAGE` preto skončí chybou 404, hoci metóda `myPage()` existuje. Dôvod je
praktický: podľa názvu akcie sa hľadá aj súbor pohľadu a názvy súborov v Linuxe veľkosť písmen rozlišujú, takže pohľad `MYPAGE.view.php`
by sa aj tak nenašiel. Najlepšie je adresy nepísať ručne, ale nechať ich vygenerovať metódou `url()` (pozri
[Vytváranie URL adries](09-Vytváranie-URL-adries.md)).

> __Tip:__ Vo vývojovom režime (`APP_DEBUG=true` v súbore `.env`) framework pod chybovou hláškou zobrazí aj podrobnosti – napríklad presnú
> cestu k súboru, ktorý sa nepodarilo nájsť. Čítajte ich pozorne, väčšinou z nich príčinu vyčítate okamžite. Ďalšie typické chyby nájdete
> v kapitole [Časté chyby a ich riešenie](35-Časté-chyby-a-ich-riešenie.md).

## Zhrnutie

- Stránku tvorí trojica: URL adresa (`?c=...&a=...`), akcia (verejná metóda kontroléra) a pohľad (`App/Views/<Kontrolér>/<akcia>.view.php`).
- Kontrolér je trieda v mennom priestore `App\Controllers`, jeho názov končí na `Controller`, dedí od `BaseController` a musí mať akciu `index()`.
- __Bez prepísania metódy `authorize()` je kontrolér dostupný len prihláseným používateľom.__ Verejný kontrolér musí v `authorize()` vrátiť `true`,
  aktuálneho používateľa predstavuje `$this->user`.
- Akcia je verejná metóda s parametrom `Request $request` a návratovým typom `Response`, napr. `return $this->html();`. Bez uvedeného
  návratového typu `: Response` metóda akciou nie je (chyba 404).
- Pohľad obsahuje len fragment HTML, celú stránku dotvorí rozloženie. Titulok stránky nastavíte v pohľade cez `$view->setTitle()`.
- Pri názvoch súborov, tried a akcií záleží na veľkých a malých písmenách, aj keď vo Windows sa to pri názvoch súborov nemusí prejaviť.

## Otázky a úlohy na precvičenie

1. Vytvorte v kontroléri `HomeController` akciu `about` s pohľadom, ktorý zobrazí niekoľko viet o vás a nastaví titulok stránky _O mne_.
   Pridajte na ňu odkaz do menu v súbore `App/Views/Layouts/root.layout.view.php` (inšpirujte sa odkazom na stránku _Kontakt_, vrátane
   zvýraznenia aktívnej položky cez `$link->isCurrent()`).
2. Vytvorte kontrolér `ProductController` s akciami `index` a `detail` a s pohľadmi, ktoré budú zobrazovať len nadpis. Overte, že obe akcie
   fungujú, a vyskúšajte, čo zobrazí adresa `?c=product` bez parametra `a`.
3. Zmeňte vo svojom kontroléri modifikátor akcie `detail` z `public` na `private`. Akú chybu framework zobrazí a prečo? Potom ho vráťte
   a namiesto toho zmažte návratový typ `: Response`. Čo sa zmení? Overte to aj výpisom nástroja `tools/routes.php`.
4. Odstráňte z kontroléra príkaz `use Framework\Http\Request;` a obnovte stránku. Akú chybu PHP zobrazí? Potom príkaz vráťte.
5. Vysvetlite, prečo adresa `?c=product` funguje, ale `?c=PRODUCT` skončí chybou 404.
6. Odstráňte z kontroléra `ProductController` metódu `authorize()` a otvorte jeho stránku ako neprihlásený používateľ. Čo sa stane? Upravte
   `authorize()` tak, aby akcia `index` bola verejná a akcia `detail` len pre prihlásených. Overte obe akcie pred prihlásením aj po ňom.
