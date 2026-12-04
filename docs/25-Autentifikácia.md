# Autentifikácia

Takmer každá semestrálna práca má časť, ktorá nemá byť prístupná každému: administráciu, vlastný profil, pridávanie príspevkov a pod. Aby aplikácia
vedela rozhodnúť, čo komu dovolí, musí najskôr zistiť, __kto__ je používateľ. Tomuto overeniu identity sa hovorí __autentifikácia__ (angl.
_authentication_). Framework Vaííčko poskytuje základnú implementáciu autentifikácie, dokonca je k dispozícii aj pohľad s prihlasovacím
formulárom a pohľad, ktorý sa zobrazí po odhlásení. Vývojár si môže vzhľad a spôsob overovania identity prispôsobiť podľa svojich potrieb.

V tejto kapitole sa dozviete:

- aký je rozdiel medzi autentifikáciou a autorizáciou,
- ako si aplikácia „pamätá“ prihláseného používateľa, hoci protokol HTTP je bezstavový,
- prečo sa heslá neukladajú do databázy a čo je _hash_ hesla,
- ako vo Vaííčku vytvoriť prihlasovanie používateľov z databázy a registráciu,
- ako zistiť prihláseného používateľa v kontroléri a v pohľade.

## Autentifikácia a autorizácia

Tieto dva pojmy sa často zamieňajú, no znamenajú niečo iné:

| Pojem | Otázka | Príklad | Kde vo Vaííčku |
|-------|--------|---------|----------------|
| __Autentifikácia__ | _Kto si?_ | Používateľ zadá login a heslo, aplikácia overí, že je to naozaj _jano_. | autentifikátor (`authClass`), táto kapitola |
| __Autorizácia__ | _Čo smieš?_ | Používateľ _jano_ smie upravovať svoje príspevky, ale nie cudzie. | metóda `authorize()`, kapitola [Autorizácia](26-Autorizácia.md) |

Autorizácia vždy nadväzuje na autentifikáciu – rozhodnúť, čo smie používateľ robiť, sa dá až vtedy, keď vieme, kto to je. Výnimkou sú akcie
dostupné všetkým (aj anonymným) používateľom.

## Ako si aplikácia pamätá prihláseného používateľa

Protokol HTTP je __bezstavový__: každá žiadosť je pre server úplne nová a server si sám od seba nepamätá, čo sa dialo pri predchádzajúcej
žiadosti. V PHP to platí doslova – po odoslaní odpovede skript skončí a všetky premenné zaniknú. Ako je teda možné, že používateľ sa prihlási raz
a aplikácia ho „pozná“ na všetkých ďalších stránkach?

Riešením je __session__ (relácia). Pri prvom použití session PHP vygeneruje náhodný identifikátor (napr. `k3j9f0a1...`) a pošle ho prehliadaču
v cookie s názvom `PHPSESSID`. Údaje session (napr. kto je prihlásený) si uloží __na serveri__ pod týmto identifikátorom. Prehliadač potom cookie
automaticky pripája ku každej ďalšej žiadosti na rovnaký server, a tak PHP vie, ktoré uložené údaje patria k tejto žiadosti. Podrobnejšie
sa session venuje kapitola [Session a cookies](22-Session-a-cookies.md).

Prihlásenie je teda len zápis informácie „tento prehliadač patrí používateľovi X“ do session a odhlásenie jej zmazanie:

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant S as Aplikácia (Vaííčko)
    participant SE as Session (na serveri)
    participant DB as Databáza
    P->>S: POST ?c=auth&a=login (login, heslo)
    S->>DB: nájdi používateľa podľa loginu
    DB-->>S: záznam s hashom hesla (overí ho password_verify())
    S->>SE: nový identifikátor session (regenerateId()) a uloženie identity
    S-->>P: presmerovanie (302) + cookie s novým PHPSESSID
    P->>S: GET ?c=dashboard (cookie PHPSESSID)
    S->>SE: načítanie údajov podľa PHPSESSID
    SE-->>S: identita – používateľ je prihlásený
    S-->>P: 200 OK (stránka pre prihláseného používateľa)
