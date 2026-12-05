# Prechod z verzie 3 na verziu 4

> Návod je určený pre tých, ktorí majú projekt vo verzii 3.x. Dokumentácia verzie 4 je v adresári [`docs`](docs/README.md).

Verzia 4 frameworku Vaííčko prináša najmä zmeny v oblasti bezpečnosti. Viaceré ochrany, ktoré si v predchádzajúcich verziách musel
programátor zapnúť alebo naprogramovať sám, sú teraz súčasťou frameworku a sú __zapnuté predvolene__ (_secure by default_). Aplikácia
napísaná pre verziu 3 preto vo verzii 4 bez úprav fungovať nebude: formuláre bez CSRF tokenu skončia chybou _403_, verejné stránky
budú vyžadovať prihlásenie a aplikácia sa nepripojí k databáze, kým nevytvoríte súbor `.env`.

V tomto návode nájdete:

- prehľad zmien medzi verziami 3.0.9 a 4,
- postup, ako prejsť s existujúcim projektom na verziu 4,
- najčastejšie problémy po prechode a ich riešenie.

> __Poznámka:__ Ak projekt začínate odznova, túto kapitolu nepotrebujete. Stiahnite si aktuálnu verziu frameworku a postupujte podľa
> kapitoly [Inštalácia](docs/01-Inštalácia.md).

## Prehľad zmien

