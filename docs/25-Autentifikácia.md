# Autentifikácia

Takmer každá semestrálna práca má časť, ktorá nemá byť prístupná každému: administráciu, vlastný profil, pridávanie príspevkov a pod. Aby aplikácia
vedela rozhodnúť, čo komu dovolí, musí najskôr zistiť, __kto__ je používateľ. Tomuto overeniu identity sa hovorí __autentifikácia__ (angl.
_authentication_). Šablóna aplikácie Vaííčko obsahuje hotové prihlasovanie používateľov z databázy: prihlasovací formulár, odhlásenie,
tabuľku `users` aj model `User`. V tejto kapitole sa naučíte prihláseného používateľa používať a prihlasovanie rozšíriť, napr. o registráciu.

V tejto kapitole sa dozviete:

- aký je rozdiel medzi autentifikáciou a autorizáciou,
- ako si aplikácia „pamätá“ prihláseného používateľa, hoci protokol HTTP je bezstavový,
- prečo sa heslá neukladajú do databázy a čo je _hash_ hesla,
- ako zistiť prihláseného používateľa v kontroléri a v pohľade,
- ako funguje prihlásenie a odhlásenie vo vzorovej aplikácii a ako doplniť registráciu.

## Autentifikácia a autorizácia

Tieto dva pojmy sa často zamieňajú, no znamenajú niečo iné:

| Pojem | Otázka | Príklad | Kde vo Vaííčku |
|-------|--------|---------|----------------|
| __Autentifikácia__ | _Kto si?_ | Používateľ zadá login a heslo, aplikácia overí, že je to naozaj _jano_. | autentifikátor (`authClass`), táto kapitola |
| __Autorizácia__ | _Čo smieš?_ | Používateľ _jano_ smie upravovať svoje príspevky, ale nie cudzie. | metóda `authorize()` a kontrola vlastníka v akcii, kapitola [Autorizácia](26-Autorizácia.md) |

Autorizácia vždy nadväzuje na autentifikáciu – rozhodnúť, čo smie používateľ robiť, sa dá až vtedy, keď vieme, kto to je. Výnimkou sú akcie
dostupné všetkým (aj anonymným) používateľom.

## Ako si aplikácia pamätá prihláseného používateľa

Protokol HTTP je __bezstavový__: každá požiadavka je pre server úplne nová a server si sám od seba nepamätá, čo sa dialo pri predchádzajúcej
požiadavke. V PHP to platí doslova – po odoslaní odpovede skript skončí a všetky premenné zaniknú. Ako je teda možné, že používateľ sa prihlási
raz a aplikácia ho „pozná“ na všetkých ďalších stránkach?

Riešením je __session__ (relácia). Pri prvom použití session PHP vygeneruje náhodný identifikátor (napr. `k3j9f0a1...`) a pošle ho prehliadaču
v cookie s názvom `PHPSESSID`. Údaje session (napr. kto je prihlásený) si uloží __na serveri__ pod týmto identifikátorom. Prehliadač potom cookie
automaticky pripája ku každej ďalšej požiadavke na rovnaký server, a tak PHP vie, ktoré uložené údaje patria k tejto požiadavke. Podrobnejšie
sa session venuje kapitola [Session a cookies](22-Session-a-cookies.md).

Prihlásenie je teda len zápis informácie „tento prehliadač patrí používateľovi X“ do session a odhlásenie jej zmazanie:

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant S as Aplikácia (Vaííčko)
    participant SE as Session (na serveri)
    participant DB as Databáza
    P->>S: POST ?c=auth&a=login (login, heslo, CSRF token)
    S->>DB: nájdi používateľa podľa loginu
    DB-->>S: záznam s hashom hesla (overí ho password_verify())
    S->>SE: nový identifikátor session a uloženie id používateľa
    S-->>P: presmerovanie (302) + cookie s novým PHPSESSID
    P->>S: GET ?c=dashboard (cookie PHPSESSID)
    S->>SE: načítanie údajov podľa PHPSESSID
    SE-->>S: id používateľa – používateľ je prihlásený
    S-->>P: 200 OK (stránka pre prihláseného používateľa)
