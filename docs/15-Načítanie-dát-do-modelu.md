# Načítanie dát do modelu

Jednou z hlavných úloh frameworku je odbremeniť vývojárov od rutinnej práce. Pripojenie k databáze, vykonanie SQL príkazu, prenesenie výsledku
do objektov – to sú činnosti, ktoré sa neustále opakujú a vyžadujú množstvo rovnakého kódu. Dobrý framework ich zakrýva svojimi metódami.

V tejto kapitole sa dozviete:

- ako načítať všetky záznamy, záznamy vyhovujúce podmienke a jeden konkrétny záznam,
- čo urobiť, keď záznam neexistuje,
- aký SQL dopyt framework v skutočnosti zostaví,
- ako dáta zoradiť, spočítať a rozdeliť na strany (stránkovanie),
- ako načítať súvisiace záznamy z iných tabuliek,
- na aké chyby si dať pri čítaní dát pozor.

Vo všetkých príkladoch predpokladáme model `Post` a tabuľku `posts` so stĺpcami `id`, `userId`, `title`, `text`, `published` a `createdAt`
z kapitoly [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md).

## Ako by to vyzeralo bez frameworku

Aby ste ocenili, čo framework robí za vás, pozrite sa najskôr, ako by vyzeralo načítanie všetkých príspevkov len pomocou PDO:

```php
$pdo = new PDO('mysql:dbname=vaiicko_db;host=db', 'vaiicko_user', 'dtb456');
$stmt = $pdo->prepare('SELECT `id`, `userId`, `title`, `text`, `published`, `createdAt` FROM `posts`');
$stmt->execute();
$posts = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $post = new Post();
    $post->setTitle($row['title']);
    $post->setText($row['text']);
    // ... a tak ďalej pre každý stĺpec (id a createdAt by navyše potrebovali set metódy)
    $posts[] = $post;
}
```

Takýto kód by ste museli písať pre každú tabuľku a pri každej zmene stĺpcov upravovať. Vo Vaííčku to isté urobí jediný riadok.

## Načítanie všetkých záznamov: getAll()

Ak chcete prečítať dáta z DB tabuľky, stačí jediný príkaz:

```php
$posts = Post::getAll();
```

Nemusíte sa pripájať k DB serveru ani zostavovať SQL príkaz. Framework vráti pole inštancií triedy `Post`, jednu pre každý riadok tabuľky. Ak
v tabuľke nie sú žiadne dáta, vráti prázdne pole. Metóda je statická, pretože ešte nemáte žiadnu inštanciu – voláte ju na triede modelu a tá
„vie“, s ktorou tabuľkou pracuje.

Typické použitie je poslať dáta do pohľadu:

```php
    public function index(Request $request): Response
    {
        return $this->html(['posts' => Post::getAll(orderBy: '`createdAt` DESC')]);
    }
```

```php
<?php /** @var \App\Models\Post[] $posts */ ?>

<?php foreach ($posts as $post) : ?>
    <h2><?= e($post->getTitle()) ?></h2>
    <p><?= e($post->getText()) ?></p>
<?php endforeach ?>
```

> __Pozor!__ Dáta načítané z databázy framework vloží do vlastností modelu priamo, ich _set_ metódy sa __nevolajú__. Kontrola alebo úprava
> hodnoty v _set_ metóde sa pri načítaní nevykoná.

### Čo sa deje pod kapotou

Metóda `getAll()` zostaví z informácií o modeli príkaz `SELECT`. Názov tabuľky odvodí z názvu triedy, zoznam stĺpcov zistí z databázy
(príkazom `DESCRIBE`, raz za požiadavku) a stĺpce vymenuje explicitne. Pre volanie `Post::getAll()` vznikne dopyt:

```sql
SELECT `id`, `userId`, `title`, `text`, `published`, `createdAt` FROM `posts`
```

Ak chcete vidieť dopyty, ktoré framework skutočne posiela databáze, zapnite ich výpis podľa kapitoly
[Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md).

## Podmienka WHERE s parametrami

Nie vždy chcete z DB načítať všetky záznamy. Podmienku uvediete ako prvé dva parametre metódy `getAll()`: text podmienky `WHERE` (bez slova
`WHERE`) so zástupnými znakmi `?` namiesto hodnôt a pole hodnôt. Hodnoty v poli musia byť v rovnakom poradí ako znaky `?`:

```php
$posts = Post::getAll('`userId` = ? AND `published` = ?', [$userId, true]);
$posts = Post::getAll('`createdAt` >= ?', ['2026-01-01']);
```

