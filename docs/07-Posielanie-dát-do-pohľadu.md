# Posielanie dát do pohľadu

Stránka z predchádzajúcej kapitoly vypisovala stále rovnaký text. Skutočné aplikácie však zobrazujú __dáta__: meno prihláseného používateľa,
zoznam príspevkov z databázy, výsledok výpočtu, chybové hlášky formulára. Tieto dáta získava a pripravuje kontrolér, no zobrazuje ich pohľad.
Potrebujete teda mechanizmus, ako ich z kontroléra do pohľadu __odovzdať__.

V tejto kapitole sa dozviete:

- ako poslať do pohľadu jednu aj viac hodnôt vrátane objektov,
- ako framework dáta v pohľade sprístupní a prečo sú v ňom dostupné ako samostatné premenné,
- ktoré názvy sú rezervované pre framework,
- ako si zjednodušiť zápis funkciou `compact()`,
- prečo musíte každú vypisovanú hodnotu ošetriť funkciou `e()`.

## Rozdelenie úloh medzi kontrolér a pohľad

Architektúra MVC (pozri [Architektúra frameworku](04-Architektúra-frameworku.md)) presne určuje, kto čo robí:

- __Kontrolér__ rozhoduje, _aké_ dáta sa zobrazia. Prečíta parametre požiadavky, načíta modely z databázy, vykoná výpočty a výsledok pripraví.
- __Pohľad__ rozhoduje, _ako_ sa dáta zobrazia. Dostane hotové hodnoty a vloží ich do HTML kódu.

Pohľad si preto dáta sám nezháňa (nečíta parametre požiadavky, nevolá databázu), ale dostane ich od kontroléra. Vďaka tomu môžete napríklad
zmeniť vzhľad stránky bez zásahu do logiky, alebo naopak zmeniť spôsob získania dát bez toho, aby ste museli upravovať HTML kód.

Celý tento proces si ukážeme na príklade:

1. V súbore `App/Controllers/HomeController.php` vytvorte novú akciu `hello()`. Dáta, ktoré bude pohľad potrebovať, pošleme do pohľadu
   prostredníctvom parametra metódy `html()`:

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

2. Vytvorte súbor pohľadu `App/Views/Home/hello.view.php`. Každý prvok poslaného poľa je v ňom dostupný ako samostatná premenná, ktorej názov
   zodpovedá kľúču v poli. V našom prípade teda premenná `$name`, ktorú viete bežným spôsobom v pohľade použiť:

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

> __Poznámka:__ Dokumentačný komentár `/** @var string $name */` nie je nevyhnutný, ale vývojové prostredie vďaka nemu vie, že premenná `$name`
> existuje a akého je typu. Nepodčiarkne ju ako neznámu a ponúkne vám dopĺňanie kódu.

3. Nakoniec spustite akciu zadaním URL adresy [http://localhost/?c=home&a=hello](http://localhost/?c=home&a=hello).

### Premenné, ktoré pripravuje framework

Okrem vašich dát v pohľade vždy nájdete päť premenných, ktoré pripravil framework:

| Premenná | Trieda | Na čo slúži |
|----------|--------|-------------|
| `$user` | `Framework\Auth\AppUser` | Informácie o používateľovi, napr. `$user->isLoggedIn()` alebo `$user->getName()` (pozri [Autentifikácia](25-Autentifikácia.md)). |
| `$link` | `Framework\Support\LinkGenerator` | Vytváranie URL adries a odkazov na súbory (pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md)). |
| `$csrf` | `Framework\Http\Csrf` | CSRF token do formulárov odosielaných metódou POST: `<?= $csrf->field() ?>` (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md)). |
| `$flash` | `Framework\Http\Flash` | Jednorazové správy pre používateľa uložené pred presmerovaním metódou `$this->flash()` (pozri [Session a cookies](22-Session-a-cookies.md)). Zobrazuje ich rozloženie stránky. |
| `$view` | `Framework\Support\View` | Výber rozloženia stránky (`$view->setLayout('auth')`) a nastavenie titulku stránky (`$view->setTitle('Kontakt')`), pozri [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md). |

