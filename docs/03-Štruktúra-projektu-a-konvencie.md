# Štruktúra projektu a konvencie

Framework Vaííčko stavia na princípe _konvencia pred konfiguráciou_: namiesto toho, aby ste mu v konfigurácii vysvetľovali, kde má čo hľadať,
uložíte súbory na miesta a pod názvy, ktoré očakáva. Ak konvencie dodržíte, framework všetko nájde a prepojí sám. Ak ich porušíte, dostanete
chybu, ktorej príčina nemusí byť na prvý pohľad zrejmá – najčastejšie _404 Not Found_ alebo hlásenie, že sa nenašiel súbor či tabuľka.

V tejto kapitole nájdete:

- popis adresárovej štruktúry projektu a čo do ktorého adresára patrí,
- vysvetlenie, ako framework automaticky načítava triedy,
- prehľad konvencií pomenovania kontrolérov, pohľadov, modelov a databázových tabuliek,
- prehľad konfigurácie aplikácie.

Kapitolu môžete čítať priebežne a vracať sa k nej ako k príručke vždy, keď si nebudete istí, kam súbor uložiť alebo ako ho pomenovať.

## Adresáre projektu

```
<root>
├── App/                      ← kód vašej aplikácie
│   ├── Controllers/          ← kontroléry (HomeController.php, ...)
│   ├── Models/               ← modely (Post.php, ...)
│   ├── Views/                ← pohľady
│   │   ├── Home/             ← pohľady kontroléra Home (index.view.php, ...)
│   │   ├── Layouts/          ← rozloženia stránok (root.layout.view.php, ...)
│   │   └── _Error/           ← pohľad na zobrazenie chýb
│   └── Configuration.php     ← konfigurácia aplikácie
├── Framework/                ← zdrojové kódy frameworku (nemeňte)
├── public/                   ← verejne dostupný adresár (document root)
│   ├── index.php             ← vstupný bod aplikácie
│   ├── css/, js/, images/    ← statické súbory
│   └── uploads/              ← nahrané súbory (je potrebné ho vytvoriť)
└── docker/                   ← konfigurácia Docker
    ├── docker-compose.yml
    ├── .env                  ← prihlasovacie údaje k DB
    └── sql/                  ← SQL skripty na inicializáciu DB
```

Svoj kód píšte len do adresárov `App` a `public` (prípadne `docker/sql`). Do adresára `Framework` nezasahujte, môžete však jeho triedy použiť ako vzor
alebo z nich dediť.

Rozdelenie projektu na tieto časti má svoj dôvod:

- __`App`__ obsahuje všetko, čo je špecifické pre vašu aplikáciu. Jeho podadresáre zodpovedajú vrstvám architektúry MVC – modely, pohľady a
  kontroléry (pozri [Architektúra frameworku](04-Architektúra-frameworku.md)).
- __`Framework`__ je spoločný pre všetky aplikácie postavené na Vaííčku. Ak ho nemeníte, môžete si do projektu jednoducho stiahnuť novšiu verziu
  frameworku bez toho, aby ste prišli o svoju prácu.
- __`public`__ je jediný adresár, ku ktorému má prehliadač priamy prístup. Patria sem súbory, ktoré prehliadač sťahuje priamo: štýly, skripty
  JavaScript, obrázky a nahrané súbory. PHP súbory s logikou aplikácie sem nepatria.
- __`docker`__ obsahuje konfiguráciu behového prostredia (pozri [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md)).

> __Pozor!__ Na statické súbory (napr. `public/css/styl.css`) neodkazujte v pohľadoch pevne zapísanou cestou, ale pomocou metódy
> `$link->asset('css/styl.css')`. Metóda vytvorí správnu adresu bez ohľadu na to, v akom adresári aplikácia beží. Pozri
> [Vytváranie URL adries](09-Vytváranie-URL-adries.md).

## Ako framework hľadá triedy

V bežnom PHP skripte musíte každý súbor s triedou načítať príkazom `require`. Vaííčko to robí za vás pomocou mechanizmu __automatického načítania
tried__ (angl. _autoloading_). Vstupný skript `public/index.php` najskôr načíta súbor `Framework/ClassLoader.php`, ktorý pomocou PHP funkcie
`spl_autoload_register()` zaregistruje funkciu na načítanie tried. PHP túto funkciu zavolá vždy, keď narazí na triedu, ktorú ešte nepozná.

