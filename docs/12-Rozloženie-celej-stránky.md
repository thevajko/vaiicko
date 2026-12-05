# Rozloženie celej stránky

Pozrite sa na ľubovoľný web: hlavička s logom, menu, päta s kontaktmi – to všetko zostáva rovnaké na každej stránke, mení sa len obsah
v strede. Keby každý pohľad obsahoval celý HTML kód stránky, zmena jednej položky v menu by znamenala upraviť desiatky súborov. Framework
preto stránku skladá z dvoch častí: __rozloženia__ (spoločný rámec stránky) a __pohľadu__ (obsah konkrétnej stránky).

V tejto kapitole sa dozviete:

- čo je rozloženie stránky a kde ho nájdete,
- ako framework skladá pohľad a rozloženie do výslednej HTML stránky,
- ktoré premenné má rozloženie k dispozícii,
- ako pohľad nastaví titulok stránky a ako rozloženie zvýrazní aktívnu položku menu,
- ako v pohľade zvoliť iné rozloženie alebo rozloženie úplne vypnúť,
- ako vytvoriť vlastné rozloženie a na čo si pri tom dať pozor.

## Rozloženie a pohľad

Samotný pohľad neobsahuje zdrojový kód celej HTML stránky, ale len jej časť. Chýbajú v ňom napr. elementy `<html>` alebo `<head>`. Väčšina
webových aplikácií má totiž pevne definovaný dizajn (prípadne niekoľko dizajnov, napr. iný pre prihlasovaciu stránku a iný pre zvyšok
aplikácie). Bolo by preto zbytočné, aby sa v každom pohľade opakoval celý HTML kód stránky.

Rozloženie stránky (_layout_) sa nachádza v súbore s koncovkou `.layout.view.php` v adresári `App/Views/Layouts`. Šablóna obsahuje dve:

- `root.layout.view.php` – predvolené rozloženie s menu (položky _Kontakt_, _Nástenka_, _Prihlásiť sa_ / _Odhlásiť sa_),
- `auth.layout.view.php` – rozloženie bez menu pre prihlasovaciu stránku.

Predvolené rozloženie, ktoré sa použije, ak pohľad nenastaví iné, určuje nastavenie `rootLayout: 'root'` v metóde `framework()` triedy
`App\Configuration` (súbor `App/Configuration.php`).

Obsah pohľadu do rozloženia framework vkladá cez premennú `$contentHTML`. Takto to vyzerá v rozložení `root.layout.view.php`:

```php
<div class="container-fluid mt-3">
    <?php foreach ($flash->pull() as [$type, $message]) : ?>
        <div class="alert alert-<?= e($type) ?>" role="alert"><?= e($message) ?></div>
    <?php endforeach ?>
    <div class="web-content">
        <?= $contentHTML ?>
    </div>
</div>
```

Cyklus pred obsahom stránky zobrazí jednorazové správy pre používateľa (flash správy), ktoré akcia uložila pred presmerovaním, napr. správu
_Boli ste odhlásení._ po odhlásení (pozri [Session a cookies](22-Session-a-cookies.md)).

Premenná `$contentHTML` obsahuje už hotový HTML kód vygenerovaný pohľadom, preto sa vypisuje __bez__ funkcie `e()`. Je to jedna z mála
výnimiek z pravidla „všetko ošetruj“ – kód vytvorila aplikácia a hodnoty od používateľa v ňom už ošetril pohľad.

## Premenné v rozložení

Rozloženie dostane tieto premenné:

| Premenná | Na čo slúži v rozložení |
|----------|-------------------------|
| `$contentHTML` | hotový HTML kód pohľadu |
| `$user` | podmienka pre prihláseného používateľa a jeho meno v menu: `$user->isLoggedIn()`, `$user->getName()` |
| `$link` | odkazy v menu (`$link->url()`), aktívna položka (`$link->isCurrent()`), štýly a skripty (`$link->asset()`) |
| `$csrf` | značka `<?= $csrf->meta() ?>` v hlavičke a CSRF token vo formulári na odhlásenie (`<?= $csrf->field() ?>`) |
| `$flash` | jednorazové správy: `$flash->pull()` |
| `$view` | titulok stránky, ktorý nastavil pohľad: `$view->getTitle()` |

Dáta, ktoré kontrolér poslal do pohľadu (napr. `$posts`), rozloženie __nedostane__. Jediný spôsob, ako pohľad odovzdá rozloženiu
informáciu, je objekt `$view` (titulok a výber rozloženia).

## Ako framework skladá stránku

