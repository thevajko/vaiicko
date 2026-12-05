# Zložitejšie SQL dopyty

Na vytvorenie jednoduchej aplikácie, ktorá vykonáva všetky základné operácie s modelom (čítanie, ukladanie, editovanie, zmazanie), postačujú
základné metódy, ktoré poskytuje trieda `Framework\Core\Model`. Skôr či neskôr však narazíte na úlohu, ktorú týmito metódami vyriešiť nejde,
alebo by to bolo zbytočne neefektívne: štatistika počtu príspevkov podľa autorov, prehľad s údajmi z viacerých tabuliek, štítky príspevkov.
Na to má jazyk SQL nástroje, ktoré poznáte z predmetov o databázach – `JOIN`, `GROUP BY`, agregačné funkcie či vnorené dopyty.

V tejto kapitole sa dozviete:

- ako vo Vaííčku vykonať vlastný SQL dopyt metódou `executeRawSQL()`,
- ako fungujú pripravené príkazy a prečo chránia pred SQL injection,
- ako riešiť typické úlohy: spojenie tabuliek, agregácie, podmienka `IN` s premenlivým počtom hodnôt, `LIMIT` s parametrom,
- ako pracovať priamo so spojením na databázu a ako použiť transakcie,
- ako čítať a zapisovať väzbu M:N,
- kam takéto dopyty v štruktúre MVC umiestniť.

## Kedy siahnuť po vlastnom SQL

Metódy `getAll()`, `getOne()` a `getCount()` vždy pracujú s __jednou tabuľkou__ a vracajú __celé modely__. Vlastný SQL dopyt sa oplatí, keď:

- potrebujete údaje z viacerých tabuliek naraz a `getOneRelated()`/`getAllRelated()` nestačia (napr. chcete podľa stĺpca z inej tabuľky aj
  filtrovať či triediť),
- potrebujete __agregované__ hodnoty – počty, súčty, priemery, maximá (`COUNT`, `SUM`, `AVG`, `MAX`) zoskupené cez `GROUP BY`,
- výsledok nie je model, ale napr. štatistika alebo podklad pre graf,
- by ste inak museli načítať veľké množstvo záznamov do PHP len preto, aby ste ich spočítali alebo zosumarizovali.

Platí jednoduché pravidlo: __čo vie urobiť databáza, nerobte v PHP__. Databáza je na prácu s dátami optimalizovaná a prenesie len výsledok.

## Metóda executeRawSQL()

Framework pre takéto situácie ponúka statickú metódu `executeRawSQL()` triedy `Model`. Metóda vykoná SQL dopyt s parametrami a vráti pole riadkov,
kde každý riadok je asociatívne pole (kľúčmi sú názvy stĺpcov výsledku):

```php
$result = Post::executeRawSQL('SELECT MAX(`id`) AS max_post_id FROM `posts` WHERE `title` LIKE ?', ['A%']);
// $result[0]['max_post_id'] obsahuje výsledok
```

Metódu môžete volať na ktoromkoľvek modeli – dopyt nie je viazaný na tabuľku modelu, je to len miesto, kde metóda „býva“. Je však prehľadné volať
ju na modeli, ktorého sa dopyt najviac týka. Ak dopyt nevráti žiadne riadky, výsledkom je prázdne pole. Príkazy, ktoré riadky nevracajú
(`INSERT`, `UPDATE`, `DELETE`), metóda tiež vykoná a vráti prázdne pole.

> __Dôležité:__ Výsledkom `executeRawSQL()` sú __polia__, nie modely. V pohľade preto k hodnotám pristupujete cez kľúče, napr. `$row['login']`,
> nie cez _get_ metódy. Stĺpcom s vypočítanou hodnotou vždy dajte alias (`AS posts_count`), inak by sa kľúč volal napr. `COUNT(p.id)`.

### Pozičné a pomenované parametre

