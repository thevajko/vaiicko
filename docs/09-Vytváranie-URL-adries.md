# Vytváranie URL adries

Každá webová aplikácia je pretkaná odkazmi: položky menu, tlačidlá _Upraviť_ a _Zmazať_ pri záznamoch, adresa, kam sa odošle formulár,
odkazy na obrázky a štýly. V predchádzajúcich kapitolách ste adresy písali ručne, napr. `?c=home&a=greeting`. Pri pár stránkach to stačí, no
v reálnej aplikácii takýto prístup rýchlo prináša problémy. Framework preto ponúka nástroj, ktorý adresy zostaví za vás.

V tejto kapitole sa dozviete:

- prečo nie je vhodné písať URL adresy ručne,
- ako vytvoríte odkaz na akciu v pohľade aj v kontroléri pomocou metódy `url()`,
- ako k odkazu pridáte parametre a ako zachováte parametre aktuálnej stránky,
- ako zvýrazníte aktívnu položku menu metódou `isCurrent()`,
- ako správne odkazovať na obrázky, CSS a JavaScript metódou `asset()`.

## Prečo nepísať adresy ručne

V aplikácii často potrebujete vytvárať odkazy, ktoré napr. tvoria navigáciu v rámci aplikácie, alebo presmerujú používateľa na inú adresu. Adresu môžete
vytvoriť tak ako v predchádzajúcich príkladoch, poskladaním mena kontroléra a akcie, prípadne pripojením ďalších URL parametrov. Existuje však
jednoduchší a spoľahlivejší spôsob vytvárania URL adries.

Ručne skladaná adresa, napr. `"?c=post&a=edit&id=" . $post->getId() . "&title=" . $title`, má niekoľko slabín:

- __Kódovanie hodnôt.__ Ak `$title` obsahuje medzeru, znak `&` alebo diakritiku, adresa sa pokazí, kým hodnotu nezakódujete funkciou
  `urlencode()`. Na to sa ľahko zabudne.
- __Preklepy.__ Reťazec sa nijako nekontroluje, chyba sa prejaví až po kliknutí na odkaz. Typickým príkladom je veľkosť písmen: trieda
  `BlogPostController` potrebuje v adrese `?c=blogPost`, ručne napísané `?c=blogpost` skončí chybou 404.
- __Údržba.__ Ak by sa zmenil formát adries (napr. názvy parametrov), museli by ste prehľadať a opraviť všetky pohľady.
- __Čitateľnosť.__ Spájanie reťazcov s bodkami a úvodzovkami vnútri HTML atribútu je neprehľadné.

