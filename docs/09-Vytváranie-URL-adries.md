# Vytváranie URL adries

Každá webová aplikácia je pretkaná odkazmi: položky menu, tlačidlá _Upraviť_ a _Zmazať_ pri záznamoch, adresa, kam sa odošle formulár,
odkazy na obrázky a štýly. V predchádzajúcich kapitolách ste adresy písali ručne, napr. `?c=Home&a=myPage`. Pri pár stránkach to stačí, no
v reálnej aplikácii takýto prístup rýchlo prináša problémy. Framework preto ponúka nástroj, ktorý adresy zostaví za vás.

V tejto kapitole sa dozviete:

- prečo nie je vhodné písať URL adresy ručne,
- ako vytvoríte odkaz na akciu v pohľade aj v kontroléri pomocou metódy `url()`,
- ako k odkazu pridáte parametre a ako zachováte parametre aktuálnej stránky,
- ako správne odkazovať na obrázky, CSS a JavaScript metódou `asset()`.

## Prečo nepísať adresy ručne

V aplikácii často potrebujete vytvárať odkazy, ktoré napr. vytvárajú navigáciu v rámci aplikácie, alebo presmerujú používateľa na inú adresu. Adresu môžete
vytvoriť tak ako v predchádzajúcich príkladoch, poskladaním mena kontroléra a akcie, prípadne pripojením ďalších URL parametrov, ktoré sa majú pripojiť k
žiadosti používateľa. Existuje však jednoduchší a pohodlnejší spôsob vytvárania URL adries.

Ručne skladaná adresa, napr. `"?c=post&a=edit&id=" . $post->getId() . "&title=" . $title`, má niekoľko slabín:

- __Kódovanie hodnôt.__ Ak `$title` obsahuje medzeru, znak `&` alebo diakritiku, adresa sa pokazí, kým hodnotu nezakódujete funkciou
  `urlencode()`. Na to sa ľahko zabudne.
- __Preklepy.__ Reťazec sa nijako nekontroluje, chyba sa prejaví až po kliknutí na odkaz.
- __Údržba.__ Ak by sa zmenil formát adries (napr. názvy parametrov), museli by ste prehľadať a opraviť všetky pohľady.
- __Čitateľnosť.__ Spájanie reťazcov s bodkami a úvodzovkami vnútri HTML atribútu je neprehľadné.

