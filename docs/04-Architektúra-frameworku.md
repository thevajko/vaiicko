# Architektúra frameworku

Celý koncept fungovania frameworku _Vaííčko_ je postavený na architektonickom vzore __MVC__ - __Model-View-Controller__. Úlohou frameworku je naučiť sa, ako
MVC architektúra funguje, odľahčiť vývojára od rutinných častí vývoja a sústrediť jeho pozornosť na tvorbu aplikačnej logiky pre vytváranú webovú aplikáciu.

V tejto kapitole sa dozviete:

- čo je architektonický vzor MVC a prečo sa webové aplikácie delia na model, pohľad a kontrolér,
- z akých hlavných tried sa framework skladá a akú úlohu majú,
- čo presne sa deje od chvíle, keď prehliadač pošle žiadosť, až po zobrazenie stránky,
- ako framework zaobchádza s chybami.

Kapitola je prehľadová. Nemusíte si hneď zapamätať všetky podrobnosti – vráťte sa k nej, keď budete chcieť pochopiť, prečo sa framework správa
určitým spôsobom.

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
  ich načítavanie a ukladanie. Nemala by sa v nej vykonávať žiadna aplikačná logika ani generovať odpoveď na žiadosť používateľa.
* __View__ - Je časť architektúry, ktorej úlohou je zobrazenie používateľského rozhrania (pohľadu) pre používateľa. V prípade nášho frameworku je výstup
  tvorený `HTML` kódom v kombinácii s `PHP`. Framework nepoužíva žiadny šablónovací systém, ale na tvorbu šablón je použitý jazyk `PHP`. Ani v tejto
  časti by sa nemala vyskytovať žiadna aplikačná logika, jediná akceptovateľná výnimka je logika pre formátovanie HTML odpovede.
* __Controller__ - Obsahuje triedy, ktoré majú na starosti aplikačnú logiku a reagujú na používateľské vstupy. V prípade webových aplikácií ide o
  reakciu na `HTTP` žiadosť. Po spracovaní žiadosti a vykonaní príslušnej aplikačnej logiky, pripraví (ak je to potrebné) dáta pre pohľad, vytvorí pohľad a pošle používateľovi ako odpoveď na jeho žiadosť. Vrstva takisto komunikuje s modelom, od ktorého získava dáta a žiada ho o ich uloženie. Kontrolér zvyčajne obsahuje aplikačnú logiku spoločnú práve pre jednu entitu.

Proces spracovania požiadavky od používateľa sa riadi procesmi definovanými v architektúre MVC a postupne sa s nimi zoznámite.

Ako rozpoznať, či kód patrí na správne miesto? Pomôžu vám tieto otázky:

| Otázka | Ak áno, kód patrí do |
|---|---|
| Pracuje kód s databázou (SQL dopyt, uloženie, načítanie záznamu)? | modelu |
| Rozhoduje kód o tom, čo sa má stať (overenie vstupu, oprávnenia, výber odpovede)? | kontroléra |
| Vytvára kód HTML, ktoré uvidí používateľ? | pohľadu |

> __Pozor!__ Typickou chybou začiatočníkov je SQL dopyt v pohľade alebo HTML kód poskladaný v kontroléri. Funguje to, ale porušuje to princíp
> MVC a pri hodnotení semestrálnej práce sa na to prihliada.

## Hlavné časti frameworku

Okrem modelov, pohľadov a kontrolérov, ktoré vytvárate vy, obsahuje framework niekoľko tried, ktoré riadia spracovanie žiadosti. Nemusíte ich meniť, je
však dobré vedieť, akú majú úlohu:

