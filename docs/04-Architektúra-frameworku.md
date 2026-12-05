# Architektúra frameworku

Celý koncept fungovania frameworku _Vaííčko_ je postavený na architektonickom vzore __MVC__ - __Model-View-Controller__. Úlohou frameworku je naučiť sa, ako
MVC architektúra funguje, odľahčiť vývojára od rutinných častí vývoja a sústrediť jeho pozornosť na tvorbu aplikačnej logiky pre vytváranú webovú aplikáciu.

V tejto kapitole sa dozviete:

- čo je architektonický vzor MVC a prečo sa webové aplikácie delia na model, pohľad a kontrolér,
- z akých hlavných tried sa framework skladá a akú úlohu majú,
- čo presne sa deje od chvíle, keď prehliadač pošle požiadavku, až po zobrazenie stránky (životný cyklus požiadavky),
- ako framework zaobchádza s chybami.

Toto je __jediná kapitola, ktorá životný cyklus požiadavky opisuje podrobne__ – ostatné kapitoly sa na ňu odvolávajú. Nemusíte si hneď
zapamätať všetky podrobnosti. Ak chcete najskôr vidieť, ako vznikne jedna konkrétna stránka, prečítajte si kapitolu
[Ako používať framework](05-Ako-používať-framework.md) a k tejto sa vráťte vždy, keď budete chcieť pochopiť, prečo sa framework správa určitým
spôsobom.

## Prečo oddeľovať zodpovednosti

Predstavte si reštauráciu. Hosť (prehliadač) si objedná jedlo u čašníka. __Čašník__ (kontrolér) objednávku prijme, rozhodne, čo treba urobiť, a
požiada __kuchyňu so skladom__ (model) o suroviny a jedlo. Hotové jedlo potom naservíruje na __tanier__ (pohľad) a prinesie ho hosťovi. Čašník
nevarí, kuchár nechodí k stolom a tanier nerozhoduje o tom, čo sa uvarí. Každý má svoju úlohu a ak sa zmení jedna časť (napr. nový tanier),
ostatné to neovplyvní.

Rovnako je to vo webovej aplikácii. Ak je kód rozdelený podľa zodpovedností:

- __ľahšie sa v ňom orientujete__ – viete, že SQL dopyty hľadáte v modeloch a HTML kód v pohľadoch,
- __zmeny majú obmedzený dosah__ – zmena vzhľadu stránky si nevyžaduje zásah do práce s databázou a naopak,
- __kód sa dá opakovane použiť__ – ten istý model používajú rôzne kontroléry, ten istý pohľad môžu zobraziť rôzne akcie,
- __na projekte môže pracovať viac ľudí__ – napr. jeden pripravuje pohľady a druhý logiku aplikácie.

## Použitie architektonického návrhového vzoru MVC

MVC framework, ako už z jeho názvu vyplýva, sa skladá z troch komponentov:

* __Model__ - Tvoria ho triedy, ktoré reprezentujú dátový stav aplikácie. Dáta nemusia byť nutne perzistentne ukladané. Podľa potreby ich je však možné
  ukladať cez napr. dátovú vrstvu do ľubovoľného úložiska, v prípade nášho frameworku do SQL databázy MariaDB. Táto časť je zodpovedná za prácu s dátami,
  ich načítavanie a ukladanie. Nemala by sa v nej vykonávať žiadna aplikačná logika ani generovať odpoveď na požiadavku používateľa.
* __View__ (pohľad) - Je časť architektúry, ktorej úlohou je zobrazenie používateľského rozhrania pre používateľa. V prípade nášho frameworku je výstup
  tvorený `HTML` kódom v kombinácii s `PHP`. Framework nepoužíva žiadny šablónovací systém, ale na tvorbu šablón je použitý jazyk `PHP`. Ani v tejto
  časti by sa nemala vyskytovať žiadna aplikačná logika, jediná akceptovateľná výnimka je logika pre formátovanie HTML odpovede.
* __Controller__ (kontrolér) - Obsahuje triedy, ktoré majú na starosti aplikačnú logiku a reagujú na používateľské vstupy. V prípade webových
  aplikácií ide o reakciu na `HTTP` požiadavku. Po spracovaní požiadavky a vykonaní príslušnej aplikačnej logiky pripraví (ak je to potrebné)
  dáta pre pohľad, vytvorí odpoveď a pošle ju používateľovi. Kontrolér takisto komunikuje s modelom, od ktorého získava dáta a žiada ho o ich
  uloženie. Kontrolér zvyčajne obsahuje aplikačnú logiku spoločnú práve pre jednu entitu (napr. príspevky).

