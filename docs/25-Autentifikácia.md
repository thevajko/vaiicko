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
| __Autentifikácia__ | _Kto si?_ | Používateľ zadá login a heslo, aplikácia overí, že je to naozaj _jano_. | autentifikátor (`AUTH_CLASS`), táto kapitola |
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
    P->>S: GET ?c=admin (cookie PHPSESSID)
    S->>SE: načítanie údajov podľa PHPSESSID
    SE-->>S: identita – používateľ je prihlásený
    S-->>P: 200 OK (stránka administrácie)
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
adresu (konštanta `App\Configuration::LOGIN_URL`).

Prihlasovací formulár spracúva akcia `login` v kontroléri `App\Controllers\AuthController`. Akcia zavolá metódu `login()` autentifikátora a podľa
výsledku buď používateľa presmeruje do administrácie (`admin.index`), alebo znovu zobrazí formulár s hláškou o nesprávnom mene alebo hesle. Akcia
`logout` používateľa odhlási a zobrazí pohľad `logout.view.php`.

## Implementácia autentifikácie

V triede konfigurácie aplikácie `App\Configuration` sa nachádza konštanta `AUTH_CLASS`, ktorá určuje, ktorá trieda sa použije pri autentifikácii. Vzorová
jednoduchá autentifikácia je implementovaná v triede `Framework\Auth\DummyAuthenticator`. Táto trieda je potomkom abstraktnej triedy
`Framework\Auth\SessionAuthenticator`, ktorá implementuje rozhranie `Framework\Core\IAuthenticator` a stará sa o uloženie prihláseného používateľa do
_session_, jeho odhlásenie aj o jeho získanie zo _session_. Autentifikácia v triede `DummyAuthenticator` je veľmi jednoduchá, overuje len používateľa _admin_
a správne heslo je _admin_ (v triede je uložený len jeho hash).

Rozdelenie zodpovedností medzi triedami je takéto:

| Trieda / rozhranie | Zodpovednosť |
|---|---|
| `IAuthenticator` | Rozhranie s metódami `login()`, `logout()` a `getUser()`. Akúkoľvek triedu, ktorá ho implementuje, je možné nastaviť do `AUTH_CLASS`. |
| `SessionAuthenticator` | Abstraktná trieda, ktorá rieši všetku prácu so session: pri úspešnom prihlásení vygeneruje nový identifikátor session (`Session::regenerateId()`) a uloží do nej identitu, pri odhlásení session zruší. |
| `DummyAuthenticator` | Vzorový potomok – implementuje len samotné overenie loginu a hesla (metódu `authenticate()`). |
| `IIdentity` | Rozhranie pre objekt, ktorý reprezentuje prihláseného používateľa. Vyžaduje jedinú metódu `getName()`. |
| `AppUser` | Obal nad identitou, ktorý dostanete v kontroléri a v pohľade. Funguje aj vtedy, keď nikto prihlásený nie je. |

Ide o ukážku návrhového vzoru _Template Method_: predok (`SessionAuthenticator`) definuje celý postup prihlásenia a potomok dopĺňa len jeden
krok – ako overiť meno a heslo.

### Overovanie používateľov z databázy

Ak si chcete implementovať vlastný spôsob autentifikácie, napr. overovanie používateľa v databáze, stačí vytvoriť potomka triedy `SessionAuthenticator`
a implementovať jedinú metódu `authenticate()`. Tá pri úspešnom overení vráti objekt reprezentujúci identitu používateľa (musí implementovať rozhranie
`Framework\Core\IIdentity`, ktoré vyžaduje metódu `getName()`), inak vráti `null`. Identitou môže byť napr. priamo váš model používateľa:

```php
<?php

namespace App\Auth;

use App\Models\User;
use Framework\Auth\SessionAuthenticator;
use Framework\Core\IIdentity;

class DbAuthenticator extends SessionAuthenticator
{
    protected function authenticate(string $username, string $password): ?IIdentity
    {
        $user = User::getAll('`login` = ?', [$username])[0] ?? null;
        if ($user !== null && password_verify($password, $user->getPassword())) {
            return $user; // trieda User musí implementovať rozhranie IIdentity
        }
        return null;
    }
}
```