Zostavenie výslednej stránky má na starosti trieda `ViewResponse` a prebieha v dvoch krokoch:

1. __Vykonanie pohľadu.__ Framework zachytí výstup pohľadu: všetko, čo pohľad vypíše, sa neodošle prehliadaču, ale uloží do premennej
   `$contentHTML`. Pohľad pri tom môže cez objekt `$view` zvoliť rozloženie a nastaviť titulok stránky.
2. __Vykonanie rozloženia.__ Framework zistí, ktoré rozloženie má použiť (predvolené z konfigurácie, alebo to, ktoré si nastavil pohľad),
   a vykoná ho s premennými z tabuľky vyššie. Rozloženie vypíše celú HTML stránku.

```mermaid
sequenceDiagram
    participant C as Kontrolér
    participant R as ViewResponse
    participant V as Pohľad
    participant L as Rozloženie
    participant P as Prehliadač
    C->>R: html($data)
    R->>V: vykonanie s premennými z $data a $view
    V-->>R: HTML fragment, prípadne setLayout() a setTitle()
    R->>L: vykonanie s $contentHTML a $view
    L-->>R: celá HTML stránka
    R-->>P: odpoveď 200 OK
```

Z tohto poradia vyplývajú dve dôležité vlastnosti:

- Pohľad sa vykoná __skôr__ ako rozloženie. Preto si pohľad môže zvoliť rozloženie a nastaviť titulok – volania `$view->setLayout()`
  a `$view->setTitle()` sa vyhodnotia ešte predtým, než sa rozloženie začne vykonávať. Zvyčajne sa píšu na začiatok pohľadu, aby boli
  na prvý pohľad vidieť.
- Pohľad a rozloženie sa vykonávajú __oddelene__, každé s vlastnými premennými. Preto rozloženie nevidí dáta, ktoré kontrolér poslal do
  pohľadu. Spoločný je len objekt `$view`.

Ako sa k tomuto kroku framework dostane (smerovanie, autorizácia, akcia), popisuje kapitola [Architektúra frameworku](04-Architektúra-frameworku.md).

## Titulok stránky

Text v značke `<title>` sa zobrazuje na karte prehliadača, v histórii a v záložkách, preto by mal byť pre každú stránku iný. Titulok
nastaví pohľad metódou `$view->setTitle()`, napr. pohľad `App/Views/Home/contact.view.php`:

```php
<?php

/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Support\View $view */

$view->setTitle('Kontakt');
?>
```

Rozloženie ho vypíše metódou `$view->getTitle()`. Ak pohľad titulok nenastavil, metóda vráti prázdny reťazec (alebo hodnotu, ktorú jej
pošlete ako parameter, napr. `$view->getTitle('Moja aplikácia')`). Obe rozloženia šablóny k titulku pripájajú názov aplikácie:

```php
<title><?= e($view->getTitle() !== '' ? $view->getTitle() . ' | ' . App\Configuration::APP_NAME : App\Configuration::APP_NAME) ?></title>
```

Stránka kontaktu má teda titulok _Kontakt | Vaííčko MVC FW_, úvodná stránka (ktorá titulok nenastavuje) len _Vaííčko MVC FW_. Titulok je
obyčajný text, rozloženie ho preto ošetruje funkciou `e()`. Ak titulok závisí od dát, nastavte ho z nich, napr.
`$view->setTitle($post->getTitle());`.

## Aktívna položka menu

Rozloženie nevie, ktoré dáta poslal kontrolér, ale vie, ktorá akcia práve beží. Metóda `$link->isCurrent()` (pozri
[Vytváranie URL adries](09-Vytváranie-URL-adries.md)) vráti `true`, ak aktuálnu požiadavku spracúva zadaný kontrolér a akcia. Takto
rozloženie `root.layout.view.php` zvýrazňuje položky menu triedou `active`:

```php
<a class="nav-link <?= $link->isCurrent('home.contact') ? 'active' : '' ?>"
   href="<?= $link->url('home.contact') ?>">Kontakt</a>

<a class="nav-link <?= $link->isCurrent('dashboard.*') ? 'active' : '' ?>"
   href="<?= $link->url('dashboard.index') ?>">Nástenka</a>
```

Zápis `'dashboard.*'` znamená ľubovoľnú akciu kontroléra `DashboardController`, takže položka zostane zvýraznená aj na ďalších stránkach
nástenky.

## Zmena rozloženia

