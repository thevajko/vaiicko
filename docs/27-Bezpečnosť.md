# Bezpečnosť

Webová aplikácia je dostupná komukoľvek, preto musí počítať s tým, že niektorí používatelia budú posielať úmyselne upravené požiadavky.
Framework niektoré útoky sťažuje, ale za bezpečnosť aplikácie je zodpovedný vývojár. V tejto kapitole sú zhrnuté najdôležitejšie zásady,
zoradené podľa toho, ako často sa v študentských prácach porušujú.

Možno si hovoríte, že semestrálnu prácu nikto napádať nebude. Bezpečnosť však nie je doplnok, ktorý sa pridá na konci, ale spôsob, akým sa píše
každý riadok kódu. Väčšina zraniteľností nevzniká zložitými trikmi, ale obyčajnou nepozornosťou: zabudnutým ošetrením výpisu, SQL dopytom
poskladaným z reťazcov alebo chýbajúcou kontrolou vlastníka záznamu. Práve tieto chyby sa každoročne objavujú v rebríčku
[OWASP Top 10](https://owasp.org/www-project-top-ten/) najčastejších rizík webových aplikácií.

V tejto kapitole sa dozviete:

- ako fungujú najčastejšie útoky na webové aplikácie (XSS, SQL injection, CSRF, IDOR, _mass assignment_, _open redirect_) a ako sa im brániť,
- čo pre bezpečnosť robí framework Vaííčko a čo musíte zabezpečiť sami,
- ako skontrolovať aplikáciu pred jej odovzdaním (kontrolný zoznam na konci kapitoly).

> __Základné pravidlo:__ Všetko, čo prichádza od používateľa (GET a POST parametre, JSON, cookies, nahrané súbory, HTTP hlavičky), môže
> obsahovať čokoľvek. Nikdy tomu slepo neverte – ani vtedy, keď to prišlo z vášho vlastného formulára.

Väčšina útokov v tejto kapitole má spoločnú príčinu: __dáta od používateľa sa dostanú do kontextu, kde sa interpretujú ako kód__ – do HTML
stránky (XSS), do SQL príkazu (SQL injection) alebo do súboru, ktorý server spustí (nahrávanie súborov). Obrana je preto vždy podobná: dáta
pred vložením do iného kontextu správne ošetriť, alebo ich odovzdať oddelene od kódu.

## XSS (Cross-Site Scripting)

Ak aplikácia vypíše text od používateľa do HTML stránky bez úpravy, útočník môže do stránky vložiť vlastný JavaScript, ktorý sa spustí
v prehliadači iných používateľov. Napríklad pridá príspevok s textom:

```html
Pekný článok!<script>/* kód útočníka */</script>
```

Ak pohľad vypíše text príspevku bez úpravy (`<?= $post->getText() ?>`), prehliadač každého návštevníka skript spustí, akoby bol súčasťou
aplikácie. Cookie session si skript neprečíta (framework ju posiela s príznakom `HttpOnly`), to však útočníkovi ani netreba: skript beží
__v mene prihláseného používateľa__. Môže posielať požiadavky na vašu aplikáciu (prehliadač k nim pripojí cookie session), prečítať obsah
stránky aj CSRF token, meniť a mazať dáta, alebo podvrhnúť falošný formulár na zadanie hesla. Rozlišujú sa dva hlavné typy XSS:

- __Uložené (_stored_) XSS__ – škodlivý kód sa uloží do databázy (príspevok, komentár, meno v profile) a spustí sa každému, kto si stránku zobrazí.
- __Odrazené (_reflected_) XSS__ – škodlivý kód je súčasťou URL adresy (napr. `?q=<script>...`) a aplikácia ho „odrazí“ späť do stránky,
  napr. vo vete _„Výsledky pre: ...“_. Útočník musí obeť nalákať na kliknutie na pripravený odkaz.

__Ochrana:__ Každú hodnotu, ktorú vypisujete v pohľade (aj tú uloženú v databáze), vypíšte cez funkciu `e()`. Funkcia nahradí znaky so
špeciálnym významom v HTML (`<`, `>`, `&`, `"`, `'`) ich HTML entitami, takže sa zobrazia ako text a prehliadač ich nevykoná. Hodnotu `null`
vypíše ako prázdny reťazec:

```php
<p><?= e($post->getText()) ?></p>
<input type="text" name="title" value="<?= e($post->getTitle()) ?>">
```

Ošetrenie úvodzoviek je dôležité najmä pri výpise do hodnôt atribútov – bez neho by hodnota `" onfocus="alert(1)` „vyskočila“ z atribútu
`value` a pridala do značky vlastný atribút s JavaScriptom. Funkcia `e()` hodnotu prevedie na reťazec, preto ju nevolajte na pole alebo
objekt (skončí chybou) – vypíšte jednotlivé prvky.

> __Zásada:__ Ošetruje sa pri __výpise__, nie pri ukladaní. Do databázy ukladajte text presne tak, ako ho používateľ zadal, a funkciu `e()`
> použite v pohľade. Ten istý text totiž môžete neskôr potrebovať v inom kontexte (JSON, e-mail, export do CSV), kde by HTML entity prekážali.

Funkcia `e()` nestačí v týchto situáciách:

- __URL adresa od používateľa__ (napr. odkaz na web v profile) – hodnota `javascript:alert(1)` je po ošetrení stále platný odkaz, ktorý
  spustí JavaScript. Pred uložením ju overte pravidlom `url()` validátora (povolí len `http://` a `https://`).
- __Dáta vložené do JavaScriptu__ – dáta pre JavaScript odovzdávajte cez atribúty `data-` (pozri [JavaScript a AJAX](29-JavaScript-a-AJAX.md)).
- __Dáta vložené do `innerHTML` v JavaScripte__ – použite `textContent`.
- __HTML, ktoré zámerne vytvorila aplikácia__ (napr. premenná `$contentHTML` v rozložení) – to sa nevypisuje cez `e()`, inak by sa zobrazilo
  ako text so značkami.

Zabudnuté `e()` v jednom z desiatok pohľadov sa ľahko prehliadne. Skript `tools/check-views.php` prejde všetky pohľady v adresári
`App/Views` a vypíše každý výpis, ktorý nie je ošetrený:

```bash
docker compose -f docker/docker-compose.yml exec web php tools/check-views.php
```

```text
/var/www/html/App/Views/Post/detail.view.php:12: <?= $post->getText() ?>

1 unescaped value(s) found. Print values with e(), e.g. <?= e($post->getText()) ?>.
```

> __Pozor!__ Skript je len pomocník, ktorý nájde najčastejšiu chybu – zabudnuté `e()`. __Nedokazuje, že v aplikácii nie je XSS.__ Nevie,
> kam sa hodnota vypisuje: `e()` stačí v texte stránky a v atribúte v úvodzovkách, ale nie v kóde JavaScriptu, v atribúte bez úvodzoviek ani
> v odkaze `href` s adresou od používateľa. Ako skript funguje, je opísané na konci kapitoly v časti [Pre pokročilých](#pre-pokročilých).

Druhou vrstvou ochrany proti XSS je hlavička _Content Security Policy_ (CSP), ktorú šablóna aplikácie posiela a __vynucuje__: prehliadač
nespustí JavaScript zapísaný priamo v HTML (značky `<script>...</script>` s kódom, atribúty `onclick="..."` a pod.), ani skripty z iných
serverov ako z povolenej cesty k Bootstrapu. Aj keby ste zabudli na `e()`, vložený skript sa nespustí. Pre vás to znamená jediné pravidlo:
__JavaScript píšte len do súborov v `public/js` a udalosti obsluhujte metódou `addEventListener()`__. Čo prehliadač zablokoval, vypíše do
konzoly vo vývojárskych nástrojoch (F12). Podrobnosti sú v časti [Pre pokročilých](#content-security-policy).

## SQL injection

Ak hodnotu od používateľa vložíte priamo do textu SQL príkazu, útočník môže zmeniť význam príkazu a napr. získať alebo zmazať dáta.

```php
// ZLE – nikdy takto!
$posts = Post::getAll("`text` LIKE '%" . $request->getString('q') . "%'");

// SPRÁVNE – hodnota sa posiela ako parameter
$posts = Post::getAll('`text` LIKE ?', ['%' . $request->getString('q') . '%']);
```

Prečo je prvý zápis nebezpečný? Predstavte si, že používateľ do vyhľadávania zadá text `' OR '1'='1`. Spojením reťazcov vznikne podmienka:

```sql
`text` LIKE '%' OR '1'='1%'
```

Apostrof v zadanom texte ukončil reťazec a zvyšok sa stal súčasťou SQL príkazu. Podmienka je teraz pravdivá pre každý riadok. Pri vyhľadávaní to
„len“ zobrazí všetky záznamy, no rovnakým spôsobom sa dá v prihlasovacom formulári obísť kontrola hesla, alebo pomocou `UNION SELECT` čítať
dáta z iných tabuliek (napr. hashe hesiel z tabuľky `users`).

Pri parametrizovanom dopyte (_prepared statement_) napíšete do SQL príkazu len otázniky a hodnoty odovzdáte zvlášť v poli. Aplikácia ich do
príkazu nikdy sama nespája – vo Vaííčku (PDO s emulovanými prepared statements) ich do príkazu vloží knižnica PDO, ktorá ich pritom správne
ošetrí podľa typu. Apostrof v hodnote je preto len obyčajný znak, ktorý sa hľadá v texte.

__Ochrana:__ Hodnoty od používateľa posielajte vždy ako parametre (znak `?` v podmienke). Framework parametre podporuje vo všetkých metódach
modelu, ktoré prijímajú podmienku (`getAll()`, `getCount()`, `getAllRelated()`), aj v metóde `executeRawSQL()`.

Parameter `orderBy` metódy `getAll()` sa ako parameter poslať nedá (databáza nedovoľuje použiť `?` namiesto názvu stĺpca). Framework ho preto
kontroluje sám: povolí len názvy stĺpcov tabuľky s `ASC` alebo `DESC` a `RAND()`, inak vyhodí výnimku. Ak má používateľ možnosť zvoliť
zoradenie, neponúkajte mu názvy stĺpcov databázy, ale vlastné hodnoty, ktoré preložíte podľa zoznamu:

```php
$allowed = ['newest' => '`createdAt` DESC', 'oldest' => '`createdAt` ASC', 'title' => '`title` ASC'];
$orderBy = $allowed[$request->getString('sort')] ?? $allowed['newest'];
$posts = Post::getAll(orderBy: $orderBy);
```

## Zmena dát metódou GET a CSRF

Akcie, ktoré menia dáta (uloženie, zmazanie, odhlásenie a pod.), musia prijímať len metódu _POST_. Označte ich atribútom
`#[AllowedMethods('POST')]` a na začiatok kontroléra pridajte riadok `use Framework\Http\AllowedMethods;` (bez neho framework skončí chybou).
Pri inej metóde framework vráti chybu _405_. Celé pravidlo aj s príkladmi vysvetľuje kapitola
[Spracovanie formulárov](20-Spracovanie-formulárov.md), tu len dôvod z pohľadu bezpečnosti.

Odkaz (metóda _GET_) môže otvoriť aj iná stránka – stačí, aby na ňom používateľ klikol, alebo aby cudzia stránka vložila obrázok
`<img src="http://localhost/?c=post&a=delete&id=5">`. Iná stránka však môže prehliadač prinútiť odoslať aj formulár metódou _POST_:

```html
<form id="f" method="post" action="http://localhost/?c=post&a=delete">
    <input type="hidden" name="id" value="5">
</form>
<script>document.getElementById('f').submit();</script>
```

Ak by prehliadač k takej požiadavke pripojil cookie so _session_, aplikácia by ju vykonala v mene prihláseného používateľa – nemá ako
rozoznať, že ju používateľ neodoslal vedome. Tento útok sa nazýva __CSRF__ (_Cross-Site Request Forgery_):

```mermaid
sequenceDiagram
    participant P as Prehliadač obete
    participant U as Stránka útočníka
    participant S as Vaša aplikácia
    P->>S: prihlásenie, prehliadač dostane cookie PHPSESSID
    P->>U: obeť otvorí stránku útočníka
    U-->>P: HTML so skrytým formulárom
    P->>S: POST ?c=post&a=delete, id=5 (+ cookie PHPSESSID)
    S-->>P: bez CSRF tokenu: 403 Forbidden (príspevok zostane)
```

Cookie session má nastavenie `SameSite=Lax`, takže ju moderné prehliadače k _POST_ požiadavke z cudzej stránky nepripoja. Na to sa však
nedá spoliehať: útok môže prísť aj zo stránky na rovnakej doméne (napr. iná študentská aplikácia na tom istom serveri). Hlavnou ochranou
je preto __CSRF token__ – náhodná hodnota uložená v session, ktorú cudzia stránka nepozná (prečítať obsah vašej stránky jej nedovolí
pravidlo _Same-Origin Policy_ prehliadača).

Framework ochranu obsahuje a je __štandardne zapnutá__ (parameter `csrfProtection: true`). Každá požiadavka _POST_, _PUT_, _PATCH_ alebo
_DELETE_ musí obsahovať platný token, inak framework akciu nespustí a vráti chybu _403_ (_„Invalid or missing CSRF token...“_). Požiadavky
_GET_ sa nekontrolujú – preto je také dôležité, aby akcie meniace dáta prijímali len _POST_. Vy sa musíte postarať len o to, aby token
v požiadavke bol:

- __do každého formulára__ s `method="post"` vložte `<?= $csrf->field() ?>`,
- __požiadavky `fetch()`__ posielajú token v hlavičke `X-CSRF-Token`, ktorú naplní funkcia `csrfToken()` zo súboru `public/js/script.js`
  (pozri [JavaScript a AJAX](29-JavaScript-a-AJAX.md#csrf-token)).

```php
<form method="post" action="<?= $link->url('post.delete') ?>">
    <?= $csrf->field() ?>
    <input type="hidden" name="id" value="<?= e($post->getId()) ?>">
    <button type="submit" class="btn btn-danger">Zmazať</button>
</form>
```

Ďalšie vlastnosti ochrany:

- Token je viazaný na _session_. Po prihlásení a po odhlásení sa vygeneruje nový, takže formulár v inej, skôr otvorenej záložke skončí
  chybou 403 – stačí stránku obnoviť.
- Ak session vypršala a akcia vyžaduje prihlásenie, používateľ nedostane 403, ale je presmerovaný na prihlásenie (oprávnenie sa kontroluje
  pred tokenom). Údaje z odoslaného formulára sa pritom stratia.
- Ak je požiadavka väčšia ako limit PHP `post_max_size` (napr. príliš veľký nahrávaný súbor), PHP zahodí všetky odoslané dáta vrátane tokenu.
  Framework vtedy namiesto zavádzajúcej chyby 403 vráti chybu _413_ s vysvetlením.
- Ak akciu volajú iné aplikácie, a nie stránky vašej aplikácie (napr. _webhook_ platobnej brány), tieto aplikácie token nepoznajú. Kontrolu
  pre takú akciu vypnete prekrytím metódy `requiresCsrfToken()` v kontroléri (pozri [Tvorba Web API](28-Tvorba-Web-API.md)) – akciu však potom
  musíte zabezpečiť inak (napr. tajným kľúčom).

> __Pozor!__ Ochranu je možné vypnúť pre celú aplikáciu nastavením `csrfProtection: false`. Nerobte to len preto, aby „fungoval“ formulár
> bez tokenu – správnym riešením je doplniť do formulára `<?= $csrf->field() ?>`.

## Cudzie záznamy (IDOR) a roly

Ak akcia pracuje so záznamom podľa parametra `id`, používateľ môže v URL adrese alebo v skrytom poli formulára zmeniť `id` a pokúsiť sa
upraviť alebo zmazať cudzí záznam (_Insecure Direct Object Reference_).

__Ochrana:__ V každej akcii, ktorá pracuje s existujúcim záznamom, hneď po jeho načítaní overte vlastníka:

```php
$post = Post::getOneOrFail($request->getInt('id', min: 1));           // neexistuje → 404
$this->abortUnless($post->getUserId() === $this->user->getId());     // cudzí → 403
```

Rolu (napr. administrátor) overte v metóde `authorize()`: `return $this->user->isLoggedIn() && $this->user->isAdmin();` Skrytie tlačidiel
v pohľade nestačí. Podrobnosti sú v kapitole [Autorizácia](26-Autorizácia.md).

Framework vám pomáha zásadou _secure by default_: predvolená metóda `authorize()` v `BaseController` povoľuje akcie len prihláseným
používateľom. Kontrolu vlastníka záznamu či roly však za vás framework neurobí.

### Prehľad akcií aplikácie

Každá verejná metóda kontroléra s návratovým typom `Response` je akcia, ktorú ktokoľvek zavolá cez URL adresu. Skript `tools/routes.php`
vypíše všetky akcie aplikácie na jednom mieste, s URL adresou a povolenými HTTP metódami:

```bash
docker compose -f docker/docker-compose.yml exec web php tools/routes.php
```

```text
URL                Action                     HTTP methods
?c=auth&a=logout   AuthController::logout()   POST
?c=post            PostController::index()    any
?c=post&a=delete   PostController::delete()   any           !
...
```

Hodnota _any_ znamená, že akcia nemá atribút `#[AllowedMethods(...)]` a prijme akúkoľvek metódu. Znak `!` upozorňuje na akciu, ktorá prijme
_GET_, hoci jej názov naznačuje zmenu dát (`save`, `delete`, `logout` a pod.) – doplňte jej `#[AllowedMethods('POST')]`. Atribút bez riadku
`use Framework\Http\AllowedMethods;` skript vypíše v časti `ERRORS`. Prezrite si celý zoznam: nie je v ňom metóda, ktorá mala byť pomocná
(`private`)? Skript nevie, či akcia vyžaduje prihlásenie, to rozhoduje až metóda `authorize()` pri behu aplikácie.

## Hromadné priradenie (mass assignment)

Metóda `fill()` nastaví vlastnosti modelu podľa odoslaného formulára. Útočník môže do požiadavky pridať aj polia, ktoré vo formulári nie sú,
napr. `role=admin` alebo `userId=...`, a zmeniť tak vlastnosti, ktoré meniť nemá.

__Ochrana:__ Metóde `fill()` vždy vymenujte povolené polia (alebo ich uveďte v statickej vlastnosti `$fillable` modelu). Framework zoznam
vyžaduje (parameter `modelRequireFillable: true`) a primárny kľúč nenastaví nikdy:

```php
$post->fill($request->post(), ['title', 'text', 'published']);   // userId v zozname nie je
$post->setUserId($this->user->getId());                           // nastaví ho kontrolér
```

Citlivé vlastnosti (autor, rola, cena, stav objednávky a pod.) do zoznamu nikdy nezaraďujte a nastavujte ich v kontroléri sami.

## Presmerovanie na adresu od používateľa (open redirect)

Ak aplikácia presmeruje na adresu z URL parametra alebo z formulára (`?back=...`), útočník môže rozposlať odkaz, ktorý vedie na vašu
aplikáciu, ale používateľa presmeruje na jeho stránku, napr. na kópiu prihlasovacieho formulára.

__Ochrana:__ Na adresy od používateľa nepoužívajte `redirect()`, ale metódu `redirectLocal()`, ktorá presmeruje len v rámci aplikácie
(inak na náhradnú adresu). Na návrat na predchádzajúcu stránku slúži `redirectBack()`. Rovnako bezpečne sa správa aj návrat na pôvodnú
stránku po prihlásení (`redirectToIntended()`):

```php
return $this->redirectLocal($request->getString('back'), $this->url('post.index'));
```

## Nahrávanie súborov

Nahraný súbor môže byť napr. PHP skript, ktorý by sa po otvorení jeho URL adresy na serveri spustil, alebo HTML či SVG s JavaScriptom.

__Ochrana:__ Typ súboru zisťujte z jeho obsahu, ukladajte ho pod vlastným náhodným názvom a s príponou podľa zisteného typu. Presne to robí
metóda `UploadedFile::storeSafely()` (predvolene povolí len obrázky JPEG, PNG, GIF a WebP):

```php
$post->setImage($file->storeSafely(Configuration::UPLOAD_DIR));
```

Názov súboru od používateľa (`getName()`) nikdy nepoužívajte ako názov na disku. Druhou vrstvou ochrany je súbor `public/uploads/.htaccess`,
ktorý v adresári s nahranými súbormi vypína PHP a zakazuje prístup k súborom s nebezpečnými príponami. Podrobnosti sú v kapitole
[Nahrávanie súborov](21-Nahrávanie-súborov.md).

## Heslá

- Heslá nikdy neukladajte v čitateľnej podobe. Ukladajte len ich _hash_ vytvorený funkciou `password_hash()`, overenie (`password_verify()`)
  urobí framework. Nepoužívajte funkcie `md5()` ani `sha1()` – sú navrhnuté tak, aby boli čo najrýchlejšie, a pre bežné heslá existujú
  hotové tabuľky ich hashov.
- Pri neúspešnom prihlásení neprezrádzajte, či bol zlý login alebo heslo.
- Framework obmedzuje počet pokusov o prihlásenie (po 5 neúspešných pokusoch na 5 minút) a po prihlásení mení identifikátor session aj
  CSRF token.
- Na verejnom serveri nesmú zostať účty so známym heslom. Šablóna vytvára používateľa _admin_/_admin_ (skript `docker/sql/02-data.sql`) – pred
  nasadením ho odstráňte alebo mu nastavte silné heslo (pozri [Nasadenie na server](33-Nasadenie-na-server.md)).
- Heslá k databáze a iné tajné údaje (API kľúče) nepíšte do kódu a necommitujte ich do gitu. Patria do súboru `.env` v koreni projektu, ktorý
  je v `.gitignore` (v gite je len šablóna `.env.example`). Na serveri vždy použite iné heslá, ako sú v `.env.example`.

Princíp hashovania a prihlasovania vysvetľuje kapitola [Autentifikácia](25-Autentifikácia.md).

## Zobrazovanie chýb

Detaily chýb (súbor, riadok, zásobník volaní, SQL dopyty) pomáhajú pri vývoji, ale útočníkovi prezrádzajú informácie o aplikácii. Detaily
zapína premenná `APP_DEBUG` v súbore `.env`. Šablóna `.env.example` má `APP_DEBUG=false`, na svojom počítači si v `.env` nastavte `true`,
na serveri musí byť:

```dotenv
APP_DEBUG=false
```

Ak premenná `APP_DEBUG` chýba alebo má neplatnú hodnotu, detaily sa nezobrazujú – ani pri chybe pri štarte aplikácie. Detaily chýb 500 sa
vždy zapíšu do logu servera, kde ich nájdete vy, ale nie návštevník stránky. Skontrolujte tiež, že parameter `showSqlQuery`
v `App/Configuration.php` je `false`.

## Kontrolný zoznam

Pred odovzdaním (a pred nasadením na server) prejdite aspoň tieto body, sú zoradené podľa dôležitosti:

1. [ ] Každá vypisovaná hodnota je ošetrená `e()` a `php tools/check-views.php` nič nenahlási.
2. [ ] Všetky SQL dopyty posielajú hodnoty ako parametre `?`.
3. [ ] Akcie meniace dáta majú `#[AllowedMethods('POST')]` (aj s riadkom `use`), každý _POST_ formulár obsahuje `<?= $csrf->field() ?>`
       a `php tools/routes.php` nehlási `!` ani `ERRORS`.
4. [ ] Každá akcia so záznamom podľa `id` kontroluje vlastníka (`abortUnless()`), administrácia rolu v `authorize()`.
5. [ ] `fill()` dostáva zoznam povolených polí bez citlivých vlastností.
6. [ ] Heslá sú uložené ako hash, na serveri nie je _admin_/_admin_, heslá k databáze sú len v `.env`.
7. [ ] V konzole prehliadača (F12) nie sú hlásenia o porušení CSP.
8. [ ] Na serveri je `APP_DEBUG=false`.

Postup nasadenia opisuje kapitola [Nasadenie na server](33-Nasadenie-na-server.md), ručné overenie týchto bodov kapitola
[Testovanie aplikácie](34-Testovanie-aplikácie.md).

## Čo robí framework a čo vy

| Oblasť | Čo zabezpečí Vaííčko | Čo musíte urobiť vy |
|---|---|---|
| XSS | Funkcia `e()`, vynucovaná hlavička CSP, skript `check-views.php`. | Ošetriť každý výpis, JavaScript len v súboroch, nepoužívať `innerHTML` s dátami. |
| SQL injection | Metódy modelu podporujú parametre `?`, `orderBy` povolí len stĺpce tabuľky. | Hodnoty posielať ako parametre. |
| CSRF | Kontroluje token pri každej požiadavke _POST_/_PUT_/_PATCH_/_DELETE_, poskytuje `$csrf->field()` a `csrfToken()`. | Meniť dáta len metódou _POST_, vložiť token do každého formulára a `fetch()`. |
| Autorizácia | Volá `authorize()` pred každou akciou, predvolene povolí len prihlásených. | Povoliť verejné akcie, kontrolovať vlastníka záznamu a rolu. |
| Mass assignment | `fill()` vyžaduje zoznam povolených polí. | Do zoznamu nezaradiť citlivé vlastnosti. |
| Open redirect | `redirectLocal()`, `redirectBack()`, `redirectToIntended()` presmerujú len v rámci aplikácie. | Nepresmerovať na adresu od používateľa cez `redirect()`. |
| Nahrávanie súborov | `storeSafely()` overí typ a zvolí náhodný názov, `.htaccess` v `public/uploads` vypína PHP. | Ukladať súbory cez `storeSafely()`. |
| Heslá a session | Overenie hesla, obmedzenie pokusov, nový identifikátor session a CSRF token po prihlásení, odhlásenie po nečinnosti. | Ukladať len `password_hash()`, odstrániť _admin_/_admin_. |
| Únik údajov cez API | Model prevedie do JSON len so zoznamom povolených vlastností `$visible` (`modelRequireVisible`). | Posielať klientovi len vybrané údaje. |
| Chybové hlásenia | Detaily zobrazí len pri `APP_DEBUG=true`. | Na serveri nastaviť `APP_DEBUG=false`. |

## Časté chyby

- __Výpis bez `e()`__, najmä v atribútoch (`value="<?= $title ?>"`) a v menej viditeľných miestach (titulok stránky, hláška o chybe).
- __SQL poskladané z reťazcov__ „len na chvíľu“ alebo len v administrácii.
- __Akcia `delete` dostupná odkazom.__ Chýba `#[AllowedMethods('POST')]` alebo riadok `use`.
- __Kontrola vlastníka len v akcii `edit`__, nie v `save` a `delete`.
- __`fill()` s vlastnosťou `userId` alebo `role` v zozname povolených polí.__
- __Vypnutá ochrana__ (`csrfProtection: false`, `contentSecurityPolicy: null`) namiesto opravy formulára či skriptu.

## Zhrnutie

- Všetky vstupy od používateľa považujte za potenciálne škodlivé, aj keď prechádzajú cez váš vlastný formulár.
- Ošetrujte pri výpise (`e()`), hodnoty do SQL posielajte ako parametre.
- Akcie meniace dáta prijímajte len metódou _POST_; CSRF token kontroluje framework, vy ho vkladáte do formulárov a `fetch()`.
- O prístupe k akciám rozhoduje `authorize()`, o prístupe k záznamu akcia (`abortUnless()`), nikdy nie skryté tlačidlá v pohľade.
- `fill()` vždy so zoznamom povolených polí, presmerovanie na adresu od používateľa len cez `redirectLocal()`, súbory cez `storeSafely()`.
- Heslá ako hash, tajné údaje v `.env`, na serveri `APP_DEBUG=false`.

## Otázky a úlohy na precvičenie

1. Vo vzorovej aplikácii dočasne vypíšte v pohľade `App/Views/Dashboard/index.view.php` meno používateľa bez funkcie `e()`
   (`<?= $user->getName() ?>`) a spustite `php tools/check-views.php`. Čo nahlási? Výpis potom opravte.
2. Vysvetlite, prečo zadanie textu `' OR '1'='1` do vyhľadávania zmení výsledok dopytu poskladaného z reťazcov, ale nezmení výsledok
   parametrizovaného dopytu.
3. Vo vývojárskych nástrojoch (F12) zmeňte v odhlasovacom formulári hodnotu skrytého poľa `_token` a formulár odošlite. Aký stavový kód
   dostanete? Potom skúste otvoriť adresu `?c=auth&a=logout` priamo v prehliadači. Aký kód dostanete teraz a prečo?
4. Dočasne pridajte do pohľadu `App/Views/Home/index.view.php` značku `<script>alert('test')</script>`. Spustí sa? Čo vypíše konzola
   prehliadača (F12)? Značku potom odstráňte.
5. Spustite `php tools/routes.php` a vysvetlite každý riadok výpisu pre vzorovú aplikáciu.
6. Prejdite kontrolný zoznam na svojej semestrálnej práci a pri každej položke si poznačte, kde v kóde je splnená.

## Pre pokročilých

### Ako funguje check-views.php

Skript číta pohľady po častiach (tokenoch PHP) a kontroluje skratku `<?= ... ?>` aj príkazy `echo` a `print`. Časti spojené operátorom `.`,
obe vetvy podmienky `? :` a obe strany operátora `??` kontroluje samostatne, takže napr. `<?= e($title) . $raw ?>` nahlási kvôli premennej
`$raw`. Za bezpečné považuje hodnoty ošetrené funkciou `e()` alebo `htmlspecialchars()` (aj `nl2br(e(...))`), adresy z `$link->url()`
a `$link->asset()` (framework v nich zakóduje všetky znaky so špeciálnym významom v HTML), `$csrf->field()`, `$csrf->meta()`,
`$contentHTML`, textové a číselné konštanty bez premenných, konštanty tried a pretypovanie na číslo (`(int)`, `(float)`). Ak je výpis
bezpečný z iného dôvodu (napr. HTML, ktoré zostavil váš kód z ošetrených hodnôt), označte ho komentárom `/* safe */`:
`<?= $html /* safe */ ?>` – len vtedy, ak ste si naozaj istí, že hodnota neobsahuje dáta od používateľa. Skript končí kódom 1, ak niečo
nájde, preto ho spúšťa aj automatický test frameworku na GitHube (_GitHub Actions_).

### Content Security Policy

Hlavičku _Content-Security-Policy_ (CSP) posiela framework s odpoveďami, ktoré zobrazujú pohľad (metóda `html()`). Ňou prehliadaču
oznamuje, odkiaľ smie stránka načítať skripty, štýly, obrázky a ďalšie zdroje. Pravidlá sú v parametri `contentSecurityPolicy` v metóde
`framework()` súboru `App/Configuration.php`:

```php
contentSecurityPolicy: "default-src 'self'; "
    . "script-src 'self' https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/; "
    . "style-src 'self' https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/; "
    . "font-src 'self'; "
    . "img-src 'self' data: https:; "
    . "frame-src https://www.openstreetmap.org; "
    . "object-src 'none'; base-uri 'self'; form-action 'self'",
contentSecurityPolicyReportOnly: false,
```

Pri CDN je povolená len cesta k Bootstrapu (`.../npm/bootstrap@5.3.2/`), nie celý server `cdn.jsdelivr.net`. To CDN totiž poskytuje súbory
z akéhokoľvek balíka npm aj repozitára na GitHube – aj z útočníkovho. Mapa z OpenStreetMap je povolená kvôli stránke Kontakt.

Dôsledky pravidiel pre vývoj:

| Čo je zakázané | Riešenie |
|---|---|
| JavaScript priamo v HTML: `<script>...</script>`, atribúty `onclick="..."`, `onsubmit="..."`, odkazy `href="javascript:..."` | JavaScript píšte do súborov v `public/js`, udalosti obsluhujte cez `addEventListener()`. Potvrdenie pred odoslaním formulára zabezpečí atribút `data-confirm`. |
| Štýly priamo v HTML: atribút `style="..."` a značka `<style>` | Štýly píšte do `public/css`, prípadne použite triedy Bootstrapu. |
| Skripty a štýly z iných serverov alebo iných balíkov ako Bootstrap | Doplňte do `script-src`, resp. `style-src` čo najpresnejšiu adresu, napr. `https://cdn.jsdelivr.net/npm/chart.js@4.4.1/`. |
| Obrázky cez nezabezpečený `http://` | Použite `https://`, alebo obrázok uložte do `public/images`. |
| Fonty z iných serverov (Google Fonts, Bootstrap Icons z CDN) | Doplňte `font-src` (a `style-src` pre ich CSS), napr. `font-src 'self' https://fonts.gstatic.com`. |
| Vložené stránky z iných serverov (`<iframe>`, YouTube) | Doplňte `frame-src`, napr. `frame-src https://www.openstreetmap.org https://www.youtube.com`. |
| Volania `fetch()` na iné servery | Doplňte `connect-src`, napr. `connect-src 'self' https://api.example.com`. |

Pravidlá vždy upravujte doplnením, nepíšte ich nanovo – ľahko by ste vynechali niektoré z existujúcich. Porušenie nájdete v konzole
vývojárskych nástrojov (F12) v hlásení _„Refused to ... because it violates the following Content Security Policy directive: ...“_, ktoré
obsahuje aj názov direktívy. Povolenie `'unsafe-inline'` v `script-src` má rovnaký účinok, ako keby ste ochranu proti XSS vôbec nezapli.

Parameter `contentSecurityPolicyReportOnly: true` prepne CSP do režimu „len hlásenie“ (hlavička `Content-Security-Policy-Report-Only`):
prehliadač nič neblokuje, porušenia len vypíše do konzoly s predponou `[Report Only]`. Je to predvolená hodnota triedy `Config`, šablóna
aplikácie ju však nastavuje na `false`. Režim „len hlásenie“ použite len dočasne pri prechode staršej aplikácie s JavaScriptom v HTML: opravte
všetky hlásenia a potom pravidlá opäť vynúťte.

### Ďalšie bezpečnostné hlavičky

Framework pri každej odpovedi posiela aj ďalšie hlavičky, ktoré zapínajú ochrany zabudované v prehliadači:

| Hlavička | Čo zabezpečí |
|---|---|
| `X-Content-Type-Options: nosniff` | Prehliadač nehádá typ súboru podľa jeho obsahu, napr. nahraný textový súbor so skriptom nespustí ako JavaScript. |
| `X-Frame-Options: SAMEORIGIN` | Cudzí web nemôže zobraziť vaše stránky v rámci (`<iframe>`) – ochrana proti _clickjacking_. |
| `Referrer-Policy: strict-origin-when-cross-origin` | Pri prechode odkazom na cudzí web sa mu pošle len doména vašej stránky, nie celá adresa s parametrami. |

Cookie session má príznaky `HttpOnly` (JavaScript ju neprečíta), `SameSite=Lax` a na HTTPS aj `Secure` (prehliadač ju nepošle nešifrovaným
spojením). Vlastným cookies nastavte tieto príznaky explicitne (pozri [Session a cookies](22-Session-a-cookies.md)).

### Session fixation

Útočník najskôr sám navštívi aplikáciu a získa platný identifikátor session, ktorý potom podstrčí obeti (napr. cez zraniteľnosť na inej
subdoméne). Keď sa obeť prihlási, prihlásenie sa zapíše do session s identifikátorom, ktorý útočník pozná. Trieda `SessionAuthenticator`
preto po úspešnom prihlásení vygeneruje nový identifikátor session (`Session::regenerateId()`) aj nový CSRF token (`Csrf::regenerate()`)
a pri odhlásení urobí to isté. Vlastný autentifikátor preto odvoďte od triedy `SessionAuthenticator` (pozri
[Autentifikácia](25-Autentifikácia.md)) – ochranu tak máte automaticky. Ak by ste písali úplne vlastnú implementáciu rozhrania
`IAuthenticator`, musíte obe volania doplniť sami.

### Údaje o adrese od klienta (`Host`, `PHP_SELF`)

Niektoré hodnoty v poli `$_SERVER` vyzerajú ako údaje servera, no v skutočnosti ich posiela prehliadač a útočník ich môže zmeniť:

- __`$_SERVER['PHP_SELF']`__ obsahuje aj časť adresy za názvom skriptu (`/index.php/"><img src=x onerror=...>`). Známa chyba
  `<form action="<?= $_SERVER['PHP_SELF'] ?>">` je preto XSS. Framework používa `SCRIPT_NAME`, vy adresy vytvárajte len cez `$link->url()`
  a `$link->asset()`.
- __Hlavička `Host`__ určuje názov servera v absolútnych adresách. Odkazy, ktoré opúšťajú aplikáciu (e-maily), preto vytvárajte s nastavenou
  premennou `APP_URL` v `.env` (pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md)).