Framework z prvého volania zostaví dopyt `` SELECT ... FROM `posts` WHERE `userId` = ? AND `published` = ? `` a hodnoty odovzdá oddelene od
textu podmienky. PDO ich pred vykonaním správne ošetrí a dosadí, takže hodnota nikdy nezmení význam podmienky. Ak podmienke nevyhovuje žiadny
záznam, volanie vráti prázdne pole.

Vyhľadávanie podľa textu z vyhľadávacieho formulára (parameter `q` v URL adrese) – znaky `%` patria do hodnoty, nie do textu podmienky:

```php
$q = trim($request->getString('q'));
$posts = Post::getAll('`title` LIKE ? OR `text` LIKE ?', ['%' . $q . '%', '%' . $q . '%']);
```

> __Pozor!__ Hodnoty od používateľa (z formulára, z URL adresy) __nikdy__ nevkladajte priamo do textu podmienky, napr.
> `` Post::getAll("`title` LIKE '%" . $q . "%'") ``. Takýto kód je zraniteľný útokom __SQL injection__ – používateľ môže zadať text, ktorý
> zmení význam celého príkazu. Vždy použite znak `?` a hodnotu pošlite v poli parametrov. Viac v kapitole [Bezpečnosť](27-Bezpečnosť.md).

Názvy tabuliek a stĺpcov uzatvárajte do spätných apostrofov \`. Vyhnete sa tým kolízii s vyhradenými slovami jazyka SQL (napr. stĺpec `order`
alebo `key`).

## Zoradenie: orderBy

Dáta nechajte zoradiť databázu – je to rýchlejšie ako triedenie v PHP. Zoradenie zadáte parametrom `orderBy`:

```php
$posts = Post::getAll(orderBy: '`createdAt` DESC');
$posts = Post::getAll('`userId` = ?', [$userId], orderBy: '`published` DESC, `id` DESC');
```

Smer zoradenia je súčasťou parametra (`ASC` – vzostupne, predvolené, alebo `DESC` – zostupne). Zoradiť je možné aj podľa viacerých stĺpcov
oddelených čiarkou, `RAND()` vráti záznamy v náhodnom poradí.

> __Pomenované argumenty.__ Zápis `orderBy: '...'` využíva _pomenované argumenty_ (angl. _named arguments_) jazyka PHP. Metóda `getAll()` má
> parametre v poradí `$whereClause`, `$whereParams`, `$orderBy`, `$limit`, `$offset`. Bez pomenovaných argumentov by ste museli napísať
> ``Post::getAll(null, [], '`createdAt` DESC')``. S nimi uvediete len tie parametre, ktoré potrebujete.

Zoradenie sa na rozdiel od hodnôt v podmienke nedá poslať ako parameter `?`, preto framework hodnotu `orderBy` kontroluje sám. Povolí len názvy
stĺpcov tabuľky, každý voliteľne s `ASC` alebo `DESC`, a `RAND()`. Čokoľvek iné skončí výnimkou _Invalid orderBy ..._ so zoznamom stĺpcov
tabuľky. Ak si spôsob zoradenia vyberá používateľ (napr. v URL adrese `?c=post&sort=newest`), neposielajte jeho vstup priamo, ale preložte
ho podľa zoznamu povolených hodnôt. Používateľ tak nevidí názvy stĺpcov databázy a nemôže zoradiť podľa stĺpca, ktorý nemá vidieť:

```php
$allowed = ['newest' => '`createdAt` DESC', 'oldest' => '`createdAt` ASC', 'title' => '`title` ASC'];
$orderBy = $allowed[$request->getString('sort')] ?? '`createdAt` DESC';
$posts = Post::getAll(orderBy: $orderBy);
```

## Počet záznamov: getCount()

Ak potrebujete zistiť len počet záznamov (napr. „Máte 3 nezverejnené príspevky“ alebo počet strán), nenačítavajte všetky dáta. Metóda
`getCount()` prijíma rovnakú podmienku ako `getAll()` a vykoná dopyt `SELECT COUNT(*)`:

```php
$drafts = Post::getCount('`userId` = ? AND `published` = ?', [$userId, false]);
```

## Stránkovanie

Dlhý zoznam sa zobrazuje po stranách. Metóda `getAll()` má na to parametre `limit` (koľko záznamov vrátiť) a `offset` (koľko záznamov
preskočiť), napr. tretia strana po 10 príspevkoch je `limit: 10, offset: 20`. Výpočet strán za vás urobí trieda `Framework\Support\Paginator`:

```php
new Paginator(int $total, int $perPage, ?int $page = 1)
```

| Metóda | Vráti |
|---|---|
| `page()` | aktuálnu stranu (od 1); strana mimo rozsahu sa posunie na najbližšiu existujúcu |
| `pageCount()` | počet strán (aspoň 1, aj pre prázdny zoznam) |
| `total()` | počet všetkých záznamov |
| `limit()`, `offset()` | hodnoty pre parametre `limit` a `offset` metódy `getAll()` |
| `hasPrevious()`, `hasNext()` | či existuje predchádzajúca, resp. nasledujúca strana |
| `pages(int $around = 2)` | čísla strán na zobrazenie v navigácii: aktuálna a najviac `$around` strán na každú stranu, napr. `[3, 4, 5, 6, 7]` |

Paginator žiadne dáta nenačítava, len počíta. Akcia so stránkovaným zoznamom príspevkov (číslo strany príde v URL adrese, napr. `?c=post&page=2`):

```php
use App\Models\Post;
use Framework\Support\Paginator;