| Trieda | Úloha |
|---|---|
| `Framework\Core\App` | Jadro aplikácie. Vytvorí ostatné objekty, riadi celé spracovanie žiadosti a zachytáva chyby. |
| `Framework\Core\Config` | Nastavenia frameworku (autentifikátor, rozloženie, ladenie a pod.). Vytvára ho metóda `App\Configuration::framework()`. |
| `Framework\Core\Router` | Z URL parametrov `c` a `a` určí kontrolér a akciu, ktorá sa má vykonať. |
| `Framework\Http\Request` | Obsahuje údaje o žiadosti: GET a POST parametre, nahrané súbory, cookies, hlavičky. |
| `Framework\Core\BaseController` | Predok všetkých kontrolérov. Poskytuje pomocné metódy `html()`, `json()`, `redirect()` a `url()`. |
| `Framework\Http\Responses\Response` | Predok všetkých odpovedí (`ViewResponse`, `JsonResponse`, `RedirectResponse`, `EmptyResponse`). |
| `Framework\Core\Model` | Predok modelov, zabezpečuje ich načítanie, ukladanie a mazanie v databáze. |
| `Framework\DB\Connection` | Pripojenie k databáze pomocou rozšírenia PHP PDO. Používajú ho modely, priamo ho zvyčajne nepotrebujete. |
| `Framework\Support\LinkGenerator` | Vytvára URL adresy akcií a statických súborov (v pohľadoch premenná `$link`). |
| `Framework\Http\Session` | Prístup k údajom uloženým v _session_ (pozri [Session a cookies](22-Session-a-cookies.md)). |
| `Framework\Http\Csrf` | Ochrana proti útoku CSRF – vytvára a overuje token formulárov (v pohľadoch premenná `$csrf`, pozri [Bezpečnosť](27-Bezpečnosť.md)). |
| `Framework\Support\Env` | Načíta súbor `.env` s heslami a sprístupní premenné prostredia (pozri [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md#heslá-a-súbor-env)). |
| `Framework\Core\IAuthenticator` | Rozhranie autentifikátora, ktorý overuje a uchováva prihláseného používateľa. |
| `Framework\Core\ErrorHandler` | Zobrazí chybovú stránku (alebo JSON) pri výnimke. |

## Spracovanie žiadosti

Každá žiadosť prechádza súborom `public/index.php`, ktorý načíta súbor `.env`, vytvorí inštanciu triedy `App` s konfiguráciou a spustí ju. Ďalší postup znázorňuje nasledujúci diagram:

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant A as App
    participant R as Router
    participant C as Kontrolér
    participant M as Model
    participant V as Pohľad (ViewResponse)
    P->>A: HTTP žiadosť (?c=post&a=index)
    A->>R: processURL()
    R-->>A: PostController, akcia index
    A->>C: authorize(request, "index")
    alt akcia nie je povolená
        A-->>P: presmerovanie na prihlásenie, 401 (AJAX) alebo 403
    else akcia je povolená
        A->>A: kontrola CSRF tokenu (len POST, PUT, PATCH, DELETE)
        A->>C: index(request)
        C->>M: Post::getAll()
        M-->>C: pole modelov
        C-->>A: $this->html([...]) → ViewResponse
        A->>V: send()
        V-->>P: HTML (pohľad vložený do rozloženia)
    end
```

Ak počas spracovania nastane výnimka, `App` ju zachytí a odovzdá triede na spracovanie chýb, ktorá pošle prehliadaču chybovú stránku (pozri
[Ošetrovanie chýb](23-Ošetrovanie-chýb.md)).

### Jeden vstupný bod

To, že všetky žiadosti prechádzajú jediným súborom `public/index.php`, nie je náhoda. Ide o návrhový vzor __Front Controller__ (vstupný
kontrolér). Vďaka nemu sa spoločné činnosti – načítanie tried, spracovanie chýb, overenie prihlásenia – vykonávajú na jednom mieste a nie je
ich potrebné opakovať v každej stránke. Súbor `index.php` je preto veľmi krátky:

```php
require __DIR__ . '/../Framework/ClassLoader.php';

use App\Configuration;
use Framework\Core\App;
use Framework\Support\Env;

try {
    Env::load(__DIR__ . '/../.env');
    $app = new App(Configuration::framework());
    $app->run();
} catch (Throwable $e) {
    error_log('Vaiicko: ' . $e);                     // detaily vždy do logu web servera
    http_response_code(500);
    echo $debug ? 'An error occurred: ' . $e->getMessage() : 'Internal Server Error. The details are in the server log.';
}
```

(Ukážka je zjednodušená, skutočný súbor navyše zistí hodnotu `$debug` z premennej `APP_DEBUG` a poradí, ak chýba súbor `.env`.) Blok `catch`
zachytí len chyby, ktoré nastanú pred spustením frameworku, napr. chybnú konfiguráciu. Ich detaily môžu prezradiť cesty k súborom a iné
interné informácie, preto sa zobrazia len vo vývojovom režime. Chyby v kontroléroch a pohľadoch spracuje framework sám (pozri
[Ošetrovanie chýb](23-Ošetrovanie-chýb.md)).

Skript najskôr načíta premenné zo súboru `.env` (napr. heslo k databáze), potom vytvorí aplikáciu a odovzdá jej konfiguráciu frameworku – objekt
`Config`, ktorý vytvorí metóda `App\Configuration::framework()` (pozri [Konfigurácia aplikácie](03-Štruktúra-projektu-a-konvencie.md#konfigurácia-aplikácie)).
Framework sám žiadnu triedu aplikácie nepozná, všetko potrebné dostane práve v tomto objekte.

### Čo sa deje krok za krokom

Pozrime sa podrobnejšie, čo sa deje v metóde `App::run()`. Ak si chcete jednotlivé kroky pozrieť v kóde, otvorte súbor `Framework/Core/App.php`.

1. __Načítanie tried a konfigurácie.__ Súbor `ClassLoader.php` zaregistruje automatické načítanie tried (pozri
   [Štruktúra projektu a konvencie](03-Štruktúra-projektu-a-konvencie.md)). Metóda `Env::load()` načíta premenné zo súboru `.env`.
2. __Vytvorenie aplikácie.__ Konštruktor triedy `App` dostane konfiguráciu (`Config`) a podľa nej nastaví modely (konvencie pomenovania tabuliek),
   vytvorí smerovač (`Router`), objekt žiadosti (`Request`) s údajmi z GET a POST parametrov, nahraných súborov a cookies, generátor odkazov
   (`LinkGenerator`) a autentifikátor podľa nastavenia `authClass`. Zároveň zaregistruje obsluhu chýb PHP.
3. __Zachytávanie výstupu.__ Metóda `run()` zapne vyrovnávaciu pamäť výstupu (funkcia `ob_start()`). Všetko, čo by sa odteraz vypísalo, sa
   neodošle hneď prehliadaču, ale uloží sa do pamäte.
4. __Smerovanie.__ `Router` z parametrov `c` a `a` určí kontrolér a akciu. Overí, že názvy sú platné identifikátory, že trieda kontroléra existuje
   a je potomkom `BaseController` a že má verejnú metódu s presne rovnakým názvom ako akcia (metódy zdedené od `BaseController` akciami nie
   sú). Ak niečo z toho neplatí, vyhodí výnimku s kódom _404_.
5. __Autorizácia.__ Aplikácia odovzdá kontroléru odkaz na seba (metóda `setApp()`) a zavolá jeho metódu `authorize()`. Predvolená implementácia
   v `BaseController` povoľuje akcie len prihláseným používateľom, verejný kontrolér ju preto musí prepísať (pozri
   [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md)). Ak `authorize()` vráti `false`:
   - neprihlásený používateľ je presmerovaný na prihlasovaciu stránku (nastavenie `loginUrl`). Framework si pritom zapamätá, kam chcel ísť, aby
     ho tam po prihlásení mohol vrátiť. Ak `loginUrl` nie je nastavené, dostane chybu _403 Forbidden_,
   - ak ide o žiadosť z JavaScriptu (AJAX, `fetch()`, žiadosť o JSON), neprihlásený používateľ nie je presmerovaný, ale dostane chybu
     _401 Unauthorized_, na ktorú má reagovať JavaScript,
   - prihlásený používateľ dostane chybu _403 Forbidden_.
6. __Kontrola CSRF tokenu.__ Ak ide o žiadosť, ktorá môže meniť dáta (`POST`, `PUT`, `PATCH`, `DELETE`), aplikácia overí, že obsahuje platný
   CSRF token (z formulára alebo z hlavičky `X-CSRF-Token`). Ak chýba alebo je neplatný, žiadosť skončí chybou _403 Forbidden_ a akcia sa
   nevykoná. Preto musí každý formulár s `method="post"` obsahovať `<?= $csrf->field() ?>` (pozri [Bezpečnosť](27-Bezpečnosť.md)).
7. __Vykonanie akcie.__ Zavolá sa metóda akcie s objektom `Request` ako parametrom. Akcia musí vrátiť objekt typu `Response`, inak nastane chyba.
8. __Odoslanie odpovede.__ Aplikácia zavolá metódu `send()` odpovede. Tá najskôr skontroluje, či kontrolér niečo nevypísal (ak áno, skončí
   chybou _„It is not allowed to send any output (e.g. echo) from the controller.“_), nastaví stavový kód HTTP a vygeneruje obsah odpovede.

Pri odpovedi typu `ViewResponse` sa v poslednom kroku deje ešte toto:

- Dáta, ktoré ste odovzdali metóde `html()` ako asociatívne pole, sa „rozbalia“ na samostatné premenné (PHP funkcia `extract()`). Z prvku
  `['posts' => $posts]` sa v pohľade stane premenná `$posts`.
- Do každého pohľadu sa navyše automaticky odovzdajú premenné `$user` (prihlásený používateľ), `$link` (generátor odkazov), `$csrf` (CSRF token
  pre formuláre), `$flash` (jednorazové správy pre používateľa) a `$view` (nastavenie rozloženia).
- Výstup pohľadu sa zachytí do premennej `$contentHTML` a tá sa vloží do rozloženia stránky (štandardne `root.layout.view.php`). Pohľad tak
  obsahuje len „vnútro“ stránky a hlavičku, menu a pätičku má spoločné rozloženie (pozri [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md)).

> __Pozor!__ Keďže premenné `$user`, `$link`, `$csrf` a `$flash` dostáva pohľad automaticky, nepoužívajte tieto názvy pre vlastné dáta. Prvok
> `['user' => $nejakyPouzivatel]` odovzdaný metóde `html()` by sa v pohľade neprejavil, pretože premenná `$user` má prednosť.

### Ako framework zaobchádza s chybami

Framework zaregistruje vlastnú obsluhu chýb PHP, ktorá každé upozornenie (_warning_), oznámenie (_notice_) a podobne premení na výnimku. To má
dôležitý dôsledok: aj „drobnosť“, ako je použitie nedefinovanej premennej alebo prístup k neexistujúcemu prvku poľa, __zastaví spracovanie
žiadosti a zobrazí chybovú stránku__. Je to zámer – chyby sa tak nedajú prehliadnuť a odhalíte ich hneď počas vývoja.

Výnimku, ktorá nastane kdekoľvek počas spracovania, zachytí metóda `run()`. Zahodí všetok doteraz vytvorený výstup (aby sa nemiešal s chybovou
stránkou), výnimku zabalí do triedy `HttpException` (ak ňou ešte nie je, dostane kód _500_) a odovzdá ju triede určenej nastavením
`errorHandlerClass`. Predvolená trieda `ErrorHandler` zobrazí pohľad `App/Views/_Error/error.view.php`, prípadne vráti chybu vo formáte JSON,
ak klient o JSON žiada. Podrobnosti nájdete v kapitole [Ošetrovanie chýb](23-Ošetrovanie-chýb.md).

## Zhrnutie

- MVC delí aplikáciu na model (dáta), pohľad (zobrazenie) a kontrolér (logika a riadenie). Každá časť má jasne vymedzenú zodpovednosť.
- Všetky žiadosti prechádzajú jediným vstupným bodom `public/index.php` (vzor Front Controller), ktorý spustí aplikáciu – triedu `App`.
- `Router` určí kontrolér a akciu, kontrolér najskôr rozhodne o autorizácii (predvolene len pre prihlásených), pri žiadosti `POST` sa overí CSRF
  token a potom akcia vráti odpoveď (`Response`), ktorú aplikácia odošle.
- Pohľad dostane dáta ako premenné a vloží sa do spoločného rozloženia stránky.
- Kontrolér nesmie nič vypisovať a každé upozornenie PHP sa považuje za chybu.

## Otázky na zamyslenie

1. Do ktorej časti MVC patrí: a) overenie, či má používateľ právo zmazať príspevok, b) SQL dopyt na posledných desať príspevkov, c) cyklus,
   ktorý vypíše príspevky ako zoznam `<ul>`?
2. Prečo framework zakazuje výpis (napr. `echo`) z kontroléra? Čo by sa stalo s výstupom, ak by akcia vypísala text a potom vrátila presmerovanie?
3. Aký je rozdiel medzi odpoveďou na žiadosť neprihláseného a prihláseného používateľa, ktorému `authorize()` nepovolí vykonať akciu? Prečo
   žiadosť z JavaScriptu dostane namiesto presmerovania chybu 401?
4. Otvorte súbor `Framework/Core/App.php` a nájdite v metóde `run()` miesta, ktoré zodpovedajú krokom 3 až 8 z tejto kapitoly.