```

Všimnite si, že pri prihlásení framework identifikátor session __zmení__. Prehliadač teda po prihlásení dostane iný `PHPSESSID`, než mal
pred ním. Prípadný identifikátor, ktorý niekto poznal (alebo podstrčil) ešte pred prihlásením, je tak bezcenný (útok _session fixation_, pozri
[Bezpečnosť](27-Bezpečnosť.md)).

> __Pozor!__ Kto pozná identifikátor session, je pre aplikáciu prihláseným používateľom, identifikátor je preto rovnako citlivý ako heslo.
> Framework posiela cookie session s príznakom `HttpOnly`, takže JavaScript ju prečítať nemôže. Zraniteľnosť XSS je však nebezpečná aj tak:
> skript vložený útočníkom beží na vašej stránke a koná __v mene prihláseného používateľa__ – prehliadač k jeho požiadavkám pripojí cookie
> session, skript si prečíta obsah stránky aj CSRF token a môže meniť dáta, akoby klikal sám používateľ (pozri [Bezpečnosť](27-Bezpečnosť.md)).

## Prečo neukladať heslá a čo je hash

Ak by aplikácia ukladala heslá v databáze tak, ako ich používateľ zadal, každý únik databázy (chyba v aplikácii, ukradnutá záloha,
nepozorný administrátor) by znamenal únik všetkých hesiel. A keďže ľudia rovnaké heslo často používajú na viacerých službách, útočník by
získal prístup aj k ich e-mailu či bankovníctvu.

Preto sa namiesto hesla ukladá jeho __hash__ – výsledok jednosmernej funkcie. Z hesla sa hash vypočíta ľahko, ale z hashu sa heslo spätne
vypočítať nedá. Pri prihlásení aplikácia heslo nikde „nedešifruje“: vypočíta hash zo zadaného hesla a porovná ho s uloženým.

V PHP na to slúžia dve funkcie:

- `password_hash($password, PASSWORD_DEFAULT)` – vytvorí hash hesla (aktuálne algoritmom _bcrypt_),
- `password_verify($password, $hash)` – overí, či heslo zodpovedá uloženému hashu.

Hash vytvorený funkciou `password_hash()` vyzerá napríklad takto (je to hash hesla _admin_ zo vzorovej databázy, skript
`docker/sql/02-data.sql`):

```
$2y$10$GRA8D27bvZZw8b85CAwRee9NH5nj4CQA6PDFMc90pN9Wi4VAWq3yq
```

Na začiatku je označenie algoritmu (`2y` = bcrypt) a jeho náročnosti (`10`), nasleduje náhodná __soľ__ (angl. _salt_) a samotný hash. Vďaka
soli má každé heslo iný hash, aj keď si dvaja používatelia zvolia rovnaké heslo, a útočník nemôže použiť vopred vypočítané tabuľky hashov
bežných hesiel. Bcrypt je navyše zámerne pomalý, takže skúšanie miliónov hesiel je pre útočníka časovo veľmi náročné. Preto sa na heslá
nepoužívajú rýchle funkcie ako `md5()` alebo `sha1()`.

> __Vyskúšajte si:__ Spustite niekoľkokrát príkaz
> `docker compose -f docker/docker-compose.yml exec web php -r "echo password_hash('admin', PASSWORD_DEFAULT), PHP_EOL;"`.
> Zakaždým dostanete iný výsledok (kvôli náhodnej soli), a predsa `password_verify('admin', ...)` vráti `true` pre každý z nich. Soľ je totiž
> uložená priamo v hashi. Rovnakým príkazom si vytvoríte hash vlastného hesla, napr. pre nového používateľa vloženého cez Adminer.

## Prihlásený používateľ v kontroléri a v pohľade

Najčastejšie budete potrebovať zistiť, __či__ je niekto prihlásený a __kto__ to je. V kontroléri je na to vlastnosť `$this->user`, v každom
pohľade aj rozložení premenná `$user`. Obe obsahujú objekt triedy `Framework\Auth\AppUser`, ktorý funguje aj vtedy, keď nikto prihlásený nie je:

| Volanie | Prihlásený používateľ | Nikto nie je prihlásený |
|---|---|---|
| `isLoggedIn()` | `true` | `false` |
| `getId()` | identifikátor používateľa (pri modeli `User` jeho `id`) | `null` |
| `getName()` | meno zobrazované v aplikácii (pri modeli `User` login) | `null` |
| `getIdentity()` | objekt identity (model `User`) | `null` |
| iná metóda, napr. `isAdmin()`, `getRole()` | zavolá sa rovnaká metóda modelu `User` | výnimka `BadMethodCallException` |

V pohľade napr. zobrazíte meno prihláseného používateľa:

```php
<?php /** @var \Framework\Auth\AppUser $user */ ?>

<?php if ($user->isLoggedIn()) : ?>
    Prihlásený: <b><?= e($user->getName()) ?></b>
<?php endif ?>
```

V kontroléri napr. nastavíte autora nového príspevku (celý kontrolér je v kapitole [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md)):

```php
$post->setUserId($this->user->getId());   // autor je prihlásený používateľ, nikdy hodnota z formulára
```

Metódy, ktoré `AppUser` sám nemá (napr. `isAdmin()` modelu `User`), prepošle identite prihláseného používateľa. Ak nikto prihlásený nie je,
takéto volanie skončí výnimkou _„Cannot call method isAdmin when user is not logged in.“_ – vždy preto najskôr overte prihlásenie:
`$user->isLoggedIn() && $user->isAdmin()`.

> __Poznámka:__ Komentár `/** @var \Framework\Auth\AppUser $user */` na začiatku pohľadu nie je povinný, ale vývojové prostredie vďaka nemu
> pozná metódy objektu `$user` a nepodčiarkuje ho ako neznámu premennú.

Ktoré akcie smie spustiť neprihlásený používateľ, rozhoduje metóda `authorize()` kontroléra. Predvolená implementácia povolí akcie __len
prihláseným__, takže kontrolér, ktorý ju neprekryje (napr. vzorový `DashboardController`), je automaticky chránený. Neprihláseného
používateľa framework v takom prípade presmeruje na prihlasovaciu stránku. Podrobne sa tomu venuje kapitola [Autorizácia](26-Autorizácia.md).

## Prihlásenie a odhlásenie vo vzorovej aplikácii

### Prihlasovací formulár

Prihlasovací formulár je pohľad `App/Views/Auth/login.view.php`. Keďže pri prihlasovaní nepotrebujeme menu, pohľad volaním
`$view->setLayout('auth')` zvolí jednoduchšie rozloženie `auth.layout.view.php`. Formulár sa odosiela metódou _POST_, a preto obsahuje
CSRF token (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md)). Skrátený pohľad:

```php
<?php

/** @var string|null $message */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Http\Csrf $csrf */
/** @var \Framework\Support\View $view */

$view->setLayout('auth');
$view->setTitle('Prihlásenie');
?>

<?php if ($message !== null) : ?>
    <div class="text-center text-danger mb-3"><?= e($message) ?></div>
<?php endif ?>
<form method="post" action="<?= $link->url('auth.login') ?>">
    <?= $csrf->field() ?>
    <label for="username" class="form-label">Prihlasovacie meno</label>
    <input name="username" type="text" id="username" class="form-control" required autofocus>
    <label for="password" class="form-label">Heslo</label>
    <input name="password" type="password" id="password" class="form-control" required>
    <button class="btn btn-primary" type="submit">Prihlásiť sa</button>
