# Zmeny vo verzii 4

Prehľad všetkých zmien frameworku Vaííčko vo verzii 4 (vetva `v4`, verzia `4.0.0-beta`) oproti verzii 3 (vetva `master`, posledná
verzia `3.0.9`). Ako prejsť s existujúcim projektom na verziu 4, opisuje návod [UPGRADING.md](UPGRADING.md). Podrobnosti o jednotlivých
funkciách sú v [dokumentácii](docs/README.md).

Hlavnou témou verzie 4 je __bezpečnosť predvolene__ (_secure by default_): ochrany, ktoré si programátor vo verzii 3 musel zapnúť alebo
naprogramovať sám, sú teraz súčasťou frameworku a sú zapnuté. Druhou témou je __výučba__: framework jasnejšie hlási chyby, má pomocné
nástroje, testy a novú dokumentáciu s ukážkovou aplikáciou.

## Nezlučiteľné zmeny

Aplikácia napísaná pre verziu 3 vo verzii 4 bez úprav nebude fungovať. Postup úprav je v [UPGRADING.md](UPGRADING.md).

- __Prístup ku kontrolérom__ je predvolene povolený len prihláseným používateľom. Verejný kontrolér musí prepísať `authorize()`.
- __CSRF ochrana__ je zapnutá: každý formulár s metódou POST potrebuje `<?= $csrf->field() ?>`, každý `fetch()`, ktorý mení dáta,
  hlavičku `X-CSRF-Token`. Bez nich odpoveď _403_.
- __Heslá k databáze__ sú v súbore `.env` v koreni projektu (nie je v gite), nie v konštantách `App\Configuration` a v `docker/.env`.
- __Konfigurácia frameworku__ je objekt `Framework\Core\Config` vytvorený v `App\Configuration::framework()` namiesto konštánt
  (`AUTH_CLASS`, `ROOT_LAYOUT`, `SHOW_EXCEPTION_DETAILS` a ďalších). Framework už nezávisí od triedy `App\Configuration`.
- __Detaily chýb__ zapína premenná `APP_DEBUG` v `.env`, bez nej sa nezobrazujú (predtým konštanta `SHOW_EXCEPTION_DETAILS`).
- __Odhlásenie__ je formulár s metódou POST, odkaz (GET) vráti _405_. Pohľad `Auth/logout.view.php` už nie je, po odhlásení nasleduje
  presmerovanie s oznámením.
- __Autentifikátor:__ v session sa ukladá len identifikátor používateľa (`IIdentity::getId()`), identita sa načíta pri každej požiadavke
  metódou `loadIdentity()`, ktorú musí autentifikátor implementovať. Používatelia prihlásení pred prechodom budú odhlásení.
- __Akcia__ je len verejná, nestatická metóda kontroléra s návratovým typom `Response`. Názov akcie v URL musí presne zodpovedať názvu
  metódy a názov kontroléra názvu triedy, vrátane veľkosti písmen, na každom operačnom systéme. Verejné metódy zdedené od
  `BaseController` (napr. `authorize()`) nie sú akcie.
- __Metóda `setFromRequest()` bola odstránená.__ Model nastavíte z formulára metódou `$model->fill($request->post(), [...])` so zoznamom
  povolených vlastností.
- __Presmerovanie__ posiela kód _302_ namiesto _301_.
- __Neprihlásený používateľ pri AJAX/`fetch()`__ dostane _401_ namiesto presmerovania na prihlásenie.
- __`orderBy` v `getAll()`__ prijme len stĺpce tabuľky s `ASC`/`DESC` a `RAND()`, inak výnimka.
- __Model v JSON__ obsahuje len vlastnosti zo zoznamu povolených `$jsonFields` v modeli. Model bez neho do JSON poslať nemožno
  (`$this->json($post)` skončí chybou).
- __`Model::save()`__ pri vkladaní vynechá stĺpce s hodnotou `null`, použijú sa predvolené hodnoty (`DEFAULT`) z databázy.
- __`SnakeConventions`__ prevádza názvy z viacerých slov s podčiarnikom: `BlogPost` → tabuľka `blog_posts` (predtým `blogposts`).
- __Vlastnosti modelu__ musia byť `protected` alebo `public`, súkromnú framework ohlási ako chybu.
- __Dáta pohľadu__ s názvami `user`, `link`, `csrf`, `flash`, `view`, `contentHTML` sú chyba (predtým ich framework potichu prepísal).
- __Atribút `#[AllowedMethods]`__ bez riadku `use Framework\Http\AllowedMethods;` je chyba (PHP by ho inak potichu ignorovalo).
- __Content Security Policy__ je v šablóne zapnutá a vynucovaná: inline skripty a atribúty `onclick` prehliadač zablokuje.
- __Verzia frameworku__ je v `Framework\Core\App::VERSION`, konštanta `App\Configuration::FW_VERSION` už nie je.
- __Docker:__ projekt sa volá `vaiicko_fw_v4` (vo verzii 3 `vaiicko_fw_v3`), takže po prechode vznikne nová, prázdna databáza. Web
  server je obraz `ghcr.io/thevajko/vaii-web-server:8.6` s PHP 8.6.