Názvy `user`, `link`, `csrf`, `flash`, `view`, `contentHTML` a `this` sú preto __rezervované__ (zoznam je v konštante
`ViewResponse::RESERVED_NAMES`). Ak do pohľadu pošlete dáta s niektorým z nich, framework skončí chybou `LogicException`:

```php
// CHYBA: 'user' je rezervovaný názov
return $this->html(['user' => $author]);
```

```
The data for the view Home/hello use the reserved name(s) "user" (the framework provides $user, $link, $csrf, $flash, $view,
$contentHTML, $this to every view). Rename them, e.g. ['profile' => $user] instead of ['user' => $user].
```

Chyba vám chráni pred nenápadnou chybou: keby framework vaše dáta potichu nahradil prihláseným používateľom, stránka s profilom iného
používateľa by zobrazovala vás. Dáta stačí pomenovať inak, napr. `'profile'`:

```php
return $this->html(['profile' => $author]);   // v pohľade: $profile->getLogin()
```

## Ako framework dáta do pohľadu dostane

Možno vás prekvapilo, že v pohľade píšete `$name`, hoci ste v kontroléri žiadnu premennú `$name` nevytvorili – poslali ste len pole
s kľúčom `'name'`. Za touto „mágiou“ je niekoľko jednoduchých krokov, ktoré vykoná trieda `ViewResponse` pri odosielaní odpovede:

1. Skontroluje, či vaše dáta nepoužívajú rezervovaný názov, a pridá k nim premenné `$user`, `$link`, `$csrf`, `$flash` a `$view`.
2. Súbor pohľadu vloží príkazom `require` vo vnútri samostatnej funkcie. V nej najskôr zavolá PHP funkciu
   [extract()](https://www.php.net/manual/en/function.extract.php), ktorá z každého prvku poľa vytvorí lokálnu premennú:
   z `['name' => 'Patrik']` vznikne `$name = 'Patrik'`.
3. Výstup pohľadu (hotový HTML fragment) zachytí a vloží ho do rozloženia stránky ako premennú `$contentHTML`. Celú stránku pošle prehliadaču.

Z tohto postupu vyplýva niekoľko dôležitých dôsledkov:

- Pohľad __vidí len svoje dáta a premenné frameworku__. Nevidí premenné kontroléra (ak máte v akcii premennú `$posts` a nepošlete ju
  v poli, v pohľade neexistuje), nevidí `$this` ani interné premenné frameworku. Jediný „most“ medzi kontrolérom a pohľadom je pole
  odovzdané metóde `html()`.
- Kľúče poľa musia byť __platné názvy premenných__ PHP. Prvok s kľúčom `'first-name'` alebo s číselným kľúčom (napr. pri zápise
  `$this->html(['Peter', 'Jana'])`) sa do premennej neprevedie a v pohľade ho nenájdete. Používajte kľúče v tvare _camelCase_, napr. `'firstName'`.
- Pohľad sa vykoná až pri odosielaní odpovede, teda __po skončení akcie__. Do pohľadu preto posielajte hotové hodnoty.
- Ak súbor pohľadu neexistuje, framework skončí chybou `The view file ... was not found. Check the name of the directory and the file,
  including the letter case`. Na Linuxe (aj v Docker kontajneri) záleží na veľkosti písmen: `App/Views/Post` a `App/Views/post` sú dva rôzne
  adresáre.

Celý životný cyklus požiadavky (od URL adresy po odoslanie odpovede) popisuje kapitola [Architektúra frameworku](04-Architektúra-frameworku.md).

## Posielanie viacerých hodnôt a objektov

Do pohľadu môžete poslať ľubovoľný počet hodnôt ľubovoľného typu: čísla, reťazce, polia, ale aj objekty, napr. modely načítané z databázy. Každý
prvok poľa bude v pohľade dostupný ako samostatná premenná:

```php
    public function detail(Request $request): Response
    {
        $post = Post::getOneOrFail($request->getInt('id', min: 1));

        return $this->html([
            'post' => $post,
            'isMine' => $post->getUserId() === $this->user->getId(),
        ]);
    }
```

> __Poznámka:__ Príklad trochu predbieha. Riadok s `getOneOrFail()` načíta príspevok s číslom z URL adresy (`?c=post&a=detail&id=5`), a ak
> neexistuje, skončí chybou 404. Parametre URL vysvetľuje kapitola [Spracovanie URL GET parametrov](08-Spracovanie-URL-GET-parametrov.md),
> model `Post` kapitola [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md) a `$this->user` kapitola [Autentifikácia](25-Autentifikácia.md).
> Teraz si všimnite len to, že do pohľadu ide pole s dvoma prvkami.

Hodnota `isMine` je `true`, ak je prihlásený používateľ autorom príspevku. Pohľad podľa nej zobrazí odkaz na úpravu. Skrytie odkazu je však
len pohodlie pre používateľa, nie ochrana: akcia `edit` musí vlastníka skontrolovať znova (pozri [Autorizácia](26-Autorizácia.md)).

V pohľade sú potom dostupné premenné `$post` a `$isMine`. Pri objektoch v pohľade volajte ich _get_ metódy:

```php
<?php

/** @var \App\Models\Post $post */
/** @var bool $isMine */
/** @var \Framework\Support\LinkGenerator $link */
?>

<h1><?= e($post->getTitle()) ?></h1>
<p><?= e($post->getText()) ?></p>
<?php if ($isMine) : ?>
    <a href="<?= $link->url('post.edit', ['id' => $post->getId()]) ?>">Upraviť</a>
<?php endif ?>
```

### Funkcia compact()

Často sa stáva, že hodnoty, ktoré chcete poslať do pohľadu, už máte v kontroléri uložené v premenných, a v pohľade ich chcete použiť pod rovnakými
názvami. Namiesto ručného vytvárania poľa `['post' => $post, 'isMine' => $isMine]` môžete použiť PHP funkciu
[compact()](https://www.php.net/manual/en/function.compact.php). Funkcia dostane __názvy__ premenných (ako reťazce, bez znaku `$`) a vytvorí z nich
asociatívne pole, v ktorom sú kľúčmi názvy premenných a hodnotami ich obsah:

```php
    public function detail(Request $request): Response
    {
        $post = Post::getOneOrFail($request->getInt('id', min: 1));
        $isMine = $post->getUserId() === $this->user->getId();

        return $this->html(compact('post', 'isMine'));
        // rovnaké ako: return $this->html(['post' => $post, 'isMine' => $isMine]);
    }
```

> __Pozor!__ Názvy premenných v `compact()` píšte bez znaku `$` a presne tak, ako sa premenné volajú. Ak premenná s daným názvom neexistuje (napr.
> preklep `compact('post', 'isMien')`), PHP vypíše varovanie, ktoré framework zmení na chybu _500_. Premenná musí existovať aj vtedy, ak je
> definovaná len v niektorej vetve podmienky, preto ju na začiatku akcie inicializujte, napr. `$errors = [];`.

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

Funkcia hodnotu najskôr prevedie na reťazec (`(string)`): `null` vypíše ako prázdny reťazec, čísla ako text, `true` ako `1` a `false` ako prázdny
reťazec. Nie je preto potrebné písať napr. `e($title ?? '')`.

Funkciu `e()` použite pri výpise:

* __textu medzi značkami__: `<p><?= e($post->getText()) ?></p>`,
* __hodnoty atribútu__ (vždy v úvodzovkách): `<input type="text" name="title" value="<?= e($title) ?>">`,
* __obsahu značky `<textarea>`__: `<textarea name="text"><?= e($text) ?></textarea>`.

Ak chcete zachovať zalomenia riadkov z viacriadkového textu, najskôr text ošetrite a až potom zalomenia nahraďte značkou `<br>`:
`<?= nl2br(e($post->getText())) ?>`.

> __Pozor!__ Používajte `e()` pri každom výpise dát, ktoré pochádzajú od používateľa, a to aj vtedy, ak sú uložené v databáze. Najjednoduchšie je
> zvyknúť si ošetrovať všetky vypisované hodnoty. Výnimkou je HTML kód, ktorý zámerne vytvorila aplikácia (napr. premenná `$contentHTML`
> v rozložení) a URL adresy vytvorené metódami `$link->url()` a `$link->asset()`.

> __Pozor!__ Funkcia `e()` je určená pre jednu hodnotu, nie pre pole ani pre objekt. Pole (`e($tags)`) skončí chybou 500 _Array to string
> conversion_, objekt (`e($post)`) chybou _Object of class App\Models\Post could not be converted to string_. Pole vypíšte cyklom
> (pozri [Tvorba zložitejších pohľadov](11-Tvorba-zložitejších-pohľadov.md)), pri objekte vypíšte konkrétnu vlastnosť, napr. `e($post->getTitle())`.

> __Poznámka:__ Funkcia `e()` interne volá PHP funkciu [htmlspecialchars()](https://www.php.net/manual/en/function.htmlspecialchars.php) s kódovaním
> UTF-8 a ošetrením oboch typov úvodzoviek. Situácie, v ktorých `e()` nestačí (napr. URL adresa zadaná používateľom alebo dáta vkladané do
> JavaScriptu), popisuje kapitola [Bezpečnosť](27-Bezpečnosť.md).

## Časté chyby

- __Nepreposlaná premenná.__ Pohľad použije premennú `$posts`, ktorú kontrolér do poľa nezaradil. PHP vypíše varovanie _Undefined variable
  $posts_, ktoré framework zmení na chybu 500. Ak hodnota niekedy nemá zmysel, pošlite ju vždy a v prázdnom prípade s hodnotou `null`
  (takto to robí akcia `login` v `AuthController`: posiela `'message' => $message`, ktorá je `null`, kým prihlásenie nezlyhá, a pohľad
  `App/Views/Auth/login.view.php` testuje `$message !== null`).
- __Rezervovaný názov.__ `$this->html(['user' => $u])` skončí chybou `LogicException`. Pomenujte dáta inak, napr. `'profile'`.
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
- Každý prvok poľa je v pohľade dostupný ako samostatná premenná s názvom podľa kľúča. Pohľad nevidí nič iné než tieto dáta a premenné frameworku.
- V každom pohľade sú navyše dostupné premenné `$user`, `$link`, `$csrf`, `$flash` a `$view`. Názvy `user`, `link`, `csrf`, `flash`, `view`,
  `contentHTML` a `this` sú rezervované, ich použitie pre vlastné dáta je chyba.
- Funkcia `compact()` vytvorí pole z existujúcich premenných a skráti zápis.
- Každú vypisovanú hodnotu ošetrite funkciou `e()`, chránite sa tým pred útokom XSS. Funkcia je určená pre jednu hodnotu, nie pre pole či objekt.

## Otázky a úlohy na precvičenie

1. Upravte akciu `hello` tak, aby do pohľadu poslala aj aktuálny dátum a čas (funkcia `date()`) a pohľad ich zobrazil pod pozdravom.
2. Pošlite do pohľadu pole troch obľúbených predmetov a vypíšte ho ako zoznam `<ul>`. Ako to urobiť cyklom, sa dozviete v kapitole
   [Tvorba zložitejších pohľadov](11-Tvorba-zložitejších-pohľadov.md). Čo sa stane, ak celé pole vypíšete funkciou `e()`?
3. Prepíšte akciu z úlohy 1 tak, aby používala funkciu `compact()`.
4. Pošlite do pohľadu hodnotu `<b>tučný text</b>` a vypíšte ju raz s funkciou `e()` a raz bez nej. Porovnajte výsledok v prehliadači aj
   v zdrojovom kóde stránky (`Ctrl+U`).
5. Pošlite do pohľadu dáta s kľúčom `'user'`. Akou chybou skončí stránka? Premenujte kľúč tak, aby stránka fungovala.
6. Prečo pohľad nemôže použiť premennú, ktorú ste v akcii vytvorili, ale neposlali ste ju v poli metódy `html()`? Môže pohľad použiť `$this`?