```

Všimnite si, že pri prihlásení framework identifikátor session __zmení__. Prehliadač teda po prihlásení dostane iný `PHPSESSID`, než mal
pred ním. Prípadný identifikátor, ktorý niekto poznal (alebo podstrčil) ešte pred prihlásením, je tak bezcenný (útok _session fixation_, pozri
[Bezpečnosť](27-Bezpečnosť.md)).

> __Dôležité:__ Kto pozná identifikátor session, je pre aplikáciu prihláseným používateľom. Identifikátor je preto rovnako citlivý údaj ako
> heslo. Preto napr. aplikácia nesmie mať zraniteľnosť XSS, cez ktorú by útočník mohol cookie ukradnúť (pozri [Bezpečnosť](27-Bezpečnosť.md)).

## Prečo neukladať heslá a čo je hash

Ak by aplikácia ukladala heslá v databáze tak, ako ich používateľ zadal, každý únik databázy (chyba v aplikácii, ukradnutá záloha,
nepozorný administrátor) by znamenal únik všetkých hesiel. A keďže ľudia rovnaké heslo často používajú na viacerých službách, útočník by
získal prístup aj k ich e-mailu či bankovníctvu.

Preto sa namiesto hesla ukladá jeho __hash__ – výsledok jednosmernej funkcie. Z hesla sa hash vypočíta ľahko, ale z hashu sa heslo spätne
vypočítať nedá. Pri prihlásení aplikácia heslo nikde „nedešifruje“: vypočíta hash zo zadaného hesla a porovná ho s uloženým.

V PHP na to slúžia dve funkcie:

- `password_hash($heslo, PASSWORD_DEFAULT)` – vytvorí hash hesla (aktuálne algoritmom _bcrypt_),
- `password_verify($heslo, $hash)` – overí, či heslo zodpovedá uloženému hashu.

Hash vytvorený funkciou `password_hash()` vyzerá napríklad takto (je to hash hesla _admin_ zo vzorovej databázy):

```
$2y$10$GRA8D27bvZZw8b85CAwRee9NH5nj4CQA6PDFMc90pN9Wi4VAWq3yq
```

Na začiatku je označenie algoritmu (`2y` = bcrypt) a jeho náročnosti (`10`), nasleduje náhodná __soľ__ (angl. _salt_) a samotný hash. Vďaka
soli má každé heslo iný hash, aj keď si dvaja používatelia zvolia rovnaké heslo, a útočník nemôže použiť vopred vypočítané tabuľky hashov
bežných hesiel. Bcrypt je navyše zámerne pomalý, takže skúšanie miliónov hesiel je pre útočníka časovo veľmi náročné. Preto sa na heslá
nepoužívajú rýchle funkcie ako `md5()` alebo `sha1()`.

> __Vyskúšajte si:__ Zavolajte niekoľkokrát `password_hash('admin', PASSWORD_DEFAULT)`. Zakaždým dostanete iný výsledok (kvôli náhodnej soli),
> a predsa `password_verify('admin', ...)` vráti `true` pre každý z nich. Soľ je totiž uložená priamo v hashi.

## Pohľady pre autentifikáciu

V adresári `App/Views/Auth` sa nachádzajú dva pohľady: `login.view.php` a `logout.view.php`. Keďže pri prihlasovaní nepotrebujeme mať menu, pohľady používajú
iné rozloženie stránky, čo je vidieť z volania `$view->setLayout('auth');`. Tieto pohľady, podobne ako ostatné, používajú Bootstrap na zobrazenie formulára.
Vzhľad formulára si môžete upraviť podľa svojich potrieb. Ak chcete na prihlasovanie používať svoju vlastnú akciu, môžete v konfigurácii nastaviť jej URL
adresu (konštanta `App\Configuration::LOGIN_URL`, ktorú metóda `Configuration::framework()` odovzdá frameworku ako parameter `loginUrl`).

Prihlasovací formulár sa odosiela metódou _POST_, a preto musí ako každý takýto formulár obsahovať CSRF token (pozri
[Bezpečnosť](27-Bezpečnosť.md#zmena-dát-metódou-get-a-csrf)):

```php
<form class="form-signin" method="post" action="<?= $link->url("login") ?>">
    <?= $csrf->field() ?>
    <input name="username" type="text" class="form-control" required autofocus>
    <input name="password" type="password" class="form-control" required>
    <button class="btn btn-primary" type="submit" name="submit">Log in</button>