</form>
```

Vzhľad formulára si môžete upraviť podľa svojich potrieb. Názvy polí `username` a `password` musia zodpovedať tomu, čo číta akcia `login`.

### Akcia login

Formulár zobrazuje aj spracúva akcia `login` v kontroléri `App\Controllers\AuthController`. Je to jedna z mála akcií, ktoré prijímajú
_GET_ aj _POST_: pri _GET_ len zobrazí formulár, pri _POST_ prihlasuje:

```php
#[AllowedMethods('GET', 'POST')]
public function login(Request $request): Response
{
    $message = null;
    // Only a form sent by POST can log in, the password must never be a part of the URL (GET)
    if ($request->isPost()) {
        $username = $request->postString('username');
        $password = $request->postString('password');
        try {
            if ($this->app->getAuthenticator()->login($username, $password)) {
                // Back to the page that required the login, or to the dashboard
                return $this->redirectToIntended($this->url('dashboard.index'));
            }
            $message = 'Nesprávne prihlasovacie meno alebo heslo.';
        } catch (TooManyLoginAttemptsException $e) {
            // Too many failed attempts: the message in the form, the status 429 Too Many Requests
            return $this->html(['message' => $e->getMessage()])->setStatusCode(429);
        }
    }
    return $this->html(['message' => $message]);
}
```

Postup akcie:

1. Pri _POST_ prečíta meno a heslo metódou `postString()` a zavolá `login()` autentifikátora, ktorý získa cez `$this->app->getAuthenticator()`.
2. Pri úspechu presmeruje metódou `redirectToIntended()` na stránku, ktorú chcel používateľ pôvodne otvoriť, inak na nástenku
   (`dashboard.index`, pozri [Návrat na pôvodnú stránku po prihlásení](#návrat-na-pôvodnú-stránku-po-prihlásení)).
3. Pri zlom mene alebo hesle zobrazí formulár znova so správou _„Nesprávne prihlasovacie meno alebo heslo.“_ Správa zámerne neprezrádza, či
   bol zlý login alebo heslo – útočník by inak zistil, ktoré loginy existujú.
4. Pri príliš veľa neúspešných pokusoch zobrazí správu z výnimky `TooManyLoginAttemptsException` so stavovým kódom _429_ (pozri
   [Ochrana proti hádaniu hesla](#ochrana-proti-hádaniu-hesla)).

Celý kontrolér `AuthController` musí byť prístupný aj neprihláseným (inak by sa nikto nemohol prihlásiť), preto jeho metóda `authorize()`
vracia `true`.

Adresu prihlasovacej stránky pozná aj framework – naň presmeruje neprihláseného používateľa. Je v konštante `App\Configuration::LOGIN_URL`
(`'?c=auth&a=login'`), ktorú metóda `Configuration::framework()` odovzdá frameworku ako parameter `loginUrl`. Konštanta je napísaná ručne,
pretože konfigurácia vzniká skôr, ako sa dajú vytvárať URL adresy. Ak prihlasovanie presuniete do inej akcie, zmeňte ju. V pohľadoch
a kontroléroch adresu vždy vytvárajte metódou `$link->url('auth.login')`, resp. `$this->url('auth.login')`.

### Odhlásenie

Odhlásenie mení stav aplikácie, preto nie je obyčajný odkaz, ale formulár odosielaný metódou _POST_ s CSRF tokenom. V rozložení
`root.layout.view.php` vyzerá menu takto:

```php
<?php if ($user->isLoggedIn()) : ?>
    <span class="navbar-text">Prihlásený: <b><?= e($user->getName()) ?></b></span>
    <form method="post" action="<?= $link->url('auth.logout') ?>">
        <?= $csrf->field() ?>
        <button type="submit" class="btn btn-link nav-link">Odhlásiť sa</button>
    </form>
<?php else : ?>
    <a class="nav-link" href="<?= $link->url('auth.login') ?>">Prihlásiť sa</a>
<?php endif ?>
```

Akcia `logout` prijíma len _POST_ (atribút `#[AllowedMethods('POST')]`) a po odhlásení používateľa presmeruje (vzor Post/Redirect/Get) na
úvodnú stránku, kde rozloženie zobrazí jednorazovú správu (_flash_):

```php
#[AllowedMethods('POST')]
public function logout(Request $request): Response
{
    $this->app->getAuthenticator()->logout();
    $this->flash('success', 'Boli ste odhlásení.');
    return $this->redirect($this->url('home.index'));
}
```

Požiadavka _GET_ na `auth.logout` (napr. obyčajný odkaz) skončí chybou _405 Method Not Allowed_. Keby odhlásenie fungovalo cez odkaz,
ktorákoľvek cudzia stránka by mohla používateľa odhlásiť, napr. obrázkom `<img src="https://vasa-aplikacia/?c=auth&a=logout">`. Prečo
akcie meniace dáta prijímajú len _POST_, podrobne vysvetľuje kapitola [Spracovanie formulárov](20-Spracovanie-formulárov.md).

Metóda `logout()` zmaže __všetky údaje session__ (nielen prihláseného používateľa, ale napr. aj obsah košíka), vygeneruje nový identifikátor
session aj nový CSRF token. Samotnú session však nezruší, a preto sa správa _„Boli ste odhlásení.“_ na ďalšej stránke zobrazí.

## Návrat na pôvodnú stránku po prihlásení

Predstavte si, že neprihlásený používateľ dostane od kolegu odkaz na úpravu konkrétneho príspevku. Framework ho presmeruje na prihlasovaciu
stránku, a bolo by nepríjemné, keby ho po prihlásení poslal na nástenku a príspevok by musel hľadať znovu. Framework si preto pred
presmerovaním na prihlásenie zapamätá do _session_, kam chcel používateľ ísť:

- pri požiadavke _GET_ si zapamätá jej URL adresu,
- pri požiadavke _POST_ (napr. formulár odoslaný po tom, ako session vypršala) sa odoslanie formulára presmerovaním zopakovať nedá. Framework si
  preto zapamätá stránku s formulárom, ktorú zistí z hlavičky `Referer` – ale len vtedy, ak patrí tejto aplikácii. Údaje z formulára sa
  stratia, používateľ ho po prihlásení musí vyplniť znova.
- pri požiadavke z JavaScriptu (`fetch()`, AJAX, JSON) framework nepresmeruje, ale vráti chybu _401_ a __nič si nezapamätá__ (pozri
  [JavaScript a AJAX](29-JavaScript-a-AJAX.md)).

Akcia `login` po úspešnom prihlásení zavolá metódu `redirectToIntended()` z triedy `BaseController`, ktorá presmeruje na zapamätanú stránku,
a ak žiadna nie je (používateľ prišiel na prihlásenie priamo), na URL adresu uvedenú ako parameter. Zapamätaná adresa sa použije __len raz__
(po použití sa zo session zmaže), platí __30 minút__ a framework ukladá len __lokálnu cestu__ (napr. `/?c=post&a=edit&id=5`), nikdy celú
adresu s doménou.

> __Pozor!__ Posledné pravidlo chráni pred útokom _open redirect_: ak by sa dalo podstrčiť ľubovoľnú cieľovú adresu, útočník by poslal obeti
> odkaz na skutočnú prihlasovaciu stránku vašej aplikácie, ktorá by ju však po prihlásení presmerovala na podvodnú stránku (napr. s falošným
> formulárom „zadajte heslo znova“). Preto ani vo vlastnom kóde nepresmerujte na adresu z parametra v URL (napr. `?return=...`) metódou
> `redirect()`, ale metódou `redirectLocal()` (pozri [Bezpečnosť](27-Bezpečnosť.md)).

## Ochrana proti hádaniu hesla

Útočník môže skúšať heslá automaticky – tisíce pokusov za minútu, napr. zo zoznamu najčastejších hesiel. Framework preto počíta neúspešné
pokusy o prihlásenie. Po __5 neúspešných pokusoch__ na rovnaký login z rovnakej IP adresy ďalšie pokusy na __5 minút__ odmietne, a to aj so
správnym heslom. Prihlasovací formulár vtedy zobrazí správu _„Príliš veľa neúspešných pokusov o prihlásenie. Skúste to znova o N s.“_
(stavový kód _429 Too Many Requests_). Úspešné prihlásenie neúspešné pokusy pre daný login a IP adresu vynuluje.