| Oblasť | Verzia 3 | Verzia 4 | Podrobnosti |
|---|---|---|---|
| Heslá k databáze | konštanty `DB_*` v `App\Configuration`, `docker/.env` v gite | súbor `.env` v koreni projektu, ktorý nie je v gite | [Pripojenie k databázovému serveru](docs/13-Pripojenie-k-databáze.md) |
| Konfigurácia frameworku | konštanty v `App\Configuration` | objekt `Config` vytvorený v `App\Configuration::framework()` | [Štruktúra projektu a konvencie](docs/03-Štruktúra-projektu-a-konvencie.md) |
| Prístup ku kontroléru | predvolene povolený všetkým | predvolene __len prihláseným__, verejný kontrolér musí prepísať `authorize()` | [Autorizácia](docs/26-Autorizácia.md) |
| CSRF ochrana | nebola | __zapnutá__, každý POST formulár potrebuje `<?= $csrf->field() ?>`, `fetch()` hlavičku `X-CSRF-Token` | [Bezpečnosť](docs/27-Bezpečnosť.md) |
| Odhlásenie | odkaz (GET) | formulár (POST) s CSRF tokenom, GET vráti _405_; po odhlásení presmerovanie na úvodnú stránku s oznámením (pohľad `logout.view.php` už nie je) | [Autentifikácia](docs/25-Autentifikácia.md) |
| Vlastný autentifikátor | metóda `authenticate()` | stačí `findByLogin()`, `getPasswordHash()` a `loadIdentity()`, heslo bezpečne overí framework | [Autentifikácia](docs/25-Autentifikácia.md) |
| Oznámenia po presmerovaní | ručne cez session | `$this->flash('success', 'text')`, layout ich zobrazí (`$flash`) | [Session a cookies](docs/22-Session-a-cookies.md#oznámenia-po-presmerovaní-flash-správy) |
| Povolené HTTP metódy akcie | ručná kontrola `isPost()` | atribút `#[AllowedMethods('POST')]` (s riadkom `use Framework\Http\AllowedMethods;`, bez neho chyba), inak _405_ | [Spracovanie formulárov](docs/20-Spracovanie-formulárov.md) |
| Nastavenie modelu z formulára | `setFromRequest($request)` | `$model->fill($request->post(), ['title', ...])` so zoznamom povolených vlastností; nezaškrtnutý checkbox nastaví `false` (`setFromRequest()` je zastaraná) | [Ukladanie dát modelu do DB](docs/16-Ukladanie-modelu-do-DB.md) |
| Neexistujúci záznam | ručná kontrola `getOne() === null` | `Model::getOneOrFail($id)`, inak _404_ | [Načítanie dát do modelu](docs/15-Načítanie-dát-do-modelu.md) |
| Kontrola vlastníka | ručne `throw new HttpException(403)` | `$this->abortUnless($post->getUserId() === $this->user->getId())` | [Autorizácia](docs/26-Autorizácia.md) |
| Validácia formulárov | ručne | trieda `Framework\Support\Validator` s chybami pri jednotlivých poliach | [Spracovanie formulárov](docs/20-Spracovanie-formulárov.md) |
| Stránkovanie | ručne | trieda `Framework\Support\Paginator` | [Načítanie dát do modelu](docs/15-Načítanie-dát-do-modelu.md) |
| Zmeny databázovej schémy | ručne alebo `docker compose down -v` | migrácie v adresári `migrations/`, nástroj `tools/migrate.php` | [Zmeny databázovej schémy](docs/32-Zmeny-databázovej-schémy.md) |
| Titulok stránky, aktívna položka menu | nedalo sa | `$view->setTitle('...')`, `$link->isCurrent('home.contact')` | [Rozloženie celej stránky](docs/12-Rozloženie-celej-stránky.md) |
| Dáta pohľadu s názvom `user`, `link`, `csrf`, `flash`, `view` | potichu prepísané | chyba (vyhradené názvy) | [Posielanie dát do pohľadu](docs/07-Posielanie-dát-do-pohľadu.md) |
| Neprihlásený používateľ pri AJAX/fetch | presmerovanie na prihlásenie | chyba _401_ | [JavaScript a AJAX](docs/29-JavaScript-a-AJAX.md) |
| Prihlásený používateľ v session | celý objekt identity | len identifikátor (`IIdentity::getId()`), identita sa načíta pri každej požiadavke metódou `loadIdentity()` | [Autentifikácia](docs/25-Autentifikácia.md#prečo-je-v-session-len-identifikátor) |
| Autentifikácia v šablóne | `DummyAuthenticator` (len _admin_) | `App\Auth\DbAuthenticator` a model `User` (tabuľka `users`, skripty v `docker/sql`) | [Autentifikácia](docs/25-Autentifikácia.md) |
| Po prihlásení | vždy na pevne zadanú stránku | návrat na stránku, ktorú chcel používateľ otvoriť (`redirectToIntended()`) | [Autentifikácia](docs/25-Autentifikácia.md) |
| Presmerovanie | kód _301_ | kód _302_ | [Presmerovanie akcie](docs/10-Presmerovanie-akcie.md) |
| Nahrávanie súborov | len `store()` | `validate()`, `storeSafely()`, `public/uploads/.htaccess` | [Nahrávanie súborov](docs/21-Nahrávanie-súborov.md) |
| Viac súborov v jednom poli (`photos[]`) | nefungovalo | `$request->file('photos')` vráti pole | [Nahrávanie súborov](docs/21-Nahrávanie-súborov.md) |
| Názov akcie v URL | nezáležalo na veľkosti písmen | musí presne zodpovedať názvu metódy | [Vytvorenie vlastnej stránky](docs/06-Vytvorenie-vlastnej-stránky.md) |
| `SnakeConventions` | `BlogPost` → tabuľka `blogposts` | `BlogPost` → tabuľka `blog_posts` | [Tvorba vlastného modelu](docs/14-Tvorba-vlastných-modelov.md) |
| `Model::save()` pri vkladaní | vkladal aj stĺpce s hodnotou `null` | stĺpce s `null` vynechá, použijú sa `DEFAULT` hodnoty z DB | [Ukladanie dát modelu do DB](docs/16-Ukladanie-modelu-do-DB.md) |
| Detaily chýb | konštanta `SHOW_EXCEPTION_DETAILS` | premenná `APP_DEBUG` v `.env` (bez nej sa detaily nezobrazujú) | [Ošetrovanie chýb](docs/23-Ošetrovanie-chýb.md) |
| `orderBy` v `getAll()` | ľubovoľný SQL | len stĺpce tabuľky s `ASC`/`DESC` a `RAND()`, inak výnimka | [Načítanie dát do modelu](docs/15-Načítanie-dát-do-modelu.md) |
| Model v JSON | všetky atribúty | len atribúty zo zoznamu povolených `$visible` v modeli, bez neho chyba (`modelRequireVisible`) | [Tvorba Web API](docs/28-Tvorba-Web-API.md) |
| Content Security Policy | vypnutá | zapnutá a vynucovaná (inline skripty a `onclick` prehliadač zablokuje, porušenia sú v konzole) | [Bezpečnosť](docs/27-Bezpečnosť.md) |
| Veľkosť písmen kontroléra v URL | na Windows nezáležalo | musí presne zodpovedať názvu triedy na každom systéme | [Vytvorenie vlastnej stránky](docs/06-Vytvorenie-vlastnej-stránky.md) |
| Texty vzorovej aplikácie | anglicky | slovensky (`<html lang="sk">`) | – |
| Bezpečnostné hlavičky | žiadne | `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, na HTTPS cookie session `Secure` | [Bezpečnosť](docs/27-Bezpečnosť.md) |
| Presmerovanie na adresu od používateľa | len `redirect()` | `redirectLocal()` a `redirectBack()` (ochrana pred _open redirect_) | [Presmerovanie akcie](docs/10-Presmerovanie-akcie.md#presmerovanie-späť-na-adresu-od-používateľa-a-po-prihlásení) |
| Vypršanie session | podľa nastavení PHP | po hodine nečinnosti (`sessionIdleTimeout`) | [Session a cookies](docs/22-Session-a-cookies.md#vypršanie-session) |
| Hádanie hesla | bez obmedzenia | po 5 zlých pokusoch na login z jednej IP adresy (a po 50 z jednej IP adresy celkovo) blokovanie na 5 minút (`loginMaxAttempts`, `loginMaxAttemptsPerIp`) | [Autentifikácia](docs/25-Autentifikácia.md#ochrana-proti-hádaniu-hesla) |
| Vzorový príklad | nebol | kapitola [Prvá aplikácia krok za krokom](docs/31-Prvá-aplikácia-krok-za-krokom.md) a repozitár [crud-example](https://github.com/thevajko/crud-example) | – |
| Verzia frameworku | `App\Configuration::FW_VERSION` | `Framework\Core\App::VERSION` | – |

## Postup prechodu

Postupujte v uvedenom poradí. Pred začatím si celý projekt uložte do Gitu (commit), aby ste sa mohli k funkčnej verzii kedykoľvek vrátiť
a aby ste po prechode videli, čo sa zmenilo (`git diff`).

### 1. Súbory frameworku

Adresár `Framework/` nahraďte celý adresárom z verzie 4. Do frameworku ste nemali zasahovať, takže by ste nemali prísť o žiadne
vlastné zmeny. Ak ste ho predsa menili, zmeny si poznačte a po prechode ich preneste do vlastných tried v adresári `App/`.

Z verzie 4 prevezmite aj tieto súbory:

| Súbor | Čo obsahuje |
|---|---|
| `public/index.php` | načítanie `.env` a vytvorenie aplikácie s konfiguráciou |
| `public/uploads/.htaccess` | zákaz spúšťania skriptov v adresári s nahranými súbormi |
| `docker/docker-compose.yml` | databáza číta heslá zo súboru `.env`, web server je obraz s PHP 8.6 (`vaii-web-server:8.6`) |
| `.env.example` | vzor súboru s heslami |
| `.htaccess`, `public/.htaccess` | poistka: ak koreň webu nie je `public/` (napr. XAMPP), súbory mimo `public/` (aj `.env`) nie sú dostupné |
| `tools/` | nástroje `routes.php`, `check-views.php` a `migrate.php` |
| `migrations/` | adresár na zmeny databázovej schémy |

Do `public/js/script.js` doplňte funkciu `csrfToken()` z verzie 4 (váš vlastný JavaScript v súbore ponechajte) a do `.gitignore`
pridajte riadky:

```gitignore
.env
public/uploads/*
!public/uploads/.htaccess
```

### 2. Záloha databázy

Vo verzii 4 sa _Docker_ projekt volá `vaiicko_fw_v4` (vo verzii 3 `vaiicko_fw_v3`). Docker preto po prechode vytvorí __nové kontajnery
s prázdnou databázou__. Ak máte v databáze dáta, ktoré chcete zachovať, zálohujte ich ešte pred prechodom, kým bežia kontajnery verzie 3:

- v aplikácii _Adminer_ ([http://localhost:8080/](http://localhost:8080/)) cez _Export_ (výstup _uložiť_, formát _SQL_), alebo
- príkazom (`dtb456` je predvolené heslo používateľa `root`, ak ste ho v `.env` zmenili, použite svoje; medzi `-p` a heslom nie je medzera):

  ```bash
  docker exec vaiicko_fw_v3-db-1 mariadb-dump -u root -pdtb456 vaiicko_db > zaloha.sql
  ```

Ak máte skript na vytvorenie tabuliek v adresári `docker/sql`, databáza sa vytvorí znova automaticky a zálohu potrebujete len pre dáta,
ktoré ste zadali ručne.

Potom kontajnery verzie 3 zastavte a odstráňte, inak by obsadzovali porty 80 a 3306 a nové kontajnery by sa nespustili (chyba
_port is already allocated_). Príkaz spustite v adresári `docker`:

```bash
docker compose -p vaiicko_fw_v3 down
```

> __Poznámka:__ Príkaz `down` bez prepínača `-v` dáta starej databázy nezmaže, len ich odpojí. Zmazať ich môžete neskôr, keď overíte,
> že v novej verzii máte všetko, napr. v aplikácii _Docker Desktop_ (záložka _Volumes_) alebo príkazom `docker volume prune`.

### 3. Heslá do súboru `.env`

```bash
cp .env.example .env
```

Ak ste v `docker/.env` alebo v `App/Configuration.php` (konštanty `DB_*`) mali iné hodnoty ako predvolené, prepíšte ich do `.env`.
Premenná `APP_DEBUG=true` v `.env` zapína zobrazovanie detailov chýb (nahrádza konštantu `SHOW_EXCEPTION_DETAILS`).
Potom súbor `docker/.env` zmažte a spustite kontajnery verzie 4 (`docker compose up -d` v adresári `docker`).

Zálohu databázy obnovíte v _Admineri_ cez _Import_, alebo príkazom:

```bash
docker exec -i vaiicko_fw_v4-db-1 mariadb -u root -pdtb456 vaiicko_db < zaloha.sql
```

### 4. Konfigurácia `App/Configuration.php`

Konštanty frameworku nahraďte metódou `framework()`. Najjednoduchšie je prevziať súbor z verzie 4 a preniesť doň svoje hodnoty:

| Konštanta vo verzii 3 | Vo verzii 4 |
|---|---|
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | `DB_HOST`, `MARIADB_DATABASE`, `MARIADB_USER`, `MARIADB_PASSWORD` v `.env` |
| `AUTH_CLASS` | `authClass:` |
| `LOGIN_URL` | zostáva konštanta, do frameworku ju odovzdá `loginUrl: self::LOGIN_URL` |
| `ROOT_LAYOUT` | `rootLayout:` |
| `SHOW_SQL_QUERY` | `showSqlQuery:` |
| `SHOW_EXCEPTION_DETAILS` | `showExceptionDetails: $debug` (podľa `APP_DEBUG` v `.env`) |
| `DB_CONVENTIONS_CLASS` | `dbConventionsClass:` |
| `ERROR_HANDLER_CLASS` | `errorHandlerClass:` |
| `MODEL_REQUIRE_FILLABLE` | `modelRequireFillable:` (nový je aj `modelRequireVisible:` pre JSON) |
| `CONTENT_SECURITY_POLICY`, `..._REPORT_ONLY` | `contentSecurityPolicy:`, `contentSecurityPolicyReportOnly:` (šablóna ich má zapnuté) |
| `IDENTITY_SESSION_KEY` | odstrániť (je súčasťou frameworku) |
| `FW_VERSION` | odstrániť, v pohľadoch použiť `Framework\Core\App::VERSION` |
| `APP_NAME`, `UPLOAD_DIR`, `UPLOAD_URL` | zostávajú bez zmeny |

Vlastné konštanty, ktoré ste do `Configuration` pridali, môžete ponechať. Framework ich nečíta, používa ich len vaša aplikácia.

### 5. Verejné kontroléry

Každý kontrolér, ktorého stránky má vidieť aj neprihlásený používateľ, musí prepísať metódu `authorize()`:

```php
public function authorize(Request $request, string $action): bool
{
    return true; // celý kontrolér je verejný
}
```

Ak má byť verejná len časť akcií, povoľte ich podľa názvu, napr. `return $action === 'index' || $this->user->isLoggedIn();`.
Kontroléry, ktoré `authorize()` už prepisujú, ostávajú bez zmeny.

### 6. Formuláre a AJAX

1. Do každého formulára s `method="post"` vložte `<?= $csrf->field() ?>`.
2. Do hlavičky layoutu vložte `<?= $csrf->meta() ?>`. Ak layout preberáte z verzie 4, už ho obsahuje.
   Ak chcete používať flash správy (`$this->flash()`), prevezmite z verzie 4 aj ich zobrazenie (cyklus cez `$flash->pull()`).
3. Každému `fetch()`, ktorý mení dáta (POST, PUT, PATCH, DELETE), pridajte hlavičku `'X-CSRF-Token': csrfToken()`.
4. Odhlásenie zmeňte z odkazu na formulár s metódou POST (pozri layout `root.layout.view.php` vo verzii 4).
5. Ak JavaScript volá akcie, ktoré vyžadujú prihlásenie, ošetrite odpoveď _401_ (session vypršala), napr. presmerovaním na prihlásenie.
   Posielajte vo `fetch()` aj hlavičku `Accept: application/json`, aby framework žiadosť rozpoznal aj mimo HTTPS a `localhost` (pozri
   [JavaScript a AJAX](docs/29-JavaScript-a-AJAX.md)).

Odkazy (`<a href="...">`), ktoré niečo mažú alebo menia, zmeňte na formuláre s metódou POST a príslušné akcie označte atribútom
`#[AllowedMethods('POST')]`. Na začiatok kontroléra pridajte riadok `use Framework\Http\AllowedMethods;`, bez neho framework
ohlási chybu (predtým by obmedzenie potichu ignoroval). GET požiadavky CSRF token nekontrolujú, takže takýto odkaz by mohol zneužiť
ktorýkoľvek cudzí web. Nástroj `php tools/routes.php` vypíše akcie, ktoré podľa názvu menia dáta a prijímajú GET.

Ak používate `setFromRequest()`, nahraďte ho volaním `$model->fill($request->post(), [...])` v akcii s `#[AllowedMethods('POST')]`.
`fill()` nastaví povolenú vlastnosť typu `bool`, ktorá vo formulári chýba (nezaškrtnutý checkbox), na `false`.

### 7. Prihlásenie

Ak máte vlastný autentifikátor (potomka `SessionAuthenticator`), najjednoduchšie je prevziať `App/Auth/DbAuthenticator.php` z verzie 4.
Ten implementuje len tri metódy: `findByLogin()` (nájde používateľa podľa loginu), `getPasswordHash()` (vráti hash jeho hesla)
a `loadIdentity()` (načíta používateľa podľa identifikátora v session). Heslo overí framework vrátane ochrany proti meraniu času.
Vlastná metóda `authenticate()` naďalej funguje, doplňte len `loadIdentity()` a do triedy identity (napr. modelu `User`) metódu
`getId()`, ak ju ešte nemá:

```php
protected function loadIdentity(mixed $id): ?IIdentity
{
    return User::getOne($id);
}
```

Do session sa po novom ukladá len identifikátor používateľa. Používatelia prihlásení pred prechodom budú po aktualizácii odhlásení.
Ak používate `DummyAuthenticator`, nemusíte meniť nič.

V akcii `login` vášho `AuthController` nahraďte presmerovanie po úspešnom prihlásení:

```php
return $this->redirectToIntended($this->url('dashboard.index'));
```

Prihlasovací formulár musí obsahovať CSRF token (krok 6). Akcia `logout` po odhlásení presmeruje (vzor Post/Redirect/Get), pohľad
`App/Views/Auth/logout.view.php` už nepotrebujete.

### 8. Ostatné zmeny

- __Nahrané súbory:__ ak ukladáte súbory metódou `store()`, zvážte prechod na `storeSafely()`, ktorá skontroluje typ súboru a vygeneruje
  bezpečný názov.
- __`SnakeConventions`:__ ak ich používate a máte model s názvom z viacerých slov (napr. `BlogPost`), framework teraz hľadá tabuľku
  `blog_posts` namiesto `blogposts`. Premenujte tabuľku, alebo v modeli nastavte `protected static ?string $tableName = 'blogposts';`.
- __Zoradenie (`orderBy`):__ ak `getAll()` dostáva v `orderBy` niečo iné ako stĺpce tabuľky s `ASC`/`DESC` (napr. `LENGTH(title)`),
  skončí výnimkou _Invalid orderBy_. Zložitejšie zoradenie napíšte ako vlastný dopyt cez `executeRawSQL()`.
- __JSON z modelov:__ ak posielate model klientovi priamo (`$this->json($post)`, `json_encode($post)`), doplňte do modelu zoznam
  vlastností, ktoré sa do JSON dostať smú: `protected static ?array $visible = ['id', 'title', ...];`. Bez neho framework ohlási chybu
  _Model ... has no list of properties for JSON_. Lepšie je zostaviť pole pre klienta priamo v kontroléri (pozri
  [Tvorba Web API](docs/28-Tvorba-Web-API.md#ktoré-údaje-poslať-klientovi)). Pôvodné správanie (všetko okrem atribútov s citlivým
  názvom a `$hidden`) zapnete parametrom `modelRequireVisible: false`, neodporúčame to.
- __Content Security Policy:__ šablóna `App/Configuration.php` ju zapína a vynucuje. Inline skripty (`<script>...</script>`),
  atribúty `onclick` a súbory z iných CDN prehliadač zablokuje a v konzole (F12) vypíše, čo zablokoval. Skripty presuňte do súborov
  v `public/js`, servery doplňte do pravidiel (pozri [Bezpečnosť](docs/27-Bezpečnosť.md)). Počas prechodu môžete dočasne nastaviť
  `contentSecurityPolicyReportOnly: true` (prehliadač porušenia len hlási).
- __Modely:__ vlastnosti modelu musia byť `protected` (alebo `public`). Súkromnú (`private`) vlastnosť framework nevie načítať ani uložiť,
  preto ohlási chybu. `delete()` záznamu, ktorý medzitým zmazal niekto iný, skončí chybou _404_ (`ModelNotFoundException`).
- __Dáta pohľadu:__ názvy `user`, `link`, `csrf`, `flash`, `view` a `contentHTML` sú vyhradené pre framework. Ak ich v `$this->html([...])`
  použijete, framework ohlási chybu – premenujte ich (napr. `'profile' => $user`).
- __Veľkosť písmen kontroléra:__ `?c=blogpost` už nespustí `BlogPostController` ani na Windows (na Linuxovom serveri nefungovalo nikdy).
  Odkazy vytvorené cez `$link->url()` sú v poriadku.
- __Názvy akcií v URL:__ akcia sa spustí len vtedy, ak názov v URL presne zodpovedá názvu metódy. Skontrolujte ručne písané odkazy
  (napr. `?a=MyPage` nespustí metódu `myPage()`). Odkazy vytvorené cez `$link->url()` sú v poriadku.
- __Návratový typ akcií:__ akciou je len verejná metóda s návratovým typom `Response`. Ak niektorá akcia nemá uvedené `: Response`
  (napr. `public function index(Request $request)`), skončí chybou 404 – doplňte ho. Verejné pomocné metódy kontroléra bez neho už z URL
  zavolať nemožno, čo je zámer.

## Časté problémy po prechode

| Problém | Príčina | Riešenie |
|---|---|---|
| Po odoslaní formulára chyba _403 – Invalid or missing CSRF token_ | formulár neobsahuje CSRF token | vložte `<?= $csrf->field() ?>` do formulára |
| `fetch()` končí chybou _403_ | chýba hlavička `X-CSRF-Token` | pridajte `'X-CSRF-Token': csrfToken()` |
| Verejná stránka presmeruje na prihlásenie | kontrolér neprepisuje `authorize()` | doplňte `authorize()`, ktorá vráti `true` |
| _The file .env is missing_ | chýba súbor `.env` | `cp .env.example .env` v koreni projektu |
| _The attribute #[AllowedMethods] ... means the class App\Controllers\AllowedMethods_ | chýba `use` | doplňte `use Framework\Http\AllowedMethods;` |
| _The data for the view ... use the reserved name(s)_ | dáta pohľadu s názvom `user` a pod. | premenujte ich |
| _The property $... of the model ... is private_ | súkromná vlastnosť modelu | zmeňte ju na `protected` |
| _Model ... has no list of properties for JSON_ | model poslaný do JSON nemá `$visible` | doplňte `$visible` do modelu, alebo zostavte pole v kontroléri |
| `docker compose up` hlási, že `../.env` neexistuje | chýba súbor `.env` | `cp .env.example .env` v koreni projektu |
| _Access denied for user_ | iné heslo v `.env`, ako s akým sa vytvorila databáza | opravte heslo v `.env` (alebo `docker compose down -v`, čo zmaže dáta) |
| `docker compose up` hlási _port is already allocated_ | bežia kontajnery verzie 3 | `docker compose -p vaiicko_fw_v3 down` (krok 2) |
| Po prechode je databáza prázdna | nový názov _Docker_ projektu vytvoril novú databázu | obnovte zálohu (kroky 2 a 3) |
| _Invalid orderBy ..._ | `orderBy` obsahuje funkciu alebo neexistujúci stĺpec | použite stĺpce tabuľky, inak `executeRawSQL()` |
| Pri chybe sa nezobrazujú detaily | v `.env` chýba `APP_DEBUG=true` | doplňte riadok `APP_DEBUG=true` do `.env` |
| _Class ... contains 1 abstract method ... loadIdentity_ | vlastný autentifikátor nemá metódu `loadIdentity()` | doplňte ju (krok 7) |
| Odhlásenie končí chybou _405_ | odhlásenie je odkaz (GET) | použite formulár s metódou POST a CSRF tokenom |
| _Configuration authClass: class ... does not exist or does not implement ..._ | v `framework()` je zlá trieda | skontrolujte názov triedy a `use` na začiatku súboru |
| _Database table ... doesn't exist_ pri modeli s názvom z viacerých slov | zmena `SnakeConventions` | premenujte tabuľku alebo nastavte `$tableName` |

## Zhrnutie

- Verzia 4 zapína bezpečnostné ochrany predvolene: CSRF tokeny, prístup len pre prihlásených a heslá mimo kódu.
- Pri prechode zálohujte databázu, nahraďte adresár `Framework/` a súbory uvedené v kroku 1, vytvorte `.env` a prepíšte
  `App\Configuration`.
- Vo vlastnom kóde doplňte CSRF token do formulárov a `fetch()`, metódu `authorize()` do verejných kontrolérov a odhlásenie cez POST.
