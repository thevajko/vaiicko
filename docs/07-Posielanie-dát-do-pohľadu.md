# Posielanie dát do pohľadu

Stránka z predchádzajúcej kapitoly vypisovala stále rovnaký text. Skutočné aplikácie však zobrazujú __dáta__: meno prihláseného používateľa,
zoznam príspevkov z databázy, výsledok výpočtu, chybové hlášky formulára. Tieto dáta získava a pripravuje kontrolér, no zobrazuje ich pohľad.
Potrebujete teda mechanizmus, ako ich z kontroléra do pohľadu __odovzdať__.

V tejto kapitole sa dozviete:

- ako poslať do pohľadu jednu aj viac hodnôt vrátane objektov,
- ako framework dáta v pohľade sprístupní a prečo sú v ňom dostupné ako samostatné premenné,
- ako si zjednodušiť zápis funkciou `compact()`,
- prečo musíte každú vypisovanú hodnotu ošetriť funkciou `e()`.

## Rozdelenie úloh medzi kontrolér a pohľad

Architektúra MVC (pozri [Architektúra frameworku](04-Architektúra-frameworku.md)) presne určuje, kto čo robí:

- __Kontrolér__ rozhoduje, _aké_ dáta sa zobrazia. Prečíta parametre žiadosti, načíta modely z databázy, vykoná výpočty a výsledok pripraví.
- __Pohľad__ rozhoduje, _ako_ sa dáta zobrazia. Dostane hotové hodnoty a vloží ich do HTML kódu.

Pohľad si preto dáta sám nezháňa (nečíta parametre žiadosti, nevolá databázu), ale dostane ich od kontroléra. Vďaka tomu môžete napríklad
zmeniť vzhľad stránky bez zásahu do logiky, alebo naopak zmeniť spôsob získania dát bez toho, aby ste museli upravovať HTML kód.

Celý tento proces si ukážeme na príklade:

1. Vytvorte novú metódu v triede kontroléra, napr. v súbore `App/Controllers/HomeController.php`, vytvorte metódu `hello()`. Dáta, ktoré bude pohľad potrebovať,
   do pohľadu pošleme prostredníctvom parametra metódy `html()`. Metóda bude vyzerať:

```php
    public function hello(Request $request): Response
    {
        return $this->html(
            [
                'name' => 'Patrik'
            ]
        );
    }
```

V tomto príklade posielame do pohľadu asociatívne pole s kľúčom `name` a hodnotou `Patrik`.

2. V súbore pohľadu `hello.view.php` je každý prvok poslaného poľa dostupný ako samostatná premenná, ktorej názov zodpovedá kľúču v poli. V našom prípade
   teda premenná `$name`, ktorú viete bežným spôsobom v pohľade použiť:

```php
<?php

/** @var string $name */
?>

<div>
    Ahoj, <?= e($name) ?>
</div>
```

