# Načítanie dát do modelu

Jednou z hlavných úloh frameworku je odbremeniť vývojárov od rutinnej práce. Pripojenie k databáze, vykonanie SQL príkazu, mapovanie dát do dátových
tried, prípadne uloženie alebo mazanie dát do/z databázy a odpojenie od databázy – to sú činnosti, ktoré sa neustále opakujú a vyžadujú množstvo
kódu, ktorý sa opakuje. Dobrý framework zvyčajne riešenie týchto opakujúcich sa programátorských úloh zakrýva svojimi metódami.

V tejto kapitole sa dozviete:

- ako načítať všetky záznamy, záznamy vyhovujúce podmienke a jeden konkrétny záznam,
- aký SQL dopyt framework v skutočnosti zostaví,
- ako dáta zoradiť, obmedziť ich počet a vytvoriť stránkovanie,
- ako načítať súvisiace záznamy z iných tabuliek a prečo to framework robí efektívne,
- na aké chyby si dať pri čítaní dát pozor.

Vo všetkých príkladoch predpokladáme, že máte vytvorený model `Post` a v DB existuje tabuľka `posts` so stĺpcami `id` (primárny kľúč) a `text`
(pozri [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md)).

## Ako by to vyzeralo bez frameworku

Aby ste ocenili, čo framework robí za vás, pozrite sa najskôr, ako by vyzeralo načítanie všetkých príspevkov len pomocou PDO:

```php
$pdo = new PDO('mysql:dbname=vaiicko_db;host=db', 'vaiicko_user', 'dtb456');
$stmt = $pdo->prepare('SELECT id, text FROM posts');
$stmt->execute();
$posts = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $post = new Post();
    $post->setId($row['id']); // model by navyše potreboval aj metódu setId()
    $post->setText($row['text']);
    $posts[] = $post;
}
```

Takýto kód by ste museli písať pre každú tabuľku a pri každej zmene stĺpcov upravovať. Vo Vaííčku to isté urobí jediný riadok.

## Načítanie všetkých dát z DB tabuľky

Ak chcete v našom frameworku prečítať dáta z DB a vložiť ich do dátových objektov, stačí vykonať jediný príkaz:

```php
$posts = Post::getAll();
```

Ako ste si mohli všimnúť, nie je nutné explicitne sa pripájať k DB serveru, ani zostavovať SQL príkaz. O to všetko sa postará framework, navyše
výsledok sa priamo vloží do poľa inštancií triedy `Post`, ktoré vytvorí. Ak v DB tabuľke nie sú žiadne dáta, volanie metódy vráti prázdne pole.
Metóda je statická, pretože ešte nemáte žiadnu inštanciu – voláte ju na triede modelu a tá „vie“, s ktorou tabuľkou pracuje.

> __Pozor!__ Dáta načítané z databázy framework vloží do atribútov inštancií príslušných modelov priamo. Nevolajú sa ich _set_ metódy! Toto platí
> pre metódu `Model::getAll()`, aj pre metódu `Model::getOne()`.

Vývojár sa potom môže sústrediť na vytváranie aplikačnej logiky, ktorá sa má s načítanými dátami vykonať, napr. v tomto najjednoduchšom prípade dáta
poslať do pohľadu:

```php
    public function index(Request $request): Response
    {
        return $this->html(['posts' => Post::getAll()]);
    }
```

```php
<?php /** @var \App\Models\Post[] $posts */ ?>

<?php foreach ($posts as $post) : ?>
    <p><?= e($post->getText()) ?></p>
<?php endforeach ?>
```

### Čo sa deje pod kapotou

Metóda `getAll()` zostaví z informácií o modeli príkaz `SELECT`. Názov tabuľky odvodí z názvu triedy, zoznam stĺpcov zistí z databázy
(príkazom `DESCRIBE`) a stĺpce vymenuje explicitne. Pre volanie `Post::getAll()` vznikne dopyt:

```sql
SELECT id, text FROM `posts`
```