Funkcia z plne kvalifikovaného názvu triedy (menný priestor + názov triedy) vytvorí cestu k súboru tak, že oddeľovače menných priestorov `\`
nahradí oddeľovačmi adresárov a pridá príponu `.php`:

| Plne kvalifikovaný názov triedy | Súbor |
|---|---|
| `App\Controllers\HomeController` | `App/Controllers/HomeController.php` |
| `App\Models\Post` | `App/Models/Post.php` |
| `Framework\Core\Model` | `Framework/Core/Model.php` |
| `App\Helpers\Formatter` | `App/Helpers/Formatter.php` |

Ak súbor neexistuje, načítanie skončí výnimkou s hlásením _„Class … file … was not found.“_, v ktorom je uvedená aj cesta, kde framework súbor
hľadal. Toto hlásenie je veľmi užitočné – stačí porovnať uvedenú cestu so skutočným umiestnením a názvom vášho súboru. Výnimkou sú kontroléry:
ak sa nenájde súbor kontroléra určeného parametrom `c` v URL adrese, framework zobrazí chybu _404 Not Found_ a očakávanú cestu k súboru uvidíte
v detailoch chyby (ak je zapnutá konštanta `SHOW_EXCEPTION_DETAILS`).

## Vlastné triedy

Okrem kontrolérov a modelov môžete vytvárať aj ďalšie triedy (napr. pomocné triedy, vlastný autentifikátor). Framework ich načíta automaticky, ak dodržíte
pravidlo, že __menný priestor zodpovedá adresáru__ a __názov triedy zodpovedá názvu súboru__. Napr. trieda `App\Helpers\Formatter` musí byť v súbore
`App/Helpers/Formatter.php`. Pozor na veľké a malé písmená, v OS Linux (aj v _Docker_ kontajneri) sa súbor s iným zápisom nenájde.

```php
<?php

namespace App\Helpers;

class Formatter
{
    public static function date(string $dbDate): string
    {
        return date('j. n. Y', strtotime($dbDate));
    }
}
```

Triedu potom môžete použiť v kontroléri aj v pohľade. Buď ju uveďte plným názvom, alebo ju na začiatku súboru importujte príkazom `use`:

```php
<?php

use App\Helpers\Formatter;