Hodnoty do dopytu odovzdávate rovnako ako pri `getAll()` – v texte dopytu sú zástupné znaky a hodnoty sú v poli. Použiť môžete pozičné parametre
(`?`) alebo pomenované parametre (`:nazov`), nie však oba druhy v jednom dopyte:

```php
// pozičné parametre – poradie hodnôt zodpovedá poradiu znakov ?
$rows = Post::executeRawSQL('SELECT `id`, `title` FROM `posts` WHERE `userId` = ? AND `id` > ?', [$userId, $lastId]);

// pomenované parametre – kľúče poľa zodpovedajú názvom parametrov
$rows = Post::executeRawSQL(
    'SELECT `id`, `title` FROM `posts` WHERE `userId` = :user AND `id` > :last',
    ['user' => $userId, 'last' => $lastId]
);
```

Pomenované parametre sú prehľadnejšie pri dlhších dopytoch alebo vtedy, keď sa rovnaká hodnota v dopyte opakuje.

## Pripravené príkazy a SQL injection

Prečo je toľko dôležité posielať hodnoty ako parametre? Pozrite sa, čo by sa stalo, keby ste hodnotu od používateľa vložili priamo do textu dopytu:

```php
// ZLE! Nikdy takto nepíšte.
$login = $request->getString('login');
$rows = User::executeRawSQL("SELECT `id`, `login` FROM `users` WHERE `login` = '$login'");
```

Ak používateľ do poľa _login_ napíše `' OR '1'='1`, vznikne dopyt `` SELECT `id`, `login` FROM `users` WHERE `login` = '' OR '1'='1' ``, ktorý
vráti všetkých používateľov. Šikovnejší útočník môže takto čítať aj iné tabuľky. Tento útok sa nazýva __SQL injection__ a dlhodobo patrí medzi
najčastejšie zraniteľnosti webových aplikácií.

Pri __pripravenom príkaze__ (_prepared statement_) aplikácia hodnoty do textu dopytu nikdy nepripája. Text obsahuje len zástupné znaky a hodnoty
sa odovzdajú zvlášť. Vaííčko používa PDO v režime __emulovaných__ pripravených príkazov: PDO každú hodnotu ošetrí podľa jej typu (reťazec uzavrie
do apostrofov a apostrofy či iné špeciálne znaky v ňom zneškodní, celé číslo vloží ako číslo) a až takto ošetrenú ju dosadí na miesto
zástupného znaku. Hodnota sa preto vždy považuje len za hodnotu, nikdy za časť SQL kódu. Rovnaký vstup `' OR '1'='1` sa jednoducho hľadá ako
login s týmto podivným textom:

```php
// SPRÁVNE
$rows = User::executeRawSQL('SELECT `id`, `login` FROM `users` WHERE `login` = ?', [$request->getString('login')]);
```