- __Texty šablóny__ sú slovensky (`<html lang="sk">`), administrácia sa volá _Dashboard_ (`DashboardController`).

## Bezpečnosť

- __CSRF tokeny__ (trieda `Framework\Http\Csrf`): framework ich kontroluje pri každej požiadavke POST, PUT, PATCH a DELETE (vo formulári
  pole `_token`, pri `fetch()` hlavička `X-CSRF-Token`). Pohľady majú `$csrf->field()` a `$csrf->meta()`, JavaScript funkciu `csrfToken()`
  v `public/js/script.js`. Token sa obnoví pri prihlásení a odhlásení. Vypnúť sa dá parametrom `csrfProtection`.
- __Povolené HTTP metódy akcie:__ atribút `#[AllowedMethods('POST')]`, pri inej metóde _405_ s hlavičkou `Allow`. Akcie, ktoré menia dáta,
  tak nemožno spustiť odkazom.
- __Autorizácia predvolene:__ `BaseController::authorize()` povolí akcie len prihláseným. Nová metóda `abortUnless()` ukončí akciu chybou
  (predvolene _403_), napr. pri kontrole vlastníka záznamu.
- __Prihlásenie:__
  - Heslo overuje framework (`SessionAuthenticator`) funkciou `password_verify()`. Pri neznámom logine overí náhradný hash
    s predvolenou cenou danej verzie PHP, takže z času odpovede nemožno zistiť, ktoré loginy existujú.
  - Hash s inými nastaveniami (napr. nižšou cenou zo staršej verzie PHP) sa po úspešnom prihlásení nahradí novým
    (`password_needs_rehash()`, metóda `updatePasswordHash()`).
  - Po prihlásení sa vygeneruje nový identifikátor session a nový CSRF token (ochrana proti _session fixation_).
  - Heslo je v parametroch označené `#[\SensitiveParameter]`, nezobrazí sa vo výpise zásobníka volaní na chybovej stránke ani v logu.
- __Obmedzenie pokusov o prihlásenie__ (trieda `Framework\Auth\LoginThrottle`): po 5 neúspešných pokusoch na rovnaký login z rovnakej IP
  adresy blokovanie na 5 minút, ďalší limit pre IP adresu (50) a voliteľne pre účet. Pokus sa započíta pred overením hesla, počítadlá sú
  uložené atomicky pod zámkom súboru. Parametre `loginMaxAttempts`, `loginMaxAttemptsPerIp`, `loginMaxAttemptsPerAccount`,
  `loginLockoutSeconds`, pri prekročení odpoveď _429_.
- __Session:__ cookie s príznakmi `HttpOnly`, `SameSite=Lax`, na HTTPS `Secure`, cesta obmedzená na adresár aplikácie. Odhlásenie po
  nečinnosti (`sessionIdleTimeout`, predvolene hodina) s oznámením. V session je len identifikátor používateľa.
