# Tvorba zložitejších pohľadov

Doteraz vaše pohľady obsahovali len statický HTML kód a sem-tam vypísanú premennú. Skutočné stránky sú však dynamické: zoznam príspevkov má
toľko položiek, koľko je záznamov v databáze, tlačidlo _Upraviť_ sa zobrazí len autorovi, prázdny zoznam má namiesto tabuľky zobraziť
oznámenie. V tejto kapitole sa naučíte písať pohľady, ktoré sa prispôsobia dátam.

V tejto kapitole sa dozviete:

- ako v pohľade používať podmienky a cykly a prečo sa na to používa alternatívna syntax PHP,
- ako zobraziť zoznam modelov načítaných z databázy,
- ako zvoliť iný pohľad, než zodpovedá názvu akcie,
- ako rozdeliť pohľad na menšie opakovane použiteľné časti,
- čo do pohľadu patrí a čo už nie.

## PHP ako šablónovací jazyk

Mnohé frameworky majú na tvorbu pohľadov vlastný šablónovací jazyk (napr. Blade v Laraveli, Twig v Symfony). Vaííčko nič také nemá – pohľad
je obyčajný PHP súbor. PHP totiž vzniklo práve ako jazyk na vkladanie dynamických častí do HTML stránok, takže na jednoduché šablóny stačí.
Pre vás to znamená, že sa nemusíte učiť novú syntax, no zároveň je len na vás, aby ste do pohľadu nevkladali kód, ktorý tam nepatrí.