Okrem toho framework obmedzuje aj počet pokusov z jednej IP adresy a voliteľne na jeden účet. Limity aj čas blokovania nastavíte
v `App\Configuration::framework()` (parametre `loginMaxAttempts`, `loginMaxAttemptsPerIp`, `loginMaxAttemptsPerAccount`
a `loginLockoutSeconds`), podrobnosti sú v časti [Počítadlá neúspešných pokusov](#počítadlá-neúspešných-pokusov). Ochranu zabezpečuje
trieda `SessionAuthenticator`, takže ju má každý autentifikátor odvodený od nej, aj váš vlastný.

> __Poznámka:__ Ak si pri vývoji účet zablokujete, počkajte 5 minút, alebo zmažte počítadlá v dočasnom adresári servera:
> `docker compose -f docker/docker-compose.yml exec web rm -rf /tmp/vaiicko-login-throttle`.

## Overovanie používateľov z databázy

Trieda, ktorá overuje meno a heslo, sa nazýva __autentifikátor__. Ktorú triedu aplikácia použije, určuje parameter `authClass` v metóde
`App\Configuration::framework()` (hodnota `null` znamená aplikáciu bez prihlasovania):

```php
return new Config(
    authClass: DbAuthenticator::class,
    loginUrl: self::LOGIN_URL,
    // ... ostatné parametre
);
```

Šablóna používa triedu `App\Auth\DbAuthenticator`, ktorá overuje používateľov z databázovej tabuľky `users`. Tabuľku aj vzorového
používateľa (`admin` s heslom `admin` a rolou `admin`) vytvoria pri prvom spustení databázy skripty `docker/sql/01-schema.sql`
a `docker/sql/02-data.sql` (pozri [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md)).

Autentifikátor je potomkom triedy frameworku `Framework\Auth\SessionAuthenticator`, ktorá urobí všetku spoločnú prácu: bezpečne overí
heslo, obmedzí počet pokusov, vymení identifikátor session a CSRF token a zapamätá si používateľa v session. Potomok len povie, __kde__ sú
používatelia uložení – implementuje tri krátke metódy (štvrtá je nepovinná):

| Metóda | Čo robí | Kedy ju framework volá |
|---|---|---|
| `findByLogin(string $login): ?IIdentity` | nájde používateľa podľa loginu z formulára, alebo vráti `null` | pri prihlásení |
| `getPasswordHash(IIdentity $identity): ?string` | vráti hash hesla nájdeného používateľa | pri prihlásení |
| `updatePasswordHash(IIdentity $identity, string $hash): void` | uloží nový hash hesla (nepovinná, pozri [Ako framework overuje heslo](#ako-framework-overuje-heslo)) | po úspešnom prihlásení, ak má uložený hash iné nastavenia |
| `loadIdentity(mixed $id): ?IIdentity` | načíta používateľa podľa identifikátora uloženého v session, alebo vráti `null` | pri každej požiadavke prihláseného používateľa |

Celá trieda `App\Auth\DbAuthenticator` zo šablóny (bez dokumentačných komentárov):

```php
<?php

namespace App\Auth;

use App\Models\User;
use Framework\Auth\SessionAuthenticator;
use Framework\Core\IIdentity;

class DbAuthenticator extends SessionAuthenticator
{
    protected function findByLogin(string $login): ?IIdentity
    {
        // The login is a parameter (?), never a part of the SQL (SQL injection). COLLATE utf8mb4_bin compares it
        // exactly: the default comparison ignores the letter case and accents ("ädmin" = "Admin"), so different
        // spellings would log in to one account, each with its own limit of failed attempts.
        return User::getAll('`login` = ? COLLATE utf8mb4_bin', [$login])[0] ?? null;
    }

    protected function getPasswordHash(IIdentity $identity): ?string
    {
        /** @var User $identity */
        return $identity->getPassword();
    }

    protected function updatePasswordHash(IIdentity $identity, string $hash): void
    {
        /** @var User $identity */
        $identity->setPassword($hash);
        $identity->save();
    }

    protected function loadIdentity(mixed $id): ?IIdentity
    {
        return User::getOne($id);
    }
}
```

Všimnite si niekoľko detailov:

- Login sa do SQL dopytu posiela ako parameter (znak `?`), nikdy nie spojením reťazcov – inak by bol prihlasovací formulár zraniteľný útokom
  _SQL injection_ (pozri [Bezpečnosť](27-Bezpečnosť.md)).
- Metóda `getAll()` vracia pole, preto sa berie prvý prvok `[0]`. Operátor `??` zabezpečí hodnotu `null`, ak sa používateľ nenašiel.
- `COLLATE utf8mb4_bin` porovná login presne, __vrátane veľkosti písmen__: používateľ `admin` sa neprihlási ako `Admin`. Predvolené
  porovnávanie MariaDB veľkosť písmen aj diakritiku ignoruje.
- Heslo samotné potomok neoveruje – len vráti uložený hash. Overenie funkciou `password_verify()` urobí `SessionAuthenticator`.
- Ak by ste sa chceli prihlasovať napr. e-mailom, zmeníte len podmienku v `findByLogin()`.

Ak trieda z `authClass` neexistuje alebo neimplementuje rozhranie `IAuthenticator`, framework to zistí hneď pri štarte a vyhodí výnimku
`InvalidArgumentException` so zrozumiteľnou správou.

> __Poznámka:__ Framework obsahuje aj triedu `Framework\Auth\DummyAuthenticator`, ktorá nepotrebuje databázu. Pozná jediného používateľa
> _admin_ s heslom _admin_ (v triede je uložený len hash hesla) a implementuje rovnaké tri metódy. Hodí sa na úplný začiatok alebo do aplikácie
> bez databázy: `authClass: \Framework\Auth\DummyAuthenticator::class`. Jej identita (`DummyUser`) však nemá rolu (`isAdmin()` skončí výnimkou)
> a nedá sa použiť ako vlastník záznamu v databáze.

### Model používateľa

Objekt, ktorý reprezentuje prihláseného používateľa, musí implementovať rozhranie `Framework\Core\IIdentity` s dvomi metódami: `getId()`
(identifikátor, ktorý sa uloží do session) a `getName()` (meno zobrazované v aplikácii). V šablóne je to model `App\Models\User` nad tabuľkou
`users` so stĺpcami `id`, `login`, `password` a `role`. Skrátená trieda:

```php
<?php

namespace App\Models;

use Framework\Core\IIdentity;
use Framework\Core\Model;

class User extends Model implements IIdentity
{
    protected ?int $id = null;
    protected ?string $login = null;
    protected ?string $password = null; // password hash from password_hash(), never the password itself
    protected ?string $role = null;

    public function getId(): ?int          // vyžaduje IIdentity – identifikátor uložený v session
    {
        return $this->id;
    }

    public function getName(): string      // vyžaduje IIdentity – meno zobrazované v aplikácii
    {
        return (string)$this->login;
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    // ... getLogin(), setLogin(), getPassword(), setPassword(), getRole(), setRole()
}
```

> __Pozor!__ Model `User` obsahuje aj hash hesla. Ak ho posielate klientovi vo formáte JSON (napr. `$this->json($user)`), framework vlastnosť
> `password` do odpovede nezaradí, lebo vlastnosti s citlivým názvom (`password`, `heslo`, `token`, `secret`, `hash` a pod.) vynecháva vždy.
> Iné osobné údaje (napr. e-mail) však takto chránené nie sú. Klientovi preto posielajte pole s vybranými údajmi (pozri
> [Tvorba Web API](28-Tvorba-Web-API.md#ktoré-údaje-poslať-klientovi)).

### Prečo je v session len identifikátor

Po úspešnom prihlásení framework do _session_ neuloží celý objekt používateľa, ale len jeho identifikátor (napr. číslo `1`). Pri každej ďalšej
požiadavke zavolá metódu `loadIdentity()` a používateľa načíta z databázy. Má to tri výhody:

- __Aktuálne údaje.__ Ak administrátor používateľovi zmení rolu, zmena platí hneď pri jeho ďalšej požiadavke, nie až po opätovnom prihlásení.
- __Zmazaný používateľ je odhlásený.__ Ak `loadIdentity()` vráti `null` (používateľ už neexistuje), framework ho odhlási.
- __Menej údajov v session.__ V session nie je kópia údajov používateľa, napr. hash hesla.

Cenou je jeden SQL dopyt pri každej požiadavke prihláseného používateľa. Framework ho vykoná najviac raz za požiadavku, aj keď sa na
používateľa pýtate viackrát.

## Registrácia používateľa

Registrácia je bežný formulár (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md)), na ktorý sa vzťahujú tri pravidlá:

- do databázy sa ukladá len __hash__ hesla z funkcie `password_hash()`, nikdy samotné heslo,
- login musí byť __jedinečný__ – overíte to pravidlom `check()` validátora,
- __rola__ sa nastavuje v kontroléri natvrdo (`user`), nikdy nie z formulára – inak by sa ktokoľvek mohol zaregistrovať ako administrátor.

Akciu `register` pridajte do kontroléra `AuthController`. Rovnako ako `login` zobrazuje formulár (_GET_) aj spracúva jeho odoslanie (_POST_).
Na začiatok súboru doplňte riadky `use` pre model `User` a validátor (ostatné v kontroléri už sú):

```php
<?php

namespace App\Controllers;

use App\Models\User;
use Framework\Auth\TooManyLoginAttemptsException;
use Framework\Core\BaseController;
use Framework\Http\AllowedMethods;
use Framework\Http\Request;
use Framework\Http\Responses\Response;
use Framework\Support\Validator;

class AuthController extends BaseController
{
    // ... authorize(), index(), login(), logout() ako v šablóne

    #[AllowedMethods('GET', 'POST')]
    public function register(Request $request): Response
    {
        $login = '';
        $errors = [];

        if ($request->isPost()) {
            $login = $request->postString('login');
            $password = $request->postString('password');

            $validator = new Validator($request->post(), [
                'login' => 'Prihlasovacie meno',
                'password' => 'Heslo',
                'password2' => 'Heslo znova',
            ]);
            $validator->required('login')
                ->pattern('login', '/^[a-zA-Z0-9_]{3,50}$/',
                    'Prihlasovacie meno musí mať 3 až 50 znakov: písmená bez diakritiky, číslice a podčiarnik.')
                ->check('login', User::getCount('`login` = ?', [$login]) === 0, 'Toto meno už niekto používa.')
                ->required('password')->minLength('password', 8)
                ->required('password2')->same('password2', 'password');

            if ($validator->passes()) {
                $user = new User();
                $user->setLogin($login);
                $user->setPassword(password_hash($password, PASSWORD_DEFAULT));
                $user->setRole('user');            // rola nikdy z formulára
                $user->save();

                // nového používateľa rovno prihlásime
                $this->app->getAuthenticator()->login($login, $password);
                $this->flash('success', 'Registrácia prebehla úspešne.');
                return $this->redirect($this->url('dashboard.index'));
            }
            $errors = $validator->errors();
        }

        return $this->html(['login' => $login, 'errors' => $errors]);
    }
}
```

Postup zodpovedá tomu, čo poznáte z kapitoly [Spracovanie formulárov](20-Spracovanie-formulárov.md): pri prvom zobrazení (_GET_) sa vykreslí
prázdny formulár, po odoslaní (_POST_) sa údaje overia, pri chybách sa formulár zobrazí znova so zadaným loginom (heslo sa späť do formulára
nikdy neposiela) a pri úspechu sa používateľ uloží, prihlási a presmeruje (Post/Redirect/Get). Pravidlo `same('password2', 'password')`
overí, že sa obe zadané heslá zhodujú. Pravidlo `check()` dostane už vyhodnotenú podmienku – `User::getCount()` vráti počet používateľov
s rovnakým loginom.

Pohľad `App/Views/Auth/register.view.php` použije rovnaké rozloženie ako prihlásenie a chyby zobrazí pri jednotlivých poliach:

```php
<?php

/** @var string $login */
/** @var array<string, string[]> $errors */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Http\Csrf $csrf */
/** @var \Framework\Support\View $view */

$view->setLayout('auth');
$view->setTitle('Registrácia');
?>

<form method="post" action="<?= $link->url('auth.register') ?>" class="col-sm-9 col-md-7 col-lg-5 mx-auto my-5">
    <?= $csrf->field() ?>

    <div class="mb-3">
        <label for="login" class="form-label">Prihlasovacie meno</label>
        <input type="text" id="login" name="login" value="<?= e($login) ?>"
               class="form-control <?= isset($errors['login']) ? 'is-invalid' : '' ?>">
        <?php foreach ($errors['login'] ?? [] as $error) : ?>
            <div class="invalid-feedback"><?= e($error) ?></div>
        <?php endforeach ?>
    </div>

    <div class="mb-3">
        <label for="password" class="form-label">Heslo</label>
        <input type="password" id="password" name="password"
               class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>">
        <?php foreach ($errors['password'] ?? [] as $error) : ?>
            <div class="invalid-feedback"><?= e($error) ?></div>
        <?php endforeach ?>
    </div>

    <div class="mb-3">
        <label for="password2" class="form-label">Heslo znova</label>
        <input type="password" id="password2" name="password2"
               class="form-control <?= isset($errors['password2']) ? 'is-invalid' : '' ?>">
        <?php foreach ($errors['password2'] ?? [] as $error) : ?>
            <div class="invalid-feedback"><?= e($error) ?></div>
        <?php endforeach ?>
    </div>

    <button type="submit" class="btn btn-primary">Zaregistrovať sa</button>
    <a href="<?= $link->url('auth.login') ?>">Už mám účet</a>
</form>
```

> __Poznámka:__ Kontrola `check()` je pohodlná pre používateľa (dostane zrozumiteľnú hlášku pri poli), no nezabráni duplicite, ak by dve
> registrácie s rovnakým loginom prišli v tom istom okamihu. Spoľahlivú ochranu zabezpečí až obmedzenie `UNIQUE` na stĺpci `login`, ktoré
> vzorová tabuľka `users` má – druhé uloženie potom skončí chybou databázy (kód chyby MariaDB `1062`, duplicitný kľúč).

> __Poznámka:__ Stĺpec na uloženie hashu hesla musí mať dĺžku aspoň 255 znakov (`VARCHAR(255)` ako vo vzorovej tabuľke), pretože dĺžka
> hashu sa v budúcich verziách PHP môže zmeniť.

## Časté chyby

- __Uloženie hesla bez hashu__, alebo hash vytvorený funkciou `md5()` či `sha1()`. Vždy používajte `password_hash()` a overenie nechajte na
  frameworku. Hash nikdy neporovnávajte operátorom `==` s novým výsledkom `password_hash()` – kvôli náhodnej soli by sa nezhodoval nikdy.
- __Príliš krátky stĺpec `password`.__ Ak má stĺpec napr. 50 znakov, databáza hash pri uložení oreže (alebo uloženie zlyhá) a prihlásenie potom
  nikdy neprejde. Použite `VARCHAR(255)`.
- __Volanie metódy identity bez kontroly prihlásenia.__ Napr. `$user->isAdmin()` v pohľade, ktorý vidí aj neprihlásený používateľ, skončí
  výnimkou. Píšte `$user->isLoggedIn() && $user->isAdmin()`.
- __Zablokované prihlásenie pri vývoji.__ Po piatich zlých heslách sa na päť minút nedá prihlásiť ani správnym heslom. Je to ochrana proti
  hádaniu hesiel, nie chyba (pozri [Ochrana proti hádaniu hesla](#ochrana-proti-hádaniu-hesla)).
- __Iná veľkosť písmen v logine.__ Login sa porovnáva presne, `Admin` nie je `admin`.
- __Formulár bez CSRF tokenu.__ Prihlasovací, registračný aj odhlasovací formulár musí obsahovať `<?= $csrf->field() ?>`, inak framework
  odpovie chybou _403_. Po prihlásení a odhlásení sa token mení, preto formulár v inej, skôr otvorenej záložke tiež skončí chybou _403_ –
  stačí stránku obnoviť.
- __Odhlásenie ako odkaz.__ Odkaz `<a href="...">` odošle požiadavku _GET_, ktorá skončí chybou _405_. Použite formulár s metódou _POST_.
- __Kontrola prihlásenia len v pohľade.__ Skrytý odkaz nezabráni tomu, aby používateľ zadal adresu akcie priamo. Akcie chráňte v kontroléri
  (pozri [Autorizácia](26-Autorizácia.md)).

## Zhrnutie

- Autentifikácia zisťuje, __kto__ je používateľ, autorizácia rozhoduje, __čo smie__.
- Prihlásený používateľ sa pamätá v session – na serveri je uložený jeho identifikátor, prehliadač má len identifikátor session v cookie.
- Heslá sa ukladajú len ako hash z `password_hash()`, overuje ich framework funkciou `password_verify()`.
- Prihláseného používateľa zistíte cez `$this->user` v kontroléri a `$user` v pohľade: `isLoggedIn()`, `getId()`, `getName()` a metódy
  modelu `User` (napr. `isAdmin()`) – tie len po overení prihlásenia.
- Autentifikátor (parameter `authClass`) je potomok `SessionAuthenticator` s metódami `findByLogin()`, `getPasswordHash()` a `loadIdentity()`.
- Prihlásenie aj odhlásenie prebieha len cez _POST_ formulár s CSRF tokenom; po prihlásení `redirectToIntended()` vráti používateľa na
  pôvodnú stránku, po odhlásení akcia presmeruje so správou (_flash_).

## Otázky a úlohy na precvičenie

1. Vysvetlite vlastnými slovami, prečo nestačí, aby si server po prihlásení „zapamätal“ používateľa v obyčajnej premennej PHP.
2. Prihláste sa do vzorovej aplikácie (_admin/admin_) a vo vývojárskych nástrojoch (F12, záložka _Application_ / _Úložisko_) nájdite cookie
   `PHPSESSID`. Porovnajte jej hodnotu pred prihlásením a po ňom. Čo sa stane, ak ju zmažete a obnovíte stránku `?c=dashboard`?
3. Zobrazte na nástenke (`App/Views/Dashboard/index.view.php`) aj identifikátor prihláseného používateľa a informáciu, či je administrátor.
4. Doplňte registráciu používateľov podľa tejto kapitoly vrátane pohľadu `register.view.php` a odkazu na ňu z prihlasovacieho formulára.
   Overte, že registrácia s existujúcim loginom `admin` zobrazí chybu pri poli.
5. Päťkrát sa prihláste so zlým heslom. Akú správu a aký stavový kód (záložka _Network_) dostanete? Ako sa dá blokovanie pri vývoji zrušiť?
6. Prečo akcia `login` vracia rovnakú správu pre neexistujúci login aj pre zlé heslo?
7. Otvorte aplikáciu v dvoch záložkách, v jednej sa odhláste a v druhej skúste odoslať formulár na odhlásenie. Čo sa stane a prečo?

## Pre pokročilých

### Ako framework overuje heslo

Metódu `authenticate()` triedy `SessionAuthenticator`, ktorá volá `findByLogin()` a `getPasswordHash()`, zvyčajne nemeníte (ukážka
je mierne zjednodušená):

```php
protected function authenticate(string $username, #[\SensitiveParameter] string $password): ?IIdentity
{
    $identity = $this->findByLogin($username);
    $hash = $identity !== null ? $this->getPasswordHash($identity) : null;
    // náhradný hash s predvolenou cenou tejto verzie PHP (pozri nižšie)
    $dummyHash = str_replace('$2y$10$', sprintf('$2y$%02d$', PASSWORD_BCRYPT_DEFAULT_COST), self::DUMMY_HASH);
    $valid = password_verify($password, $hash ?? $dummyHash);
    if ($identity === null || $hash === null || !$valid) {
        return null;
    }
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {    // iná cena ako náhradný hash (pozri nižšie)
        $this->updatePasswordHash($identity, password_hash($password, PASSWORD_DEFAULT));
    }
    return $identity;
}
```

Ide o návrhový vzor _Template Method_: predok definuje celý postup prihlásenia a potomok dopĺňa len kroky, ktoré závisia od aplikácie. Ak
používateľov overujete úplne inak (napr. voči inému systému), prekryte v potomkovi priamo `authenticate()` namiesto prvých dvoch metód
– `loadIdentity()` však implementovať musíte vždy.

- __Rovnaký čas odpovede.__ Pri neexistujúcom používateľovi aj pri zlom hesle metóda vráti rovnaký výsledok (`null`). Rovnaký však musí byť
  aj __čas__: funkcia `password_verify()` je zámerne pomalá (desiatky milisekúnd). Keby sa pri neznámom logine nevolala, odpoveď by prišla
  citeľne skôr a útočník by meraním času zistil, ktoré loginy existujú (_timing attack_). Preto sa heslo pri neznámom logine overí proti
  náhradnému hashu `DUMMY_HASH` (súkromná konštanta triedy `SessionAuthenticator`).
- __Cena (cost) bcryptu.__ Framework náhradnému hashu nastaví predvolenú cenu danej verzie PHP (`PASSWORD_BCRYPT_DEFAULT_COST`: 10, od
  PHP 8.4 12), rovnakú, akú majú hashe z `password_hash()` s `PASSWORD_DEFAULT`. Overenie preto trvá pri neznámom aj existujúcom
  logine rovnako dlho.
- __Obnovenie starého hashu.__ Uložený hash môže mať inú cenu: vzorový používateľ _admin_ z `docker/sql/02-data.sql` má cenu 10, hoci obraz
  s PHP 8.5 vytvára hashe s cenou 12, inú cenu má aj hash z vlastných nastavení `password_hash()`. Overenie takého hashu trvá inak dlho ako
  overenie náhradného hashu, takže by sa podľa času dal rozoznať. Po úspešnom prihlásení (vtedy je heslo známe) preto framework zistí funkciou
  `password_needs_rehash()`, či má hash predvolené nastavenia, a ak nie, vytvorí nový a odovzdá ho metóde `updatePasswordHash()`.
  `DbAuthenticator` ho uloží do databázy. Účet, ktorý sa od zmeny nastavení ešte neprihlásil, má starý hash, úplnú rovnosť času preto
  zaručiť nemožno. Heslá vytvárajte vždy `password_hash($heslo, PASSWORD_DEFAULT)` bez vlastných nastavení.
- __`#[\SensitiveParameter]`__ (PHP 8.2) zabezpečí, že ak počas prihlasovania vznikne chyba (napr. nedostupná databáza), heslo sa nezobrazí
  vo výpise zásobníka volaní na chybovej stránke ani v logu, namiesto neho tam bude `Object(SensitiveParameterValue)`. Uvádzajte ho pri
  každom parametri s heslom, aj vo vlastných metódach.

### Počítadlá neúspešných pokusov

Framework vedie tri počítadlá. Prihlásenie sa zablokuje, keď ktorékoľvek z nich dosiahne svoj limit:

| Počítadlo | Parameter v `Configuration::framework()` (šablóna) | Proti čomu chráni |
|---|---|---|
| login + IP adresa | `loginMaxAttempts` (5) | hádanie hesla jedného účtu z jedného počítača |
| IP adresa | `loginMaxAttemptsPerIp` (50) | skúšanie mnohých účtov z jedného počítača (napr. jedno časté heslo na všetky loginy) |
| login | `loginMaxAttemptsPerAccount` (0 = vypnuté) | hádanie hesla jedného účtu z mnohých počítačov |

Prvé počítadlo je prísne, ale týka sa len jednej dvojice login + IP adresa. Študenti v jednej učebni, ktorí majú navonok spoločnú IP adresu, si
tak navzájom neblokujú účty, a útočník z inej IP adresy nemôže zablokovať účet obete. Limit pre IP adresu je preto vyšší, učebňa sa
s ním bežne nestretne. Limit pre účet je vypnutý zámerne: zastavil by útočníka s mnohými IP adresami, ale ktokoľvek by mohol zadávaním
zlých hesiel zablokovať prihlásenie ľubovoľnému používateľovi. Čas blokovania nastavíte parametrom `loginLockoutSeconds` (300), hodnota `0`
v parametri počítadlo vypne.

Počítadlá spravuje trieda `Framework\Auth\LoginThrottle`. Pokus sa započíta __ešte pred__ overením hesla (metóda `attempt()`), takže ani veľa
súbežných požiadaviek naraz limit neobíde. Po úspešnom prihlásení metóda `forgive()` počítadlo pre dvojicu login + IP adresa __vynuluje__
(vlastné preklepy používateľa sú zabudnuté) a počítadlá pre IP adresu a pre účet __zníži o jeden__ – úspešný pokus sa do nich nezapočíta,
predchádzajúce neúspešné však zostanú. Blokovanie trvá `loginLockoutSeconds` od prvého započítaného pokusu.

Počítadlá sú v malých súboroch v dočasnom adresári servera (`sys_get_temp_dir()`, podadresár `vaiicko-login-throttle`), nie v databáze.
Každé sa číta a mení pod zámkom súboru (`flock`), takže súbežné pokusy sa nestratia, a staré súbory sa priebežne mažú. Ak sa počítadlá nedajú
uložiť (napr. adresár nie je zapisovateľný), prihlásenie funguje ďalej bez obmedzenia a problém sa zapíše do logu servera. Kľúče počítadiel
používajú login malými písmenami – preto musí `findByLogin()` porovnávať login presne (okrem veľkosti písmen sa nesmie líšiť), inak by
každý zápis (napr. `ädmin` a `admin`) mal vlastné počítadlo.

### Odhlásenie po nečinnosti

Session prihláseného používateľa neplatí donekonečna. Ak si niekto zabudne odhlásiť počítač v učebni, ďalší človek by inak mohol pokračovať
v jeho mene. Ak používateľ dlhšie ako `sessionIdleTimeout` sekúnd (šablóna: 3600, teda hodina) nepošle žiadnu požiadavku, framework pri
ďalšej požiadavke údaje session zahodí, vygeneruje nový identifikátor a rozloženie zobrazí správu _„Boli ste odhlásení po 60 minútach
nečinnosti. Prihláste sa znova.“_ Zahodené údaje vráti metóda `Session::getExpiredData()`. Pri aplikáciách s citlivými údajmi nastavte
kratší čas, napr. `sessionIdleTimeout: 900` (15 minút), hodnota `0` limit vypne.