// ...

    public function index(Request $request): Response
    {
        $paginator = new Paginator(Post::getCount(), 10, $request->getInt('page', 1, min: 1));
        $posts = Post::getAll(orderBy: '`createdAt` DESC, `id` DESC',
            limit: $paginator->limit(), offset: $paginator->offset());

        return $this->html(['posts' => $posts, 'paginator' => $paginator]);
    }
```

Pohľad vypíše príspevky a pod nimi navigáciu (štýly `pagination` sú z Bootstrapu):

```php
<?php

/** @var \App\Models\Post[] $posts */
/** @var \Framework\Support\Paginator $paginator */
/** @var \Framework\Support\LinkGenerator $link */
?>

<?php foreach ($posts as $post) : ?>
    <h2><?= e($post->getTitle()) ?></h2>
<?php endforeach ?>

<?php if ($paginator->pageCount() > 1) : ?>
    <nav aria-label="Stránkovanie">
        <ul class="pagination">
            <?php if ($paginator->hasPrevious()) : ?>
                <li class="page-item">
                    <a class="page-link" href="<?= $link->url('post.index', ['page' => $paginator->page() - 1]) ?>">Predchádzajúca</a>
                </li>
            <?php endif ?>
            <?php foreach ($paginator->pages() as $page) : ?>
                <li class="page-item <?= $page === $paginator->page() ? 'active' : '' ?>">
                    <a class="page-link" href="<?= $link->url('post.index', ['page' => $page]) ?>"><?= $page ?></a>
                </li>
            <?php endforeach ?>
            <?php if ($paginator->hasNext()) : ?>
                <li class="page-item">
                    <a class="page-link" href="<?= $link->url('post.index', ['page' => $paginator->page() + 1]) ?>">Nasledujúca</a>
                </li>
            <?php endif ?>
        </ul>
    </nav>
<?php endif ?>
```

Všimnite si, ako sa s číslom strany od používateľa zaobchádza. Metóda `getInt('page', 1, min: 1)` vráti `1`, ak parameter chýba, a hodnotu,
ktorá nie je celé číslo od 1 (napr. `page=abc` alebo `page=-5`), odmietne chybou 400. Príliš veľké číslo (napr. `page=99`) posunie
`Paginator` na poslednú stranu.

> __Pozor!__ Pri stránkovaní vždy uveďte zoradenie (`orderBy`), ideálne s jednoznačným stĺpcom na konci (napr. `` `id` DESC ``). Bez `ORDER BY`
> databáza nezaručuje poradie riadkov a ten istý záznam by sa mohol zobraziť na dvoch stranách. Ak zoznam filtrujete, použite rovnakú podmienku
> v `getCount()` aj v `getAll()`.

## Načítanie jedného záznamu: getOne() a getOneOrFail()

Ak potrebujete práve jeden záznam podľa primárneho kľúča, použite metódu `getOne()`. Vráti inštanciu modelu, alebo `null`, ak záznam
neexistuje (aj keď je `$id` `null`):

```php
$post = Post::getOne($id);
if ($post === null) {
    // záznam neexistuje
}
```

V akciách kontroléra je identifikátor takmer vždy od používateľa (z URL adresy alebo formulára) a neexistujúci záznam znamená chybu 404.
Pre tento prípad je pohodlnejšia metóda `getOneOrFail()`, ktorá namiesto `null` vyhodí výnimku `Framework\Core\ModelNotFoundException`.
Framework ju (ak ju akcia nezachytí) premení na chybovú stránku __404__:

```php
    public function detail(Request $request): Response
    {
        $post = Post::getOneOrFail($request->getInt('id', min: 1));   // neexistuje alebo chýba id → 404
        return $this->html(['post' => $post]);
    }