Ako rozpoznať, či kód patrí na správne miesto? Pomôžu vám tieto otázky:

| Otázka | Ak áno, kód patrí do |
|---|---|
| Pracuje kód s databázou (SQL dopyt, uloženie, načítanie záznamu)? | modelu |
| Rozhoduje kód o tom, čo sa má stať (overenie vstupu, oprávnenia, výber odpovede)? | kontroléra |
| Vytvára kód HTML, ktoré uvidí používateľ? | pohľadu |

> __Pozor!__ Typickou chybou začiatočníkov je SQL dopyt v pohľade alebo HTML kód poskladaný v kontroléri. Funguje to, ale porušuje to princíp
> MVC a pri hodnotení semestrálnej práce sa na to prihliada.

## Hlavné časti frameworku

Okrem modelov, pohľadov a kontrolérov, ktoré vytvárate vy, obsahuje framework niekoľko tried, ktoré riadia spracovanie požiadavky. Nemusíte ich
meniť, je však dobré vedieť, akú majú úlohu:

| Trieda | Úloha |
|---|---|
| `Framework\Core\App` | Jadro aplikácie. Vytvorí ostatné objekty, riadi celé spracovanie požiadavky a zachytáva chyby. |
| `Framework\Core\Config` | Nastavenia frameworku (autentifikátor, rozloženie, ladenie a pod.). Vytvára ho metóda `App\Configuration::framework()`. |
| `Framework\Core\Router` | Z URL parametrov `c` a `a` určí kontrolér a akciu, ktorá sa má vykonať. |
| `Framework\Http\Request` | Obsahuje údaje o požiadavke: GET a POST parametre, nahrané súbory, cookies, hlavičky. |
| `Framework\Core\BaseController` | Predok všetkých kontrolérov. Poskytuje pomocné metódy, napr. `html()`, `json()`, `redirect()`, `url()` a `flash()`. |
| `Framework\Http\Responses\Response` | Predok všetkých odpovedí (`ViewResponse`, `JsonResponse`, `RedirectResponse`, `EmptyResponse`). |
| `Framework\Core\Model` | Predok modelov, zabezpečuje ich načítanie, ukladanie a mazanie v databáze. |
| `Framework\DB\Connection` | Pripojenie k databáze pomocou rozšírenia PHP PDO. Používajú ho modely, priamo ho zvyčajne nepotrebujete. |
| `Framework\Support\LinkGenerator` | Vytvára URL adresy akcií a statických súborov (v pohľadoch premenná `$link`). |
| `Framework\Http\Session` | Prístup k údajom uloženým v _session_ (pozri [Session a cookies](22-Session-a-cookies.md)). |
| `Framework\Http\Csrf` | Ochrana proti útoku CSRF – vytvára a overuje token formulárov (v pohľadoch premenná `$csrf`, pozri [Bezpečnosť](27-Bezpečnosť.md)). |
| `Framework\Support\Env` | Načíta súbor `.env` s heslami a sprístupní premenné prostredia (pozri [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md#heslá-a-súbor-env)). |
| `Framework\Core\IAuthenticator` | Rozhranie autentifikátora, ktorý overuje a uchováva prihláseného používateľa. |
| `Framework\Core\ErrorHandler` | Zobrazí chybovú stránku (alebo JSON) pri výnimke. |

## Životný cyklus požiadavky

Každá požiadavka prechádza súborom `public/index.php`, ktorý načíta súbor `.env`, vytvorí inštanciu triedy `App` s konfiguráciou a spustí ju
(metóda `run()`). Samotné spracovanie požiadavky je v metóde `App::handleRequest()`, ktorá má štyri očíslované kroky. Znázorňuje ich nasledujúci
diagram pre požiadavku na uloženie formulára (`?c=post&a=save`):

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant A as App
    participant R as Router
    participant C as Kontrolér
    participant M as Model
    P->>A: POST ?c=post&a=save
    A->>R: 1. processURL()
    R-->>A: PostController, akcia save
    A->>C: 2. authorize(request, "save")
    alt false
        A-->>P: presmerovanie na prihlásenie, 401 (JavaScript) alebo 403 (prihlásený)
    else true
        A->>A: 3. kontrola metódy HTTP (405) a CSRF tokenu (403)
        A->>C: 4. save(request)
        C->>M: $post->save()
        C-->>A: odpoveď (Response), napr. presmerovanie
        A-->>P: odoslanie odpovede (send())
    end
```

Ak počas spracovania nastane výnimka, `App` ju zachytí a odovzdá triede na spracovanie chýb, ktorá pošle prehliadaču chybovú stránku (pozri
[Ako framework zaobchádza s chybami](#ako-framework-zaobchádza-s-chybami)).

### Jeden vstupný bod

To, že všetky požiadavky prechádzajú jediným súborom `public/index.php`, nie je náhoda. Ide o návrhový vzor __Front Controller__ (vstupný
kontrolér). Vďaka nemu sa spoločné činnosti – načítanie tried, spracovanie chýb, overenie prihlásenia – vykonávajú na jednom mieste a nie je
ich potrebné opakovať v každej stránke. Súbor `index.php` je preto krátky (ukážka je mierne zjednodušená):

```php
require __DIR__ . '/../Framework/ClassLoader.php';

use App\Configuration;
use Framework\Core\App;
use Framework\Support\Env;

$debug = false;                                      // kým sa nenačíta .env, platí bezpečný (produkčný) režim

try {
    Env::load(__DIR__ . '/../.env');
    // ... ak súbor .env chýba, vypíše "The file .env is missing. Copy .env.example to .env ..." a skončí
    $debug = Env::getBool('APP_DEBUG');              // vývojový režim zo súboru .env
    $app = new App(Configuration::framework());
    $app->run();
} catch (Throwable $e) {
    error_log('Vaiicko: ' . $e);                     // detaily vždy do logu web servera
    http_response_code(500);
    echo $debug ? 'An error occurred: ' . $e->getMessage() : 'Internal Server Error. The details are in the server log.';
}
```

Blok `catch` zachytí len chyby, ktoré framework sám spracovať nedokáže, napr. chybnú konfiguráciu pred spustením aplikácie. Ich detaily môžu
prezradiť cesty k súborom a iné interné informácie, preto sa zobrazia len vo vývojovom režime. Chyby v kontroléroch a pohľadoch spracuje
framework sám (pozri nižšie).

Konfiguráciu frameworku – objekt `Config` – vytvorí metóda `App\Configuration::framework()` (pozri
[Konfigurácia aplikácie](03-Štruktúra-projektu-a-konvencie.md#konfigurácia-aplikácie)). Framework sám žiadnu triedu aplikácie nepozná,
všetko potrebné dostane práve v tomto objekte.

### Čo sa deje krok za krokom

Ak si chcete jednotlivé kroky pozrieť v kóde, otvorte súbor `Framework/Core/App.php` – metódy `run()` a `handleRequest()` sú napísané tak,
aby sa dali čítať spolu s týmto textom.

__Príprava__ (v `public/index.php` a v konštruktore triedy `App`):

- Súbor `ClassLoader.php` zaregistruje automatické načítanie tried (pozri
  [Štruktúra projektu a konvencie](03-Štruktúra-projektu-a-konvencie.md)). Metóda `Env::load()` načíta premenné zo súboru `.env`.
- Konštruktor triedy `App` dostane konfiguráciu (`Config`) a podľa nej nastaví modely (konvencie pomenovania tabuliek), vytvorí smerovač
  (`Router`), objekt požiadavky (`Request`), generátor odkazov (`LinkGenerator`) a autentifikátor podľa nastavenia `authClass`. Zároveň
  zaregistruje obsluhu chýb PHP.
- Metóda `run()` zapne vyrovnávaciu pamäť výstupu (funkcia `ob_start()`). Všetko, čo by sa odteraz vypísalo, sa neodošle hneď prehliadaču, ale
  uloží sa do pamäte. Potom zavolá `handleRequest()`.

__1. Smerovanie.__ `Router` (metóda `processURL()`) z parametrov `c` a `a` určí kontrolér a akciu. Overí, že:

- názvy sú platné identifikátory (len písmená bez diakritiky, číslice a podčiarnik),
- trieda kontroléra existuje, je potomkom `BaseController` a jej názov sa zhoduje so zápisom v URL adrese vrátane veľkých a malých písmen
  (`?c=blogpost` pre `BlogPostController` nestačí),
- kontrolér má verejnú metódu s presne rovnakým názvom ako akcia, ktorá má návratový typ `Response` (metódy zdedené od `BaseController`
  akciami nie sú).

Ak niečo z toho neplatí, výsledkom je chyba _404 - Not Found_. Potom aplikácia odovzdá kontroléru odkaz na seba (metóda `setApp()`), čím
kontrolér dostane aj vlastnosť `$this->user` s aktuálnym používateľom.

__2. Autorizácia.__ Aplikácia zavolá metódu kontroléra `authorize()`. Predvolená implementácia v `BaseController` povoľuje akcie len prihláseným
používateľom, verejný kontrolér ju preto musí prepísať (pozri [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md)). Ak
`authorize()` vráti `false`:

- __prihlásený používateľ__ dostane chybu _403 Forbidden_ (rovnako každý používateľ, ak nie je nastavené `loginUrl`),
- __požiadavka z JavaScriptu__ (AJAX, `fetch()`, požiadavka o JSON) neprihláseného používateľa dostane chybu _401 Unauthorized_, na ktorú má
  reagovať JavaScript. Presmerovanie by `fetch()` potichu nasledoval a namiesto dát by dostal HTML prihlasovacej stránky. Stránka sa v tomto
  prípade nezapamätá,
- __neprihlásený používateľ__ je presmerovaný na prihlasovaciu stránku (nastavenie `loginUrl`). Framework si pritom zapamätá, kam chcel ísť
  (pri odoslanom formulári stránku s formulárom), aby ho tam po prihlásení mohol vrátiť (`redirectToIntended()`).

Akcia sa v týchto prípadoch vôbec nevykoná.

__3. Bezpečnostné kontroly.__ Až po autorizácii framework overí:

- __metódu HTTP__ – ak má akcia atribút `#[AllowedMethods('POST')]` a požiadavka prišla inou metódou (napr. z odkazu metódou GET), skončí chybou
  _405 Method Not Allowed_. Atribút funguje len s príkazom `use Framework\Http\AllowedMethods;` – bez neho skončí chybou 500 s návodom. Prečo
  akcie, ktoré menia dáta, musia prijímať len POST, vysvetľuje kapitola [Spracovanie formulárov](20-Spracovanie-formulárov.md).
- __CSRF token__ – ak ide o požiadavku, ktorá môže meniť dáta (`POST`, `PUT`, `PATCH`, `DELETE`), musí obsahovať platný token (z formulára cez
  `<?= $csrf->field() ?>` alebo z hlavičky `X-CSRF-Token`). Ak chýba alebo je neplatný, požiadavka skončí chybou _403 Forbidden_. Ak bol
  odoslaný formulár väčší ako limit PHP `post_max_size`, PHP všetky jeho dáta zahodí a výsledkom je chyba _413_ (pozri
  [Bezpečnosť](27-Bezpečnosť.md)).

Poradie má dôvod: neprihlásený používateľ, ktorému medzičasom vypršala session, je pri odoslaní formulára presmerovaný na prihlásenie (krok 2)
a nedostane nezrozumiteľnú chybu 403 kvôli neplatnému tokenu.

__4. Akcia.__ Zavolá sa metóda akcie s objektom `Request` ako parametrom. Akcia pracuje s modelmi a musí vrátiť objekt typu `Response`, inak
nastane chyba.

__Odoslanie odpovede.__ Metóda `run()` zavolá metódu `send()` odpovede. Tá najskôr skontroluje, či kontrolér niečo nevypísal (ak áno, skončí
chybou _„It is not allowed to send any output (e.g. echo) from the controller.“_), nastaví stavový kód HTTP a vygeneruje obsah odpovede. Pohľad
sa teda vykoná až v tejto chvíli – aj chyby v pohľadoch preto spracuje framework. Ak je zapnuté nastavenie `showSqlQuery`, pod stránku sa
nakoniec vypíšu vykonané SQL dopyty (pozri [Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md)).

### Ako sa vytvorí stránka z pohľadu

Pri odpovedi typu `ViewResponse` (výsledok `$this->html()`) sa pri odoslaní deje ešte toto:

- Dáta, ktoré ste odovzdali metóde `html()` ako asociatívne pole, sa „rozbalia“ na samostatné premenné (PHP funkcia `extract()`). Z prvku
  `['posts' => $posts]` sa v pohľade stane premenná `$posts`.
- Do každého pohľadu sa navyše automaticky odovzdajú premenné `$user` (prihlásený používateľ), `$link` (generátor odkazov), `$csrf` (CSRF token
  pre formuláre), `$flash` (jednorazové správy pre používateľa) a `$view` (nastavenie rozloženia a titulku stránky, napr.
  `$view->setTitle('Príspevky')`).
- Pohľad sa vykoná v samostatnej funkcii: vidí len tieto premenné, nie `$this` ani premenné frameworku.
- Výstup pohľadu sa zachytí do premennej `$contentHTML` a tá sa vloží do rozloženia stránky (štandardne `root.layout.view.php`). Rozloženie
  dostane rovnaké pomocné premenné (`$user`, `$link`, `$csrf`, `$flash`, `$view`) a `$contentHTML`, ale __nie dáta z kontroléra__. Titulok, ktorý
  pohľad nastavil cez `$view->setTitle()`, si rozloženie prečíta cez `$view->getTitle()` (pozri
  [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md)).

> __Pozor!__ Názvy `user`, `link`, `csrf`, `flash`, `view`, `contentHTML` a `this` sú vyhradené. Ak ich použijete pre vlastné dáta, napr.
> `$this->html(['user' => $nejakyPouzivatel])`, skončí stránka chybou (`LogicException`) s návodom. Použite iný názov, napr. `'profile' => ...`.

### Ako framework zaobchádza s chybami

Framework zaregistruje vlastnú obsluhu chýb PHP, ktorá každé upozornenie (_warning_), oznámenie (_notice_) a podobne premení na výnimku. To má
dôležitý dôsledok: aj „drobnosť“, ako je použitie nedefinovanej premennej alebo prístup k neexistujúcemu prvku poľa, __zastaví spracovanie
požiadavky a zobrazí chybovú stránku__. Je to zámer – chyby sa tak nedajú prehliadnuť a odhalíte ich hneď počas vývoja.

Výnimku, ktorá nastane kdekoľvek počas spracovania (aj v pohľade), zachytí metóda `run()`. Zahodí všetok doteraz vytvorený výstup (aby sa
nemiešal s chybovou stránkou) a zavolá `handleError()`. Tá výnimku zabalí do triedy `HttpException`, ak ňou ešte nie je: neexistujúci záznam
(`ModelNotFoundException`, napr. z `Post::getOneOrFail()`) dostane kód _404_, ostatné chyby kód _500_. Chyby s kódom 500 a vyšším zapíše do
logu web servera. Potom výnimku odovzdá triede určenej nastavením `errorHandlerClass`. Predvolená trieda `ErrorHandler` zobrazí pohľad
`App/Views/_Error/error.view.php`, prípadne vráti chybu vo formáte JSON, ak klient o JSON žiada. Podrobnosti nájdete v kapitole
[Ošetrovanie chýb](23-Ošetrovanie-chýb.md).

## Zhrnutie

- MVC delí aplikáciu na model (dáta), pohľad (zobrazenie) a kontrolér (logika a riadenie). Každá časť má jasne vymedzenú zodpovednosť.
- Všetky požiadavky prechádzajú jediným vstupným bodom `public/index.php` (vzor Front Controller), ktorý spustí aplikáciu – triedu `App`.
- Životný cyklus požiadavky (`App::handleRequest()`): 1. `Router` určí kontrolér a akciu (inak 404), 2. `authorize()` rozhodne o prístupe
  (predvolene len pre prihlásených; inak presmerovanie na prihlásenie, 401 alebo 403), 3. framework overí metódu HTTP (405) a CSRF token (403),
  4. akcia vráti odpoveď (`Response`), ktorú aplikácia odošle.
- Pohľad dostane dáta ako premenné a pomocné premenné `$user`, `$link`, `$csrf`, `$flash`, `$view` a vloží sa do spoločného rozloženia stránky.
- Kontrolér nesmie nič vypisovať a každé upozornenie PHP sa považuje za chybu.

## Otázky na zamyslenie

1. Do ktorej časti MVC patrí: a) overenie, či má používateľ právo zmazať príspevok, b) SQL dopyt na posledných desať príspevkov, c) cyklus,
   ktorý vypíše príspevky ako zoznam `<ul>`?
2. Prečo framework zakazuje výpis (napr. `echo`) z kontroléra? Čo by sa stalo s výstupom, ak by akcia vypísala text a potom vrátila presmerovanie?
3. Aký je rozdiel medzi odpoveďou na požiadavku neprihláseného a prihláseného používateľa, ktorému `authorize()` nepovolí vykonať akciu? Prečo
   požiadavka z JavaScriptu dostane namiesto presmerovania chybu 401?
4. Prečo framework kontroluje CSRF token až po autorizácii? Čo by uvidel neprihlásený používateľ s vypršanou session, keby to bolo naopak?
5. Otvorte súbor `Framework/Core/App.php` a nájdite v metóde `handleRequest()` kroky 1 až 4 z tejto kapitoly.