?>
<p>Dátum vytvorenia: <?= Formatter::date('2025-09-22 10:00:00') ?></p>
```

## Konvencie pomenovania

| Čo | Konvencia | Príklad |
|---|---|---|
| Kontrolér | `App\Controllers\<Názov>Controller`, súbor `App/Controllers/<Názov>Controller.php` | `PostController` |
| Akcia | verejná metóda kontroléra s parametrom `Request $request` a návratovou hodnotou `Response` | `public function edit(Request $request): Response` |
| URL adresa akcie | `?c=<názov kontroléra>&a=<názov akcie>` | `?c=post&a=edit&id=5` |
| Pohľad | `App/Views/<Názov kontroléra>/<akcia>.view.php` | `App/Views/Post/edit.view.php` |
| Rozloženie | `App/Views/Layouts/<názov>.layout.view.php` | `root.layout.view.php` |
| Model | `App\Models\<Názov>` v jednotnom čísle, súbor `App/Models/<Názov>.php` | `Post` |
| DB tabuľka | názov modelu malými písmenami v množnom čísle | `posts` |
| Primárny kľúč | stĺpec `id` s `AUTO_INCREMENT` | `id` |
| Cudzí kľúč | názov modelu s malým začiatočným písmenom + `Id` (pri `SnakeConventions` `_id`) | `userId` (`user_id`) |
| Atribúty modelu | `protected`, rovnaký názov ako stĺpec v DB | `protected ?string $text = null;` |

Ako konvencie spolu súvisia, ukazuje nasledujúci príklad. Pre URL adresu `?c=post&a=edit&id=5` framework postupne použije:

1. triedu `App\Controllers\PostController` zo súboru `App/Controllers/PostController.php` (prvé písmeno parametra `c` zmení na veľké a pridá
   `Controller`),
2. jej metódu `edit()`,
3. pohľad `App/Views/Post/edit.view.php` (ak akcia vráti `$this->html()` bez určenia pohľadu),
4. rozloženie `App/Views/Layouts/root.layout.view.php` (podľa konštanty `ROOT_LAYOUT`),
5. a ak akcia pracuje s modelom `App\Models\Post`, tabuľku `posts` s primárnym kľúčom `id`.

### Názvy modelov a tabuliek

Množné číslo názvu tabuľky framework odvodzuje podľa pravidiel __anglického__ jazyka (trieda `Framework\Support\Inflect`). Funguje to aj pre
nepravidelné tvary, napr. `Category` → `categories`, `Person` → `people`, `Address` → `addresses`. Pre slovenské názvy to však nefunguje: model
`Prispevok` by hľadal tabuľku `prispevoks`. Modely, tabuľky aj stĺpce preto odporúčame pomenúvať po anglicky.

Pri viacslovných názvoch modelov dávajte pozor na to, že predvolené konvencie (`DefaultConventions`) názov pred vytvorením množného čísla
prevedú na malé písmená. Model `BlogPost` preto štandardne hľadá tabuľku `blogposts`. Ak v konfigurácii nastavíte `SnakeConventions`, slová sa
oddelia podčiarnikom a model `BlogPost` hľadá tabuľku `blog_posts` (od verzie 3.1.0; staršie verzie aj tu hľadali `blogposts`). Ak chcete tabuľku pomenovať inak, alebo sa názov stĺpca nezhoduje s názvom atribútu, môžete to v modeli
nastaviť pomocou statických atribútov `$tableName`, `$primaryKey` a `$columnsMap`. Podrobnosti nájdete v kapitole
[Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md).

## Konfigurácia aplikácie

Konfigurácia sa nachádza v triede `App\Configuration` (súbor `App/Configuration.php`) vo forme konštánt:

| Konštanta | Význam |
|---|---|
| `APP_NAME` | Názov aplikácie (zobrazuje sa napr. v titulku stránky). |
| `FW_VERSION` | Verzia frameworku. |
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | Prihlasovacie údaje k databázovému serveru. |
| `LOGIN_URL` | URL adresa prihlasovacej stránky, na ktorú sa presmeruje neprihlásený používateľ. |
| `ROOT_LAYOUT` | Názov predvoleného rozloženia stránky. |
| `SHOW_SQL_QUERY` | Ak je `true`, na konci stránky sa zobrazia vykonané SQL dopyty. |
| `DB_CONVENTIONS_CLASS` | Trieda s konvenciami pomenovania tabuliek a stĺpcov (`DefaultConventions` alebo `SnakeConventions`). |
| `SHOW_EXCEPTION_DETAILS` | Ak je `true`, pri chybe sa zobrazia jej detaily (súbor, riadok, zásobník volaní). |
| `AUTH_CLASS` | Trieda autentifikátora. Ak konštantu zakomentujete, autentifikácia bude vypnutá (používateľ nebude nikdy prihlásený). |
| `ERROR_HANDLER_CLASS` | Trieda, ktorá spracováva chyby. |
| `UPLOAD_DIR` | Adresár na ukladanie nahraných súborov (relatívne k adresáru `public`). |
| `UPLOAD_URL` | URL adresa, na ktorej sú nahrané súbory dostupné. |
| `MODEL_REQUIRE_FILLABLE` | Ak je `true` (predvolené), metóda `setFromRequest()` vyžaduje zoznam povolených atribútov (`$fillable`). Pozri [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md). |
| `CONTENT_SECURITY_POLICY` | Voliteľné pravidlá _Content-Security-Policy_, ktoré sa posielajú s HTML stránkami a určujú, odkiaľ môže stránka načítať skripty, štýly, obrázky a pod. Predvolená hodnota `null` znamená, že ochrana je vypnutá. Pozri [Bezpečnosť](27-Bezpečnosť.md). |
| `CONTENT_SECURITY_POLICY_REPORT_ONLY` | Platí len pri zapnutej CSP. Ak je `true` (predvolené), prehliadač pravidlá nevynucuje, porušenia len hlási v konzole. Ak je `false`, pravidlá sa vynucujú. |
| `IDENTITY_SESSION_KEY` | Kľúč, pod ktorým sa v _session_ ukladá prihlásený používateľ. |

Do triedy `Configuration` môžete pridať aj vlastné konštanty, ktoré budete v aplikácii potrebovať, napr. `public const POSTS_PER_PAGE = 10;`.

Konštanty sú dostupné kdekoľvek v aplikácii cez názov triedy, napr. `Configuration::POSTS_PER_PAGE` (s príkazom `use App\Configuration;` na začiatku
súboru) alebo plným názvom `App\Configuration::APP_NAME`, ako to robí aj predvolené rozloženie stránky:

```php
<title><?= App\Configuration::APP_NAME ?></title>
```

> __Tip:__ Hodnoty, ktoré sa v aplikácii opakujú (počet záznamov na stránke, maximálna veľkosť nahrávaného súboru, povolené prípony a pod.),
> nezapisujte priamo do kódu na viacerých miestach, ale definujte ich raz ako konštantu v konfigurácii. Ak ich budete chcieť zmeniť, urobíte to
> na jednom mieste.

## Časté chyby

- __Nesprávne veľké a malé písmená v názve súboru.__ Súbor `App/Controllers/postController.php` alebo `App/Views/post/index.view.php` v MS Windows
  funguje, v _Docker_ kontajneri (Linux) nie. Názov súboru musí presne zodpovedať názvu triedy, resp. názvu kontroléra a akcie.
- __Menný priestor nezodpovedá adresáru.__ Kontrolér uložený v `App/Controllers` musí mať na začiatku `namespace App\Controllers;`. Ak menný
  priestor chýba alebo je iný, framework triedu nenájde.
- __Chýbajúci príkaz `use`.__ Ak v kontroléri použijete triedu `Post` bez príkazu `use App\Models\Post;`, PHP ju bude hľadať v mennom priestore
  `App\Controllers` a skončí chybou.
- __Pohľad v nesprávnom adresári.__ Pohľady kontroléra `PostController` musia byť v adresári `App/Views/Post`, nie `App/Views/Posts` ani
  `App/Views/PostController`.
- __Názov tabuľky v jednotnom čísle alebo po slovensky.__ Model `Post` hľadá tabuľku `posts`, nie `post` ani `prispevky`.
- __Úpravy v adresári `Framework`.__ Ak potrebujete správanie frameworku zmeniť, vytvorte potomka triedy v adresári `App` (napr. vlastný
  autentifikátor alebo obsluhu chýb) a nastavte ho v konfigurácii.

## Zhrnutie

- Váš kód patrí do adresára `App` (PHP) a `public` (statické súbory), adresár `Framework` nemeňte.
- Prehliadač má prístup len k adresáru `public`, jediným vstupom do aplikácie je `public/index.php`.
- Triedy sa načítavajú automaticky: menný priestor zodpovedá adresáru a názov triedy názvu súboru, vrátane veľkých a malých písmen.
- Kontrolér, akcia, pohľad, model a tabuľka sú prepojené konvenciami pomenovania – ich dodržanie vám ušetrí konfiguráciu aj hľadanie chýb.
- Konfigurácia aplikácie je v konštantách triedy `App\Configuration`, kam môžete pridávať aj vlastné konštanty.

## Otázky a úlohy na precvičenie

1. V akom súbore musí byť trieda `App\Services\Mailer`? Aký menný priestor bude mať trieda v súbore `App/Models/Shop/Product.php`?
2. Ktoré súbory (kontrolér, pohľad, model, tabuľka) bude framework hľadať pre URL adresu `?c=article&a=show&id=3`, ak akcia zobrazí model
   `Article`?
3. Vytvorte pomocnú triedu `App\Helpers\Formatter` z tejto kapitoly a použite ju v pohľade `App/Views/Home/index.view.php`.
4. Premenujte súbor triedy `HomeController.php` na `homeController.php` a vyskúšajte úvodnú stránku. Aké hlásenie sa zobrazí? Potom súbor
   premenujte späť.
5. Pridajte do konfigurácie vlastnú konštantu a vypíšte jej hodnotu na úvodnej stránke.