```

Ak parameter `id` v URL adrese chýba, `getInt()` vráti `null` a `getOneOrFail(null)` skončí tiež chybou 404. Model pritom o HTTP nič nevie –
výnimka hovorí len „záznam neexistuje“, chybový kód 404 z nej urobí až framework (pozri [Ošetrovanie chýb](23-Ošetrovanie-chýb.md)).

> __Existencia nestačí.__ To, že záznam existuje, ešte neznamená, že ho smie používateľ meniť alebo mazať. Kontrolu vlastníka záznamu nájdete
> v kapitolách [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md) a [Autorizácia](26-Autorizácia.md).

Ak potrebujete jeden záznam podľa iného stĺpca ako primárneho kľúča (napr. používateľa podľa loginu), použite `getAll()` s podmienkou a vezmite
prvý prvok výsledku (alebo `null`, ak je pole prázdne):

```php
$user = User::getAll('`login` = ?', [$login])[0] ?? null;
```

## Načítanie súvisiacich záznamov

Ak sú modely prepojené cudzím kľúčom pomenovaným podľa konvencie (`userId`, `categoryId`), framework vie načítať súvisiace záznamy bez
písania SQL. V príkladoch používame tabuľku `posts` so stĺpcom `userId` (autor, model `User`) a pre ilustráciu aj tabuľku `categories` (model
`Category`) so stĺpcom `posts.categoryId`:

```php
$post = Post::getOneOrFail($id);
$author = $post->getOneRelated(User::class);          // používateľ, na ktorého odkazuje posts.userId (alebo null)

$user = User::getOneOrFail($userId);
$posts = $user->getAllRelated(Post::class);           // všetky príspevky, ktorých posts.userId odkazuje na tohto používateľa
```

Rozdiel medzi oboma metódami zodpovedá smeru väzby:

| Metóda | Smer väzby | Vracia | Príklad |
|---|---|---|---|
| `getOneRelated()` | Tento model obsahuje cudzí kľúč (strana „N“ väzby 1:N). | jeden model alebo `null` | príspevok → jeho autor |
| `getAllRelated()` | Iný model obsahuje cudzí kľúč na tento model (strana „1“). | pole modelov (aj prázdne) | používateľ → jeho príspevky, kategória → jej príspevky |

Názov stĺpca s cudzím kľúčom sa odvodí z názvu modelu: pri `getOneRelated(User::class)` je to `userId`, pri `$user->getAllRelated(Post::class)`
tiež `userId` (odvodený od triedy, na ktorej metódu voláte). Ak sa stĺpec volá inak, uveďte ho ako druhý parameter, napr.
`$post->getOneRelated(User::class, 'authorId')`.

Metóda `getAllRelated()` prijíma aj doplňujúcu podmienku a jej parametre. Zoradenie ani `limit` však neprijíma:

```php
$published = $user->getAllRelated(Post::class, where: '`published` = ?', whereParams: [true]);
$drafts = $user->getAllRelated(Post::class, where: '`published` = ?', whereParams: [false]);
```

V doplňujúcej podmienke používajte zástupné znaky `?`, nie pomenované parametre (`:nazov`), pretože framework k nej pripája vlastné parametre `?`.

Súvisiace záznamy je možné načítať len pre modely, ktoré boli načítané z DB (`getAll()`, `getOne()`, `getOneOrFail()`). Pri modeli vytvorenom
príkazom `new` framework vyhodí výnimku _Related retrieval requires the entity to be hydrated from the database..._

Súvisiace záznamy môžete pokojne načítavať aj v cykle pre každý model zo zoznamu, napr. autora pri každom príspevku. Framework ich načíta
efektívne, pre celý zoznam naraz (podrobnosti v časti [Pre pokročilých](#pre-pokročilých)):

```php
<?php foreach ($posts as $post) : ?>
    <h2><?= e($post->getTitle()) ?></h2>
    <p>Autor: <?= e($post->getOneRelated(User::class)?->getLogin()) ?></p>