Príkaz potom pripraví a vykoná cez PDO a výsledok načíta v režime `PDO::FETCH_CLASS`, v ktorom PDO pre každý riadok vytvorí inštanciu modelu
a stĺpce priradí do rovnomenných atribútov. Ak chcete vidieť dopyty, ktoré framework skutočne posiela databáze, zapnite ich výpis podľa kapitoly
[Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md).

## Načítanie dát z DB tabuľky na základe podmienky

Nie vždy chcete z DB načítať všetky záznamy, ale chcete ich obmedziť na základe nejakých kritérií. Tieto kritériá sa v jazyku SQL zapisujú
prostredníctvom klauzuly `WHERE`. V našom frameworku podmienku uvediete ako dva parametre metódy `getAll()`. Prvý parameter je text podmienky
`WHERE` (bez slova `WHERE`) spolu s parametrami podmienky zastúpenými znakom `?` a ďalší parameter je pole hodnôt parametrov podmienky, podobne ako
pri metóde `PDO::prepare()` z rozšírenia PDO. Jedna podmienka môže obsahovať viacero častí, napr. pospájaných logickými operátormi, a takisto môže
obsahovať viacero parametrov. Viac informácií nájdete v PHP dokumentácii metódy [`PDO::prepare()`](https://www.php.net/manual/en/pdo.prepare.php).

```php
$posts = Post::getAll('`text` LIKE ?', ['A%']);
```

Toto volanie vráti pole inštancií modelu zodpovedajúcich danej podmienke. Ak žiadne dáta v DB nevyhovujú podmienke, volanie vráti prázdne pole.
Framework z neho zostaví dopyt `` SELECT id, text FROM `posts` WHERE `text` LIKE ? `` a hodnotu `'A%'` pošle databáze oddelene.

Podmienka s viacerými parametrami – hodnoty v poli musia byť v rovnakom poradí ako znaky `?`:

```php
$posts = Post::getAll('`userId` = ? AND `createdAt` >= ?', [$userId, '2025-01-01']);
```

> __Pozor!__ Hodnoty od používateľa (z formulára, z URL adresy) __nikdy__ nevkladajte priamo do textu podmienky, napr.
> `` Post::getAll("`text` LIKE '" . $request->value('q') . "%'") ``. Takýto kód je zraniteľný útokom __SQL injection__ – používateľ môže zadať
> text, ktorý zmení význam celého príkazu. Vždy použite znak `?` a hodnotu pošlite v poli parametrov. Viac v kapitole [Bezpečnosť](27-Bezpečnosť.md).

> __Poznámka:__ Je dobrou praxou názvy tabuliek a stĺpcov uzatvárať do spätných apostrofov \`, vyhnete sa tým kolízii s vyhradenými kľúčovými slovami
> v jazyku SQL (napr. stĺpec s názvom `order` alebo `key`).

## Zoradenie dát

Dáta je možné z DB vrátiť usporiadané tak, ako potrebujete. Je zbytočné dáta triediť pomocou jazyka PHP, pretože databázy majú oveľa efektívnejšie
metódy (indexy) na zoraďovanie dát, dokonca aj podľa viacerých kritérií súčasne. Špecifikácia zoraďovania sa stanoví nasledovne:

```php
$posts = Post::getAll(orderBy: '`text` desc');
```

Volanie tejto metódy vráti pole modelov usporiadané podľa textu zostupne. Smer zoradenia je súčasťou parametra (`asc` alebo `desc`). Zoradiť je možné aj
podľa viacerých stĺpcov, napr. `` orderBy: '`userId` asc, `id` desc' ``.

> __Pomenované argumenty.__ Zápis `orderBy: '...'` využíva _pomenované argumenty_ (angl. _named arguments_), ktoré PHP podporuje od verzie 8.0.
> Metóda `getAll()` má parametre v poradí `$whereClause`, `$whereParams`, `$orderBy`, `$limit`, `$offset`. Bez pomenovaných argumentov by ste
> museli napísať ``Post::getAll(null, [], '`text` desc')``. S nimi uvediete len tie parametre, ktoré potrebujete, a kód je čitateľnejší.

> __Poznámka:__ V rámci jedného volania metódy `getAll()` môžete súčasne uviesť aj podmienku, aj spôsob zoradenia dát, napr.
> `` Post::getAll('`userId` = ?', [$userId], orderBy: '`id` desc') ``.

> __Poznámka:__ Zoradenie sa na rozdiel od hodnôt v podmienke nedá poslať ako parameter `?`, preto framework hodnotu `orderBy` kontroluje sám.
> Povolí len názvy stĺpcov tabuľky (aj v spätných apostrofoch), každý voliteľne s `ASC` alebo `DESC` (na veľkosti písmen nezáleží), oddelené
> čiarkou, a `RAND()` pre náhodné poradie. Čokoľvek iné, napr. funkcia alebo ďalší SQL príkaz, skončí výnimkou so zoznamom stĺpcov tabuľky.
> Ak má používateľ možnosť vybrať si spôsob zoradenia (napr. kliknutím na hlavičku tabuľky), neposielajte jeho vstup priamo, ale preložte ho
> podľa zoznamu povolených hodnôt (pozri príklad nižšie). Používateľ tak nevidí názvy stĺpcov databázy a nemôže zoradiť podľa stĺpca, ktorý
> nemá vidieť (napr. podľa hesla).

```php
$allowed = ['text' => '`text` asc', 'newest' => '`id` desc'];
$orderBy = $allowed[$request->getString('sort')] ?? '`id` desc';
$posts = Post::getAll(orderBy: $orderBy);
```

## Obmedzenie počtu záznamov (stránkovanie)

Metóda `getAll()` má aj parametre `limit` (maximálny počet vrátených záznamov) a `offset` (počet záznamov, ktoré sa majú preskočiť). Ich kombináciou je
možné jednoducho vytvoriť stránkovanie, napr. tretia strana po 10 príspevkoch:

```php
$posts = Post::getAll(orderBy: '`id` desc', limit: 10, offset: 20);
```

Výsledkom je dopyt s klauzulami `LIMIT 10 OFFSET 20`. Pri stránkovaní vždy uveďte aj zoradenie – bez `ORDER BY` databáza nezaručuje poradie
riadkov a jednotlivé strany by sa mohli prekrývať.

## Zistenie počtu záznamov

Ak potrebujete zistiť len počet záznamov (napr. na výpočet počtu strán), nie je potrebné načítavať všetky dáta. Použite metódu `getCount()`, ktorá
prijíma rovnakú podmienku ako `getAll()` a vykoná dopyt `SELECT COUNT(*)`:

```php
$count = Post::getCount('`text` LIKE ?', ['A%']);
```

### Príklad: kompletné stránkovanie

Spojením oboch metód získate stránkovanie, ktoré môžete priamo použiť v semestrálnej práci. Číslo strany príde ako GET parameter `page`:

```php
    public function index(Request $request): Response
    {
        $perPage = 10;
        $count = Post::getCount();
        $pages = max(1, (int)ceil($count / $perPage));
        $page = min(max(1, $request->getInt('page', 1)), $pages); // strana v rozsahu 1 .. $pages

        $posts = Post::getAll(orderBy: '`id` desc', limit: $perPage, offset: ($page - 1) * $perPage);

        return $this->html(['posts' => $posts, 'page' => $page, 'pages' => $pages]);
    }
```

V pohľade potom vytvoríte odkazy na jednotlivé strany:

```php
<?php for ($i = 1; $i <= $pages; $i++) : ?>
    <a href="<?= $link->url('post.index', ['page' => $i]) ?>"
       class="btn btn-sm <?= $i === $page ? 'btn-primary' : 'btn-outline-primary' ?>"><?= $i ?></a>
<?php endfor ?>
```

Všimnite si, ako sa s číslom strany od používateľa zaobchádza. Používateľ totiž môže do URL adresy napísať čokoľvek. Metóda `getInt()`
prijme len celé číslo (pri `page=abc` vráti chybu 400) a ak parameter chýba, vráti `1`. Číslo mimo rozsahu (napr. `page=-5` alebo `page=99`)
potom `min()` a `max()` posunú na prvú, resp. poslednú stranu.

## Načítanie jedného záznamu

Ak potrebujete načítať práve jeden záznam na základe hodnoty unikátneho primárneho kľúča, použite nasledujúcu metódu, ktorá vráti práve jednu
inštanciu modelu. Ak záznam s uvedeným primárnym kľúčom neexistuje, volanie vráti hodnotu `null`.

```php
$post = Post::getOne($id);
```

Typické použitie je akcia, ktorá zobrazí detail záznamu. Keďže identifikátor prichádza od používateľa, výsledok treba vždy skontrolovať:

```php
    public function detail(Request $request): Response
    {
        $post = Post::getOne($request->getInt('id', min: 1));
        if ($post === null) {
            throw new HttpException(404); // záznam neexistuje
        }
        return $this->html(['post' => $post]);
    }
```

Ak potrebujete jeden záznam podľa iného stĺpca ako primárneho kľúča (napr. používateľa podľa loginu), použite `getAll()` s podmienkou a vezmite
prvý prvok výsledku:

```php
$user = User::getAll('`login` = ?', [$login])[0] ?? null;
```

## Načítanie súvisiacich záznamov

Ak sú modely navzájom prepojené cudzím kľúčom, framework vie načítať aj súvisiace záznamy. Predpokladajme, že tabuľka `posts` obsahuje stĺpec `userId`
(cudzí kľúč do tabuľky `users`, model `User`) a tabuľka `comments` (model `Comment`) obsahuje stĺpec `postId`.

```php
$post = Post::getOne($id);
$author = $post->getOneRelated(User::class);         // používateľ, na ktorého odkazuje stĺpec posts.userId (alebo null)
$comments = $post->getAllRelated(Comment::class);    // pole komentárov, ktorých stĺpec comments.postId odkazuje na tento príspevok
```

Rozdiel medzi oboma metódami zodpovedá smeru väzby:

| Metóda | Smer väzby | Vracia | Príklad |
|---|---|---|---|
| `getOneRelated()` | Tento model obsahuje cudzí kľúč (strana „N“ väzby 1:N). | jeden model alebo `null` | príspevok → jeho autor |
| `getAllRelated()` | Iný model obsahuje cudzí kľúč na tento model (strana „1“). | pole modelov (aj prázdne) | príspevok → jeho komentáre |

Názov stĺpca s cudzím kľúčom sa odvodí z názvu modelu (`User` → `userId`, pri `SnakeConventions` `user_id`). Ak sa stĺpec volá inak, uveďte ho ako
druhý parameter, napr. `$post->getOneRelated(User::class, 'authorId')`. Metóda `getAllRelated()` prijíma aj doplňujúcu podmienku a jej parametre,
napr. `` $post->getAllRelated(Comment::class, where: '`approved` = ?', whereParams: [1]) ``. V doplňujúcej podmienke používajte zástupné znaky `?`,
nie pomenované parametre (`:nazov`), pretože framework k nej pripája vlastné parametre.

> __Poznámka:__ Súvisiace záznamy je možné načítať len pre modely, ktoré boli načítané z DB metódami `getAll()` alebo `getOne()`. Ak súvisiace
> záznamy načítavate pre všetky modely získané jedným volaním `getAll()` (napr. v cykle), framework ich načíta jedným SQL dopytom naraz.

### Problém N+1 a ako ho framework rieši

Predstavte si zoznam 50 príspevkov, pri každom chcete zobraziť meno autora. Naivná implementácia by pre každý príspevok poslala samostatný dopyt
na autora – spolu 1 dopyt na príspevky + 50 dopytov na autorov. Tento jav sa nazýva __problém N+1 dopytov__ a pri väčších dátach výrazne spomaľuje
aplikáciu.

Vaííčko si preto pamätá, ktoré modely boli načítané spoločne jedným volaním `getAll()`. Keď pri prvom z nich zavoláte `getOneRelated(User::class)`,
framework zistí hodnoty `userId` __všetkých__ príspevkov v skupine a načíta všetkých autorov jedným dopytom s podmienkou `IN (...)`. Ďalšie volania
pri ostatných príspevkoch už len vyberú autora z pamäte:

```php
$posts = Post::getAll(orderBy: '`id` desc');
foreach ($posts as $post) {
    $author = $post->getOneRelated(User::class); // dopyt na users sa vykoná len pri prvom príspevku
}
```

```mermaid
sequenceDiagram
    participant K as Kontrolér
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

Spolu teda vzniknú len dva dopyty bez ohľadu na počet príspevkov. Rovnako funguje aj `getAllRelated()`.

## Časté chyby

- __Volanie metódy na `null`.__ `Post::getOne($id)->getText()` skončí chybou _Call to a member function getText() on null_, ak záznam neexistuje.
  Výsledok `getOne()` vždy skontrolujte.
- __Hodnota vložená priamo do podmienky.__ Spájanie reťazcov namiesto parametrov `?` otvára dvere útoku SQL injection.
- __Nesprávny počet parametrov.__ Ak počet znakov `?` nesedí s počtom hodnôt v poli, PDO vyhodí výnimku _SQLSTATE[HY093]: Invalid parameter number_.
- __Slovo `WHERE` v podmienke.__ Framework ho pridáva sám, zápis `getAll('WHERE id > ?', ...)` vytvorí neplatný dopyt.
- __Triedenie a filtrovanie v PHP.__ Načítať celú tabuľku a potom ju filtrovať cyklom alebo triediť funkciou `usort()` je zbytočne pomalé.
  Nechajte túto prácu na databázu (`WHERE`, `ORDER BY`, `LIMIT`).
- __Očakávanie, že sa volajú _set_ metódy.__ Kontrola alebo úprava hodnoty v _set_ metóde sa pri načítaní z databázy nevykoná.

## Zhrnutie

- `Model::getAll()` vráti pole modelov; voliteľne s podmienkou a parametrami, zoradením (`orderBy`), `limit` a `offset`.
- `Model::getCount()` vráti počet záznamov, `Model::getOne($id)` jeden model podľa primárneho kľúča alebo `null`.
- Hodnoty do podmienok posielajte vždy ako parametre (`?`), parameter `orderBy` nikdy neskladajte zo vstupu používateľa.
- Súvisiace záznamy načítate metódami `getOneRelated()` a `getAllRelated()`; framework ich pre celú skupinu modelov načíta jedným dopytom.

## Otázky a úlohy na precvičenie

1. Napíšte volanie, ktoré načíta 5 najnovších príspevkov obsahujúcich slovo „Vaííčko“. Aký SQL dopyt framework zostaví? Overte si to zapnutím
   ladenia SQL dopytov.
2. Doplňte do zoznamu príspevkov vyhľadávací formulár (metóda _GET_, pole `q`) a zobrazte len príspevky, ktorých text obsahuje zadaný reťazec.
   Ako zapíšete podmienku `LIKE`, aby bola bezpečná?
3. Implementujte stránkovanie podľa príkladu v tejto kapitole a doplňte doň odkazy „Predchádzajúca“ a „Nasledujúca“.
4. Vysvetlite, čo je problém N+1 dopytov. Koľko dopytov vznikne pri výpise 20 príspevkov s autorom a počtom komentárov, ak použijete
   `getOneRelated()` a `getAllRelated()`?
5. Framework kontroluje, že `orderBy` obsahuje len stĺpce tabuľky. Prečo napriek tomu nie je vhodné odovzdať mu hodnotu priamo z URL adresy?
   Vyskúšajte, čo sa stane, ak do `orderBy` zadáte napr. `` `id` DESC LIMIT 1 ``.