Všimnite si niekoľko detailov:

- Login sa do SQL dopytu posiela ako parameter (znak `?`), nikdy nie spojením reťazcov – inak by bol prihlasovací formulár zraniteľný útokom
  _SQL injection_ (pozri [Bezpečnosť](27-Bezpečnosť.md)).
- Metóda `getAll()` vracia pole, preto sa berie prvý prvok `[0]`. Operátor `??` zabezpečí hodnotu `null`, ak sa používateľ nenašiel.
- Pri neexistujúcom používateľovi aj pri zlom hesle metóda vráti rovnaký výsledok (`null`). Útočník tak z odpovede nezistí, či daný login
  v aplikácii existuje.

Model používateľa (tabuľka `users` so stĺpcami `id`, `login`, `password` a `role`, pozri vzorový SQL skript v článku
[Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md)) implementuje rozhranie `IIdentity`, aby ho bolo možné použiť ako identitu:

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

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLogin(): ?string
    {
        return $this->login;
    }

    public function setLogin(string $login): void
    {
        $this->login = $login;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $passwordHash): void
    {
        $this->password = $passwordHash;
    }

    public function getRole(): ?string
    {
        return $this->role;
    }

    public function setRole(string $role): void
    {
        $this->role = $role;
    }

    // metóda vyžadovaná rozhraním IIdentity
    public function getName(): string
    {
        return $this->login;
    }
}
```

Na záver nezabudnite v konfigurácii nastaviť svoju novú triedu ako tú, ktorá sa bude používať v aplikácii:

```php
public const AUTH_CLASS = \App\Auth\DbAuthenticator::class;
```

> __Poznámka:__ Pri úspešnom prihlásení sa do _session_ uloží celý objekt identity, ktorý vrátila metóda `authenticate()`. Ak potrebujete v aplikácii ďalšie
> údaje o prihlásenom používateľovi (napr. jeho `id` alebo rolu), stačí ich pridať ako atribúty a metódy do triedy identity. Uložený objekt je však
> len kópia stavu v čase prihlásenia. Ak sa údaje používateľa v DB zmenia (napr. rola), prejavia sa až po opätovnom prihlásení. Ak potrebujete vždy
> aktuálne údaje, načítajte používateľa z DB podľa jeho `id`: `User::getOne($this->user->getId())`.

> __Pozor!__ Model `User` obsahuje aj hash hesla. Ak by ste ho niekedy posielali klientovi vo formáte JSON (napr. `$this->json($user)`), hash by sa
> dostal do odpovede, pretože do JSON sa zaraďujú všetky `protected` atribúty modelu. V takom prípade si v modeli prekryte metódu `jsonSerialize()`
> (pozri [Tvorba Web API](28-Tvorba-Web-API.md)).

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

Typickým príkladom je položka menu v rozložení stránky, ktorá zobrazí odkaz na prihlásenie alebo odhlásenie:

```php
<?php if ($user->isLoggedIn()) : ?>
    <a class="nav-link" href="<?= $link->url('auth.logout') ?>">Odhlásiť (<?= e($user->getName()) ?>)</a>
<?php else : ?>
    <a class="nav-link" href="<?= $link->url('auth.login') ?>">Prihlásiť</a>