<?php endforeach ?>
```

## Časté chyby

- __Volanie metódy na `null`.__ `Post::getOne($id)->getTitle()` skončí chybou _Call to a member function getTitle() on null_, ak záznam
  neexistuje. V akciách používajte `getOneOrFail()`, inde výsledok `getOne()` skontrolujte.
- __Hodnota vložená priamo do podmienky.__ Spájanie reťazcov namiesto parametrov `?` otvára dvere útoku SQL injection.
- __Nesprávny počet parametrov.__ Ak počet znakov `?` nesedí s počtom hodnôt v poli, PDO vyhodí výnimku _SQLSTATE[HY093]: Invalid parameter number_.
- __Slovo `WHERE` v podmienke.__ Framework ho pridáva sám, zápis `getAll('WHERE id > ?', ...)` vytvorí neplatný dopyt.
- __Stránkovanie bez zoradenia.__ Bez `orderBy` sa záznamy na stranách môžu opakovať alebo chýbať.
- __Triedenie a filtrovanie v PHP.__ Načítať celú tabuľku a potom ju filtrovať cyklom alebo triediť funkciou `usort()` je zbytočne pomalé.
  Nechajte túto prácu na databázu (`WHERE`, `ORDER BY`, `limit`).

## Zhrnutie

- `Model::getAll()` vráti pole modelov; voliteľne s podmienkou a parametrami, zoradením (`orderBy`), `limit` a `offset`.
- `Model::getCount()` vráti počet záznamov, `Model::getOne($id)` jeden model alebo `null`.
- `Model::getOneOrFail($id)` vráti model, alebo vyhodí `ModelNotFoundException`, z ktorej framework urobí chybu 404.
- Hodnoty do podmienok posielajte vždy ako parametre (`?`), `orderBy` zo vstupu používateľa vyberte zo zoznamu povolených hodnôt.
- Stránkovanie vypočíta `Framework\Support\Paginator`.
- Súvisiace záznamy načítate metódami `getOneRelated()` a `getAllRelated()`.

## Otázky a úlohy na precvičenie

1. Napíšte volanie, ktoré načíta 5 najnovších zverejnených príspevkov, ktorých nadpis obsahuje slovo „Vaííčko“. Aký SQL dopyt framework
   zostaví? Overte si to zapnutím ladenia SQL dopytov.
2. Doplňte do zoznamu príspevkov vyhľadávací formulár (metóda _GET_, pole `q`) a zobrazte len príspevky, ktorých nadpis alebo text obsahuje
   zadaný reťazec. Ako zapíšete podmienku `LIKE`, aby bola bezpečná?
3. Implementujte stránkovanie podľa príkladu v tejto kapitole. Spojte ho s vyhľadávaním z úlohy 2 tak, aby odkazy na strany zachovali hľadaný
   text (tip: pridajte `q` do parametrov `$link->url()`).
4. Pridajte do zoznamu možnosť zoradenia (`?c=post&sort=oldest`) podľa zoznamu povolených hodnôt. Čo sa stane, ak do URL adresy zadáte
   neznámu hodnotu?
5. Vytvorte akciu `detail`, ktorá zobrazí jeden príspevok aj s loginom autora. Čo uvidíte, keď do URL adresy zadáte neexistujúce `id`, a čo,
   keď zadáte `id=abc`?

## Pre pokročilých

### Problém N+1 a ako ho framework rieši

Predstavte si zoznam 50 príspevkov, pri každom chcete zobraziť meno autora. Naivná implementácia by pre každý príspevok poslala samostatný dopyt
na autora – spolu 1 dopyt na príspevky + 50 dopytov na autorov. Tento jav sa nazýva __problém N+1 dopytov__ a pri väčších dátach výrazne spomaľuje
aplikáciu.

Vaííčko si preto pamätá, ktoré modely boli načítané spoločne jedným volaním `getAll()` (trieda `Framework\DB\ResultSet`). Keď pri prvom z nich
zavoláte `getOneRelated(User::class)`, framework zistí hodnoty `userId` __všetkých__ príspevkov v skupine a načíta všetkých autorov jedným
dopytom s podmienkou `IN (...)`. Ďalšie volania pri ostatných príspevkoch už len vyberú autora z pamäte:

```mermaid
sequenceDiagram
    participant K as Kontrolér / pohľad
    participant P as Post (skupina z getAll)
    participant D as Databáza
    K->>P: Post::getAll()
    P->>D: SELECT ... FROM posts
    D-->>P: 50 príspevkov
    K->>P: 1. príspevok: getOneRelated(User::class)
    P->>D: SELECT ... FROM users WHERE id IN (?, ?, ...)
    D-->>P: všetci autori naraz
    K->>P: 2. až 50. príspevok: getOneRelated(User::class)
    P-->>K: autori z pamäte, bez ďalšieho dopytu
```

Spolu teda vzniknú len dva dopyty bez ohľadu na počet príspevkov. Rovnako funguje aj `getAllRelated()`: výsledok si pamätá zvlášť pre každú
kombináciu modelu, stĺpca a doplňujúcej podmienky, takže volania s rôznymi podmienkami vracajú správne (rôzne) výsledky. Pri modeli
načítanom metódou `getOne()` tvorí skupinu len tento jeden model.