Metóda `url()` všetky tieto problémy rieši na jednom mieste. Ide o bežný princíp, ktorý poznáte z programovania: __neopakuj sa__
(angl. _DRY – Don't Repeat Yourself_). Znalosť o tom, ako vyzerá adresa akcie, je v aplikácii uložená len raz – v triede `LinkGenerator`.

## Odkaz na akciu v pohľade

Chceli by ste napr. vytvoriť odkaz, ktorý používateľa po kliknutí vráti úvodnú stránku frameworku.

Pohľad môže obsahovať nasledovný HTML kód:

```php
<?php

/** @var \Framework\Support\LinkGenerator $link */
?>
<h1>
    Hello World!
</h1>
<a href="<?= $link->url("home.index") ?>">Návrat na hlavnú stránku</a>
```

> __Poznámka:__ Dokumentačný komentár `/** @var \Framework\Support\LinkGenerator $link */` slúži na to, aby vývojové prostredie nepovažovalo premennú `$link`
> za neznámu premennú a bolo schopné dopĺňať názvy jej metód a ich parametrov.

Premenná `$link` je automaticky dostupná v každom pohľade. Objekt `LinkGenerator` obsahuje metódu `url()`, ktorá za vás zostaví príslušnú URL adresu.
Parameter `$destination` tejto metódy má jednoduchú syntax. Napr. ak sa chcete dostať na akciu `index` kontroléra `Home`, stačí ako parameter poslať reťazec
`"home.index"`, kde časť pred bodkou zodpovedá názvu kontroléra a časť za bodkou zodpovedá názvu akcie. Výsledkom bude adresa `?c=home` (akcia `index` sa
v adrese neuvádza, pretože je predvolená). Ak reťazec neobsahuje bodku, považuje sa za názov akcie v aktuálnom kontroléri, napr. `$link->url("contact")`.

Ak by ste napr. potrebovali pridať k odkazu aj nejaké GET parametre, volanie metódy by vyzeralo:

```php
<a href="<?= $link->url("home.greeting", ["name" => "Patrik"]) ?>">Pozdrav Patrika</a>
```

Ak metóde `url()` pošlete namiesto reťazca len pole parametrov, vytvorí sa odkaz na aktuálnu akciu s danými parametrami, napr. `$link->url(["page" => 2])`.
Tretím parametrom (`$absolute`) si môžete vyžiadať absolútnu URL adresu (aj s protokolom a názvom servera) a štvrtým (`$appendParameters`) pripojiť
všetky GET parametre aktuálnej žiadosti.

Absolútnu adresu potrebujete tam, kde odkaz opúšťa kontext aktuálnej stránky, napríklad v e-maile s odkazom na obnovenie hesla alebo v odpovedi
Web API. Protokol (`http` alebo `https`) zistí framework z aktuálnej žiadosti metódou `Request::isHttps()`, takže na serveri s HTTPS vznikne
adresa začínajúca `https://`, napr. `$link->url('post.index', [], true)` vráti `https://server.sk/index.php?c=post`. To isté platí pre
absolútne adresy z metódy `asset()`.

> __Pozor!__ Názov servera v absolútnej adrese framework predvolene berie z hlavičky `Host`, ktorú posiela prehliadač – a útočník ju môže
> podvrhnúť. Ak by si napr. vyžiadal obnovenie hesla obete s podvrhnutou hlavičkou `Host: utocnik.sk`, e-mail by obeť poslal na útočníkov
> server aj s tajným kódom. Na verejnom serveri preto nastavte v súbore `.env` adresu aplikácie, framework ju potom použije namiesto hlavičky:
>
> ```dotenv
> APP_URL=https://server.sk/~student/projekt
> ```
>
> Adresa je URL adresára, v ktorom je `index.php` (bez lomky na konci).

### Čo presne metóda vráti

Pre lepšiu predstavu je tu niekoľko volaní a ich výsledkov (predpokladajme, že práve beží akcia `index` kontroléra `Post`):

| Volanie | Výsledok |
|---------|----------|
| `$link->url('home.index')` | `?c=home` |
| `$link->url('home.contact')` | `?c=home&a=contact` |
| `$link->url('edit', ['id' => 5])` | `?c=post&a=edit&id=5` |
| `$link->url('Post.detail', ['id' => 7])` | `?c=post&a=detail&id=7` |
| `$link->url(['page' => 2])` | `?c=post&page=2` |
| `$link->url('home.greeting', ['name' => 'Ján & syn'])` | `?c=home&a=greeting&name=J%C3%A1n+%26+syn` |
| `$link->url('home.index', [], true)` | `http://localhost/index.php?c=home` |

Všimnite si niekoľko vecí:

- Výsledkom je štandardne __relatívna__ adresa začínajúca znakom `?`. Prehliadač ju doplní k adrese aktuálnej stránky, a keďže všetky
  žiadosti spracúva jediný skript `public/index.php`, odkaz funguje odkiaľkoľvek.
- Názov kontroléra sa v adrese zapíše s malým začiatočným písmenom, akcia `index` sa vynecháva.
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

Parametre uvedené v druhom parametri majú prednosť pred parametrami aktuálnej žiadosti. Ak by aktuálna adresa už obsahovala `page=1`,
nahradí sa hodnotou `2`.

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

Takto sú vytvorené aj všetky odkazy na štýly, skripty a ikony v rozložení `App/Views/Layouts/root.layout.view.php`.

## URL adresy v kontroléri

Ak potrebujete vytvárať URL adresy v kontroléri, použijete rovnakú metódu `url()` triedy `LinkGenerator`. Pre uľahčenie práce vývojára, priamo v kontroléri
je dostupná pomocná metóda `url()` s rovnakými parametrami. Jej použitie si ukážeme v článku [Presmerovanie akcie](10-Presmerovanie-akcie.md).

```php
    public function save(Request $request): Response
    {
        // ... uloženie dát ...
        return $this->redirect($this->url('post.index'));
    }
```

Kompletný popis parametrov metódy `url()` je možné nájsť v __PHPDoc__ dokumentácii triedy `Framework\Support\LinkGenerator`.

## Adresa vo formulári

Metódu `url()` používate aj v atribúte `action` formulára, ktorý sa odosiela metódou POST:

```php
<form method="post" action="<?= $link->url('post.save') ?>">
    <?= $csrf->field() ?>
    ...
</form>
```

Každý formulár odosielaný metódou POST musí obsahovať CSRF token, ktorý vloží volanie `<?= $csrf->field() ?>`. Bez neho framework žiadosť
odmietne s chybou 403. Viac v kapitolách [Spracovanie formulárov](20-Spracovanie-formulárov.md) a [Bezpečnosť](27-Bezpečnosť.md).

Pri formulároch odosielaných metódou __GET__ (napr. vyhľadávanie) však pozor: prehliadač pri odoslaní __zahodí__ query string z atribútu
`action` a nahradí ho hodnotami polí formulára. Parametre `c` a `a` by sa tak stratili a formulár by skončil na úvodnej stránke. Kontrolér
a akciu preto pošlite ako skryté polia:

```php
<form method="get">
    <input type="hidden" name="c" value="post">
    <input type="hidden" name="a" value="search">
    <input type="search" name="q" value="<?= e($q ?? '') ?>">
    <button type="submit">Hľadať</button>
</form>
```

Viac o formulároch v kapitole [Spracovanie formulárov](20-Spracovanie-formulárov.md).

## Časté chyby

- __Preklep v názve akcie.__ Metóda `url()` nekontroluje, či kontrolér a akcia existujú. Odkaz `$link->url('post.edti')` sa vytvorí, ale
  po kliknutí skončí chybou 404.
- __Chýbajúca bodka.__ Volanie `$link->url('index')` v pohľade kontroléra `Post` vytvorí odkaz na `post.index`, nie na úvodnú stránku.
  Ak chcete odkaz na iný kontrolér, vždy uveďte aj jeho názov.
- __Pevná cesta k súboru.__ Zápis `src="/images/logo.png"` namiesto `$link->asset('images/logo.png')` funguje lokálne, ale po nasadení
  do podadresára servera prestane.
- __GET formulár s parametrami v `action`.__ Parametre z `action` sa pri metóde GET stratia, použite skryté polia.

## Zhrnutie

- URL adresy akcií vytvárajte metódou `url()` – v pohľade `$link->url(...)`, v kontroléri `$this->url(...)`.
- Cieľ zapisujete v tvare `'kontroler.akcia'`, bez bodky ide o akciu aktuálneho kontroléra, pole znamená aktuálnu akciu s parametrami.
- GET parametre pridáte druhým parametrom, hodnoty sa automaticky zakódujú.
- Tretí parameter vytvorí absolútnu adresu, štvrtý zachová parametre aktuálnej žiadosti.
- Odkazy na súbory v adresári `public` vytvárajte metódou `asset()`.

## Otázky a úlohy na precvičenie

1. Do menu v rozložení `root.layout.view.php` pridajte odkaz na akciu, ktorú ste vytvorili v kapitole
   [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md). Použite metódu `url()`.
2. Vytvorte v pohľade zoznam odkazov na akciu `greeting` s parametrami `name` = _Anna_, _Ján Novák_ a _Tom & Jerry_. Pozrite si
   vygenerované adresy v zdrojovom kóde stránky a overte, že akcia dostane presne zadané mená.
3. Pridajte do adresára `public/images` vlastný obrázok a zobrazte ho na stránke pomocou metódy `asset()`.
4. Vytvorte jednoduché stránkovanie: akcia prečíta parameter `page` a pohľad zobrazí odkazy _Predchádzajúca_ a _Nasledujúca_ strana tak,
   aby sa zachovali ostatné parametre z adresy.
5. Vytvorte vyhľadávací formulár odosielaný metódou GET a overte, čo sa stane, ak do neho nepridáte skryté polia `c` a `a`.