<?php endif ?>
```

Objekt `$user` prepošle volanie ostatných metód identite prihláseného používateľa, takže ak má vaša trieda identity napr. metódu `getRole()`, môžete
volať priamo `$user->getRole()`. Samotnú identitu získate metódou `$user->getIdentity()`. Prepojenie zabezpečuje magická metóda `__call()` v triede
`AppUser`. Ak používateľ nie je prihlásený alebo identita danú metódu nemá, `AppUser` vyhodí výnimku `BadMethodCallException`. Bezpečne bez
prihlásenia môžete volať len metódy `isLoggedIn()`, `getName()` (vráti `null`) a `getIdentity()` (vráti `null`).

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
Metóda je implementovaná v predkovi `Framework\Core\BaseController` (štandardne povolí všetky akcie) a vo svojom kontroléri si ju môžete prekryť. Metóda
ako parametre dostane žiadosť a názov akcie a postupne môžete implementovať jednotlivé obmedzenia pre príslušné akcie, prípadne naraz pre všetky akcie
kontroléra, ako je ukázané na nasledujúcom príklade (takto je chránený aj vzorový `AdminController`):

```php
public function authorize(Request $request, string $action): bool
{
    return $this->user->isLoggedIn();
}
```

Návratová hodnota metódy bude `true` alebo `false`, podľa toho, či sa akcia (všetky akcie) majú vykonať, alebo nie. Ak sa neprihlásený používateľ pokúsi
pristúpiť na akciu, ktorá nie je povolená, framework ho presmeruje na stránku s prihlásením (adresa z konštanty `LOGIN_URL`, stavový kód 302). Ak je používateľ prihlásený
a akcia mu nie je povolená, framework vráti chybu _403 - Forbidden_. Podrobnejšie sa rozhodovaniu o prístupe venuje kapitola [Autorizácia](26-Autorizácia.md).

## Registrácia používateľa

Pri registrácii sa do databázy nikdy neukladá heslo v čitateľnej podobe, ale len jeho _hash_, ktorý vytvorí PHP funkcia `password_hash()`. Pri prihlásení
sa heslo overí funkciou `password_verify()` (pozri triedu `DbAuthenticator` vyššie). Akcia na registráciu v kontroléri `AuthController` môže vyzerať takto:

```php
    public function register(Request $request): Response
    {
        $errors = [];
        $login = trim((string)$request->post('login'));

        if ($request->isPost()) {
            $password = (string)$request->post('password');
            if (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $login)) {
                $errors[] = 'Login musí mať 3 až 50 znakov a môže obsahovať len písmená bez diakritiky, číslice a podčiarnik.';
            } elseif (User::getCount('`login` = ?', [$login]) > 0) {
                $errors[] = 'Používateľ s týmto loginom už existuje.';
            }
            if (mb_strlen($password) < 8) {
                $errors[] = 'Heslo musí mať aspoň 8 znakov.';
            } elseif ($password !== $request->post('password2')) {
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

Pohľad `App/Views/Auth/register.view.php` obsahuje formulár s poľami `login`, `password` a `password2` odosielaný metódou _POST_ na akciu
`auth.register` a zoznam chýb (podobne ako v článku [Spracovanie formulárov](20-Spracovanie-formulárov.md)). Pomocou `$view->setLayout('auth');` môže
použiť rovnaké rozloženie ako prihlasovací formulár.

> __Poznámka:__ Stĺpec na uloženie hashu hesla by mal mať dĺžku aspoň 255 znakov, pretože dĺžka hashu sa môže v budúcich verziách PHP zmeniť.

> __Poznámka:__ Kontrola existencie loginu v akcii je pohodlná pre používateľa (dostane zrozumiteľnú hlášku), no nezabráni duplicite, ak by dve
> registrácie s rovnakým loginom prišli v tom istom okamihu. Spoľahlivú ochranu zabezpečí až obmedzenie `UNIQUE` na stĺpci `login` v databáze,
> ktoré vzorový SQL skript obsahuje.

## Návrat na pôvodnú stránku po prihlásení

Ak neprihlásený používateľ otvorí stránku, ktorá vyžaduje prihlásenie, framework ho presmeruje na prihlasovaciu stránku. Po prihlásení ho vzorová akcia
`login` presmeruje vždy na rovnakú stránku (`admin.index`). Ak chcete používateľa vrátiť na stránku, ktorú pôvodne otváral, uložte si jej adresu
do _session_ v metóde `authorize()`:

```php
    public function authorize(Request $request, string $action): bool
    {
        if (!$this->user->isLoggedIn()) {
            $this->app->getSession()->set('returnUrl', $request->server('REQUEST_URI'));
            return false;
        }
        return true;
    }
```

A v akcii `login` v kontroléri `AuthController` po úspešnom prihlásení použite uloženú adresu:

```php
            if ($logged) {
                $session = $this->app->getSession();
                $returnUrl = $session->get('returnUrl');
                $session->remove('returnUrl');
                return $this->redirect($returnUrl ?? $this->url('admin.index'));
            }
```

> __Pozor!__ Adresu na návrat nikdy neberte z parametra v URL adrese (napr. `?return=...`) bez kontroly. Útočník by tak mohol používateľa po prihlásení
> presmerovať na podvodnú stránku.

## Odhlásenie

Metóda `logout()` triedy `SessionAuthenticator` nezmaže len identitu používateľa, ale zruší __celú session__ (metóda `destroy()` triedy
`Framework\Http\Session`) a prehliadaču pošle pokyn na zmazanie cookie so session. Po odhlásení sa preto stratia aj všetky ostatné údaje,
ktoré ste do session uložili (napr. obsah košíka). Ak to vo vašej aplikácii nevyhovuje, môžete metódu `logout()` vo svojom autentifikátore prekryť.

## Časté chyby

- __Uloženie hesla bez hashu__, alebo hash vytvorený funkciou `md5()` či `sha1()`. Vždy používajte `password_hash()` a `password_verify()`.
  Hash nikdy neporovnávajte operátorom `==` s novým výsledkom `password_hash()` – kvôli náhodnej soli by sa nezhodoval nikdy.
- __Príliš krátky stĺpec `password`.__ Ak má stĺpec napr. 50 znakov, databáza hash pri uložení oreže (alebo uloženie zlyhá) a prihlásenie potom
  nikdy neprejde. Použite `VARCHAR(255)`.
- __Zabudnuté nastavenie `AUTH_CLASS`.__ Vytvoríte `DbAuthenticator`, no v konfigurácii ostane `DummyAuthenticator` – prihlásiť sa dá len ako
  _admin/admin_ a vaši používatelia z databázy nie.
- __Volanie metódy identity bez kontroly prihlásenia.__ Napr. `$user->getRole()` v pohľade, ktorý vidí aj neprihlásený používateľ, skončí
  výnimkou. Najskôr overte `$user->isLoggedIn()`.
- __Identita bez rozhrania `IIdentity`.__ Ak metóda `authenticate()` vráti objekt, ktorý rozhranie neimplementuje, framework vyhodí výnimku
  _„Authenticated identity must implement IIdentity interface.“_
- __Kontrola prihlásenia len v pohľade.__ Skrytý odkaz nezabráni tomu, aby používateľ zadal adresu akcie priamo. Akcie chráňte v kontroléri.

## Zhrnutie

- Autentifikácia zisťuje, __kto__ je používateľ, autorizácia rozhoduje, __čo smie__.
- Prihlásený používateľ sa pamätá v session – na serveri sú uložené údaje, prehliadač má len ich identifikátor v cookie.
- Heslá sa ukladajú len ako hash z `password_hash()` a overujú funkciou `password_verify()`.
- Vlastnú autentifikáciu vytvoríte ako potomka `SessionAuthenticator` s metódou `authenticate()` a nastavíte ju v `Configuration::AUTH_CLASS`.
- Prihláseného používateľa zistíte cez `$this->user` v kontroléri a `$user` v pohľade, typicky metódou `isLoggedIn()`.

## Otázky a úlohy na precvičenie

1. Vysvetlite vlastnými slovami, prečo nestačí, aby si server po prihlásení „zapamätal“ používateľa v obyčajnej premennej PHP.
2. Prihláste sa do vzorovej aplikácie (_admin/admin_) a vo vývojárskych nástrojoch (F12, záložka _Application_ / _Úložisko_) nájdite cookie
   `PHPSESSID`. Čo sa stane, ak ju zmažete a obnovíte stránku administrácie?
3. Vytvorte tabuľku `users`, model `User` a autentifikátor `DbAuthenticator` podľa tejto kapitoly a nastavte ho v konfigurácii. Overte, že sa
   dá prihlásiť používateľom z databázy.
4. Doplňte registráciu používateľov vrátane pohľadu `register.view.php` a odkazu na ňu z prihlasovacieho formulára.
5. Upravte rozloženie stránky tak, aby v menu zobrazovalo meno prihláseného používateľa a odkaz na odhlásenie, neprihlásenému odkaz na prihlásenie.
6. Prečo metóda `authenticate()` vracia rovnaký výsledok pre neexistujúci login aj pre zlé heslo?
