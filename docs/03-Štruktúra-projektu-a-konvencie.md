# Štruktúra projektu a konvencie

Framework Vaííčko stavia na princípe _konvencia pred konfiguráciou_: namiesto toho, aby ste mu v konfigurácii vysvetľovali, kde má čo hľadať,
uložíte súbory na miesta a pod názvy, ktoré očakáva. Ak konvencie dodržíte, framework všetko nájde a prepojí sám. Ak ich porušíte, dostanete
chybu, ktorej príčina nemusí byť na prvý pohľad zrejmá – najčastejšie _404 - Not Found_ alebo hlásenie, že sa nenašiel súbor či tabuľka.

V tejto kapitole nájdete:

- popis adresárovej štruktúry projektu a čo do ktorého adresára patrí,
- vysvetlenie, ako framework automaticky načítava triedy,
- prehľad konvencií pomenovania kontrolérov, pohľadov, modelov a databázových tabuliek,
- kde je konfigurácia aplikácie.

Kapitolu môžete čítať priebežne a vracať sa k nej ako k príručke vždy, keď si nebudete istí, kam súbor uložiť alebo ako ho pomenovať.

## Adresáre projektu

```
<root>
├── App/                      ← kód vašej aplikácie
│   ├── Auth/                 ← autentifikácia (DbAuthenticator.php – prihlasovanie používateľov z DB)
│   ├── Controllers/          ← kontroléry (HomeController.php, AuthController.php, ...)
│   ├── Models/               ← modely (User.php, ...)
│   ├── Views/                ← pohľady
│   │   ├── Home/             ← pohľady kontroléra Home (index.view.php, ...)
│   │   ├── Layouts/          ← rozloženia stránok (root.layout.view.php, ...)
│   │   └── _Error/           ← pohľad na zobrazenie chýb
│   └── Configuration.php     ← konfigurácia aplikácie a frameworku
├── Framework/                ← zdrojové kódy frameworku (nemeňte)
│   ├── Core/                 ← jadro (App.php, Config.php, BaseController.php, Model.php, ...)
│   ├── Support/              ← pomocné triedy (Env.php na načítanie .env, LinkGenerator.php, ...)
│   └── ...                   ← ďalšie časti (Auth, DB, Http)
├── public/                   ← verejne dostupný adresár (document root)
│   ├── index.php             ← vstupný bod aplikácie
│   ├── css/, js/, images/    ← statické súbory
│   └── uploads/              ← nahrané súbory (obsahuje .htaccess, ktorý zakazuje spúšťanie skriptov)
├── docker/                   ← konfigurácia Docker
│   ├── docker-compose.yml
│   └── sql/                  ← SQL skripty na inicializáciu DB (01-schema.sql, 02-data.sql)
├── migrations/               ← zmeny štruktúry DB (migrácie), vykoná ich tools/migrate.php
├── tools/                    ← pomocné skripty (migrate.php, routes.php, check-views.php)
├── .htaccess                 ← poistka: zakáže prístup ku všetkému mimo public/ (pozri Inštalácia)
├── .env.example              ← šablóna súboru .env (je v gite)
└── .env                      ← prihlasovacie údaje k DB (vytvoríte ho z .env.example, nie je v gite)
```

Svoj kód píšte len do adresárov `App` a `public` (prípadne `docker/sql` a `migrations`). Heslá a ďalšie citlivé údaje patria do súboru `.env`. Do adresára `Framework` nezasahujte, môžete však jeho triedy použiť ako vzor
alebo z nich dediť.

Rozdelenie projektu na tieto časti má svoj dôvod:

- __`App`__ obsahuje všetko, čo je špecifické pre vašu aplikáciu. Jeho podadresáre zodpovedajú vrstvám architektúry MVC – modely, pohľady a
  kontroléry (pozri [Architektúra frameworku](04-Architektúra-frameworku.md)).
- __`Framework`__ je spoločný pre všetky aplikácie postavené na Vaííčku. Ak ho nemeníte, môžete si do projektu jednoducho stiahnuť novšiu verziu
  frameworku bez toho, aby ste prišli o svoju prácu.
- __`public`__ je jediný adresár, ku ktorému má prehliadač priamy prístup. Patria sem súbory, ktoré prehliadač sťahuje priamo: štýly, skripty
  JavaScript, obrázky a nahrané súbory. PHP súbory s logikou aplikácie sem nepatria.