Funkcia `e()` hodnotu bezpečne ošetrí pred vypísaním do HTML. Prečo je to dôležité, sa dozviete nižšie v časti
[Bezpečný výpis dát funkciou e()](#bezpečný-výpis-dát-funkciou-e).

> __Poznámka:__ Všimnite si dokumentačný komentár `/** @var string $name */`, ktorý nie je nevyhnutne nutné v súbore používať, na druhej strane jeho použitím sa
> vyhneme podčiarknutiu premennej `$name` v niektorých vývojových prostrediach, keďže premenná je v danom súbore neznáma.

> __Pozor!__ V každom pohľade sú automaticky dostupné premenné `$user`, `$link`, `$csrf`, `$flash` a `$view`. Ak do pohľadu pošlete dáta s rovnakým kľúčom
> (napr. `'user'`), framework ich ignoruje. Pre vlastné dáta preto tieto názvy nepoužívajte.

Okrem vašich dát teda v pohľade vždy nájdete päť premenných, ktoré pripravil framework:

| Premenná | Trieda | Na čo slúži |
|----------|--------|-------------|
| `$user` | `Framework\Auth\AppUser` | Informácie o používateľovi, napr. `$user->isLoggedIn()` alebo `$user->getName()` (pozri [Autentifikácia](25-Autentifikácia.md)). |
| `$link` | `Framework\Support\LinkGenerator` | Vytváranie URL adries a odkazov na súbory (pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md)). |
| `$csrf` | `Framework\Http\Csrf` | CSRF token do formulárov odosielaných metódou POST: `<?= $csrf->field() ?>` (pozri [Bezpečnosť](27-Bezpečnosť.md)). |
| `$flash` | `Framework\Http\Flash` | Jednorazové správy pre používateľa uložené pred presmerovaním metódou `$this->flash()` (pozri [Session a cookies](22-Session-a-cookies.md#oznámenia-po-presmerovaní-flash-správy)). Zobrazuje ich rozloženie stránky. |
| `$view` | `Framework\Support\View` | Nastavenie rozloženia stránky metódou `setLayout()` (pozri [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md)). |

3. Nakoniec stačí spustiť akciu zadaním URL adresy: [http://localhost/?a=hello](http://localhost/?a=hello).

## Ako framework dáta do pohľadu dostane

Možno vás prekvapilo, že v pohľade píšete `$name`, hoci ste v kontroléri žiadnu premennú `$name` nevytvorili – poslali ste len pole
s kľúčom `'name'`. Za touto „mágiou“ je niekoľko jednoduchých krokov, ktoré vykoná trieda `ViewResponse` pri odosielaní odpovede:

1. K vašim dátam pridá premenné `$user`, `$link`, `$csrf`, `$flash` a `$view`.
2. Zavolá PHP funkciu [extract()](https://www.php.net/manual/en/function.extract.php), ktorá z každého prvku poľa vytvorí lokálnu premennú:
   z `['name' => 'Patrik']` vznikne `$name = 'Patrik'`.
3. Zapne zachytávanie výstupu (`ob_start()`) a súbor pohľadu vloží príkazom `require`. Pohľad sa vykoná v rovnakom rozsahu platnosti
   (_scope_), v ktorom vznikli premenné z bodu 2, preto ich v ňom vidíte.
4. Zachytený výstup (hotový HTML fragment) vloží do rozloženia stránky a pošle prehliadaču.

Z tohto postupu vyplýva niekoľko dôležitých dôsledkov:

- Pohľad __nevidí premenné kontroléra__. Ak máte v akcii premennú `$posts` a nepošlete ju v poli, v pohľade neexistuje. Kontrolér a pohľad
  sú oddelené a jediný „most“ medzi nimi je pole odovzdané metóde `html()`.
- Kľúče poľa musia byť __platné názvy premenných__ PHP. Prvok s kľúčom `'first-name'` alebo s číselným kľúčom (napr. pri zápise
  `$this->html(['Peter', 'Jana'])`) sa do premennej neprevedie a v pohľade ho nenájdete. Používajte kľúče v tvare _camelCase_, napr. `'firstName'`.
- Pohľad sa vykoná až pri odosielaní odpovede, teda __po skončení akcie__. Do pohľadu preto posielajte hotové hodnoty, nie „sľub“, že si ich
  pohľad niekde zistí.

## Posielanie viacerých hodnôt a objektov

Do pohľadu môžete poslať ľubovoľný počet hodnôt ľubovoľného typu: čísla, reťazce, polia, ale aj objekty, napr. modely načítané z databázy. Každý
prvok poľa bude v pohľade dostupný ako samostatná premenná:

```php
    public function detail(Request $request): Response
    {
        $post = Post::getOne($request->getInt('id', min: 1));
        if ($post === null) {
            throw new HttpException(404);
        }

        return $this->html([
            'post' => $post,
            'comments' => $post->getAllRelated(Comment::class),
            'canEdit' => $this->user->isLoggedIn(),
        ]);
    }
```

> __Poznámka:__ Príklad trochu predbieha: načítanie modelov z databázy (`Post::getOne()`, `getAllRelated()`) vysvetľujú kapitoly
> [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md) a [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md), metódu `getInt()`
> kapitola [Spracovanie URL GET parametrov](08-Spracovanie-URL-GET-parametrov.md), výnimku `HttpException` kapitola
> [Ošetrovanie chýb](23-Ošetrovanie-chýb.md) a `$this->user` kapitola [Autentifikácia](25-Autentifikácia.md). Teraz si všimnite len to, že do
> pohľadu ide pole s tromi prvkami. Kontrolér by na začiatku súboru potreboval `use App\Models\Post;`, `use App\Models\Comment;`
> a `use Framework\Http\HttpException;`.

V pohľade sú potom dostupné premenné `$post`, `$comments` a `$canEdit`. Pri objektoch v pohľade volajte ich _get_ metódy:

```php
<?php

/** @var \App\Models\Post $post */
/** @var \App\Models\Comment[] $comments */
/** @var bool $canEdit */
?>

<p><?= e($post->getText()) ?></p>
<p>Počet komentárov: <?= count($comments) ?></p>
```

### Funkcia compact()

Často sa stáva, že hodnoty, ktoré chcete poslať do pohľadu, už máte v kontroléri uložené v premenných, a v pohľade ich chcete použiť pod rovnakými
názvami. Namiesto ručného vytvárania poľa `['post' => $post, 'comments' => $comments]` môžete použiť PHP funkciu
[compact()](https://www.php.net/manual/en/function.compact.php). Funkcia dostane __názvy__ premenných (ako reťazce, bez znaku `$`) a vytvorí z nich
asociatívne pole, v ktorom sú kľúčmi názvy premenných a hodnotami ich obsah:

```php
    public function detail(Request $request): Response
    {
        $post = Post::getOne($request->getInt('id', min: 1));
        if ($post === null) {
            throw new HttpException(404);
        }
        $comments = $post->getAllRelated(Comment::class);

        return $this->html(compact('post', 'comments'));
        // rovnaké ako: return $this->html(['post' => $post, 'comments' => $comments]);
    }
```

Funkciu `compact()` používa aj vzorový kontrolér `AuthController` frameworku: `return $this->html(compact("message"));`.

> __Pozor!__ Názvy premenných v `compact()` píšte bez znaku `$` a presne tak, ako sa premenné volajú. Ak premenná s daným názvom neexistuje (napr.
> preklep `compact('post', 'coments')`), PHP vypíše varovanie, ktoré framework zmení na chybu _500_. Premenná musí existovať aj vtedy, ak je
> definovaná len v niektorej vetve podmienky, preto ju na začiatku akcie inicializujte, napr. `$errors = [];`.

> __Poznámka:__ Opačnou funkciou ku `compact()` je funkcia `extract()`, ktorá z prvkov poľa vytvorí premenné. Práve tú používa framework, keď
> sprístupňuje dáta v pohľade, preto je každý prvok poľa v pohľade samostatnou premennou.

## Bezpečný výpis dát funkciou e()

Ak by ste v pohľade vypísali hodnotu priamo (`<?= $name ?>`) a obsahovala by text, ktorý zadal používateľ, mohol by do stránky vložiť vlastný HTML kód
alebo JavaScript. Ak by napr. parameter `name` mal hodnotu `<script>alert('XSS')</script>`, prehliadač by skript spustil. Tento útok sa nazýva
_XSS_ (_Cross-Site Scripting_).

Preto framework poskytuje funkciu `e()`, ktorá je dostupná v každom pohľade (aj v rozloženiach a v celej aplikácii). Funkcia nahradí znaky so
špeciálnym významom v HTML ich HTML entitami, takže ich prehliadač zobrazí ako obyčajný text:

| Znak | Nahradí sa |
|---|---|
| `<` | `&lt;` |
| `>` | `&gt;` |
| `&` | `&amp;` |
| `"` | `&quot;` |
| `'` | `&apos;` |

Hodnotu `null` funkcia vypíše ako prázdny reťazec a čísla prevedie na text, nie je preto potrebné písať napr. `e($title ?? '')`.

Funkciu `e()` použite pri výpise:

* __textu medzi značkami__: `<p><?= e($post->getText()) ?></p>`,
* __hodnoty atribútu__ (vždy v úvodzovkách): `<input type="text" name="title" value="<?= e($title) ?>">`,
* __obsahu značky `<textarea>`__: `<textarea name="text"><?= e($text) ?></textarea>`.

Ak chcete zachovať zalomenia riadkov z viacriadkového textu, najskôr text ošetrite a až potom zalomenia nahraďte značkou `<br>`:
`<?= nl2br(e($post->getText())) ?>`.

> __Pozor!__ Používajte `e()` pri každom výpise dát, ktoré pochádzajú od používateľa, a to aj vtedy, ak sú uložené v databáze. Najjednoduchšie je
> zvyknúť si ošetrovať všetky vypisované hodnoty. Výnimkou je HTML kód, ktorý zámerne vytvorila aplikácia (napr. premenná `$contentHTML`
> v rozložení) a URL adresy vytvorené metódami `$link->url()` a `$link->asset()`.

> __Poznámka:__ Funkcia `e()` interne volá PHP funkciu [htmlspecialchars()](https://www.php.net/manual/en/function.htmlspecialchars.php) s kódovaním
> UTF-8 a ošetrením oboch typov úvodzoviek. Situácie, v ktorých `e()` nestačí (napr. URL adresa zadaná používateľom), sú popísané v článku
> [Bezpečnosť](27-Bezpečnosť.md).

## Časté chyby

- __Nepreposlaná premenná.__ Pohľad použije premennú `$posts`, ktorú kontrolér do poľa nezaradil. PHP vypíše varovanie _Undefined variable
  $posts_, ktoré framework zmení na chybu 500. Ak má byť hodnota voliteľná, použite v pohľade operátor `??`, napr.
  `<?= e($message ?? '') ?>` (takto to robí aj pohľad `App/Views/Auth/login.view.php`).
- __Preklep v kľúči.__ Kontrolér pošle `'post'`, pohľad používa `$posts`. Dokumentačné komentáre `/** @var ... */` pomôžu vývojovému
  prostrediu takúto chybu odhaliť.
- __Zabudnuté `e()`.__ Stránka funguje, kým niekto nezadá text so znakmi `<` alebo `"`. Potom sa rozbije HTML kód alebo vznikne bezpečnostná
  diera XSS.
- __Dvojité ošetrenie.__ Hodnotu ošetrite raz, tesne pred výpisom. Ak ju ošetríte už v kontroléri a potom ešte raz v pohľade, používateľ uvidí
  namiesto úvodzoviek text `&quot;`.
- __Logika v pohľade.__ Načítanie dát z databázy v pohľade (napr. `Post::getAll()`) síce funguje, ale porušuje rozdelenie úloh MVC. Dáta patria
  do kontroléra, pohľad ich len zobrazí.

## Zhrnutie

- Dáta posielate do pohľadu ako asociatívne pole v prvom parametri metódy `html()`.
- Každý prvok poľa je v pohľade dostupný ako samostatná premenná s názvom podľa kľúča. Framework na to používa funkciu `extract()`.
- V každom pohľade sú navyše dostupné premenné `$user`, `$link`, `$csrf`, `$flash` a `$view`. Tieto názvy pre vlastné dáta nepoužívajte.
- Funkcia `compact()` vytvorí pole z existujúcich premenných a skráti zápis.
- Každú vypisovanú hodnotu ošetrite funkciou `e()`, chránite sa tým pred útokom XSS.

## Otázky a úlohy na precvičenie

1. Upravte akciu `hello` tak, aby do pohľadu poslala aj aktuálny dátum a čas (funkcia `date()`) a pohľad ich zobrazil pod pozdravom.
2. Pošlite do pohľadu pole troch obľúbených predmetov a vypíšte ho ako zoznam `<ul>`. Ako to urobiť cyklom, sa dozviete v kapitole
   [Tvorba zložitejších pohľadov](11-Tvorba-zložitejších-pohľadov.md).
3. Prepíšte akciu z úlohy 1 tak, aby používala funkciu `compact()`.
4. Pošlite do pohľadu hodnotu `<b>tučný text</b>` a vypíšte ju raz s funkciou `e()` a raz bez nej. Porovnajte výsledok v prehliadači aj
   v zdrojovom kóde stránky (`Ctrl+U`).
5. Čo sa stane, ak do pohľadu pošlete dáta s kľúčom `'link'`? Overte to a vysvetlite prečo.
6. Prečo pohľad nemôže použiť premennú, ktorú ste v akcii vytvorili, ale neposlali ste ju v poli metódy `html()`?