</form>
```

Prihlasovací formulár spracúva akcia `login` v kontroléri `App\Controllers\AuthController`. Prihlásiť sa dá len požiadavkou _POST_ (meno a heslo
nesmú byť v URL adrese). Akcia zavolá metódu `login()` autentifikátora a podľa výsledku buď používateľa presmeruje na stránku, ktorú pôvodne
chcel otvoriť, prípadne na jeho úvodnú stránku (`dashboard.index`), alebo znovu zobrazí formulár s hláškou o nesprávnom mene alebo hesle (pozri
[Návrat na pôvodnú stránku po prihlásení](#návrat-na-pôvodnú-stránku-po-prihlásení)). Akcia `logout` používateľa odhlási a zobrazí pohľad
`logout.view.php`.

Keďže kontrolér `AuthController` musí byť prístupný aj neprihláseným používateľom (inak by sa nikto nemohol prihlásiť), prekrýva metódu
`authorize()` a povoľuje všetky akcie (pozri [Autorizácia](26-Autorizácia.md)).

## Implementácia autentifikácie

V metóde `framework()` triedy konfigurácie aplikácie `App\Configuration` sa nachádza parameter `authClass`, ktorý určuje, ktorá trieda sa použije
pri autentifikácii (ak je `null`, aplikácia autentifikáciu nepoužíva). Šablóna aplikácie používa triedu `App\Auth\DbAuthenticator`, ktorá
overuje používateľov uložených v databázovej tabuľke `users`. Tabuľku aj vzorového používateľa (`admin` s heslom `admin`) vytvoria pri prvom
spustení skripty v adresári `docker/sql` (pozri [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md)).

Rozdelenie zodpovedností medzi triedami je takéto:

| Trieda / rozhranie | Zodpovednosť |
|---|---|
| `IAuthenticator` | Rozhranie s metódami `login()`, `logout()` a `getUser()`. Akúkoľvek triedu, ktorá ho implementuje, je možné nastaviť do `authClass`. |
| `SessionAuthenticator` | Abstraktná trieda frameworku, ktorá rieši všetku prácu so session: pri úspešnom prihlásení vygeneruje nový identifikátor session (`Session::regenerateId()`) a uloží do nej __identifikátor__ používateľa (pod kľúčom z konštanty `SessionAuthenticator::IDENTITY_SESSION_KEY`), pri každej žiadosti podľa neho používateľa načíta a pri odhlásení session zruší. |
| `DbAuthenticator` | Potomok v aplikácii (`App/Auth/DbAuthenticator.php`) – implementuje len dva kroky: overenie loginu a hesla (`authenticate()`) a načítanie používateľa podľa identifikátora (`loadIdentity()`). |
| `IIdentity` | Rozhranie pre objekt, ktorý reprezentuje prihláseného používateľa. Vyžaduje metódy `getId()` (identifikátor, ktorý sa uloží do session) a `getName()` (meno zobrazované v aplikácii). |
| `User` | Model používateľa v aplikácii (`App/Models/User.php`), ktorý implementuje rozhranie `IIdentity`. |
| `AppUser` | Obal nad identitou, ktorý dostanete v kontroléri a v pohľade. Funguje aj vtedy, keď nikto prihlásený nie je. |

Ide o ukážku návrhového vzoru _Template Method_: predok (`SessionAuthenticator`) definuje celý postup prihlásenia a potomok dopĺňa len kroky,
ktoré závisia od aplikácie – ako overiť meno a heslo a ako nájsť používateľa.

> __Poznámka:__ Framework obsahuje aj triedu `Framework\Auth\DummyAuthenticator`, ktorá nepotrebuje databázu. Pozná jediného používateľa
> _admin_ s heslom _admin_ (v triede je uložený len hash hesla). Hodí sa na úplný začiatok alebo do aplikácie bez databázy:
> `authClass: \Framework\Auth\DummyAuthenticator::class`. Jej identita (`DummyUser`) však nemá rolu a nedá sa použiť ako vlastník záznamu.

### Overovanie používateľov z databázy

Trieda `App\Auth\DbAuthenticator` zo šablóny aplikácie:

```php
<?php

namespace App\Auth;

use App\Models\User;
use Framework\Auth\SessionAuthenticator;
use Framework\Core\IIdentity;

class DbAuthenticator extends SessionAuthenticator
{
    // hash náhodného hesla, overuje sa namiesto hashu neexistujúceho používateľa
    private const DUMMY_HASH = '$2y$10$wp4tEysil4lU2i9zTYvikOrHzf7O2g2XzuhCOMByvf/TZrXEJHUmi';

