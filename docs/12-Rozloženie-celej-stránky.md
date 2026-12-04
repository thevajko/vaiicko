# Rozloženie celej stránky

Pozrite sa na ľubovoľný web: hlavička s logom, menu, päta s kontaktmi – to všetko zostáva rovnaké na každej stránke, mení sa len obsah
v strede. Keby každý pohľad obsahoval celý HTML kód stránky, zmena jednej položky v menu by znamenala upraviť desiatky súborov. Framework
preto stránku skladá z dvoch častí: __rozloženia__ (spoločný rámec stránky) a __pohľadu__ (obsah konkrétnej stránky).

V tejto kapitole sa dozviete:

- čo je rozloženie stránky a kde ho nájdete,
- ako framework skladá pohľad a rozloženie do výslednej HTML stránky,
- ako v pohľade zvoliť iné rozloženie alebo rozloženie úplne vypnúť,
- ako vytvoriť vlastné rozloženie a na čo si pri tom dať pozor.

## Rozloženie a pohľad

Samotný pohľad neobsahuje zdrojový kód celej HTML stránky, ale len jej časti. Chýbajú tam napr. elementy `<html>` alebo `<head>`. Je to preto, že väčšina
webových aplikácií má pevne definovaný dizajn (prípadne niekoľko dizajnov, napr. iný pre stránky dostupné bez prihlásenia a iný pre administrátorskú časť). Bolo
by preto zbytočné, aby sa v každom pohľade opakoval celý HTML kód stránky.

Rozloženie stránky (_layout_) sa nachádza v súbore s koncovkou `.layout.view.php` v adresári `App/Views/Layouts`. Týchto súborov môže byť viac, preto v
konfigurácii je potrebné uviesť, ktoré rozloženie je základné a použije sa, ak pohľad nenastaví iné rozloženie. Nastavenie `rootLayout` v metóde
`framework()` triedy `App\Configuration` (súbor `App/Configuration.php`) je štandardne nastavené na `'root'`, a preto framework používa rozloženie
`root.layout.view.php`. V tomto rozložení sa nachádza aj sekcia `<head>`, kde sa importuje Bootstrap CSS framework, alebo menu, ktoré je možné vidieť na
úvodnej stránke frameworku.

Obsah pohľadu do rozloženia framework vkladá cez premennú `$contentHTML`:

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