V pohľadoch je možné používať výrazy, podmienky, cykly, ako aj ostatné príkazy a funkcie PHP a kombinovať ich výsledok s HTML elementami.
Takisto je možné vkladať iné PHP súbory príkazom `require`. Pohľad však len __zobrazuje__: nepatrí doň aplikačná logika ani načítanie či
ukladanie dát (podrobne v časti [Čo do pohľadu patrí a čo nie](#čo-do-pohľadu-patrí-a-čo-nie)).

Napríklad chcete v pohľade vytvoriť neočíslovaný zoznam (HTML značka `<ul>`). Ak sa v zozname nebudú nachádzať žiadne dáta, chcete používateľovi zobraziť
správu, že zoznam je prázdny. Dáta pripravíte v kontroléri a pošlete do pohľadu, kde ich zobrazíte.

Akcia `list`, napr. umiestnená v kontroléri `HomeController`, bude vyzerať nasledovne:

```php
    public function list(Request $request): Response
    {
        return $this->html(
            [
                'list' => ['Peter', 'Zuzana', 'Ján', 'Eduard', 'Petra', 'Jozef', 'Adam', 'Zdena']
            ]
        );
    }
```

Príslušný pohľad `App/Views/Home/list.view.php`, ktorý vypíše zoznam, alebo správu, že zoznam je prázdny, vyzerá takto:

```php
<?php

/** @var array $list */
?>

<?php if (count($list) > 0) : ?>
    <ul>
        <?php foreach ($list as $item) : ?>
            <li><?= e($item) ?></li>
        <?php endforeach ?>
    </ul>
<?php else : ?>
    V zozname nie sú žiadne položky.
<?php endif ?>
```

Ak by bol zoznam prázdny, cyklus `foreach` sa nevykoná a vypíše sa len správa, že v zozname nie sú žiadne položky (stačí v metóde `list()` v kontroléri 
zmeniť príslušný riadok na `'list' => []`).

Všimnite si dvojbodku za príkazmi `if` a `foreach` a ukončenie `endif`/`endforeach` namiesto zložených zátvoriek. Ide o alternatívnu syntax PHP,
ktorú vysvetľuje nasledujúca časť.

### Alternatívna syntax riadiacich štruktúr

Porovnajte dva zápisy toho istého cyklu. Prvý používa klasické zložené zátvorky:

```php
<?php foreach ($list as $item) { ?>
    <li><?= e($item) ?></li>
<?php } ?>
```

Druhý používa alternatívnu syntax:

```php
<?php foreach ($list as $item) : ?>
    <li><?= e($item) ?></li>
<?php endforeach ?>
```

V krátkom príklade je rozdiel malý. V dlhom pohľade s viacerými vnorenými podmienkami a cyklami je však osamotená zátvorka `<?php } ?>`
veľmi nečitateľná – nie je jasné, či uzatvára `if`, `foreach` alebo niečo iné. Kľúčové slová `endif`, `endforeach`, `endfor` a `endwhile`
to povedia hneď. Alternatívna syntax existuje pre príkazy `if` (s `elseif` a `else`), `foreach`, `for`, `while` a `switch`.

Zápis `<?= výraz ?>` je skratka pre `<?php echo výraz; ?>`. V pohľadoch ho budete používať najčastejšie.

### Podmienené atribúty a triedy

Často potrebujete podľa dát zmeniť len časť značky, napr. zvýrazniť aktívnu položku alebo zaškrtnúť políčko. Na to sa hodí ternárny
operátor priamo v atribúte:

```php
<li class="list-group-item <?= $item === $selected ? 'active' : '' ?>"><?= e($item) ?></li>

<input type="checkbox" name="published" value="1" <?= $isPublished ? 'checked' : '' ?>>
```

### Cyklus s poradovým číslom

Ak potrebujete v cykle aj index prvku (napr. na očíslovanie riadkov tabuľky), použite zápis `foreach ($pole as $kluc => $hodnota)`:

```php
<table class="table">
    <?php foreach ($list as $i => $item) : ?>
        <tr>
            <td><?= $i + 1 ?>.</td>
            <td><?= e($item) ?></td>
        </tr>
    <?php endforeach ?>
</table>
```

## Použitie iného pohľadu

Ak nechcete použiť pohľad, ktorý zodpovedá názvu akcie, môžete jeho názov uviesť ako druhý parameter metódy `html()`. Pohľad sa hľadá v adresári
aktuálneho kontroléra, napr. nasledovné volanie v kontroléri `HomeController` použije pohľad `App/Views/Home/list.view.php`:

```php
return $this->html(['list' => []], 'list');
```

Názov pohľadu sa zadáva __bez prípony__ `.view.php`. Typickým príkladom je spoločný formulár pre pridanie aj úpravu záznamu. Akcie `add`
a `edit` kontroléra `PostController` sa líšia len tým, či do formulára pošlú nový alebo existujúci príspevok, a obe použijú ten istý pohľad
`App/Views/Post/form.view.php`:

```php
    public function add(Request $request): Response
    {
        return $this->html(['post' => new Post(), 'errors' => []], 'form');
    }

    public function edit(Request $request): Response
    {
        $post = Post::getOneOrFail($request->getInt('id', min: 1));           // neexistuje → 404
        $this->abortUnless($post->getUserId() === $this->user->getId());     // cudzí → 403
        return $this->html(['post' => $post, 'errors' => []], 'form');
    }
```

Pre túto kapitolu je podstatný len druhý parameter `'form'`. Model `Post` a jeho načítanie metódou `getOneOrFail()` vysvetľujú kapitoly
[Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md) a [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md), kontrolu autora
metódou `abortUnless()` kapitola [Autorizácia](26-Autorizácia.md). Celý kontrolér aj s pohľadom `form.view.php` vytvoríte v kapitole
[Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md).

### Pohľad iného kontroléra

Niekedy chcete použiť pohľad, ktorý patrí inému kontroléru. Napríklad nástenka (`DashboardController`) má umožniť upraviť príspevok
v rovnakom formulári, aký používa `PostController`. Vtedy zadajte názov pohľadu ako pole `[kontrolér, pohľad]`:

```php
    // v DashboardController – použije pohľad App/Views/Post/form.view.php
    return $this->html(['post' => $post, 'errors' => []], ['Post', 'form']);
```

Formulár však odosiela údaje na adresu, ktorú má zapísanú (`$link->url('post.save')`), teda do akcie kontroléra `PostController`.

Celý pohľad iného kontroléra sa takto dá použiť len vtedy, keď ho akcia zobrazuje ako hlavný obsah stránky. Ak chcete rovnakú __časť__
stránky (napr. kartu príspevku) použiť vo viacerých pohľadoch, presuňte ju do samostatného súboru a vložte ju príkazom `require`
(pozri nižšie).

## Zobrazenie zoznamu modelov

Najčastejšie budete v pohľade zobrazovať modely načítané z databázy. Model `Post` (príspevok s vlastnosťami `id`, `userId`, `title`, `text`,
`published` a `createdAt`) vysvetľuje kapitola [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md), tu stačí vedieť, že
`Post::getAll()` vráti pole objektov `Post` a každý z nich má _get_ metódy, napr. `getTitle()`. Akcia kontroléra `PostController`:

```php
    public function index(Request $request): Response
    {
        return $this->html(['posts' => Post::getAll(orderBy: '`createdAt` DESC')]);
    }
```

Pohľad `App/Views/Post/index.view.php`:

```php
<?php

/** @var \App\Models\Post[] $posts */
/** @var \Framework\Auth\AppUser $user */
/** @var \Framework\Support\LinkGenerator $link */
?>

<?php foreach ($posts as $post) : ?>
    <div class="card mb-2">
        <div class="card-body">
            <h5 class="card-title"><?= e($post->getTitle()) ?></h5>
            <?= e($post->getText()) ?>
            <?php if ($user->isLoggedIn() && $post->getUserId() === $user->getId()) : ?>
                <a href="<?= $link->url('post.edit', ['id' => $post->getId()]) ?>">Upraviť</a>
            <?php endif ?>
        </div>
    </div>
<?php endforeach ?>
```

Pohľad pracuje s objektmi modelu len cez ich _get_ metódy a vytvára z nich HTML. Neobsahuje žiadne SQL dopyty ani volania typu
`Post::getAll()` – zoznam už dostal hotový od kontroléra. Odkaz _Upraviť_ zobrazí len autorovi príspevku. To je však len pohodlie pre
používateľa: akcia `edit` musí autora overiť znova (pozri vyššie a kapitolu [Autorizácia](26-Autorizácia.md)).

V praxi chcete zobraziť aj stav, keď v databáze nie je žiadny záznam. Spojte preto zoznam s podmienkou z úvodu kapitoly:

```php
<?php if (empty($posts)) : ?>
    <div class="alert alert-info">Zatiaľ tu nie sú žiadne príspevky.</div>
<?php else : ?>
    <?php foreach ($posts as $post) : ?>
        ...
    <?php endforeach ?>
<?php endif ?>
```

## Opakovane použiteľné časti pohľadov

Ak sa rovnaká časť HTML kódu opakuje vo viacerých pohľadoch (napr. karta príspevku, stránkovanie, formulár), môžete ju presunúť do samostatného súboru
a vložiť ho príkazom `require`. Vložený súbor má prístup ku všetkým premenným pohľadu, ktorý ho vložil (aj k `$link`, `$user`, `$csrf`, `$flash` a `$view`). Súbory, ktoré nie sú
samostatnými pohľadmi, je vhodné pomenovať s podčiarnikom na začiatku, napr. `App/Views/Post/_card.php`:

```php
<?php

/** @var \App\Models\Post $post */
?>
<div class="card mb-2">
    <div class="card-body"><?= e($post->getText()) ?></div>
</div>
```

V pohľade ho potom použijete takto (premenná `$post` je v cykle nastavená na aktuálny príspevok):

```php
<?php foreach ($posts as $post) : ?>
    <?php require __DIR__ . '/_card.php' ?>
<?php endforeach ?>
```

Časti spoločné pre viacero kontrolérov môžete umiestniť napr. do adresára `App/Views/_Shared` a vložiť ich príkazom
`require __DIR__ . '/../_Shared/pagination.php'`.

Pri vkladaní častí pohľadu myslite na tieto pravidlá:

- Cestu vždy začínajte konštantou `__DIR__` (adresár aktuálneho súboru). Relatívne cesty bez nej PHP hľadá podľa zložitejších pravidiel,
  napr. cestu začínajúcu `../` vyhodnotí voči pracovnému adresáru, ktorým je adresár `public`, a súbor sa nenájde.
- Vložený súbor zdieľa premenné s pohľadom, ktorý ho vložil. To je pohodlné, ale aj nebezpečné: ak vo vloženom súbore priradíte hodnotu
  premennej, ktorá v pohľade už existuje (napr. `$post`), prepíšete ju aj v pohľade.
- Ak sa vložený súbor nenájde, `require` skončí chybou a framework zobrazí chybu 500. Príkaz `include` by v rovnakej situácii vyvolal len
  varovanie, ktoré však framework tiež premení na chybu – v pohľadoch preto medzi nimi nie je prakticky rozdiel.

## Formátovanie dát

Formátovanie údajov na zobrazenie je jediná logika, ktorá do pohľadu patrí. Napríklad:

```php
<?= date('j. n. Y', strtotime($post->getCreatedAt())) ?>     <!-- dátum z DB (2024-03-15 14:30:00) ako 15. 3. 2024 -->
<?= number_format($price, 2, ',', ' ') ?> €                      <!-- 1234.5 ako 1 234,50 € -->
<?= nl2br(e($post->getText())) ?>                           <!-- zachovanie zalomení riadkov z textového poľa -->
```

Vlastnosť `createdAt` modelu `Post` je reťazec v tvare, v akom ho vráti databáza (`2024-03-15 14:30:00`). Funkcia `strtotime()` ho prevedie
na časovú pečiatku a funkcia `date()` ju naformátuje podľa zadanej masky (`j` = deň, `n` = mesiac, `Y` = rok, `H:i` = hodiny a minúty).

Ak rovnaké formátovanie používate na viacerých miestach, vytvorte si pomocnú triedu (pozri [Štruktúra projektu a konvencie](03-Štruktúra-projektu-a-konvencie.md)).

> __Pozor!__ Všetky texty, ktoré pochádzajú od používateľa (aj tie uložené v databáze), vypisujte cez funkciu `e()`. Viac v kapitole
> [Bezpečnosť](27-Bezpečnosť.md).

## Čo do pohľadu patrí a čo nie

Hranica medzi „zobrazovacou“ a „aplikačnou“ logikou nie je vždy ostrá. Pomôže vám nasledujúci prehľad:

| Do pohľadu patrí | Do pohľadu nepatrí (patrí do kontroléra alebo modelu) |
|------------------|--------------------------------------------------------|
| cyklus cez zoznam a vypísanie položiek | načítanie záznamov z databázy |
| podmienka „ak je zoznam prázdny, zobraz hlášku“ | rozhodnutie, ktoré záznamy používateľ smie vidieť |
| podmienka „tlačidlo zobraz len prihlásenému“ (`$user->isLoggedIn()`) | kontrola oprávnení pri vykonaní akcie (pozri [Autorizácia](26-Autorizácia.md)) |
| formátovanie dátumu, čísla, meny | výpočty, napr. súčet objednávky s DPH |
| ošetrenie výpisu funkciou `e()` | čítanie parametrov požiadavky (`$_GET`, `$_POST`) |
| vloženie spoločnej časti príkazom `require` | ukladanie a mazanie dát |

> __Pozor!__ Ak skrytie tlačidla v pohľade je jediná ochrana akcie, aplikácia nie je bezpečná. Používateľ môže adresu akcie zadať priamo.
> Skrytie tlačidla je len pohodlie pre používateľa, skutočnú kontrolu musí urobiť kontrolér.

## Časté chyby

- __Chýbajúci `endif` alebo `endforeach`.__ PHP ohlási chybu _syntax error, unexpected end of file_ a zobrazí sa chyba 500. Pri alternatívnej
  syntaxi vždy skontrolujte, že každý `if :` má svoj `endif` a každý `foreach :` svoj `endforeach`.
- __Zabudnutá dvojbodka__ za podmienkou alebo cyklom (`<?php foreach ($list as $item) ?>`). PHP potom považuje za telo cyklu len nasledujúci
  príkaz a výsledok je nečakaný, alebo vznikne syntaktická chyba pri `endforeach`.
- __Výpis bez `e()`.__ Aj v cykloch a vložených častiach ošetrujte každý text, ktorý pochádza od používateľa.
- __Volanie databázy v pohľade.__ Funguje, ale porušuje MVC a typicky vedie k problému „N+1 dopytov“, keď sa v cykle pre každý riadok
  pošle ďalší SQL dopyt.
- __Kolízia premenných vo vloženej časti.__ Premenná z vloženého súboru prepíše premennú pohľadu s rovnakým názvom.

## Zhrnutie

- Pohľad je obyčajný PHP súbor, v ktorom môžete používať podmienky, cykly a funkcie PHP.
- Pre čitateľnosť používajte alternatívnu syntax (`if :` … `endif`, `foreach :` … `endforeach`) a skrátený výpis `<?= ... ?>`.
- Iný pohľad zvolíte druhým parametrom metódy `html()`, napr. `$this->html($data, 'form')`, pohľad iného kontroléra poľom
  `$this->html($data, ['Post', 'form'])`.
- Opakujúce sa časti presuňte do samostatných súborov a vkladajte ich príkazom `require __DIR__ . '/...'`.
- V pohľade je len zobrazovacia logika – dáta pripravuje kontrolér.

## Otázky a úlohy na precvičenie

1. Upravte pohľad `list.view.php` tak, aby zoznam zobrazil ako tabuľku s poradovým číslom a menom. Pre prázdny zoznam zobrazte
   Bootstrap upozornenie (`alert`).
2. Pošlite do pohľadu okrem zoznamu aj meno `$selected` a položku s týmto menom zvýraznite triedou `active`.
3. Pošlite do pohľadu pole produktov, kde každý produkt je asociatívne pole s kľúčmi `name` a `price`. Zobrazte ich v tabuľke s cenou
   naformátovanou na dve desatinné miesta a na konci vypíšte celkový súčet. Rozhodnite, či sa má súčet vypočítať v kontroléri alebo v pohľade.
4. Presuňte zobrazenie jedného produktu do samostatného súboru `_product.php` a vložte ho v cykle príkazom `require`.
5. Vytvorte v kontroléri `HomeController` akcie `add` a `edit`, ktoré použijú spoločný pohľad `App/Views/Home/form.view.php`. Akcia `edit`
   prečíta parameter `id` metódou `getInt()` a pošle ho do pohľadu, akcia `add` pošle `'id' => null`. Pohľad podľa toho zobrazí nadpis
   „Nový záznam“ alebo „Úprava záznamu“ a rovnaký text nastaví ako titulok stránky metódou `$view->setTitle()` (pozri
   [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md)).
