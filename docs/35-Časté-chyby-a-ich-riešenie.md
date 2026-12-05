# Časté chyby a ich riešenie

Táto kapitola je __register chýb__: nájdite v nej hlásenie alebo príznak, ktorý vidíte, a dozviete sa jeho najčastejšiu príčinu, riešenie
a kapitolu, v ktorej je téma vysvetlená. Hlásenia frameworku sú v angličtine (sú určené vývojárovi), preto sú tu uvedené tak, ako ich uvidíte.
Časť hlásenia, ktorá sa mení (názov triedy, súboru, stĺpca), je nahradená `...`. Najrýchlejšie hľadáte klávesovou skratkou `Ctrl+F`.

Dve rady skôr, než začnete hľadať:

1. __Zapnite podrobnosti chýb.__ Pri vývoji majte v súbore `.env` riadok `APP_DEBUG=true`. Inak chybová stránka ukáže len nadpis (napr.
   _500 - Internal Server Error_) bez príčiny.
2. __Čítajte celý výpis.__ Pri chybe 500 je skutočná príčina často až v pôvodnej výnimke pod hlavným nadpisom. Pri chybe 404 je pod nadpisom
   dôvod, prečo framework stránku nenašiel.

Ako chyby hľadať všeobecne, popisuje kapitola [Ladenie aplikácie](24-Ladenie-aplikácie.md).

## Inštalácia a Docker

| Hlásenie / príznak | Príčina | Riešenie | Kapitola |
|---|---|---|---|
| `The file .env is missing. Copy .env.example to .env in the project root ...` | V koreňovom adresári projektu chýba súbor `.env`. | `cp .env.example .env` (vo Windows skopírujte súbor ručne) a nastavte v ňom hodnoty. | [Inštalácia](01-Inštalácia.md) |
| `docker compose up` skončí hlásením `env file .../.env not found` | To isté: chýba `.env`, ktorý číta aj databázový kontajner. | Vytvorte `.env` z `.env.example`. | [Inštalácia](01-Inštalácia.md) |
| `Bind for 127.0.0.1:80 failed: port is already allocated` (alebo `:3306`, `:8080`) | Port už používa iný program (XAMPP, IIS, Skype, iná databáza) alebo iný projekt v Dockeri. | Ukončite program, ktorý port používa, alebo zastavte jeho kontajnery. | [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md) |
| Spustí sa iný projekt, než ktorý upravujete; zmeny sa neprejavujú | Názov projektu v `docker/docker-compose.yml` je pevný (`vaiicko_fw_v4`), dve kópie projektu zdieľajú tie isté kontajnery. | V adresári `docker` správneho projektu spustite `docker compose up -d`, prípadne zmeňte `name:` v jednej z kópií. | [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md) |
| `Connection failed: SQLSTATE[HY000] [2002] ...` (napr. `getaddrinfo for db failed`, `Connection refused`) | Databázový server nebeží, ešte štartuje, alebo `DB_HOST` nezodpovedá prostrediu (`db` v Dockeri, `localhost` bez Dockera). | Skontrolujte `docker compose ps`, počkajte pár sekúnd po štarte, opravte `DB_HOST` v `.env`. | [Pripojenie k databáze](13-Pripojenie-k-databáze.md) |
| `Connection failed: SQLSTATE[HY000] [1045] Access denied for user ...` | Heslo alebo používateľ v `.env` sa nezhodujú s databázou. MariaDB si ich nastaví len pri prvom vytvorení dátového zväzku, neskoršia zmena `.env` sa neprejaví. | Vráťte pôvodné hodnoty, alebo databázu vytvorte znova príkazom `docker compose down -v` a `docker compose up -d` (__zmaže všetky dáta__). | [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md) |
| `Environment variable ... is not set. Copy the file .env.example to .env ...` | V `.env` chýba premenná, ktorú aplikácia potrebuje (napr. `MARIADB_PASSWORD`). | Doplňte ju podľa `.env.example`. | [Inštalácia](01-Inštalácia.md) |
| `Environment variable APP_DEBUG must be true or false, "..." given.` alebo `Invalid line N in environment file ...` | Chybný zápis v `.env` (napr. `APP_DEBUG=ano`, riadok bez `=`). | Opravte uvedený riadok, logické hodnoty píšte `true`/`false`. | [Inštalácia](01-Inštalácia.md) |
| Nové tabuľky z `docker/sql` sa nevytvorili | Skripty v `docker/sql` sa spúšťajú len pri __prvom__ vytvorení databázy. | Zmeny schémy robte migráciami: `docker compose -f docker/docker-compose.yml exec web php tools/migrate.php`. | [Zmeny databázovej schémy](32-Zmeny-databázovej-schémy.md) |
| Prázdna stránka alebo len `500 - Internal Server Error` / `Internal Server Error. The details are in the server log.` | `APP_DEBUG=false`, podrobnosti sa nezobrazujú. | Nastavte `APP_DEBUG=true` v `.env`, alebo si pozrite log: `docker compose -f docker/docker-compose.yml logs web`. | [Ladenie aplikácie](24-Ladenie-aplikácie.md) |