- __`docker`__ obsahuje konfiguráciu behového prostredia (pozri [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md)).
- __`.env`__ obsahuje heslá a ďalšie údaje, ktoré sa líšia podľa prostredia (váš počítač, server). Nie je v gite, v repozitári je len jeho šablóna
  `.env.example`. Pozri [Heslá a súbor `.env`](02-Práca-s-Dockerom-a-databázou.md#heslá-a-súbor-env).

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
ak sa nenájde súbor kontroléra určeného parametrom `c` v URL adrese, framework zobrazí chybu _404 - Not Found_ a očakávanú cestu k súboru uvidíte
v detailoch chyby (vo vývojovom režime, `APP_DEBUG=true` v `.env`).

## Vlastné triedy

Okrem kontrolérov a modelov môžete vytvárať aj ďalšie triedy (napr. pomocné triedy, vlastný autentifikátor). Framework ich načíta automaticky, ak dodržíte
pravidlo, že __menný priestor zodpovedá adresáru__ a __názov triedy zodpovedá názvu súboru__. Napr. trieda `App\Helpers\Formatter` musí byť v súbore
`App/Helpers/Formatter.php`. Pozor na veľké a malé písmená: vo Windows sa súbor `formatter.php` nájde aj tak, na serveri s OS Linux, kam
budete aplikáciu nasadzovať, však nie.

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
<p>Dátum vytvorenia: <?= e(Formatter::date('2025-09-22 10:00:00')) ?></p>
```

Funkcia `e()` ošetrí vypisovanú hodnotu proti útoku XSS. Každú hodnotu, ktorú v pohľade vypisujete, vypisujte cez `<?= e(...) ?>`
(podrobne v kapitole [Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md)).

## Konvencie pomenovania

| Čo | Konvencia | Príklad |
|---|---|---|
| Kontrolér | `App\Controllers\<Názov>Controller`, súbor `App/Controllers/<Názov>Controller.php` | `PostController` |
| Akcia | verejná metóda kontroléra s parametrom `Request $request` a návratovým typom `Response` (bez neho metóda nie je akcia) | `public function edit(Request $request): Response` |
| URL adresa akcie | `?c=<názov kontroléra>&a=<názov akcie>` (akcia `index` sa neuvádza) | `?c=post&a=edit&id=5`, `?c=post` |
| Pohľad | `App/Views/<Názov kontroléra>/<akcia>.view.php` | `App/Views/Post/edit.view.php` |
| Rozloženie | `App/Views/Layouts/<názov>.layout.view.php` | `root.layout.view.php` |
| Model | `App\Models\<Názov>` v jednotnom čísle, súbor `App/Models/<Názov>.php` | `Post` |
| DB tabuľka | názov modelu malými písmenami v anglickom množnom čísle | `posts` |
| Primárny kľúč | stĺpec `id` s `AUTO_INCREMENT` | `id` |
| Cudzí kľúč | názov modelu s malým začiatočným písmenom + `Id` | `userId` |
| Vlastnosti modelu | `protected`, rovnaký názov ako stĺpec v DB | `protected ?string $text = null;` |

Ako konvencie spolu súvisia, ukazuje nasledujúci príklad. Pre URL adresu `?c=post&a=edit&id=5` framework postupne použije:

1. triedu `App\Controllers\PostController` zo súboru `App/Controllers/PostController.php` (prvé písmeno parametra `c` zmení na veľké a pridá
   `Controller`),
2. jej metódu `edit()`,
3. pohľad `App/Views/Post/edit.view.php` (ak akcia vráti `$this->html()` bez určenia pohľadu),
4. rozloženie `App/Views/Layouts/root.layout.view.php` (podľa nastavenia `rootLayout`),
5. a ak akcia pracuje s modelom `App\Models\Post`, tabuľku `posts` s primárnym kľúčom `id`.

Odkazy v aplikácii nepíšte ručne, ale nechajte ich vytvoriť metódou `$link->url('post.edit', ['id' => 5])` (pozri
[Vytváranie URL adries](09-Vytváranie-URL-adries.md)). Vytvorí adresu presne v tvare, aký framework očakáva.

### Anglické názvy v kóde, slovenské texty pre používateľa

Množné číslo názvu tabuľky framework odvodzuje podľa pravidiel __anglického__ jazyka. Funguje to aj pre nepravidelné tvary, napr. `Category` →
`categories`, `Person` → `people`. Pre slovenské názvy to však nefunguje: model `Prispevok` by hľadal tabuľku `prispevoks` (chybové hlásenie
vám to aj prezradí). Triedy, tabuľky aj stĺpce preto pomenúvajte __po anglicky__. Texty, ktoré vidí používateľ (menu, nadpisy, popisy polí
formulára, hlásenia), píšte __po slovensky__ – tak to robí aj vzorová aplikácia.

## Konfigurácia aplikácie

Konfigurácia sa nachádza v triede `App\Configuration` (súbor `App/Configuration.php`) a má dve časti:

- __nastavenia aplikácie__ – konštanty, ktoré používa váš kód (napr. názov aplikácie alebo adresár na nahrané súbory),
- __nastavenia frameworku__ – statická metóda `framework()`, ktorá vytvorí objekt triedy `Framework\Core\Config`. Vstupný skript
  `public/index.php` ho odovzdá frameworku pri vytvorení aplikácie (`new App(Configuration::framework())`).

Konštanty aplikácie:

| Konštanta | Význam |
|---|---|
| `APP_NAME` | Názov aplikácie (zobrazuje sa napr. v titulku stránky). |
| `LOGIN_URL` | URL adresa prihlasovacej stránky pre nastavenie `loginUrl`. Je zapísaná ručne, lebo konfigurácia vzniká skôr, ako sa dajú vytvárať odkazy. V pohľadoch a kontroléroch používajte `$link->url('auth.login')`. |
| `UPLOAD_DIR` | Adresár na ukladanie nahraných súborov (relatívne k adresáru `public`). |
| `UPLOAD_URL` | Cesta k nahraným súborom vzhľadom na `public/` (`uploads/`), adresu vytvorí `$link->asset(Configuration::UPLOAD_URL . $súbor)`. |

Do triedy `Configuration` môžete pridať aj vlastné konštanty, ktoré budete v aplikácii potrebovať, napr. `public const POSTS_PER_PAGE = 10;`.
Konštanty sú dostupné kdekoľvek v aplikácii cez názov triedy, napr. `Configuration::POSTS_PER_PAGE` (s príkazom `use App\Configuration;` na začiatku
súboru) alebo plným názvom `App\Configuration::APP_NAME`:

```php
<p>Vitajte v aplikácii <?= e(App\Configuration::APP_NAME) ?>.</p>
```

> __Tip:__ Hodnoty, ktoré sa v aplikácii opakujú (počet záznamov na stránke, maximálna veľkosť nahrávaného súboru, povolené prípony a pod.),
> nezapisujte priamo do kódu na viacerých miestach, ale definujte ich raz ako konštantu v konfigurácii.

Nastavenia frameworku sa zadávajú ako __pomenované parametre__ konštruktora triedy `Config`, napr. `showSqlQuery: true`. Každé nastavenie má
predvolenú hodnotu a v súbore `App/Configuration.php` je pri každom nastavení komentár, čo znamená. Na začiatku stačí vedieť, že vývojový režim
(zobrazenie podrobností chýb) zapína premenná `APP_DEBUG=true` v súbore `.env`, nie úprava konfigurácie. Prihlasovacie údaje k databáze
v konfigurácii nie sú – sú v súbore `.env` (pozri [Heslá a súbor `.env`](02-Práca-s-Dockerom-a-databázou.md#heslá-a-súbor-env)). Prehľad
všetkých nastavení s predvolenými hodnotami nájdete v kapitole [Prehľad API frameworku](30-Prehľad-tried-Request-a-Response.md).

## Časté chyby

- __Nesprávne veľké a malé písmená v názve súboru.__ Súbor `App/Controllers/postController.php` alebo `App/Views/post/index.view.php` vo Windows
  funguje, na serveri s OS Linux nie. Názov súboru musí presne zodpovedať názvu triedy, resp. názvu kontroléra a akcie. Zápis kontroléra
  v URL adrese framework kontroluje všade: `?c=blogpost` pre `BlogPostController` skončí chybou 404 aj vo Windows (v detailoch chyby je
  uvedené, ako sa trieda volá).
- __Menný priestor nezodpovedá adresáru.__ Kontrolér uložený v `App/Controllers` musí mať na začiatku `namespace App\Controllers;`. Ak menný
  priestor chýba alebo je iný, framework triedu nenájde.
- __Chýbajúci príkaz `use`.__ Ak v kontroléri použijete triedu `Post` bez príkazu `use App\Models\Post;`, PHP ju bude hľadať v mennom priestore
  `App\Controllers` a skončí chybou.
- __Pohľad v nesprávnom adresári.__ Pohľady kontroléra `PostController` musia byť v adresári `App/Views/Post`, nie `App/Views/Posts` ani
  `App/Views/PostController`.
- __Názov tabuľky v jednotnom čísle alebo po slovensky.__ Model `Post` hľadá tabuľku `posts`, nie `post` ani `prispevky`.
- __Úpravy v adresári `Framework`.__ Ak potrebujete správanie frameworku zmeniť, vytvorte potomka triedy v adresári `App` (napr. vlastný
  autentifikátor alebo obsluhu chýb) a nastavte ho v konfigurácii.

## Pre pokročilých

### Konvencie pomenovania tabuliek a stĺpcov

Pravidlá z tabuľky vyššie platia pre predvolené konvencie – triedu `Framework\DB\DefaultConventions` (nastavenie `dbConventionsClass`).
Viacslovný názov modelu prevedú pred vytvorením množného čísla na malé písmená, model `BlogPost` preto hľadá tabuľku `blogposts`. Ak v konfigurácii
nastavíte `dbConventionsClass: SnakeConventions::class`, slová sa oddelia podčiarnikom: model `BlogPost` hľadá tabuľku `blog_posts`, cudzí kľúč
je `user_id` a stĺpec `created_at` patrí vlastnosti `$createdAt` (názov vlastnosti sa teda s názvom stĺpca nezhoduje). Vlastné pravidlá
vytvoríte triedou, ktorá implementuje rozhranie `Framework\DB\IDbConvention`.

Pre jeden model môžete pravidlá zmeniť statickými vlastnosťami `$tableName`, `$primaryKey` a `$columnsMap`. Podrobnosti nájdete v kapitole
[Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md).

### Objekt `Config`

Objekt `Config` sa po vytvorení už nedá zmeniť. Pri jeho vytvorení framework hneď overí, že triedy uvedené v nastaveniach `authClass`,
`errorHandlerClass` a `dbConventionsClass` existujú a implementujú požadované rozhranie. Ak nie, aplikácia skončí chybou so zrozumiteľným
popisom. V kontroléri sú nastavenia dostupné cez `$this->app->getConfig()`, napr. `$this->app->getConfig()->showSqlQuery`. Verziu frameworku
obsahuje konštanta `Framework\Core\App::VERSION`.

## Zhrnutie

- Váš kód patrí do adresára `App` (PHP) a `public` (statické súbory), zmeny databázy do `migrations`. Adresár `Framework` nemeňte.
- Prehliadač má prístup len k adresáru `public`, jediným vstupom do aplikácie je `public/index.php`.
- Triedy sa načítavajú automaticky: menný priestor zodpovedá adresáru a názov triedy názvu súboru, vrátane veľkých a malých písmen.
- Kontrolér, akcia, pohľad, model a tabuľka sú prepojené konvenciami pomenovania – ich dodržanie vám ušetrí konfiguráciu aj hľadanie chýb.
- Názvy v kóde a v databáze píšte po anglicky, texty pre používateľa po slovensky.
- Konfigurácia je v triede `App\Configuration`: nastavenia aplikácie sú konštanty (môžete pridávať aj vlastné), nastavenia frameworku sú
  parametre objektu `Config` v metóde `framework()`. Heslá sú v súbore `.env`.

## Otázky a úlohy na precvičenie

1. V akom súbore musí byť trieda `App\Services\Mailer`? Aký menný priestor bude mať trieda v súbore `App/Models/Shop/Product.php`?
2. Ktoré súbory (kontrolér, pohľad, model, tabuľka) bude framework hľadať pre URL adresu `?c=article&a=show&id=3`, ak akcia zobrazí model
   `Article`?
3. Vytvorte pomocnú triedu `App\Helpers\Formatter` z tejto kapitoly a použite ju v pohľade `App/Views/Home/index.view.php`.
4. Otvorte adresy `http://localhost/?c=home` a `http://localhost/?c=HOME`. Prečo prvá funguje a druhá skončí chybou 404? Čo o príčine
   prezradia podrobnosti chyby?
5. Pridajte do konfigurácie vlastnú konštantu a vypíšte jej hodnotu na úvodnej stránke (nezabudnite na `e()`).
6. Nastavte v metóde `Configuration::framework()` parameter `authClass` na neexistujúcu triedu, napr. `authClass: 'App\Auth\Neexistuje'`, a
   obnovte stránku. Aké hlásenie sa zobrazí? Prečo je výhodné, že framework konfiguráciu kontroluje hneď pri jej vytvorení? Potom nastavenie
   vráťte späť.