> __Pozor!__ Parametrami možno nahradiť len __hodnoty__, nie názvy tabuliek, stĺpcov ani kľúčové slová (napr. `ASC`/`DESC`). Ak potrebujete
> zostaviť takúto časť dopytu podľa vstupu používateľa, vyberte ju zo zoznamu povolených možností (tzv. _whitelist_), rovnako ako pri parametri
> `orderBy` v kapitole [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md#zoradenie-orderby).

## Typické úlohy

### Spojenie tabuliek (JOIN)

Zoznam zverejnených príspevkov s menom autora, zoradený podľa mena autora (tabuľka `posts` má cudzí kľúč `userId` do tabuľky `users`):

```php
$rows = Post::executeRawSQL(
    'SELECT p.`id`, p.`title`, u.`login` AS author
     FROM `posts` p
     JOIN `users` u ON u.`id` = p.`userId`
     WHERE p.`published` = ?
     ORDER BY u.`login`, p.`id` DESC',
    [true]
);
```

```php
<?php /** @var array $rows */ ?>
<?php foreach ($rows as $row) : ?>
    <p><strong><?= e($row['author']) ?>:</strong> <?= e($row['title']) ?></p>
<?php endforeach ?>
```

> __Tip:__ Ak len potrebujete pri každom príspevku zobraziť autora, často stačí `getOneRelated()` (pozri
> [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md#načítanie-súvisiacich-záznamov)) a pracujete s modelmi. `JOIN` použite, keď podľa
> údajov z druhej tabuľky potrebujete filtrovať alebo triediť.

### Agregácie a GROUP BY

Počet príspevkov každého používateľa, vrátane tých, ktorí ešte nič nenapísali (preto `LEFT JOIN`):

```php
$stats = User::executeRawSQL(
    'SELECT u.`login`, COUNT(p.`id`) AS posts_count
     FROM `users` u
     LEFT JOIN `posts` p ON p.`userId` = u.`id`
     GROUP BY u.`id`, u.`login`
     ORDER BY posts_count DESC'
);
```

Jedna hodnota – napr. priemerná dĺžka textu príspevku:

```php
$avg = Post::executeRawSQL('SELECT AVG(CHAR_LENGTH(`text`)) AS avg_len FROM `posts`')[0]['avg_len'];
```

### Podmienka IN s premenlivým počtom hodnôt

Ak potrebujete vyhľadať záznamy podľa zoznamu hodnôt, ktorého dĺžku dopredu nepoznáte (napr. vybrané zaškrtávacie polia), musíte vytvoriť
toľko zástupných znakov, koľko je hodnôt:

```php
$ids = [3, 7, 12];
$posts = [];
if ($ids !== []) {
    $placeholders = implode(', ', array_fill(0, count($ids), '?'));   // "?, ?, ?"
    $posts = Post::getAll("`id` IN ($placeholders)", $ids);
}
```

Takýto zoznam môžete použiť aj v podmienke metódy `getAll()` – výsledkom sú potom modely. Prázdny zoznam treba ošetriť zvlášť, pretože `IN ()`
je v SQL syntaktická chyba.

### Vlastný dopyt, ale výsledkom modely

Užitočná kombinácia: zložitejšiu časť dopytu napíšete ako vnorený dopyt v podmienke `getAll()` a výsledkom sú modely. Napríklad príspevky
používateľov s rolou `admin`:

```php
$posts = Post::getAll(
    '`userId` IN (SELECT `id` FROM `users` WHERE `role` = ?)',
    ['admin'],
    orderBy: '`createdAt` DESC'
);
```

### LIMIT s parametrom

Framework odovzdáva každú hodnotu s jej typom v PHP: celé číslo (`int`) ako číslo, `null` ako `NULL`, logickú hodnotu ako `0`/`1` a všetko
ostatné ako reťazec. Preto funguje aj `LIMIT ?` (a `OFFSET ?`) – hodnota však musí byť naozaj typu `int`, reťazec `'10'` by vytvoril
`LIMIT '10'`, čo MariaDB odmietne ako syntaktickú chybu. Číslo z URL adresy preto prečítajte metódou `getInt()`:

```php
$limit = $request->getInt('limit', 10, min: 1, max: 100);
$rows = Post::executeRawSQL('SELECT `id`, `title` FROM `posts` ORDER BY `id` DESC LIMIT ?', [$limit]);
```

Pri bežnom stránkovaní s modelmi použite parametre `limit` a `offset` metódy `getAll()` a triedu `Paginator` (pozri
[Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md#stránkovanie)).

## Priama práca so spojením

Ak potrebujete s databázou pracovať priamo, spojenie získate metódou `getInstance()` triedy `Framework\DB\Connection`:

```php
use Framework\DB\Connection;

$stmt = Connection::getInstance()->prepare('UPDATE `posts` SET `published` = 1 WHERE `userId` = ?');
$stmt->execute([$userId]);
$changed = $stmt->rowCount();   // počet zmenených riadkov
```

Metóda `prepare()` nevráti priamo `PDOStatement`, ale objekt triedy `Framework\DB\DebugStatement`, ktorý každý vykonaný príkaz zaznamená pre
ladenie (pozri [Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md)). Volania metód, ktoré sám nemá (`fetch()`, `fetchAll()`, `fetchColumn()`,
`rowCount()`...), prepošle zabalenému `PDOStatement`. Nie je to však `PDOStatement`, preto:

- test `$stmt instanceof \PDOStatement` vráti `false`,
- cez výsledok nemôžete prechádzať cyklom `foreach ($stmt as $row)` – cyklus neprebehne ani raz; použite `foreach ($stmt->fetchAll() as $row)`,
- hodnoty odovzdávajte v poli metóde `execute([...])`. Hodnoty nastavené cez `bindValue()` sa síce použijú, ale vo výpise ladenia
  sa nezobrazia.

Ostatné metódy objektu `Connection` sa prepošlú priamo objektu `PDO`, preto môžete volať napr. `beginTransaction()`, `commit()`, `rollBack()`
alebo `lastInsertId()`.

> __Poznámka:__ Za správne zostavenie SQL príkazu aj za interpretáciu výsledku je zodpovedný vývojár. Hodnoty od používateľa nikdy nevkladajte
> priamo do textu SQL príkazu, ale vždy ich posielajte ako parametre.

## Transakcie

Ak potrebujete uložiť (alebo zmazať) viacero záznamov naraz a chcete, aby sa uložili buď všetky, alebo žiadny, použite __transakciu__. Typický
príklad je objednávka v e-shope: uloží sa hlavička objednávky a potom jednotlivé položky. Ak by uloženie tretej položky zlyhalo, v databáze by
zostala neúplná objednávka. Transakcia zaručí, že sa zmeny buď potvrdia všetky naraz (_commit_), alebo sa všetky zrušia (_rollback_):

```php
use Framework\DB\Connection;

// ...

$db = Connection::getInstance();
$db->beginTransaction();
try {
    $order->save();
    foreach ($items as $item) {
        $item->setOrderId($order->getId());
        $item->save();
    }
    $db->commit();
} catch (\Throwable $e) {
    $db->rollBack();   // zruší všetky zmeny od beginTransaction()
    throw $e;          // chybu pošle ďalej, používateľ uvidí chybovú stránku
}
```

Všimnite si, že `$order->getId()` už vo vnútri transakcie vracia vygenerovaný primárny kľúč objednávky, takže ho môžete hneď použiť ako cudzí
kľúč v položkách.

> __Poznámka:__ Transakcie fungujú len s tabuľkami, ktoré ich podporujú. V MariaDB je to predvolený úložný systém InnoDB, takže pri bežne
> vytvorených tabuľkách sa o to nemusíte starať. Príkazy, ktoré menia štruktúru tabuliek (`CREATE`, `ALTER`, `DROP`), však MariaDB potvrdí
> okamžite a rollback ich nevráti.

### Kódy chýb databázy

Ak databáza príkaz odmietne, metódy modelu vyhodia výnimku _Query failed: ..._ a pôvodnú výnimku `PDOException` získate metódou
`getPrevious()`. Kód chyby MariaDB je v `$pdoException->errorInfo[1]` (príklad použitia je v kapitole
[Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md#chyby-pri-ukladaní)). Najčastejšie kódy:

| Kód | Význam |
|---|---|
| `1048` | Stĺpec s obmedzením `NOT NULL` dostal hodnotu `NULL`. |
| `1062` | Duplicitná hodnota v stĺpci s obmedzením `UNIQUE` alebo v primárnom kľúči. |
| `1364` | Stĺpec `NOT NULL` bez `DEFAULT` nemá pri `INSERT` hodnotu. |
| `1406` | Hodnota je pre stĺpec príliš dlhá (napr. 300 znakov do `VARCHAR(255)`). |
| `1451` | Záznam nemožno zmazať (alebo zmeniť jeho kľúč), lebo naň odkazuje cudzí kľúč iného záznamu. |
| `1452` | Cudzí kľúč odkazuje na neexistujúci záznam. |

## Väzba M:N

Väzbu „mnoho k mnohým“ (napr. príspevok môže mať viac štítkov a štítok môže byť pri viacerých príspevkoch) vytvoríte pomocou __spojovacej
tabuľky__. Framework nepodporuje zložené primárne kľúče, preto aj spojovacia tabuľka musí mať vlastný primárny kľúč `id`:

```sql
CREATE TABLE `tags` (
    `id`   INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE `posttags` (
    `id`     INT AUTO_INCREMENT PRIMARY KEY,
    `postId` INT NOT NULL,
    `tagId`  INT NOT NULL,
    UNIQUE (`postId`, `tagId`),
    FOREIGN KEY (`postId`) REFERENCES `posts` (`id`) ON DELETE CASCADE,
    FOREIGN KEY (`tagId`) REFERENCES `tags` (`id`) ON DELETE CASCADE
);
```

K tabuľkám patria modely `Tag` (vlastnosti `id`, `name`) a `PostTag` (tabuľka `posttags`, vlastnosti `id`, `postId`, `tagId`, _get_ a _set_
metódy podľa kapitoly [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md)). Vďaka `ON DELETE CASCADE` sa pri zmazaní príspevku zmažú
aj jeho väzby na štítky.

### Čítanie

Štítky príspevku ako modely `Tag` načítate jedným dopytom s vnoreným `SELECT`:

```php
$tags = Tag::getAll(
    '`id` IN (SELECT `tagId` FROM `posttags` WHERE `postId` = ?)',
    [$post->getId()],
    orderBy: '`name`'
);
```

Rovnaký výsledok (bez zoradenia) dajú aj metódy na súvisiace záznamy: najskôr riadky spojovacej tabuľky, potom ku každému jeho štítok:

```php
$tags = [];
foreach ($post->getAllRelated(PostTag::class) as $postTag) {   // posttags.postId = id príspevku
    $tags[] = $postTag->getOneRelated(Tag::class);             // tags.id = posttags.tagId
}
```

### Zápis: štítky zo zaškrtávacích polí

Vo formulári príspevku ponúknete všetky štítky ako zaškrtávacie polia s názvom `tags[]`. Hranaté zátvorky v názve znamenajú, že prehliadač
pošle hodnoty všetkých zaškrtnutých polí a PHP ich spojí do poľa (napr. `['2', '5']`). Ak nie je zaškrtnuté žiadne, pole `tags` sa nepošle
vôbec. Akcia, ktorá formulár zobrazuje, pošle do pohľadu všetky štítky (`'tags' => Tag::getAll(orderBy: '`name`')`) a identifikátory
štítkov príspevku (`'selectedTagIds' => ...`):

```php
<?php /** @var \App\Models\Tag[] $tags */ ?>
<?php /** @var int[] $selectedTagIds */ ?>

<fieldset class="mb-3">
    <legend class="form-label fs-6">Štítky</legend>
    <?php foreach ($tags as $tag) : ?>
        <div class="form-check form-check-inline">
            <input type="checkbox" id="tag<?= e($tag->getId()) ?>" name="tags[]" value="<?= e($tag->getId()) ?>"
                   class="form-check-input <?= isset($errors['tags']) ? 'is-invalid' : '' ?>"
                <?= in_array($tag->getId(), $selectedTagIds, true) ? 'checked' : '' ?>>
            <label for="tag<?= e($tag->getId()) ?>" class="form-check-label"><?= e($tag->getName()) ?></label>
        </div>
    <?php endforeach ?>
    <?php foreach ($errors['tags'] ?? [] as $error) : ?>
        <div class="invalid-feedback d-block"><?= e($error) ?></div>
    <?php endforeach ?>
</fieldset>
```

Identifikátory štítkov existujúceho príspevku pre `selectedTagIds` získate napr. takto:

```php
$selectedTagIds = array_map(fn(PostTag $postTag) => $postTag->getTagId(),
    PostTag::getAll('`postId` = ?', [$post->getId()]));
```

V akcii `save` (kanonickú verziu nájdete v kapitole [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md#príklad-akcia-na-pridanie-aj-úpravu))
pribudnú dva kroky. Pred uložením overíte, že vybrané štítky existujú – identifikátory prišli od používateľa a môže ich zmeniť. Pole hodnôt
nemá vlastnú typovú metódu triedy `Request`, preto prečítajte surovú hodnotu metódou `post('tags')` a skontrolujte ju sami (pravidlá
triedy `Validator` ako `in()` pole hodnôt neprijímajú):

```php
$tagIds = $request->post('tags') ?? [];                            // nič nezaškrtnuté → pole chýba
if (!is_array($tagIds)) {
    $tagIds = [0];                                                 // napr. tags=5 namiesto tags[]=5 → neplatné
}
$tagIds = array_values(array_unique(array_map('intval', $tagIds)));   // "abc" → 0, taký štítok neexistuje
if ($tagIds !== []) {
    $placeholders = implode(', ', array_fill(0, count($tagIds), '?'));
    if (Tag::getCount("`id` IN ($placeholders)", $tagIds) !== count($tagIds)) {
        $validator->addError('tags', 'Vyberte len zo zobrazených štítkov.');
    }
}
```

Ak validácia zlyhá, pošlite do pohľadu znova všetky štítky a ako `selectedTagIds` pole `$tagIds`, aby používateľ o výber neprišiel.
Ak prejde, uložte príspevok a jeho väzby __v jednej transakcii__: zmažte staré riadky spojovacej tabuľky a vložte nové. Ak by vloženie
niektorého riadku zlyhalo, rollback vráti aj zmazané väzby a príspevok nezostane v polovičnom stave:

```php
$db = Connection::getInstance();
$db->beginTransaction();
try {
    $post->save();
    PostTag::executeRawSQL('DELETE FROM `posttags` WHERE `postId` = ?', [$post->getId()]);
    foreach ($tagIds as $tagId) {
        $postTag = new PostTag();
        $postTag->setPostId($post->getId());
        $postTag->setTagId($tagId);
        $postTag->save();
    }
    $db->commit();
} catch (\Throwable $e) {
    $db->rollBack();
    throw $e;
}
$this->flash('success', 'Príspevok bol uložený.');
return $this->redirect($this->url('post.index'));
```

(Na začiatku súboru kontroléra pribudnú riadky `use App\Models\PostTag;`, `use App\Models\Tag;` a `use Framework\DB\Connection;`.)

## Kam s vlastnými dopytmi

SQL dopyty roztrúsené po kontroléroch sa ťažko udržiavajú. Ak dopyt súvisí s konkrétnym modelom, zabaľte ho do statickej metódy modelu s
výstižným názvom. Kontrolér potom volá len túto metódu a nemusí poznať detaily SQL:

```php
class User extends Model
{
    // ... vlastnosti, get a set metódy ...

    /**
     * Vráti login a počet príspevkov každého používateľa.
     * @return array<array{login: string, posts_count: int}>
     */
    public static function getPostStatistics(): array
    {
        return static::executeRawSQL(
            'SELECT u.`login`, COUNT(p.`id`) AS posts_count
             FROM `users` u LEFT JOIN `posts` p ON p.`userId` = u.`id`
             GROUP BY u.`id`, u.`login`'
        );
    }
}
```

```php
    public function stats(Request $request): Response
    {
        return $this->html(['stats' => User::getPostStatistics()]);
    }
```

Takáto metóda iba pripravuje dáta, takže do modelu patrí (pozri pravidlo v kapitole [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md)).
Podobne môžete do modelu `Post` pridať metódu `getTags()` s dopytom z časti [Čítanie](#čítanie).

## Časté chyby

- __Hodnoty vložené priamo do textu dopytu__ namiesto parametrov – zraniteľnosť SQL injection.
- __Očakávanie modelov.__ `executeRawSQL()` vracia polia, volanie `$row->getTitle()` skončí chybou.
- __Chýbajúci alias.__ Bez `AS` sa výsledný stĺpec volá napr. `COUNT(p.id)` a pristupuje sa k nemu nepohodlne.
- __Kombinácia `?` a `:nazov`__ v jednom dopyte, alebo nesprávny počet hodnôt – PDO vyhodí výnimku _Invalid parameter number_.
- __`LIMIT ?` s reťazcom.__ Hodnota pre `LIMIT` musí byť typu `int` (napr. z `getInt()`), reťazec `'10'` spôsobí syntaktickú chybu.
- __Prázdny zoznam v `IN ()`__ – syntaktická chyba, prázdny zoznam ošetrite pred vykonaním dopytu.
- __`foreach` priamo cez výsledok `prepare()`.__ Objekt `DebugStatement` nie je `PDOStatement`, cyklus neprebehne; použite `fetchAll()`.
- __Viac zápisov bez transakcie.__ Pri chybe uprostred zostanú dáta v polovičnom stave (napr. príspevok bez štítkov).
- __Chyby v SQL hľadané naslepo.__ Zložitý dopyt si najskôr vyskúšajte v aplikácii _Adminer_ (s konkrétnymi hodnotami) a až potom ho prepíšte do PHP.

## Zhrnutie

- Na dopyty, ktoré presahujú možnosti `getAll()`, `getOne()` a `getCount()`, použite `Model::executeRawSQL($sql, $params)`; vráti pole
  asociatívnych polí.
- Hodnoty posielajte vždy ako parametre (`?` alebo `:nazov`); PDO ich ošetrí a dosadí, aplikácia ich nikdy nepripája do textu. Názvy stĺpcov
  a smer triedenia vyberajte len zo zoznamu povolených hodnôt.
- Celé čísla sa odovzdávajú ako čísla, preto funguje aj `LIMIT ?`.
- Priame spojenie získate cez `Connection::getInstance()`; jeho `prepare()` vracia `DebugStatement`, nie `PDOStatement`.
- Súvisiace zápisy robte v transakcii (`beginTransaction()`, `commit()`, `rollBack()`).
- Väzbu M:N tvorí spojovacia tabuľka s vlastným `id`; pri ukladaní zmažte staré väzby a vložte nové v jednej transakcii.
- Vlastné dopyty zabaľte do statických metód modelu s výstižným názvom.

## Otázky a úlohy na precvičenie

1. Napíšte dopyt, ktorý pre každý príspevok vráti jeho nadpis a login autora, len pre zverejnené príspevky. Zobrazte výsledok v tabuľke.
2. Vysvetlite na príklade, ako funguje útok SQL injection a prečo ho pripravený príkaz zastaví.
3. Vytvorte filter príspevkov podľa viacerých autorov vybraných zaškrtávacími poľami (`authors[]`) s použitím podmienky `IN`. Ošetrite prípad,
   keď nie je vybraný žiadny autor.
4. Pridajte do aplikácie štítky podľa časti [Väzba M:N](#väzba-mn): migráciu s tabuľkami `tags` a `posttags`, modely `Tag` a `PostTag`,
   zaškrtávacie polia vo formulári a ukladanie v transakcii. Overte v _Admineri_, že po odškrtnutí štítka zmizne aj riadok v `posttags`.
5. Zabaľte dopyt z úlohy 1 do statickej metódy modelu `Post` a použite ju v kontroléri.
6. Prečo nemožno smer triedenia (`ASC`/`DESC`) odovzdať ako parameter `?` pripraveného príkazu? Ako to vyriešite bezpečne?