- __Bezpečnostné hlavičky__ každej odpovede: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`,
  `Referrer-Policy: strict-origin-when-cross-origin`. __Content Security Policy__ (parametre `contentSecurityPolicy`,
  `contentSecurityPolicyReportOnly`), v šablóne vynucovaná a obmedzená na Bootstrap z CDN.
- __XSS:__ funkcia `e()` pre výpis, nástroj `tools/check-views.php` nájde neošetrené výpisy v pohľadoch. Odkazy z `LinkGenerator` sú
  bezpečné aj v atribútoch (nebezpečné znaky z `PATH_INFO` sú zakódované), absolútne adresy sa dajú zostaviť z `APP_URL` namiesto
  hlavičky `Host`.
- __Dáta pohľadu__ nemôžu prepísať pomocné premenné frameworku ani súbor, ktorý sa vkladá (`require`).
- __SQL:__ `orderBy` len so stĺpcami tabuľky (ochrana proti _SQL injection_ cez zoradenie).
- __Hromadné priradenie (_mass assignment_):__ `fill()` nastaví len vlastnosti zo zoznamu povolených (alebo `static::$fillable`), nikdy
  primárny kľúč. Zoznam je povinný (`modelRequireFillable`).
- __Údaje v JSON:__ model sa do JSON prevedie len so zoznamom povolených vlastností `$jsonFields`, vlastnosť pridaná neskôr
  (napr. e-mail alebo hash hesla) sa tak do API nedostane omylom. Model bez zoznamu je chyba, prázdny zoznam dá `{}`.
- __Presmerovanie na adresu od používateľa__ len cez `redirectLocal()` a `redirectBack()` (ochrana pred _open redirect_), návrat po
  prihlásení `redirectToIntended()` len na lokálnu adresu.
- __Nahrávanie súborov:__ `UploadedFile::validate()` (typ podľa obsahu súboru, veľkosť) a `storeSafely()` (náhodný názov),
  `public/uploads/.htaccess` zakáže spúšťanie skriptov a prístup k súborom `.php`, `.html`, `.svg`, `.js` a pod. a pošle hlavičky
  `nosniff` a CSP.
- __Chyby:__ detaily len pri `APP_DEBUG=true`, inak všeobecná stránka. Detaily chýb pri štarte aplikácie (napr. chýbajúci `.env`) tiež len
  v ladiacom režime, vždy sa zapíšu do logu servera.
- __Výpis SQL dopytov__ (`showSqlQuery`) je ošetrený proti XSS, citlivé hodnoty (heslá, tokeny) sú maskované a dopyty sa zaznamenávajú
  len vtedy, keď sa výpis zobrazuje.
- `.htaccess` v koreni projektu a v `public/` chráni súbory mimo `public/` (aj `.env`), ak koreň webu nie je `public/` (napr. XAMPP).

## Kontroléry, smerovanie a odpovede

- `BaseController`: nové metódy `flash()`, `abortUnless()`, `redirectBack()`, `redirectLocal()`, `redirectToIntended()`.
  `html()` vie vykresliť aj pohľad iného kontroléra.
- Smerovač (`Router`): akcie sú len verejné metódy s návratovým typom `Response`, overenie platných identifikátorov, `isAction()`,
  `getAllowedMethods()`. Chýbajúci kontrolér alebo akcia je _404_ s presným dôvodom v ladiacom režime.
- __Flash správy:__ `$this->flash('success', 'text')` pred presmerovaním, rozloženie ich zobrazí cez `$flash` (trieda `Framework\Http\Flash`).
- Chyba v odpovedi vo formáte JSON, ak klient posiela `Accept: application/json` (aj pri `fetch()` bez ďalších hlavičiek).
- `RedirectResponse` s kódom _302_, `getRedirectUrl()`.
- `HttpException` s vlastným textom, `Model::getOneOrFail()` a `ModelNotFoundException` vedú na _404_.

## Požiadavka (Request)

- Typové čítanie parametrov: `getString()`, `postString()`, `getInt()`, `postInt()` (s rozsahom `min`/`max`). Hodnota nesprávneho typu
  (pole namiesto textu, `abc` namiesto čísla) vedie na _400_.
- `body()`, opakované volanie `json()`, mediálne typy JSON s parametrami, `isFetch()`, `isHttps()`, `refererPath()`.
- Viac súborov v jednom poli formulára (`photos[]`): `$request->file('photos')` vráti pole.

## Pohľady a rozloženie

- Pomocník `$view`: `setTitle()` a `getTitle()` pre titulok stránky, `setLayout()`.
- `$link->isCurrent()` pre zvýraznenie aktívnej položky menu.
- Vyhradené názvy dát pohľadu sú chyba so zrozumiteľnou správou, chýbajúci súbor pohľadu tiež (s cestou, kde ho framework hľadal).
- Rozloženie obsahuje `$csrf->meta()` a zobrazenie flash správ, JavaScript potvrdenie mazania atribútom `data-confirm` (bez inline
  JavaScriptu).

## Modely a databáza

- `fill(array $data, ?array $fields)`: nastaví model z formulára so zoznamom povolených vlastností, prevedie hodnoty podľa typu vlastnosti
  (aj zjednotené typy, napr. `int|float`), nezaškrtnutý checkbox nastaví na `false` a vráti zoznam polí, ktorých hodnota sa do typu
  nezmestila. Nahrádza metódu `setFromRequest()`, ktorá bola odstránená (model nezávisí od HTTP požiadavky).
- `getOneOrFail()`, `$tableName`, `$jsonFields`, `Model::configure()`.
- `save()` načíta hodnoty doplnené databázou (napr. `DEFAULT CURRENT_TIMESTAMP`), `delete()` neexistujúceho záznamu vyhodí
  `ModelNotFoundException`.
- Pripojenie k databáze až pri prvom dopyte, údaje z `.env` (`DB_HOST`, `MARIADB_DATABASE`, `MARIADB_USER`, `MARIADB_PASSWORD`).
- Výpis SQL dopytov s dosadenými hodnotami pod stránkou, pri presmerovaní odkaz „follow redirect“, odpovede JSON zostanú neporušené.
- __Migrácie:__ adresár `migrations/` a nástroj `tools/migrate.php` (vykoná nové súbory SQL, `--status` vypíše stav).

## Formuláre a validácia

- Trieda `Framework\Support\Validator`: pravidlá `required`, `minLength`, `maxLength`, `integer`, `number`, `email`, `url`, `date`, `in`,
  `pattern`, `same`, vlastné pravidlá `check()`, `addError()` a `addInvalid()` (polia, ktoré nenastavil `fill()`), slovenské hlásenia
  s popismi polí.
- Trieda `Framework\Support\Paginator` na stránkovanie zoznamov.

## Prihlásenie a session

- Šablóna overuje používateľov z databázy: `App\Auth\DbAuthenticator`, model `App\Models\User` s rolou (`isAdmin()`), tabuľka `users`
  a vzorový používateľ _admin_ zo skriptov v `docker/sql`.
- Vlastný autentifikátor implementuje len `findByLogin()`, `getPasswordHash()` a `loadIdentity()`, prípadne `updatePasswordHash()`.
- Návrat na pôvodne požadovanú stránku po prihlásení.
- `Session`: `regenerateId()`, `pull()`, `getExpiredData()`, odhlásenie po nečinnosti.
- `AppUser::getId()`, `IIdentity::getId()`.

## Konfigurácia

- Súbor `.env` (vzor `.env.example`) a trieda `Framework\Support\Env` (`load()`, `get()`, `getBool()`, `require()`).
- Objekt `Config` s parametrami: `authClass`, `loginUrl`, `errorHandlerClass`, `dbConventionsClass`, `rootLayout`, `showSqlQuery`,
  `showExceptionDetails`, `modelRequireFillable`, `csrfProtection`, `contentSecurityPolicy`, `contentSecurityPolicyReportOnly`,
  `controllerNamespace`, `viewsPath`, `appUrl`, `sessionIdleTimeout`, `loginMaxAttempts`, `loginLockoutSeconds`,
  `loginMaxAttemptsPerIp`, `loginMaxAttemptsPerAccount`. Chybná konfigurácia (napr. neexistujúca trieda autentifikátora) sa ohlási hneď
  pri štarte.

## Nástroje

- `tools/routes.php`: vypíše všetky akcie aplikácie, ich URL adresy a povolené HTTP metódy, upozorní na akcie, ktoré podľa názvu menia
  dáta a prijímajú GET.
- `tools/check-views.php`: nájde v pohľadoch hodnoty vypísané bez `e()` (pomocná kontrola, nie dôkaz bezpečnosti).
- `tools/migrate.php`: migrácie databázy.

## Testy a CI

- Testy frameworku v PHPUnit 11 (`tests/`, `phpunit.xml`), aj s databázou MariaDB. Deprecation alebo notice PHP test zlyhá.
- GitHub Actions (`.github/workflows/tests.yml`) na PHP 8.3, 8.5 a 8.6: kontrola syntaxe, testy (databázové testy sa nesmú preskočiť),
  `tools/check-views.php` a `tools/routes.php`.

## Docker a prostredie

- Obraz web servera `ghcr.io/thevajko/vaii-web-server:8.6` s PHP 8.6, Xdebug a zapnutým modulom Apache `mod_headers`.
- Heslá databázy z `.env`, inicializačné skripty v `docker/sql` (tabuľka `users` a vzorový používateľ), projekt `vaiicko_fw_v4`,
  premenná `XDEBUG_CONFIG=log_level=0` vypína hlásenia Xdebugu, keď nebeží ladenie.
- Framework vyžaduje PHP 8.2 alebo novšie s rozšíreniami `pdo_mysql`, `mbstring` a `fileinfo`.

## Šablóna aplikácie

- Slovenské texty, nové rozloženie s menu podľa prihlásenia, odhlásením cez POST a flash správami.
- Stránka _Dashboard_ len pre prihlásených (`DashboardController`).
- Prihlasovací formulár s CSRF tokenom a hláseniami o zablokovaní.
- `public/js/script.js` s funkciou `csrfToken()` a potvrdením `data-confirm`.
- Ukážková aplikácia CRUD je v samostatnom repozitári [crud-example](https://github.com/thevajko/crud-example).

## Dokumentácia

- Nová dokumentácia v adresári [`docs`](docs/README.md) (36 kapitol, verzia 3 mala dokumentáciu len na wiki), od inštalácie po nasadenie
  na server, s kapitolami o bezpečnosti, Web API, AJAX, testovaní, ladení a migráciách.
- Kapitola [Prvá aplikácia krok za krokom](docs/31-Prvá-aplikácia-krok-za-krokom.md) s kompletnou aplikáciou CRUD vrátane kontroly
  vlastníka.
- Kapitola [Časté chyby a ich riešenie](docs/35-Časté-chyby-a-ich-riešenie.md) s vyhľadávaním podľa textu chybovej hlášky.
- Návod na prechod z verzie 3: [UPGRADING.md](UPGRADING.md).