## Smerovanie a kontroléry

| Hlásenie / príznak | Príčina | Riešenie | Kapitola |
|---|---|---|---|
| `404 - Not Found`, pod ním `Controller class App\Controllers\...Controller was not found (expected in file ...)` | Súbor kontroléra neexistuje, má iný názov alebo inú veľkosť písmen ako trieda; na Linuxe aj zlá veľkosť písmen v parametri `c`. | Súbor `App/Controllers/NazovController.php` s triedou `NazovController`. URL adresy vytvárajte `$link->url()`. | [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md) |
| `404`, pod ním `Controller ... was not found, the class is named ...` | Veľkosť písmen v parametri `c` sa nezhoduje s názvom triedy (napr. `?c=blogpost` pre `BlogPostController`). | `?c=blogPost`, najlepšie `$link->url('blogPost.index')`. | [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md) |
| `404`, pod ním `Action ... was not found in controller ... The public method ...() is not an action, because it does not declare the return type Response` | Metóda akcie nemá návratový typ `: Response`. | `public function nazov(Request $request): Response`. Skontrolujte aj `use Framework\Http\Responses\Response;`. | [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md) |
| `404`, pod ním `Action ... was not found in controller ...` | Preklep v parametri `a`, iná veľkosť písmen, alebo metóda nie je `public` či je `static`. | Názov akcie musí presne zodpovedať názvu verejnej metódy. Zoznam akcií: `tools/routes.php`. | [Ladenie aplikácie](24-Ladenie-aplikácie.md#nástroje-v-adresári-tools) |
| `404`, pod ním `Class ... is not a controller (it must extend Framework\Core\BaseController).` | Trieda kontroléra nededí od `BaseController`. | `class PostController extends BaseController` a `use Framework\Core\BaseController;`. | [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md) |
| `Class App\Controllers\Response file .../App/Controllers/Response.php was not found.` (alebo `...\Post`, `...\Validator`) | Chýba riadok `use` – PHP hľadá triedu v mennom priestore kontroléra. | Doplňte `use Framework\Http\Responses\Response;`, `use App\Models\Post;`, `use Framework\Support\Validator;` a pod. | [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md) |
| `...::index(): Argument #1 ($request) must be of type App\Controllers\Request, Framework\Http\Request given` | Chýba riadok `use Framework\Http\Request;`. | Doplňte ho na začiatok kontroléra. | [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md) |
| `The attribute #[AllowedMethods] of the action ...() means the class App\Controllers\AllowedMethods, which does not exist. Add the line "use Framework\Http\AllowedMethods;" ...` | Atribút bez riadku `use`. Bez neho by sa obmedzenie metódy ignorovalo. | Doplňte `use Framework\Http\AllowedMethods;`. Nástroj `tools/routes.php` takéto akcie vypíše v časti `ERRORS`. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#bez-riadku-use-je-atribút-chybou) |
| `...(): Return value must be of type Framework\Http\Responses\Response, none returned` alebo `Action ...() didn't return an instance of Response.` | Akcia nevrátila odpoveď, najčastejšie chýba `return` pred `$this->redirect(...)` alebo `$this->html(...)`. | Každá vetva akcie musí končiť `return`. | [Ako používať framework](05-Ako-používať-framework.md) |
| `500 - It is not allowed to send any output (e.g. echo) from the controller.` | `echo`, `var_dump()` v kontroléri alebo modeli; alebo medzera, prázdny riadok či BOM pred `<?php` v súbore triedy. | Hodnoty zobrazte v pohľade alebo v logu. Súbory tried začínajte `<?php` na prvom riadku a nekončite ich `?>`. | [Ladenie aplikácie](24-Ladenie-aplikácie.md#výpisy-v-kontroléri-nefungujú) |
| `Cannot modify header information - headers already sent by (output started at ...)` alebo `Session cannot be started after headers have already been sent` | Niečo sa vypísalo ešte pred odoslaním hlavičiek, typicky medzera alebo BOM pred `<?php` (alebo za `?>`) v súbore načítanom pred spracovaním požiadavky, napr. `App/Configuration.php`. | Odstráňte výstup na mieste uvedenom za `output started at`. | [Ladenie aplikácie](24-Ladenie-aplikácie.md#výpisy-v-kontroléri-nefungujú) |
| `405 - Action ... accepts only the POST method, not GET. ...` | Akciu s `#[AllowedMethods('POST')]` ste zavolali odkazom alebo zadaním adresy. | Použite formulár s `method="post"` a CSRF tokenom. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#obmedzenie-http-metódy-akcie) |
| `400 - Parameter "id" must be a whole number ...` / `Parameter "..." must be a text.` | `getInt()`/`postInt()` dostali text alebo číslo mimo rozsahu, `getString()`/`postString()` pole. | Skontrolujte URL adresu a názvy polí formulára. Bežný používateľ túto chybu nevidí. | [Ošetrovanie chýb](23-Ošetrovanie-chýb.md#chyby-ktoré-vracia-framework-sám) |
| `Wrong parameters combination in url() call at ...` | Metóde `url()` ste dali pole ako cieľ a zároveň parametre. | `$link->url('post.edit', ['id' => 5])`. | [Vytváranie URL adries](09-Vytváranie-URL-adries.md) |

## Pohľady

| Hlásenie / príznak | Príčina | Riešenie | Kapitola |
|---|---|---|---|
| `The view file .../App/Views/.../....view.php was not found. Check the name of the directory and the file, including the letter case ...` | Pohľad neexistuje, má inú príponu alebo veľkosť písmen (adresár sa volá podľa kontroléra, napr. `App/Views/Post`). | Súbor `App/Views/<Kontrolér>/<akcia>.view.php`, alebo uveďte názov v `html($data, 'form')`. | [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md) |
| `The data for the view ... use the reserved name(s) "user" ...` | Do pohľadu posielate premennú s vyhradeným názvom (`user`, `link`, `csrf`, `flash`, `view`, `contentHTML`, `this`). | Premenujte ju, napr. `['profile' => $user]`. | [Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md) |
| `Undefined variable $...` v pohľade | Kontrolér premennú do pohľadu neposlal (alebo pod iným názvom); pohľad nevidí `$this` ani premenné akcie. | Pošlite ju v poli metódy `html()`. Rozloženie dostane len pomocné premenné, nie dáta kontroléra. | [Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md) |
| `Array to string conversion` (chyba 500) pri `e(...)` | Funkcia `e()` dostala pole (objekt bez `__toString()` končí podobnou chybou). | Vypisujte jednotlivé hodnoty, pole prejdite cyklom `foreach`. | [Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md) |
| Titulok stránky alebo zvýraznená položka menu nezodpovedá stránke | Rozloženie nedostáva dáta kontroléra. | V pohľade `$view->setTitle('...')`, v menu `$link->isCurrent('post.*')`. | [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md) |
| Text s `<b>` sa zobrazí ako HTML, alebo naopak ako `&lt;b&gt;` | Výpis bez `e()` (zraniteľnosť XSS), resp. dvojité ošetrenie. | Každú hodnotu vypisujte práve raz cez `<?= e($value) ?>`. Kontrola: `tools/check-views.php`. | [Bezpečnosť](27-Bezpečnosť.md) |

## Databáza a modely

| Hlásenie / príznak | Príčina | Riešenie | Kapitola |
|---|---|---|---|
| `The table ... for the model ... does not exist. The name of the table is derived from the name of the class as an English plural ...` | Tabuľka neexistuje, alebo sa volá inak, než framework odvodí z názvu triedy (napr. `Clanok` → `clanoks`). | Vytvorte tabuľku (migráciou), pomenujte triedu po anglicky, alebo v modeli nastavte `protected static ?string $tableName = '...';`. | [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md) |
| `Database table ... contains columns that do not have corresponding properties in model class ...` | V tabuľke je stĺpec, ktorý model nemá ako vlastnosť (alebo má iný názov, napr. `created_at` vs. `createdAt`). | Pridajte do modelu vlastnosť s rovnakým názvom ako stĺpec. | [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md) |
| `The property $... of the model ... is private. Properties of a model must be protected (or public) ...` | Vlastnosť modelu je `private`. | Zmeňte ju na `protected`. | [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md) |
| `Typed property App\Models\...::$... must not be accessed before initialization` | Vlastnosť nemá počiatočnú hodnotu a čítate ju skôr, než sa nastaví (napr. getter nového modelu vo formulári). | Deklarujte ju s hodnotou: `protected ?string $title = null;`. | [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md) |
| `Model ... has no list of allowed properties for fill(). ...` | `fill()` bez zoznamu povolených polí. | `$post->fill($request->post(), ['title', 'text'])` alebo `protected static ?array $fillable = [...]` v modeli. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#nastavenie-modelu-metódou-fill) |
| `Model ... has no list of properties for JSON. ...` | Model poslaný priamo do JSON (`$this->json($post)`) nemá zoznam `$jsonFields`. | Zostavte pole pre klienta v kontroléri, alebo v modeli uveďte `protected static ?array $jsonFields = ['id', ...];`. | [Tvorba Web API](28-Tvorba-Web-API.md#model-priamo-v-json-zoznam-jsonfields) |
| Hodnota z formulára sa neuloží | Pole nie je v zozname povolených polí `fill()`, prvok formulára nemá `name`, alebo hodnota nezodpovedá typu vlastnosti (`fill()` vráti jej názov). | Skontrolujte zoznam polí, atribút `name` a návratovú hodnotu `fill()`. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#nastavenie-modelu-metódou-fill) |
| `404`, pod ním `... with ID ... was not found in the table ...` | `getOneOrFail()` nenašla záznam (zlé alebo chýbajúce `id`), alebo `delete()` už zmazaného záznamu. | Skontrolujte, či odkaz posiela správne `id` (`$link->url('post.edit', ['id' => $post->getId()])`). | [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md) |
| `Query failed: SQLSTATE[42S22]: Column not found: 1054 Unknown column '...'` | Preklep v názve stĺpca v podmienke `getAll()`/`getCount()` alebo v SQL dopyte, alebo stĺpec ešte nie je v databáze. | Opravte názov (názvy píšte do `` ` ``), chýbajúci stĺpec pridajte migráciou. | [Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md) |
| `Query failed: SQLSTATE[42000]: Syntax error or access violation: 1064 ...` | Chyba v syntaxi SQL, napr. názov stĺpca, ktorý je kľúčovým slovom (`order`, `key`) bez spätných apostrofov. | Názvy stĺpcov píšte do `` ` ``, dopyt si vypíšte (`showSqlQuery`). | [Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md) |
| `Invalid orderBy "..." for table ...` | Parameter `orderBy` obsahuje niečo iné než stĺpce tabuľky, `ASC`/`DESC` a `RAND()`. | Použite napr. ``orderBy: '`createdAt` DESC'``. Ak poradie vyberá používateľ, mapujte jeho voľbu na povolené hodnoty. | [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md) |
| `Query failed: SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry '...' for key '...'` | Hodnota v stĺpci s unikátnym indexom už existuje. | Pred uložením ju overte validátorom (`check()` s `getCount()`), výnimku zachyťte len ako poistku (`errorInfo[1] === 1062`). | [Ošetrovanie chýb](23-Ošetrovanie-chýb.md#kedy-výnimku-zachytiť-sami) |
| `Query failed: SQLSTATE[23000]: Integrity constraint violation: 1048 Column '...' cannot be null` | Povinný stĺpec nemá hodnotu, napr. `userId` nového príspevku. | Nastavte hodnotu pred `save()` (`$post->setUserId($this->user->getId())`), povinné polia formulára overte `required()`. | [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md) |
| `Query failed: SQLSTATE[23000]: Integrity constraint violation: 1452 Cannot add or update a child row: a foreign key constraint fails` | Cudzí kľúč odkazuje na neexistujúci záznam (napr. `categoryId`, ktorá nie je v tabuľke). | Hodnotu overte pravidlom `in()` so zoznamom existujúcich identifikátorov. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#výber-zo-zoznamu-select) |
| `Query failed: SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column '...'` | Text je dlhší, ako dovoľuje stĺpec. | Pridajte `maxLength()` s rovnakým limitom ako v databáze. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#pravidlá) |
| `getAllRelated()` / `getOneRelated()`: `Related retrieval requires the entity to be hydrated from the database ...` | Vzťah hľadáte na modeli, ktorý ešte nebol uložený ani načítaný z databázy. | Model načítajte cez `getOne()`/`getAll()`, alebo ho najskôr uložte. | [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md) |

## Formuláre a CSRF

| Hlásenie / príznak | Príčina | Riešenie | Kapitola |
|---|---|---|---|
| `403 - Invalid or missing CSRF token. Insert <?= $csrf->field() ?> into the form, ...` | Formulár s `method="post"` nemá `<?= $csrf->field() ?>`. | Vložte token do každého formulára s `method="post"`. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#csrf-token-vo-formulári) |
| To isté hlásenie, hoci formulár token má | Formulár bol otvorený pred prihlásením alebo odhlásením v inej karte (token sa vtedy mení), alebo vypršala session, alebo ste zmazali cookie `PHPSESSID`. | Obnovte stránku (F5) a formulár odošlite znova. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#kedy-token-prestane-platiť) |
| Po odoslaní formulára sa zobrazí prihlasovacia stránka a zadané údaje sú preč | Session vypršala pre nečinnosť (predvolene po hodine), akcia je len pre prihlásených. | Prihláste sa a údaje zadajte znova. Dlhé formuláre ukladajte priebežne, prípadne zvýšte `sessionIdleTimeout`. | [Session a cookies](22-Session-a-cookies.md#vypršanie-session) |
| `413 - The request is larger than the PHP limit post_max_size (...), so all submitted data was discarded.` | Odoslané údaje (najčastejšie súbor) sú väčšie ako limit PHP. | Zmenšite súbor, obmedzte veľkosť v aplikácii (`maxSize`), prípadne zvýšte limit PHP. | [Nahrávanie súborov](21-Nahrávanie-súborov.md#obmedzenia) |
| `$request->file('image')` vráti `null`, súbor sa nenahrá | Formulár nemá `enctype="multipart/form-data"`. | Doplňte `enctype` (a `method="post"`). | [Nahrávanie súborov](21-Nahrávanie-súborov.md#formulár) |
| `The uploaded file cannot be stored in directory '...'. Check that the web server can write to it ...` | Web server nemá právo zapisovať do `public/uploads`. | Napr. `chmod 777 public/uploads` pri lokálnom vývoji. | [Nahrávanie súborov](21-Nahrávanie-súborov.md#príprava) |
| `postString('...')` vracia `''`, hoci pole je vyplnené | Prvok formulára nemá atribút `name` (alebo má iný). | Doplňte `name`, `id` slúži len pre `<label>`. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#ako-prehliadač-odosiela-formulár) |
| Zaškrtnutie checkboxu sa nedá zrušiť | Nezaškrtnuté pole sa neodošle a hodnota sa nastavuje ručne. | Použite `fill()` s vlastnosťou typu `?bool` v zozname povolených polí, nastaví ju na `false`. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#zaškrtávacie-pole-checkbox) |
| Po F5 sa záznam uloží dvakrát | Akcia po uložení zobrazí pohľad namiesto presmerovania. | Po úspešnom uložení `flash()` a `redirect()` (Post/Redirect/Get). | [Spracovanie formulárov](20-Spracovanie-formulárov.md#postredirectget-a-flash-správy) |
| Po chybe vo formulári zmiznú zadané údaje | Akcia pri chybe presmeruje, alebo pohľad nevypisuje hodnoty z modelu. | Pri chybe vráťte `html()` s modelom nastaveným cez `fill()` a s chybami. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#zachovanie-zadaných-údajov) |
| Chybové hlásenie pri poli sa nezobrazí | Element `invalid-feedback` nie je hneď za prvkom s triedou `is-invalid` (napr. pri prepínačoch). | Pridajte hláseniu triedu `d-block`. | [Spracovanie formulárov](20-Spracovanie-formulárov.md#zobrazenie-chýb-pri-poliach) |

## Prihlásenie a oprávnenia

| Hlásenie / príznak | Príčina | Riešenie | Kapitola |
|---|---|---|---|
| Namiesto novej stránky sa zobrazí prihlasovacia stránka | Kontrolér nemá metódu `authorize()`. Predvolene sú všetky akcie len pre prihlásených. | Verejné akcie povoľte: `return true;` alebo `return $action === 'index' \|\| $this->user->isLoggedIn();`. | [Autorizácia](26-Autorizácia.md) |
| `403 - Forbidden` | Prihlásený používateľ nemá právo: `authorize()` vrátilo `false`, alebo neplatí podmienka `abortUnless()` (napr. cudzí príspevok). | Skontrolujte podmienku. Ak je správna, chyba je očakávaná. | [Autorizácia](26-Autorizácia.md) |
| `401 - Unauthorized` pri volaní `fetch()` | Neprihlásený používateľ (napr. po vypršaní session) volá akciu len pre prihlásených z JavaScriptu. | V JavaScripte ošetrite stav 401 (napr. presmerujte na prihlásenie). | [JavaScript a AJAX](29-JavaScript-a-AJAX.md) |
| „Nesprávne prihlasovacie meno alebo heslo.“, hoci heslo je správne | Prihlasovacie meno sa porovnáva presne, vrátane veľkosti písmen (`Admin` ≠ `admin`); alebo je v databáze heslo namiesto hashu z `password_hash()`. | Zadajte meno presne. Heslá ukladajte len ako `password_hash($heslo, PASSWORD_DEFAULT)`. | [Autentifikácia](25-Autentifikácia.md) |
| „Príliš veľa neúspešných pokusov o prihlásenie. Skúste to znova o N s.“ (stav 429) | Ochrana pred hádaním hesla: po 5 neúspešných pokusoch je prihlásenie na 300 s zablokované. | Počkajte. Limity nastavíte parametrami `loginMaxAttempts` a `loginLockoutSeconds`. | [Autentifikácia](25-Autentifikácia.md) |
| „Boli ste odhlásení po N minútach nečinnosti. Prihláste sa znova.“ | Session vypršala pre nečinnosť. | Prihláste sa znova. Čas nastavíte parametrom `sessionIdleTimeout`. | [Session a cookies](22-Session-a-cookies.md#vypršanie-session) |
| `Cannot call method ... when user is not logged in.` | Metódu identity (napr. `$this->user->isAdmin()`) voláte pre neprihláseného používateľa. | Najskôr overte prihlásenie: `$this->user->isLoggedIn() && $this->user->isAdmin()`. | [Autorizácia](26-Autorizácia.md) |
| `Method ... does not exist on current identity.` | Model používateľa takú metódu nemá (preklep, alebo ju treba doplniť do `App\Models\User`). | Doplňte metódu do modelu `User`. | [Autorizácia](26-Autorizácia.md) |
| `... must implement findByLogin() and getPasswordHash() (or override authenticate()).` | Vlastný autentifikátor nededí potrebné metódy. | Implementujte `findByLogin()`, `getPasswordHash()` a `loadIdentity()`. | [Autentifikácia](25-Autentifikácia.md) |
| Prihlásenie sa „prenáša“ medzi dvoma projektmi | Projekty bežia na tom istom `localhost`, cookie session nezávisí od portu. | Spúšťajte naraz len jeden projekt, alebo sa odhláste. | [Session a cookies](22-Session-a-cookies.md#session) |

## JavaScript a CSP

| Hlásenie / príznak | Príčina | Riešenie | Kapitola |
|---|---|---|---|
| V konzole (F12): `Refused to execute inline script because it violates the following Content Security Policy directive ...` | JavaScript priamo v HTML (`<script>...</script>`) alebo v atribúte (`onclick="..."`, `onsubmit="..."`). Aplikácia ho zakazuje hlavičkou _Content Security Policy_. | Presuňte kód do súboru v `public/js` a udalosti pripájajte cez `addEventListener()`. Potvrdenie pred zmazaním: atribút `data-confirm` (obsluha je v `public/js/script.js`). | [JavaScript a AJAX](29-JavaScript-a-AJAX.md) |
| `Refused to apply inline style ...` | Atribút `style="..."` alebo `<style>` v HTML. | Štýly dajte do súboru v `public/css` a použite triedy. | [Bezpečnosť](27-Bezpečnosť.md) |
| `Refused to load the script/stylesheet/font '...'` | Zdroj z iného servera, ktorý politika nepovoľuje (povolený je len Bootstrap 5.3.2 z jsDelivr). | Súbor si stiahnite do `public/`, alebo adresu čo najpresnejšie pridajte do `contentSecurityPolicy` v `App\Configuration`. | [Bezpečnosť](27-Bezpečnosť.md) |
| `fetch()` vráti 403 | Požiadavka POST nemá hlavičku `X-CSRF-Token`. | `headers: {'X-CSRF-Token': csrfToken()}`; rozloženie musí obsahovať `<?= $csrf->meta() ?>`. | [JavaScript a AJAX](29-JavaScript-a-AJAX.md) |
| `SyntaxError: Unexpected token '<' ... is not valid JSON` | Server vrátil HTML (chybovú stránku alebo prihlasovaciu stránku) namiesto JSON. | Pozrite si odpoveď na karte _Network_. Pošlite hlavičku `Accept: application/json`, chyby potom prídu ako JSON. | [JavaScript a AJAX](29-JavaScript-a-AJAX.md) |
| `csrfToken is not defined` | Súbor `public/js/script.js` nie je na stránke načítaný (napr. vlastné rozloženie). | Načítajte ho v rozložení. | [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md) |

## Nasadenie

| Hlásenie / príznak | Príčina | Riešenie | Kapitola |
|---|---|---|---|
| Na serveri sa zobrazujú súbory, riadky a SQL dopyty v chybách | Na serveri je `APP_DEBUG=true`. | V `.env` na serveri nastavte `APP_DEBUG=false`. | [Ošetrovanie chýb](23-Ošetrovanie-chýb.md#detaily-chýb-a-app_debug) |
| `403 Forbidden` od web servera na adrese projektu, alebo adresa končí `/public/` | Koreňový adresár web servera (_document root_) nie je adresár `public/`. Súbor `.htaccess` v koreni projektu zakazuje prístup ku všetkému mimo `public/` (aby nikto nestiahol `.env`). | Nastavte document root na `public/`. | [Inštalácia](01-Inštalácia.md) |
| Odkazy, CSS alebo obrázky nefungujú v podadresári servera | URL adresy alebo cesty napísané ručne (`/css/styl.css`, `/uploads/...`). | Používajte `$link->url()` a `$link->asset()`. | [Vytváranie URL adries](09-Vytváranie-URL-adries.md) |
| `Configuration appUrl: "..." is not a URL, use e.g. https://www.example.com (APP_URL in .env).` | Chybná hodnota `APP_URL` v `.env`. | Zadajte celú adresu so schémou, napr. `APP_URL=https://www.example.com`. | [Inštalácia](01-Inštalácia.md) |
| `Configuration ...Class: class ... does not exist or does not implement ...` | V `App\Configuration` je nastavená neexistujúca trieda (preklep, chýbajúci súbor). | Opravte názov triedy. | [Ošetrovanie chýb](23-Ošetrovanie-chýb.md#úprava-spôsobu-zobrazovania-chýb) |
| Na serveri chýbajú tabuľky alebo stĺpce, ktoré lokálne máte | Na serveri neboli aplikované migrácie. | Spustite `php tools/migrate.php` (príp. cez `docker compose exec`). | [Zmeny databázovej schémy](32-Zmeny-databázovej-schémy.md) |
| Na serveri je chyba 404, lokálne stránka funguje | Iná veľkosť písmen v názve súboru alebo adresára (pohľad, kontrolér, model) – Linux ich rozlišuje. | Názvy súborov musia presne zodpovedať názvom tried a adresárov. | [Štruktúra projektu a konvencie](03-Štruktúra-projektu-a-konvencie.md) |
| Prihlásenie _admin_/_admin_ funguje aj na verejnom serveri | Vývojový používateľ z `docker/sql/02-data.sql` zostal v databáze. | Zmažte ho, alebo mu zmeňte heslo. | [Bezpečnosť](27-Bezpečnosť.md) |