    protected function authenticate(string $username, #[\SensitiveParameter] string $password): ?IIdentity
    {
        $user = User::getAll('`login` = ?', [$username])[0] ?? null;
        $valid = password_verify($password, $user?->getPassword() ?? self::DUMMY_HASH);
        return $user !== null && $valid ? $user : null; // trieda User implementuje rozhranie IIdentity
    }

    protected function loadIdentity(mixed $id): ?IIdentity
    {
        return User::getOne($id); // null, ak používateľ medzitým zanikol
    }
}
```

Všimnite si niekoľko detailov:

- Login sa do SQL dopytu posiela ako parameter (znak `?`), nikdy nie spojením reťazcov – inak by bol prihlasovací formulár zraniteľný útokom
  _SQL injection_ (pozri [Bezpečnosť](27-Bezpečnosť.md)).
- Metóda `getAll()` vracia pole, preto sa berie prvý prvok `[0]`. Operátor `??` zabezpečí hodnotu `null`, ak sa používateľ nenašiel.
- Pri neexistujúcom používateľovi aj pri zlom hesle metóda vráti rovnaký výsledok (`null`). Útočník tak z odpovede nezistí, či daný login
  v aplikácii existuje.
- Rovnaká odpoveď však nestačí, rovnaký musí byť aj __čas__. Funkcia `password_verify()` je zámerne pomalá (desiatky milisekúnd), aby
  útočník nemohol skúšať milióny hesiel. Keby sa pri neznámom logine nevolala, odpoveď by prišla citeľne skôr (napr. 4 ms namiesto 40 ms)
  a útočník by opakovaným meraním zistil, ktoré loginy existujú. Preto sa heslo pri neznámom logine overí proti náhradnému hashu
  `DUMMY_HASH`. Ten musí mať rovnaký algoritmus a cenu (_cost_, v hashi `$2y$10$...` je to `10`) ako uložené heslá. PHP 8.3 (v Docker
  obraze frameworku) vytvára funkciou `password_hash()` s `PASSWORD_DEFAULT` hashe s cenou 10. Od PHP 8.4 je predvolená cena 12 – ak
  aplikácia beží na novšom PHP, vygenerujte si `DUMMY_HASH` znova príkazom
  `php -r "echo password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);"` na tej istej verzii PHP.
- Atribút `#[\SensitiveParameter]` (PHP 8.2) zabezpečí, že ak počas prihlasovania vznikne chyba (napr. nedostupná databáza), heslo sa
  nezobrazí vo výpise zásobníka volaní na chybovej stránke ani v logu. Namiesto neho tam bude `Object(SensitiveParameterValue)`.
  Uvádzajte ho pri každom parametri s heslom.
- Metóda `loadIdentity()` dostane identifikátor, ktorý pri prihlásení vrátila metóda `getId()` identity, a podľa neho používateľa načíta.

### Prečo je v session len identifikátor

Po úspešnom prihlásení framework do _session_ neuloží celý objekt používateľa, ale len jeho identifikátor (napr. číslo `1`). Pri každej ďalšej
žiadosti zavolá metódu `loadIdentity()` a používateľa načíta z databázy. Má to tri výhody:

- __Aktuálne údaje.__ Ak administrátor používateľovi zmení rolu alebo ho zablokuje, zmena platí hneď pri jeho ďalšej žiadosti, nie až po
  opätovnom prihlásení.
- __Zmazaný používateľ je odhlásený.__ Ak `loadIdentity()` vráti `null` (používateľ už neexistuje), framework ho odhlási.
- __Menej údajov v session.__ V session nie je kópia údajov používateľa, napr. hash hesla.

Cenou je jeden SQL dopyt pri každej žiadosti prihláseného používateľa. Framework ho vykoná najviac raz za žiadosť, aj keď sa na používateľa
pýtate viackrát.

Model používateľa (tabuľka `users` so stĺpcami `id`, `login`, `password` a `role`) implementuje rozhranie `IIdentity`, aby ho bolo možné použiť
ako identitu. Skrátená trieda `App\Models\User` zo šablóny aplikácie:

```php
<?php

namespace App\Models;

use Framework\Core\IIdentity;
use Framework\Core\Model;

class User extends Model implements IIdentity
{
    protected ?int $id = null;
    protected ?string $login = null;
    protected ?string $password = null; // hash hesla, nie heslo
    protected ?string $role = null;

    // metóda vyžadovaná rozhraním IIdentity – identifikátor uložený v session
    public function getId(): ?int
    {
        return $this->id;
    }

    // metóda vyžadovaná rozhraním IIdentity – meno zobrazované v aplikácii
    public function getName(): string
    {
        return (string)$this->login;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    // ... ďalšie get a set metódy (getLogin(), getPassword(), setPassword() a pod.)
}
```

Trieda autentifikátora je nastavená v konfigurácii (metóda `App\Configuration::framework()`). Ak si vytvoríte vlastnú, nastavte ju tu:

```php
public static function framework(): Config
{
    return new Config(
        authClass: DbAuthenticator::class,
        loginUrl: self::LOGIN_URL,
        // ... ostatné parametre
    );
}
```

Ak trieda neexistuje alebo neimplementuje rozhranie `IAuthenticator`, framework to zistí hneď pri štarte a vyhodí výnimku
`InvalidArgumentException` so zrozumiteľnou správou.

> __Pozor!__ Model `User` obsahuje aj hash hesla. Ak ho posielate klientovi vo formáte JSON (napr. `$this->json($user)`), framework atribút
> `password` do odpovede nezaradí, lebo atribúty s citlivým názvom (`password`, `heslo`, `pwd`, `token`, `secret`, `hash` alebo `apiKey`) skrýva vždy. Iné osobné údaje (napr. e-mail)
> však takto chránené nie sú. Klientovi preto posielajte pole s vybranými údajmi, alebo v modeli uveďte zoznam `$visible`
> (pozri [Tvorba Web API](28-Tvorba-Web-API.md#ktoré-údaje-poslať-klientovi)).

## Použitie autentifikácie v pohľadoch

Ak je používateľ prihlásený, jeho údaje sú uložené v _session_ a môžete túto informáciu využiť na posúdenie, či má prístup ku konkrétnym akciám aplikácie,
alebo na rozhodovanie, ktoré časti používateľského rozhrania majú byť používateľovi zobrazené (napr. niektoré položky v menu, tlačidlá a pod). V každom pohľade
je k dispozícii premenná `$user`, ktorá obsahuje inštanciu triedy `Framework\Auth\AppUser`. Veľmi často budete používať volanie `$user->isLoggedIn()`, ktoré
Vám vráti informáciu, či je používateľ prihlásený (`true`), alebo nie (`false`), a `$user->getName()`, ktoré vráti meno prihláseného používateľa. Na základe
tejto informácie môžete obmedziť zobrazovanie tých častí používateľského rozhrania, ktoré majú zostať skryté, napr. neprihláseným používateľom.

```php
<?php if ($user->isLoggedIn()) : ?>
    Prihlásený používateľ: <?= e($user->getName()) ?>
<?php endif ?>
```

Typickým príkladom je položka menu v rozložení stránky, ktorá zobrazí tlačidlo na odhlásenie alebo odkaz na prihlásenie:

```php
<?php if ($user->isLoggedIn()) : ?>
    <form method="post" action="<?= $link->url('auth.logout') ?>">
        <?= $csrf->field() ?>
        <button type="submit" class="btn btn-link nav-link">Odhlásiť (<?= e($user->getName()) ?>)</button>
    </form>
<?php else : ?>
    <a class="nav-link" href="<?= $link->url('auth.login') ?>">Prihlásiť</a>
<?php endif ?>
```

Odhlásenie nie je obyčajný odkaz, ale formulár odosielaný metódou _POST_ s CSRF tokenom (prečo, vysvetľuje časť
[Odhlásenie](#odhlásenie)).

Objekt `$user` prepošle volanie ostatných metód identite prihláseného používateľa, takže ak má vaša trieda identity napr. metódu `getRole()`, môžete
volať priamo `$user->getRole()`. Samotnú identitu získate metódou `$user->getIdentity()`. Prepojenie zabezpečuje magická metóda `__call()` v triede
`AppUser`. Ak používateľ nie je prihlásený alebo identita danú metódu nemá, `AppUser` vyhodí výnimku `BadMethodCallException`. Bezpečne bez
prihlásenia môžete volať len metódy `isLoggedIn()`, `getId()`, `getName()` a `getIdentity()` (posledné tri vrátia `null`).

> __Poznámka:__ Nezabudnite na začiatku každého pohľadu uviesť dokumentačný komentár `/** @var \Framework\Auth\AppUser $user */`, aby vám vývojové prostredie
> bolo schopné pomáhať s názvami metód a nepodčiarkovalo Vám `$user` ako neznámu premennú.

## Použitie autentifikácie v kontroléroch

Podobne ako v pohľadoch, aj v kontroléroch je možné overovať, či je používateľ prihlásený. Zvyčajne je potrebné zabezpečiť, aby niektoré akcie neboli
dostupné pre neprihláseného používateľa. V kontroléri je dostupný atribút `$this->user` (inštancia triedy `AppUser`) s rovnakými metódami ako premenná `$user`
v pohľadoch. Samotný autentifikátor (napr. na prihlásenie alebo odhlásenie používateľa) získate cez inštanciu aplikácie:

```php
$authenticator = $this->app->getAuthenticator();
```

Prístup pre prihláseného používateľa môžete riešiť v metóde príslušnej akcie, alebo v spoločnej metóde `authorize()`, ktorá sa volá pred každou akciou.
Metóda je implementovaná v predkovi `Framework\Core\BaseController` a __štandardne povolí akcie len prihláseným používateľom__. Kontrolér, ktorý
metódu neprekryje (napr. vzorový `DashboardController`), je teda automaticky chránený. Metóda ako parametre dostane žiadosť a názov akcie a vo svojom
kontroléri si ju môžete prekryť – napr. ak má byť časť akcií prístupná aj neprihláseným používateľom:

```php
public function authorize(Request $request, string $action): bool
{
    // akciu index vidí každý, ostatné len prihlásený používateľ
    return $action === 'index' || $this->user->isLoggedIn();
}
```

Návratová hodnota metódy bude `true` alebo `false`, podľa toho, či sa akcia (všetky akcie) majú vykonať, alebo nie. Ak sa neprihlásený používateľ pokúsi
pristúpiť na akciu, ktorá nie je povolená, framework ho presmeruje na stránku s prihlásením (adresa z parametra `loginUrl`, stavový kód 302). Ak išlo o požiadavku z JavaScriptu (`fetch()`,
AJAX) alebo o požiadavku na JSON, framework namiesto presmerovania vráti chybu _401 - Unauthorized_ – JavaScript by inak presmerovanie potichu
nasledoval a dostal by HTML prihlasovacej stránky (pozri [JavaScript a AJAX](29-JavaScript-a-AJAX.md)). Ak je používateľ prihlásený
a akcia mu nie je povolená, framework vráti chybu _403 - Forbidden_. Podrobnejšie sa rozhodovaniu o prístupe venuje kapitola [Autorizácia](26-Autorizácia.md).

## Registrácia používateľa

Pri registrácii sa do databázy nikdy neukladá heslo v čitateľnej podobe, ale len jeho _hash_, ktorý vytvorí PHP funkcia `password_hash()`. Pri prihlásení
sa heslo overí funkciou `password_verify()` (pozri triedu `DbAuthenticator` vyššie). Akcia na registráciu v kontroléri `AuthController` môže vyzerať takto:

```php
    public function register(Request $request): Response
    {
        $errors = [];
        $login = trim($request->postString('login'));

        if ($request->isPost()) {
            $password = $request->postString('password');
            if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $login)) {
                $errors[] = 'Login musí mať 3 až 50 znakov a môže obsahovať len písmená bez diakritiky, číslice a podčiarnik.';
            } elseif (User::getCount('`login` = ?', [$login]) > 0) {
                $errors[] = 'Používateľ s týmto loginom už existuje.';
            }
            if (mb_strlen($password) < 8) {
                $errors[] = 'Heslo musí mať aspoň 8 znakov.';
            } elseif ($password !== $request->postString('password2')) {
                $errors[] = 'Heslá sa nezhodujú.';
            }

            if (count($errors) === 0) {
                $user = new User();
                $user->setLogin($login);
                $user->setPassword(password_hash($password, PASSWORD_DEFAULT));
                $user->setRole('user');
                $user->save();

                // používateľa po registrácii rovno prihlásime
                $this->app->getAuthenticator()->login($login, $password);
                return $this->redirect($this->url('home.index'));
            }
        }

        return $this->html(compact('errors', 'login'));
    }
```

Postup akcie zodpovedá tomu, čo poznáte z kapitoly [Spracovanie formulárov](20-Spracovanie-formulárov.md): pri prvom zobrazení (`GET`) sa len vykreslí
prázdny formulár, po odoslaní (`POST`) sa údaje overia, pri chybách sa formulár zobrazí znovu aj so zadaným loginom a pri úspechu sa používateľ
uloží a presmeruje (vzor Post/Redirect/Get, pozri [Presmerovanie akcie](10-Presmerovanie-akcie.md)). Rola sa nastavuje v kontroléri natvrdo na
hodnotu `user` – nikdy ju neberte z formulára, inak by sa ktokoľvek mohol zaregistrovať ako administrátor.

Pohľad `App/Views/Auth/register.view.php` obsahuje formulár s poľami `login`, `password` a `password2` odosielaný metódou _POST_ (s CSRF tokenom `<?= $csrf->field() ?>`) na akciu
`auth.register` a zoznam chýb (podobne ako v článku [Spracovanie formulárov](20-Spracovanie-formulárov.md)). Pomocou `$view->setLayout('auth');` môže
použiť rovnaké rozloženie ako prihlasovací formulár.

> __Poznámka:__ Stĺpec na uloženie hashu hesla by mal mať dĺžku aspoň 255 znakov, pretože dĺžka hashu sa môže v budúcich verziách PHP zmeniť.

> __Poznámka:__ Kontrola existencie loginu v akcii je pohodlná pre používateľa (dostane zrozumiteľnú hlášku), no nezabráni duplicite, ak by dve
> registrácie s rovnakým loginom prišli v tom istom okamihu. Spoľahlivú ochranu zabezpečí až obmedzenie `UNIQUE` na stĺpci `login` v databáze,
> ktoré vzorový SQL skript obsahuje.

## Návrat na pôvodnú stránku po prihlásení

Predstavte si, že neprihlásený používateľ dostane od kolegu odkaz na úpravu konkrétneho príspevku. Framework ho presmeruje na prihlasovaciu
stránku, a bolo by nepríjemné, keby ho po prihlásení poslal na úvodnú stránku (`dashboard.index`) a príspevok by musel hľadať znovu. Framework si preto
pred presmerovaním na prihlásenie zapamätá do _session_, kam chcel používateľ ísť:

- pri požiadavke _GET_ si zapamätá jej URL adresu,
- pri požiadavke _POST_ (napr. formulár odoslaný po tom, ako session vypršala) sa odoslanie formulára presmerovaním zopakovať nedá. Framework si
  preto zapamätá stránku s formulárom, ktorú zistí z hlavičky `Referer` – ale len vtedy, ak patrí tejto aplikácii.

Akcia `login` v kontroléri `AuthController` po úspešnom prihlásení zavolá metódu `redirectToIntended()` z triedy `BaseController`:

```php
            if ($logged) {
                // návrat na pôvodnú stránku, inak na úvodnú stránku prihláseného používateľa
                return $this->redirectToIntended($this->url('dashboard.index'));
            }
```

Metóda presmeruje na zapamätanú stránku a ak žiadna nie je (používateľ prišiel na prihlásenie priamo), na URL adresu uvedenú ako parameter.
Zapamätaná adresa sa použije __len raz__ (po použití sa zo session zmaže), platí __30 minút__ a framework ukladá len __lokálnu cestu__
(napr. `/?c=post&a=edit&id=5`), nikdy celú adresu s doménou.

> __Pozor!__ Posledné pravidlo chráni pred útokom _open redirect_: ak by sa dalo podstrčiť ľubovoľnú cieľovú adresu, útočník by poslal obeti
> odkaz na skutočnú prihlasovaciu stránku vašej aplikácie, ktorá by ju však po prihlásení presmerovala na podvodnú stránku (napr. s falošným
> formulárom „zadajte heslo znova“). Preto si adresu na návrat ani vo vlastnom kóde nikdy neberte z parametra v URL adrese (napr. `?return=...`)
> bez kontroly.

## Ochrana proti hádaniu hesla

Útočník môže skúšať heslá automaticky – tisíce pokusov za minútu, napr. zo zoznamu najčastejších hesiel. Framework preto počíta neúspešné
pokusy o prihlásenie. Po __5 neúspešných pokusoch__ na rovnaký login z rovnakej IP adresy ďalšie pokusy na __5 minút__ odmietne, a to aj so
správnym heslom. Prihlasovací formulár vtedy zobrazí správu _Too many failed login attempts. Try again in … seconds._ (stavový kód
_429 Too Many Requests_). Úspešné prihlásenie počítadlo vynuluje.

Framework vedie tri počítadlá. Prihlásenie sa zablokuje, keď ktorékoľvek z nich dosiahne svoj limit:

| Počítadlo | Parameter (predvolene) | Proti čomu chráni |
|---|---|---|
| login + IP adresa | `loginMaxAttempts` (5) | hádanie hesla jedného účtu z jedného počítača |
| IP adresa | `loginMaxAttemptsPerIp` (50) | skúšanie mnohých účtov z jedného počítača (napr. jedno časté heslo na všetky loginy) |
| login | `loginMaxAttemptsPerAccount` (0 = vypnuté) | hádanie hesla jedného účtu z mnohých počítačov |

Prvé počítadlo je prísne, ale týka sa len jednej dvojice login + IP adresa. Študenti v jednej učebni, ktorí majú navonok spoločnú IP adresu, si
tak navzájom neblokujú účty, a útočník z inej IP adresy nemôže zablokovať účet obete. Limit pre IP adresu je preto vyšší, učebňa sa
s ním bežne nestretne. Limit pre účet je vypnutý zámerne: zastavil by útočníka s mnohými IP adresami, ale ktokoľvek by mohol zadávaním
zlých hesiel zablokovať prihlásenie ľubovoľnému používateľovi. Na verejnom serveri zvážte jeho zapnutie s vyššou hodnotou (napr. 20),
skutočnú ochranu pred útokom z mnohých adries však poskytujú až nástroje mimo aplikácie (firewall, CAPTCHA, dvojfaktorové overenie).

Pokus sa započíta ešte pred overením hesla a úspešné prihlásenie ho vráti späť, takže ani veľa súbežných požiadaviek naraz limit neobíde.
Počítadlá sú v malých súboroch v dočasnom adresári servera. Každé sa číta a mení pod zámkom súboru, takže súbežné pokusy sa nestratia,
a staré súbory sa priebežne mažú. Ak sa počítadlá nedajú uložiť (napr. adresár nie je zapisovateľný), prihlásenie funguje ďalej bez
obmedzenia a problém sa zapíše do logu web servera. Hodnota `0` v parametri počítadlo vypne, čas blokovania nastavíte parametrom
`loginLockoutSeconds`. Ochranu zabezpečuje trieda `SessionAuthenticator` (pomocou triedy
`Framework\Auth\LoginThrottle`), takže ju má každý autentifikátor odvodený od nej, aj váš vlastný.

> __Poznámka:__ Ak si pri vývoji účet zablokujete, počkajte 5 minút, alebo zmažte počítadlá v dočasnom adresári servera:
> `docker compose exec web rm -rf /tmp/vaiicko-login-throttle`.

## Odhlásenie

Odhlásenie mení stav aplikácie, preto je akcia `logout` dostupná len cez požiadavku _POST_ s CSRF tokenom – v rozložení stránky je to formulár
s tlačidlom (pozri [Použitie autentifikácie v pohľadoch](#použitie-autentifikácie-v-pohľadoch)). Požiadavka _GET_ na `auth.logout` (napr. obyčajný
odkaz) skončí chybou _405 - Method Not Allowed_, lebo akcia má atribút `#[AllowedMethods('POST')]`. Keby odhlásenie fungovalo cez odkaz, ktorákoľvek cudzia stránka by mohla používateľa odhlásiť,
napr. obrázkom `<img src="https://vasa-aplikacia/?c=auth&a=logout">`.

Metóda `logout()` triedy `SessionAuthenticator` nezmaže len identitu používateľa, ale zruší __celú session__ (metóda `destroy()` triedy
`Framework\Http\Session`) a prehliadaču pošle pokyn na zmazanie cookie so session. Po odhlásení sa preto stratia aj všetky ostatné údaje,
ktoré ste do session uložili (napr. obsah košíka). Ak to vo vašej aplikácii nevyhovuje, môžete metódu `logout()` vo svojom autentifikátore prekryť.

## Časté chyby

- __Uloženie hesla bez hashu__, alebo hash vytvorený funkciou `md5()` či `sha1()`. Vždy používajte `password_hash()` a `password_verify()`.
  Hash nikdy neporovnávajte operátorom `==` s novým výsledkom `password_hash()` – kvôli náhodnej soli by sa nezhodoval nikdy.
- __Príliš krátky stĺpec `password`.__ Ak má stĺpec napr. 50 znakov, databáza hash pri uložení oreže (alebo uloženie zlyhá) a prihlásenie potom
  nikdy neprejde. Použite `VARCHAR(255)`.
- __Zabudnuté nastavenie `authClass`.__ Vytvoríte vlastný autentifikátor, no v konfigurácii ostane pôvodný – vaše zmeny sa vôbec
  neprejavia.
- __Zablokované prihlásenie pri vývoji.__ Po piatich zlých heslách sa na päť minút nedá prihlásiť ani správnym heslom. Je to ochrana proti
  hádaniu hesiel, nie chyba (pozri [Ochrana proti hádaniu hesla](#ochrana-proti-hádaniu-hesla)).
- __Chýbajúca metóda `loadIdentity()`.__ Potomok `SessionAuthenticator` musí implementovať `authenticate()` aj `loadIdentity()`, inak PHP
  ohlási, že trieda je abstraktná. Metóda `loadIdentity()` musí vrátiť rovnaký druh objektu ako `authenticate()`.
- __Volanie metódy identity bez kontroly prihlásenia.__ Napr. `$user->getRole()` v pohľade, ktorý vidí aj neprihlásený používateľ, skončí
  výnimkou. Najskôr overte `$user->isLoggedIn()`.
- __Identita bez rozhrania `IIdentity`.__ Ak metóda `authenticate()` vráti objekt, ktorý rozhranie neimplementuje, framework vyhodí výnimku
  _„Authenticated identity must implement IIdentity interface.“_
- __Formulár bez CSRF tokenu.__ Prihlasovací, registračný aj odhlasovací formulár musí obsahovať `<?= $csrf->field() ?>`, inak
  framework odpovie chybou _403_.
- __Odhlásenie ako odkaz.__ Odkaz `<a href="...auth.logout">` odošle požiadavku _GET_, ktorá skončí chybou _405_. Použite formulár s metódou _POST_.
- __Kontrola prihlásenia len v pohľade.__ Skrytý odkaz nezabráni tomu, aby používateľ zadal adresu akcie priamo. Akcie chráňte v kontroléri.

## Zhrnutie

- Autentifikácia zisťuje, __kto__ je používateľ, autorizácia rozhoduje, __čo smie__.
- Prihlásený používateľ sa pamätá v session – na serveri sú uložené údaje, prehliadač má len ich identifikátor v cookie.
- Heslá sa ukladajú len ako hash z `password_hash()` a overujú funkciou `password_verify()`.
- Vlastnú autentifikáciu vytvoríte ako potomka `SessionAuthenticator` s metódou `authenticate()` a nastavíte ju parametrom `authClass` v `Configuration::framework()`.
- Prihláseného používateľa zistíte cez `$this->user` v kontroléri a `$user` v pohľade, typicky metódou `isLoggedIn()`.
- Prihlásenie aj odhlásenie prebieha len cez _POST_ formulár s CSRF tokenom; po prihlásení `redirectToIntended()` vráti používateľa na pôvodnú
  stránku.

## Otázky a úlohy na precvičenie

1. Vysvetlite vlastnými slovami, prečo nestačí, aby si server po prihlásení „zapamätal“ používateľa v obyčajnej premennej PHP.
2. Prihláste sa do vzorovej aplikácie (_admin/admin_) a vo vývojárskych nástrojoch (F12, záložka _Application_ / _Úložisko_) nájdite cookie
   `PHPSESSID`. Čo sa stane, ak ju zmažete a obnovíte stránku `?c=dashboard`?
3. Vytvorte tabuľku `users`, model `User` a autentifikátor `DbAuthenticator` podľa tejto kapitoly a nastavte ho v konfigurácii. Overte, že sa
   dá prihlásiť používateľom z databázy.
4. Doplňte registráciu používateľov vrátane pohľadu `register.view.php` a odkazu na ňu z prihlasovacieho formulára.
5. Upravte rozloženie stránky tak, aby v menu zobrazovalo meno prihláseného používateľa a odkaz na odhlásenie, neprihlásenému odkaz na prihlásenie.
6. Prečo metóda `authenticate()` vracia rovnaký výsledok pre neexistujúci login aj pre zlé heslo?