Metóda `url()` všetky tieto problémy rieši na jednom mieste. Ide o bežný princíp, ktorý poznáte z programovania: __neopakuj sa__
(angl. _DRY – Don't Repeat Yourself_). Znalosť o tom, ako vyzerá adresa akcie, je v aplikácii uložená len raz – v triede `LinkGenerator`.

Jedinou ručne napísanou adresou v šablóne je konštanta `LOGIN_URL = '?c=auth&a=login'` v súbore `App/Configuration.php`. Framework ju
potrebuje na presmerovanie neprihláseného používateľa na prihlásenie a konfigurácia vzniká skôr, než framework vie adresy generovať. Ak
premenujete `AuthController` alebo akciu `login`, upravte aj túto konštantu. V pohľadoch a kontroléroch však aj na prihlasovaciu stránku
odkazujte metódou `url('auth.login')`.

## Odkaz na akciu v pohľade

Chceli by ste napr. vytvoriť odkaz, ktorý používateľa po kliknutí vráti na úvodnú stránku aplikácie.

Pohľad môže obsahovať nasledovný HTML kód:

```php
<?php

/** @var \Framework\Support\LinkGenerator $link */
?>
<h1>
    Hello World!
</h1>
<a href="<?= $link->url('home.index') ?>">Návrat na hlavnú stránku</a>
```

Premenná `$link` je automaticky dostupná v každom pohľade (dokumentačný komentár pomáha vývojovému prostrediu dopĺňať jej metódy). Objekt
`LinkGenerator` obsahuje metódu `url()`, ktorá za vás zostaví príslušnú URL adresu. Jej prvý parameter `$destination` má jednoduchú syntax:
reťazec `'home.index'` znamená akciu `index` kontroléra `HomeController` – časť pred bodkou je názov kontroléra, časť za bodkou názov akcie.
Výsledkom bude adresa `?c=home` (akcia `index` sa v adrese neuvádza, pretože je predvolená). Ak reťazec neobsahuje bodku, považuje sa za
názov akcie v aktuálnom kontroléri, napr. `$link->url('contact')`.

Ak potrebujete k odkazu pridať aj GET parametre, pošlite ich v poli ako druhý parameter:

```php
<a href="<?= $link->url('home.greeting', ['name' => 'Patrik']) ?>">Pozdrav Patrika</a>
```

Ak metóde `url()` pošlete namiesto reťazca len pole parametrov, vytvorí sa odkaz na aktuálnu akciu s danými parametrami, napr. `$link->url(['page' => 2])`.
Tretím parametrom (`$absolute`) si môžete vyžiadať absolútnu URL adresu (aj s protokolom a názvom servera) a štvrtým (`$appendParameters`) pripojiť
všetky GET parametre aktuálnej požiadavky.

Absolútnu adresu potrebujete len tam, kde odkaz opúšťa kontext aktuálnej stránky, napríklad v e-maile s odkazom na obnovenie hesla alebo v odpovedi
Web API. Napr. `$link->url('post.index', [], true)` vráti `https://server.sk/index.php?c=post`. Na verejnom serveri pri tom nastavte v súbore
`.env` premennú `APP_URL` (prečo, vysvetľuje časť _Pre pokročilých_ na konci kapitoly).

### Čo presne metóda vráti

Pre lepšiu predstavu je tu niekoľko volaní a ich výsledkov (predpokladajme, že práve beží akcia `index` kontroléra `PostController`):

| Volanie | Výsledok |
|---------|----------|
| `$link->url('home.index')` | `?c=home` |
| `$link->url('home.contact')` | `?c=home&a=contact` |
| `$link->url('edit', ['id' => 5])` | `?c=post&a=edit&id=5` |
| `$link->url('Post.detail', ['id' => 7])` | `?c=post&a=detail&id=7` |
| `$link->url('blogPost.index')` | `?c=blogPost` |
| `$link->url(['page' => 2])` | `?c=post&page=2` |
| `$link->url('home.greeting', ['name' => 'Ján & syn'])` | `?c=home&a=greeting&name=J%C3%A1n+%26+syn` |
| `$link->url('home.index', [], true)` | `http://localhost/index.php?c=home` |

Všimnite si niekoľko vecí:

- Výsledkom je štandardne __relatívna__ adresa začínajúca znakom `?`. Prehliadač ju doplní k adrese aktuálnej stránky, a keďže všetky
  požiadavky spracúva jediný skript `public/index.php`, odkaz funguje odkiaľkoľvek.
- Prvé písmeno názvu kontroléra sa v adrese zapíše ako malé, zvyšok sa zachová (`'Post.detail'` aj `'post.detail'` dajú `?c=post`,
  `'blogPost.index'` dá `?c=blogPost`). Akcia `index` sa vynecháva.
- Hodnoty parametrov sa automaticky zakódujú (interne sa používa PHP funkcia `http_build_query()`), takže na medzery, diakritiku ani
  znak `&` nemusíte myslieť.

> __Pozor!__ Kombinácia poľa ako prvého parametra a ďalších parametrov v druhom parametri (napr. `$link->url(['page' => 2], ['sort' => 'name'])`)
> nie je povolená a skončí výnimkou _Wrong parameters combination in url() call_. Ak chcete odkaz na aktuálnu akciu s viacerými parametrami,
> uveďte ich všetky v jednom poli.

### Zachovanie parametrov aktuálnej stránky

Štvrtý parameter `$appendParameters` sa hodí najmä pri stránkovaní, triedení a filtrovaní. Predstavte si zoznam príspevkov s adresou
`?c=post&search=php&sort=date`. Odkaz na ďalšiu stránku by mal zachovať vyhľadávanie aj triedenie a zmeniť len číslo strany:

```php
<a href="<?= $link->url('post.index', ['page' => 2], appendParameters: true) ?>">Ďalšia strana</a>
<!-- výsledok: ?c=post&page=2&search=php&sort=date -->
```

Parametre uvedené v druhom parametri majú prednosť pred parametrami aktuálnej požiadavky. Ak by aktuálna adresa už obsahovala `page=1`,
nahradí sa hodnotou `2`.

## Aktívna položka menu

V menu chcete zvyčajne zvýrazniť položku stránky, na ktorej sa používateľ práve nachádza (v Bootstrape triedou `active`). Metóda
`$link->isCurrent()` vráti `true`, ak aktuálnu požiadavku spracúva zadaný cieľ:

```php
<a class="nav-link <?= $link->isCurrent('home.contact') ? 'active' : '' ?>"
   href="<?= $link->url('home.contact') ?>">Kontakt</a>
```

Cieľ zapisujete rovnako ako pri `url()`, navyše môžete namiesto akcie použiť hviezdičku:

| Volanie | Vráti `true`, ak beží |
|---------|-----------------------|
| `$link->isCurrent('home.contact')` | akcia `contact` kontroléra `HomeController` |
| `$link->isCurrent('post.*')` | ľubovoľná akcia kontroléra `PostController` (zoznam, detail, úprava...) |
| `$link->isCurrent('edit')` | akcia `edit` aktuálneho kontroléra |

Veľkosť písmen v názve kontroléra tu nehrá rolu. Takto zvýrazňuje položky _Kontakt_ a _Nástenka_ rozloženie
`App/Views/Layouts/root.layout.view.php` (viac v kapitole [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md)).

## Odkazy na statické súbory

Na vytváranie odkazov na súbory v adresári `public` (obrázky, CSS, JavaScript) slúži metóda `asset()`. Adresa bude správna aj vtedy, ak aplikácia
nebeží v koreňovom adresári web servera:

```php
<link rel="stylesheet" href="<?= $link->asset('css/styl.css') ?>">
<img src="<?= $link->asset('images/vaiicko_logo.png') ?>" alt="Logo">
```

Prečo nestačí napísať `src="/images/vaiicko_logo.png"`? Na vašom počítači beží aplikácia v koreňovom adresári servera (`http://localhost/`),
a preto by takýto odkaz fungoval. Na školskom alebo produkčnom serveri však aplikácia často beží v podadresári, napr.
`http://server.sk/~student/projekt/`. Odkaz `/images/...` by tam smeroval mimo aplikácie. Metóda `asset()` zistí adresár, v ktorom beží
skript `index.php`, a cestu k súboru k nemu pripojí. Druhým parametrom `true` si môžete vyžiadať absolútnu adresu.

Takto sú vytvorené aj všetky odkazy na štýly, skripty a ikony v rozloženiach v adresári `App/Views/Layouts`.

## URL adresy v kontroléri

V kontroléri je dostupná pomocná metóda `$this->url()` s rovnakými parametrami ako `$link->url()`. Najčastejšie ju použijete pri
presmerovaní, ktoré vysvetľuje kapitola [Presmerovanie akcie](10-Presmerovanie-akcie.md):

```php
    public function index(Request $request): Response
    {
        return $this->redirect($this->url('auth.login'));
    }
```

Takto vyzerá akcia `index` vo vzorovom kontroléri `AuthController`. Kompletný popis parametrov metódy `url()` nájdete v __PHPDoc__
dokumentácii triedy `Framework\Support\LinkGenerator`.

## Adresa vo formulári

Metódu `url()` používate aj v atribúte `action` formulára, ktorý sa odosiela metódou POST:

```php
<form method="post" action="<?= $link->url('post.save') ?>">
    <?= $csrf->field() ?>
    ...
</form>
```

Každý formulár odosielaný metódou POST musí obsahovať CSRF token, ktorý vloží volanie `<?= $csrf->field() ?>`. Bez neho framework požiadavku
odmietne s chybou 403. Viac v kapitole [Spracovanie formulárov](20-Spracovanie-formulárov.md).

Pri formulároch odosielaných metódou __GET__ (napr. vyhľadávanie) však pozor: prehliadač pri odoslaní __zahodí__ query string z atribútu
`action` a nahradí ho hodnotami polí formulára. Parametre `c` a `a` by sa tak stratili a formulár by skončil na úvodnej stránke. Kontrolér
a akciu preto pošlite ako skryté polia:

```php
<form method="get">
    <input type="hidden" name="c" value="post">
    <input type="hidden" name="a" value="search">
    <input type="search" name="q" value="<?= e($q) ?>">
    <button type="submit">Hľadať</button>
</form>
```

## Časté chyby

- __Preklep v názve akcie.__ Metóda `url()` nekontroluje, či kontrolér a akcia existujú. Odkaz `$link->url('post.edti')` sa vytvorí, ale
  po kliknutí skončí chybou 404.
- __Chýbajúca bodka.__ Volanie `$link->url('index')` v pohľade kontroléra `PostController` vytvorí odkaz na `post.index`, nie na úvodnú stránku.
  Ak chcete odkaz na iný kontrolér, vždy uveďte aj jeho názov.
- __Pevná cesta k súboru.__ Zápis `src="/images/logo.png"` namiesto `$link->asset('images/logo.png')` funguje lokálne, ale po nasadení
  do podadresára servera prestane.
- __GET formulár s parametrami v `action`.__ Parametre z `action` sa pri metóde GET stratia, použite skryté polia.

## Zhrnutie

- URL adresy akcií vytvárajte metódou `url()` – v pohľade `$link->url(...)`, v kontroléri `$this->url(...)`. Jedinou ručne písanou adresou
  je `LOGIN_URL` v konfigurácii.
- Cieľ zapisujete v tvare `'kontroler.akcia'`, bez bodky ide o akciu aktuálneho kontroléra, pole znamená aktuálnu akciu s parametrami.
- GET parametre pridáte druhým parametrom, hodnoty sa automaticky zakódujú.
- Tretí parameter vytvorí absolútnu adresu, štvrtý zachová parametre aktuálnej požiadavky.
- Aktívnu položku menu zistíte metódou `$link->isCurrent('kontroler.akcia')`, prípadne `'kontroler.*'`.
- Odkazy na súbory v adresári `public` vytvárajte metódou `asset()`.

## Otázky a úlohy na precvičenie

1. Do menu v rozložení `root.layout.view.php` pridajte odkaz na akciu, ktorú ste vytvorili v kapitole
   [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md). Použite metódu `url()` a položku zvýraznite metódou `isCurrent()`.
2. Vytvorte v pohľade zoznam odkazov na akciu `greeting` z kapitoly [Spracovanie URL GET parametrov](08-Spracovanie-URL-GET-parametrov.md)
   s parametrami `name` = _Anna_, _Ján Novák_ a _Tom & Jerry_. Pozrite si vygenerované adresy v zdrojovom kóde stránky a overte, že akcia
   dostane presne zadané mená.
3. Pridajte do adresára `public/images` vlastný obrázok a zobrazte ho na stránke pomocou metódy `asset()`.
4. Vytvorte jednoduché stránkovanie: akcia prečíta parameter `page` (`$request->getInt('page', 1, min: 1)`) a pohľad zobrazí odkazy
   _Predchádzajúca_ a _Nasledujúca_ strana tak, aby sa zachovali ostatné parametre z adresy.
5. Vytvorte vyhľadávací formulár odosielaný metódou GET a overte, čo sa stane, ak do neho nepridáte skryté polia `c` a `a`.

## Pre pokročilých

### Absolútne adresy a hlavička Host

Protokol absolútnej adresy (`http` alebo `https`) zistí framework z aktuálnej požiadavky metódou `Request::isHttps()`. Názov servera však,
ak nie je nastavená premenná `APP_URL`, berie z hlavičky `Host`, ktorú posiela prehliadač – a útočník ju môže podvrhnúť. Ak by si napr.
vyžiadal obnovenie hesla obete s podvrhnutou hlavičkou `Host: utocnik.sk`, e-mail by obeti prišiel s odkazom na útočníkov server aj
s tajným kódom. Na verejnom serveri preto nastavte v súbore `.env` adresu aplikácie, framework ju potom použije namiesto hlavičky
(v `url()` aj v `asset()`):

```dotenv
APP_URL=https://server.sk/~student/projekt
```

Adresa je URL adresára, v ktorom je `index.php` (bez lomky na konci). Relatívnych adries (bez tretieho parametra) sa to netýka, hlavičku
`Host` nepoužívajú.