Ak pohľad vyžaduje iné rozloženie, nastaví ho priamo v sebe. Napr. prihlasovacia stránka nepotrebuje menu, preto pohľad
`App/Views/Auth/login.view.php` volá metódu `setLayout()` objektu `$view`:

```php
<?php

/** @var \Framework\Support\View $view */

$view->setLayout('auth');
$view->setTitle('Prihlásenie');
?>
```

Metóde `setLayout()` stačí poslať názov rozloženia bez prípony, napr. `'auth'`. Framework k nemu doplní `.layout.view.php` a súbor hľadá
v adresári `App/Views/Layouts`.

Ak pohľad nemá byť vložený do žiadneho rozloženia, stačí zavolať `$view->setLayout(null);`. Takto to robí pohľad
`App/Views/_Error/error.view.php`, ktorý zobrazuje chybové stránky. Rozloženie by v prípade chyby mohlo samo zlyhať (napr. ak chyba
súvisí s prihláseným používateľom, ktorého meno rozloženie vypisuje), preto ho chybová stránka nepoužíva.

## Vytvorenie vlastného rozloženia

Vlastné rozloženie vytvoríte tak, že v adresári `App/Views/Layouts` vytvoríte nový súbor, napr. `admin.layout.view.php`. Najjednoduchšie je skopírovať
existujúce rozloženie `root.layout.view.php` a upraviť ho. Rozloženie musí obsahovať celú HTML stránku a na mieste, kde sa má zobraziť obsah pohľadu,
vypísať premennú `$contentHTML`:

```php
<?php

/** @var string $contentHTML */
/** @var \Framework\Auth\AppUser $user */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Http\Csrf $csrf */
/** @var \Framework\Http\Flash $flash */
/** @var \Framework\Support\View $view */
?>
<!DOCTYPE html>
<html lang="sk">
<head>
    <meta charset="UTF-8">
    <title><?= e($view->getTitle('Administrácia')) ?></title>
    <?= $csrf->meta() ?>
    <link rel="stylesheet" href="<?= $link->asset('css/styl.css') ?>">
    <script src="<?= $link->asset('js/script.js') ?>"></script>
</head>
<body>
<nav>
    <a class="<?= $link->isCurrent('dashboard.*') ? 'active' : '' ?>" href="<?= $link->url('dashboard.index') ?>">Nástenka</a>
    <form method="post" action="<?= $link->url('auth.logout') ?>">
        <?= $csrf->field() ?>
        <button type="submit">Odhlásiť sa</button>
    </form>
</nav>
<main>
    <?php foreach ($flash->pull() as [$type, $message]) : ?>
        <div class="alert alert-<?= e($type) ?>"><?= e($message) ?></div>
    <?php endforeach ?>
    <?= $contentHTML ?>
</main>
</body>
</html>
```

Na dve veci nezabudnite:

- __Každé rozloženie musí obsahovať `<?= $csrf->meta() ?>`.__ Volanie vloží do hlavičky stránky značku `<meta name="csrf-token" ...>`
  s CSRF tokenom. Z nej ho číta funkcia `csrfToken()` v súbore `public/js/script.js` a posiela ho v hlavičke `X-CSRF-Token` pri volaniach
  `fetch()` metódou POST (pozri [JavaScript a AJAX](29-JavaScript-a-AJAX.md)). Obe rozloženia šablóny ju majú.
- __Odhlásenie je formulár, nie odkaz.__ Odhlásenie mení stav aplikácie, preto sa odosiela metódou POST s CSRF tokenom
  (`<?= $csrf->field() ?>`). Takto je urobené aj v rozložení `root.layout.view.php`.

> __Pozor!__ Šablóna aplikácie má zapnutú a vynucovanú ochranu _Content Security Policy_ (nastavenie `contentSecurityPolicy`
> v `App/Configuration.php`). Prehliadač preto zablokuje skripty priamo v stránke (`<script>...</script>`, `onclick="..."`) a skripty, štýly
> či fonty z iných serverov než Bootstrap z `cdn.jsdelivr.net` (napr. Google Fonts). Čo zablokoval, uvidíte v konzole prehliadača (F12).
> Skripty dávajte do súborov v `public/js`, iné servery povoľte v pravidlách (pozri [Bezpečnosť](27-Bezpečnosť.md)).

Pohľady, ktoré majú toto rozloženie použiť, ho nastavia volaním `$view->setLayout('admin');`. Ak chcete nové rozloženie použiť ako predvolené pre všetky
pohľady, zmeňte nastavenie `rootLayout` v `App/Configuration.php`, napr. `rootLayout: 'admin'`.

## Časté chyby