Cyklus pred obsahom stránky zobrazí jednorazové správy pre používateľa (flash správy), ktoré akcia uložila pred presmerovaním (pozri
[Session a cookies](22-Session-a-cookies.md#oznámenia-po-presmerovaní-flash-správy)).

> __Poznámka:__ V rozložení sú okrem premennej `$contentHTML` dostupné len premenné `$user`, `$link`, `$csrf` a `$flash`. Dáta, ktoré kontrolér poslal do pohľadu,
> v rozložení dostupné nie sú.

Premenná `$contentHTML` obsahuje už hotový HTML kód vygenerovaný pohľadom, preto sa vypisuje __bez__ funkcie `e()`. Je to jedna z mála
výnimiek z pravidla „všetko ošetruj“ – kód vytvorila aplikácia a hodnoty od používateľa v ňom už ošetril pohľad.

## Ako framework skladá stránku

Zostavenie výslednej stránky má na starosti trieda `ViewResponse` a prebieha v dvoch krokoch:

1. __Vykonanie pohľadu.__ Framework zapne zachytávanie výstupu (PHP funkcia `ob_start()`) a vykoná súbor pohľadu. Všetko, čo pohľad vypíše,
   sa neodošle prehliadaču, ale uloží do pamäte. Po skončení pohľadu sa zachytený text uloží do premennej `$contentHTML`.
2. __Vykonanie rozloženia.__ Framework zistí, ktoré rozloženie má použiť (predvolené z konfigurácie, alebo to, ktoré si nastavil pohľad),
   a vykoná ho. Rozloženie dostane premenné `$contentHTML`, `$user`, `$link`, `$csrf` a `$flash` a vypíše celú HTML stránku.

```mermaid
sequenceDiagram
    participant C as Kontrolér
    participant R as ViewResponse
    participant V as Pohľad
    participant L as Rozloženie
    participant P as Prehliadač
    C->>R: html($data)
    R->>V: vykonanie s premennými z $data
    V-->>R: HTML fragment, prípadne setLayout()
    R->>L: vykonanie s $contentHTML
    L-->>R: celá HTML stránka
    R-->>P: odpoveď 200 OK
```

Z tohto poradia vyplývajú dve dôležité vlastnosti:

- Pohľad sa vykoná __skôr__ ako rozloženie. Preto si pohľad môže rozloženie zvoliť – volanie `$view->setLayout()` sa vyhodnotí ešte predtým,
  než sa rozloženie začne vykonávať. Zvyčajne sa píše na začiatok pohľadu, aby bolo na prvý pohľad vidieť.
- Pohľad a rozloženie sa vykonávajú __oddelene__, každé s vlastnými premennými. Preto rozloženie nevidí dáta, ktoré kontrolér poslal do pohľadu.

## Zmena rozloženia

Ak by pohľad vyžadoval použitie iného rozloženia, je možné ho špecifikovať priamo v príslušnom pohľade. Napr. stránky s prihlasovaním nepotrebujú, aby na nich
bolo aj menu, preto majú vlastné rozloženie definované v súbore `auth.layout.view.php`. Pohľad preto zmenu rozloženia nastaví pomocou metódy `setLayout()`
objektu `$view`, ktorý je dostupný v každom pohľade (pozri napr. pohľad `login.view.php` v adresári `App/Views/Auth/`).

```php
<?php

/** @var \Framework\Support\View $view */

$view->setLayout('auth');
?>
```

Ak pohľad nemá byť vložený do žiadneho rozloženia (napr. pohľad zobrazujúci chyby), stačí zavolať `$view->setLayout(null);`.

Takto to robí napríklad pohľad `App/Views/_Error/error.view.php`, ktorý zobrazuje chybové stránky. Rozloženie by v prípade chyby mohlo samo
zlyhať (napr. ak chyba súvisí s prihláseným používateľom, ktorého meno rozloženie vypisuje), preto ho chybová stránka nepoužíva.

> __Poznámka:__ Metóde `setLayout()` stačí poslať názov rozloženia bez prípony, napr. `'auth'`. Framework k nemu doplní `.layout.view.php`
> a súbor hľadá v adresári `App/Views/Layouts`. Funguje aj zápis s celou príponou, napr. `'auth.layout.view.php'`.

Pri odosielaní odpovede sa do rozloženia stránky vloží pohľad a celý kompletný súbor HTML sa pošle používateľovi.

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
?>
<!DOCTYPE html>
<html lang="sk">
<head>
    <meta charset="UTF-8">
    <title><?= App\Configuration::APP_NAME ?> - administrácia</title>
    <?= $csrf->meta() ?>
    <link rel="stylesheet" href="<?= $link->asset('css/styl.css') ?>">
    <script src="<?= $link->asset('js/script.js') ?>"></script>
</head>
<body>
<nav>
    ...menu administrácie...
    <form method="post" action="<?= $link->url('auth.logout') ?>">
        <?= $csrf->field() ?>
        <button type="submit">Odhlásiť</button>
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

Volanie `<?= $csrf->meta() ?>` vloží do hlavičky stránky značku `<meta name="csrf-token" ...>` s CSRF tokenom. Z nej ho číta funkcia `csrfToken()`
v súbore `public/js/script.js` a posiela ho v hlavičke `X-CSRF-Token` pri volaniach `fetch()` metódou POST (pozri
[JavaScript a AJAX](29-JavaScript-a-AJAX.md)). Odhlásenie mení stav aplikácie, preto nie je obyčajným odkazom, ale formulárom odosielaným
metódou POST s CSRF tokenom (`<?= $csrf->field() ?>`). Takto je odhlásenie urobené aj v rozložení `root.layout.view.php`.

> __Pozor!__ Šablóna aplikácie má zapnutú ochranu _Content Security Policy_ (nastavenie `contentSecurityPolicy` v `Configuration::framework()`).
> Ak v rozložení načítavate skripty, štýly alebo fonty z iného servera ako `cdn.jsdelivr.net` (napr. Google Fonts), musíte tento server
> v pravidlách povoliť. Inak prehliadač v konzole (F12) nahlási porušenie a po zapnutí vynucovania ich zablokuje. Pozri
> [Bezpečnosť](27-Bezpečnosť.md).

Pohľady, ktoré majú toto rozloženie použiť, ho nastavia volaním `$view->setLayout('admin');`. Ak chcete nové rozloženie použiť ako predvolené pre všetky
pohľady, zmeňte nastavenie `rootLayout` v metóde `Configuration::framework()`, napr. `rootLayout: 'admin'`.

> __Pozor!__ Rozloženie nemá prístup k dátam, ktoré kontrolér poslal do pohľadu. Nie je preto možné napr. nastaviť titulok stránky (`<title>`) z akcie
> kontroléra. Ak potrebujete, aby sa niektorá časť rozloženia menila, vytvorte pre ňu samostatné rozloženie.

## Časté chyby

- __Ošetrenie obsahu funkciou `e()`.__ Zápis `<?= e($contentHTML) ?>` v rozložení zobrazí namiesto stránky jej HTML kód ako text.
  Obsah pohľadu vypisujte priamo: `<?= $contentHTML ?>`.
- __Zabudnutý výpis `$contentHTML`.__ Stránka zobrazí len menu a pätu, obsah pohľadu chýba.
- __Preklep v názve rozloženia.__ Volanie `$view->setLayout('admn')` skončí chybou 500 s hláškou _Failed to open stream_ a cestou
  `Layouts/admn.layout.view.php`.
- __Použitie dát pohľadu v rozložení.__ Premenná, ktorú kontrolér poslal do pohľadu, v rozložení neexistuje. PHP ohlási _Undefined variable_
  a zobrazí sa chyba 500.
- __Celá HTML stránka v pohľade.__ Ak pohľad obsahuje `<html>`, `<head>` a `<body>` a zároveň sa vkladá do rozloženia, výsledná stránka má
  tieto značky dvakrát. Prehliadač ju síce väčšinou zobrazí, no HTML kód nie je platný.
- __Chýbajúci `$csrf->meta()` vo vlastnom rozložení.__ Volania `fetch()` metódou POST na stránkach s týmto rozložením skončia chybou 403,
  pretože JavaScript nemá odkiaľ prečítať CSRF token.
- __Pevné cesty k štýlom a skriptom.__ V rozložení vytvárajte odkazy na súbory metódou `$link->asset()`, nie zápisom `/css/styl.css`
  (pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md)).

## Zhrnutie

- Rozloženie (_layout_) obsahuje spoločný rámec stránky (`<head>`, menu, päta), pohľad len obsah konkrétnej stránky.
- Rozloženia sú v adresári `App/Views/Layouts` v súboroch `*.layout.view.php`, predvolené určuje nastavenie `rootLayout`
  v `Configuration::framework()`.
- Framework najskôr vykoná pohľad, jeho výstup uloží do `$contentHTML` a potom vykoná rozloženie.
- Pohľad zvolí iné rozloženie volaním `$view->setLayout('nazov')`, alebo ho vypne volaním `$view->setLayout(null)`.
- V rozložení sú dostupné len `$contentHTML`, `$user`, `$link` a `$csrf`.

## Otázky a úlohy na precvičenie

1. Prezrite si súbor `App/Views/Layouts/root.layout.view.php` a nájdite v ňom: načítanie Bootstrapu, menu, podmienku pre prihláseného
   používateľa a miesto, kam sa vkladá obsah pohľadu.
2. Doplňte do rozloženia `root` pätu stránky s názvom aplikácie (konštanta `App\Configuration::APP_NAME`) a aktuálnym rokom.
3. Vytvorte rozloženie `admin.layout.view.php` s vlastným menu a použite ho v pohľade `App/Views/Dashboard/index.view.php`.
4. Vytvorte akciu, ktorej pohľad nebude vložený do žiadneho rozloženia. Pozrite si zdrojový kód výslednej stránky (`Ctrl+U`) a porovnajte
   ho so stránkou, ktorá rozloženie používa.
5. Vysvetlite, prečo v rozložení nemôžete použiť premennú, ktorú kontrolér poslal do pohľadu. Ako by ste vyriešili situáciu, keď má
   každá stránka mať iný titulok (`<title>`)?