- __Ošetrenie obsahu funkciou `e()`.__ Zápis `<?= e($contentHTML) ?>` v rozložení zobrazí namiesto stránky jej HTML kód ako text.
  Obsah pohľadu vypisujte priamo: `<?= $contentHTML ?>`.
- __Zabudnutý výpis `$contentHTML`.__ Stránka zobrazí len menu a pätu, obsah pohľadu chýba.
- __Preklep v názve rozloženia.__ Volanie `$view->setLayout('admn')` skončí chybou 500 s hláškou _The view file ...admn.layout.view.php was
  not found_.
- __Použitie dát pohľadu v rozložení.__ Premenná, ktorú kontrolér poslal do pohľadu, v rozložení neexistuje. PHP ohlási _Undefined variable_
  a zobrazí sa chyba 500. Titulok odovzdajte cez `$view->setTitle()`, aktívnu položku menu zistite cez `$link->isCurrent()`.
- __Celá HTML stránka v pohľade.__ Ak pohľad obsahuje `<html>`, `<head>` a `<body>` a zároveň sa vkladá do rozloženia, výsledná stránka má
  tieto značky dvakrát. Prehliadač ju síce väčšinou zobrazí, no HTML kód nie je platný.
- __Chýbajúci `$csrf->meta()` vo vlastnom rozložení.__ Volania `fetch()` metódou POST na stránkach s týmto rozložením skončia chybou 403,
  pretože JavaScript nemá odkiaľ prečítať CSRF token.
- __Skript priamo v rozložení.__ `<script>...</script>` alebo `onclick="..."` prehliadač kvôli Content Security Policy zablokuje.
- __Pevné cesty k štýlom a skriptom.__ V rozložení vytvárajte odkazy na súbory metódou `$link->asset()`, nie zápisom `/css/styl.css`
  (pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md)).

## Zhrnutie

- Rozloženie (_layout_) obsahuje spoločný rámec stránky (`<head>`, menu, päta), pohľad len obsah konkrétnej stránky.
- Rozloženia sú v adresári `App/Views/Layouts` v súboroch `*.layout.view.php`, predvolené určuje nastavenie `rootLayout`
  v `App/Configuration.php`.
- Framework najskôr vykoná pohľad, jeho výstup uloží do `$contentHTML` a potom vykoná rozloženie.
- V rozložení sú dostupné `$contentHTML`, `$user`, `$link`, `$csrf`, `$flash` a `$view`, nie však dáta z kontroléra.
- Pohľad nastaví titulok volaním `$view->setTitle('...')`, rozloženie ho vypíše cez `$view->getTitle()`. Aktívnu položku menu zistí
  rozloženie volaním `$link->isCurrent('kontroler.akcia')`.
- Pohľad zvolí iné rozloženie volaním `$view->setLayout('nazov')`, alebo ho vypne volaním `$view->setLayout(null)`.
- Každé rozloženie musí obsahovať `<?= $csrf->meta() ?>`.

## Otázky a úlohy na precvičenie

1. Prezrite si súbor `App/Views/Layouts/root.layout.view.php` a nájdite v ňom: načítanie Bootstrapu, titulok stránky, menu so zvýraznením
   aktívnej položky, podmienku pre prihláseného používateľa a miesto, kam sa vkladá obsah pohľadu.
2. Doplňte do rozloženia `root` pätu stránky s názvom aplikácie (konštanta `App\Configuration::APP_NAME`) a aktuálnym rokom.
3. Úvodná stránka (`App/Views/Home/index.view.php`) titulok nenastavuje. Nastavte jej titulok _Úvod_ a overte na karte prehliadača, že sa
   zobrazí _Úvod | Vaííčko MVC FW_.
4. Pridajte do menu položku _Úvod_ odkazujúcu na `home.index` a zvýraznite ju, keď je úvodná stránka otvorená.
5. Vytvorte rozloženie `admin.layout.view.php` s vlastným menu a použite ho v pohľade `App/Views/Dashboard/index.view.php`. Overte, že
   titulok _Nástenka_ nastavený v pohľade sa zobrazí aj v novom rozložení.
6. Vytvorte akciu, ktorej pohľad nebude vložený do žiadneho rozloženia. Pozrite si zdrojový kód výslednej stránky (`Ctrl+U`) a porovnajte
   ho so stránkou, ktorá rozloženie používa.
7. Vysvetlite, prečo v rozložení nemôžete použiť premennú, ktorú kontrolér poslal do pohľadu, ale titulok nastavený metódou `setTitle()`
   áno.
