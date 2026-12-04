# Zložitejšie SQL dopyty

Na vytvorenie jednoduchej aplikácie, ktorá vykonáva všetky základné operácie s modelom (čítanie, ukladanie, editovanie, zmazanie), postačujú
základné metódy, ktoré poskytuje trieda `Framework\Core\Model`. Skôr či neskôr však narazíte na úlohu, ktorú týmito metódami vyriešiť nejde,
alebo by to bolo zbytočne neefektívne: štatistika počtu príspevkov podľa autorov, prehľad s údajmi z viacerých tabuliek, súčet cien objednávky.
Na to má jazyk SQL nástroje, ktoré poznáte z predmetov o databázach – `JOIN`, `GROUP BY`, agregačné funkcie či vnorené dopyty.

V tejto kapitole sa dozviete:

- ako vo Vaííčku vykonať vlastný SQL dopyt metódou `executeRawSQL()`,
- ako pracovať priamo so spojením na databázu cez PDO,
- ako fungujú pripravené príkazy a prečo chránia pred SQL injection,
- ako riešiť typické úlohy: spojenie tabuliek, agregácie, podmienka `IN` s premenlivým počtom hodnôt, `LIMIT` s parametrom,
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
$result = Post::executeRawSQL("SELECT MAX(`id`) AS max_post_id FROM `posts` WHERE `text` LIKE ?", ['A%']);
// $result[0]['max_post_id'] obsahuje výsledok
```

Metódu môžete volať na ktoromkoľvek modeli – dopyt nie je viazaný na tabuľku modelu, je to len miesto, kde metóda „býva“. Je však prehľadné volať
ju na modeli, ktorého sa dopyt najviac týka. Ak dopyt nevráti žiadne riadky, výsledkom je prázdne pole. Metóda je určená pre dopyty, ktoré vracajú
riadky (typicky `SELECT`).

> __Dôležité:__ Výsledkom `executeRawSQL()` sú __polia__, nie modely. V pohľade preto k hodnotám pristupujete cez kľúče, napr. `$row['name']`,
> nie cez _get_ metódy. Stĺpcom s vypočítanou hodnotou vždy dajte alias (`AS pocet`), inak by sa kľúč volal napr. `COUNT(*)`.

### Pozičné a pomenované parametre

Hodnoty do dopytu odovzdávate rovnako ako pri `getAll()` – v texte dopytu sú zástupné znaky a hodnoty sú v poli. Použiť môžete pozičné parametre
(`?`) alebo pomenované parametre (`:nazov`), nie však oba druhy v jednom dopyte:

```php
// pozičné parametre – poradie hodnôt zodpovedá poradiu znakov ?
$rows = Post::executeRawSQL('SELECT * FROM `posts` WHERE `userId` = ? AND `id` > ?', [$userId, $lastId]);

// pomenované parametre – kľúče poľa zodpovedajú názvom parametrov
$rows = Post::executeRawSQL(
    'SELECT * FROM `posts` WHERE `userId` = :user AND `id` > :last',
    ['user' => $userId, 'last' => $lastId]
);
```

Pomenované parametre sú prehľadnejšie pri dlhších dopytoch alebo vtedy, keď sa rovnaká hodnota v dopyte opakuje.

## Pripravené príkazy a SQL injection

Prečo je toľko dôležité posielať hodnoty ako parametre? Pozrite sa, čo by sa stalo, keby ste hodnotu od používateľa vložili priamo do textu dopytu:

```php
// ZLE! Nikdy takto nepíšte.
$login = $request->getString('login');
$rows = User::executeRawSQL("SELECT * FROM `users` WHERE `login` = '$login'");
```

Ak používateľ do poľa _login_ napíše `' OR '1'='1`, vznikne dopyt `` SELECT * FROM `users` WHERE `login` = '' OR '1'='1' ``, ktorý vráti všetkých
používateľov. Šikovnejší útočník môže takto čítať aj iné tabuľky. Tento útok sa nazýva __SQL injection__ a dlhodobo patrí medzi najčastejšie
zraniteľnosti webových aplikácií.

Pri __pripravenom príkaze__ (_prepared statement_) sa štruktúra dopytu a hodnoty spracúvajú oddelene. Hodnota parametra sa vždy považuje len za
hodnotu (správne sa ošetrí a uzavrie do úvodzoviek), nikdy za časť SQL kódu. Rovnaký vstup `' OR '1'='1` sa potom jednoducho hľadá ako login
s týmto podivným textom:

```php
// SPRÁVNE
$rows = User::executeRawSQL('SELECT * FROM `users` WHERE `login` = ?', [$request->getString('login')]);
```

> __Pozor!__ Parametrami možno nahradiť len __hodnoty__, nie názvy tabuliek, stĺpcov ani kľúčové slová (napr. `ASC`/`DESC`). Ak potrebujete
> zostaviť takúto časť dopytu podľa vstupu používateľa, vyberte ju zo zoznamu povolených možností (tzv. _whitelist_), rovnako ako pri parametri
> `orderBy` v kapitole [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md).

## Typické úlohy

### Spojenie tabuliek (JOIN)

Zoznam príspevkov s menom autora, zoradený podľa mena autora (tabuľka `posts` má cudzí kľúč `userId` do tabuľky `users`):

```php
$rows = Post::executeRawSQL(
    'SELECT p.`id`, p.`text`, u.`login` AS author
     FROM `posts` p
     JOIN `users` u ON u.`id` = p.`userId`
     ORDER BY u.`login`, p.`id` DESC'
);
```

```php
<?php /** @var array $rows */ ?>
<?php foreach ($rows as $row) : ?>
    <p><strong><?= e($row['author']) ?>:</strong> <?= e($row['text']) ?></p>
<?php endforeach ?>
```

> __Tip:__ Ak len potrebujete pri každom príspevku zobraziť autora, často stačí `getOneRelated()` (pozri
> [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md)) a pracujete s modelmi. `JOIN` použite, keď podľa údajov z druhej tabuľky potrebujete
> filtrovať alebo triediť.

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

Jedna hodnota – napr. priemerná dĺžka príspevku:

```php
$avg = Post::executeRawSQL('SELECT AVG(CHAR_LENGTH(`text`)) AS avg_len FROM `posts`')[0]['avg_len'];
```

### Podmienka IN s premenlivým počtom hodnôt

Ak potrebujete vyhľadať záznamy podľa zoznamu hodnôt, ktorého dĺžku dopredu nepoznáte (napr. vybrané zaškrtávacie polia), musíte vytvoriť
toľko zástupných znakov, koľko je hodnôt. Rovnako to robí aj framework pri načítaní súvisiacich záznamov:

```php
$ids = [3, 7, 12];
if (count($ids) > 0) {
    $placeholders = implode(', ', array_fill(0, count($ids), '?'));   // "?, ?, ?"
    $posts = Post::getAll("`id` IN ($placeholders)", $ids);
}
```

Všimnite si, že takýto zoznam môžete použiť aj v podmienke metódy `getAll()` – výsledkom sú potom modely. Prázdny zoznam treba ošetriť zvlášť,
pretože `IN ()` je v SQL syntaktická chyba.

### Vlastný dopyt, ale výsledkom modely

Užitočná kombinácia: zložitým dopytom zistíte len identifikátory a modely potom načítate obvyklým spôsobom. Napríklad päť príspevkov s najväčším
počtom komentárov:

```php
$rows = Post::executeRawSQL(
    'SELECT `postId` FROM `comments` GROUP BY `postId` ORDER BY COUNT(*) DESC LIMIT 5'
);
$ids = array_column($rows, 'postId');
$topPosts = count($ids) > 0
    ? Post::getAll('`id` IN (' . implode(', ', array_fill(0, count($ids), '?')) . ')', $ids)
    : [];
```

### LIMIT s parametrom

Framework pracuje s PDO v režime emulovaných pripravených príkazov, v ktorom sa hodnoty odovzdané v poli parametrov vkladajú do dopytu ako
__reťazce__. Zápis `LIMIT ?` s hodnotou `[10]` preto vytvorí `LIMIT '10'`, čo MariaDB odmietne ako syntaktickú chybu. Číslo pre `LIMIT` a `OFFSET`
preto prečítajte ako celé číslo (metódou `getInt()`, ktorá iný vstup odmietne chybou 400) a vložte priamo do textu dopytu – typ `int`
už nemôže obsahovať nič nebezpečné:

```php
$limit = $request->getInt('limit', 10, min: 1, max: 100);
$rows = Post::executeRawSQL('SELECT * FROM `posts` ORDER BY `id` DESC LIMIT ' . $limit);
```

Metóda `getAll()` s parametrami `limit` a `offset` to robí rovnako, takže pri bežnom stránkovaní sa o to nemusíte starať.

## Priama práca so spojením (PDO)

Ak potrebujete s databázou pracovať priamo, spojenie na DB server získate metódou `getInstance()` triedy `Framework\DB\Connection`. So získaným
spojením je potom možné zostaviť vlastný SQL príkaz a ten potom poslať do databázového servera metódami triedy `PDO` z PHP:

```php
use Framework\DB\Connection;
use PDO;

$con = Connection::getInstance();
$stmt = $con->prepare("SELECT MAX(`id`) AS max_post_id FROM `posts`");
$stmt->execute();
$result = $stmt->fetch(PDO::FETCH_ASSOC);
// $result['max_post_id'] obsahuje výsledok
```

Metóda `prepare()` vráti objekt, ktorý sa správa ako bežný `PDOStatement` (môžete volať `fetch()`, `fetchAll()`, `fetchColumn()`, `rowCount()` a
ďalšie), navyše však každý vykonaný príkaz zaznamená, aby ho bolo možné zobraziť pri ladení (pozri [Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md)).
Ostatné metódy objektu `Connection` sa prepošlú priamo objektu `PDO`, preto môžete volať napr. `beginTransaction()`, `commit()` alebo
`lastInsertId()`.

Priamy prístup sa hodí najmä na príkazy, ktoré nevracajú riadky – hromadné úpravy alebo mazanie viacerých záznamov naraz:

```php
$stmt = Connection::getInstance()->prepare('UPDATE `posts` SET `approved` = 1 WHERE `userId` = ?');
$stmt->execute([$userId]);
$changed = $stmt->rowCount();   // počet zmenených riadkov
```

> __Poznámka:__ Za správne zostavenie SQL príkazu je zodpovedný vývojár. Takisto interpretácia výsledku, ktorý vráti databázový server, je na vývojárovi.
> Hodnoty od používateľa nikdy nevkladajte priamo do textu SQL príkazu, ale vždy ich posielajte ako parametre.

## Kam s vlastnými dopytmi

SQL dopyty roztrúsené po kontroléroch sa ťažko udržiavajú. Ak dopyt súvisí s konkrétnym modelom, zabaľte ho do statickej metódy modelu s
výstižným názvom. Kontrolér potom volá len túto metódu a nemusí poznať detaily SQL:

```php
class User extends Model
{
    // ... atribúty, get a set metódy ...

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

## Časté chyby

- __Hodnoty vložené priamo do textu dopytu__ namiesto parametrov – zraniteľnosť SQL injection.
- __Očakávanie modelov.__ `executeRawSQL()` vracia polia, volanie `$row->getText()` skončí chybou.
- __Chýbajúci alias.__ Bez `AS` sa výsledný stĺpec volá napr. `COUNT(p.id)` a pristupuje sa k nemu nepohodlne.
- __Kombinácia `?` a `:nazov`__ v jednom dopyte, alebo nesprávny počet hodnôt – PDO vyhodí výnimku _Invalid parameter number_.
- __`LIMIT ?`__ – v režime emulovaných príkazov vznikne `LIMIT '10'` a dopyt zlyhá.
- __Prázdny zoznam v `IN ()`__ – syntaktická chyba, prázdny zoznam ošetrite pred vykonaním dopytu.
- __Chyby v SQL hľadané naslepo.__ Zložitý dopyt si najskôr vyskúšajte v aplikácii _Adminer_ (s konkrétnymi hodnotami) a až potom ho prepíšte do PHP.

## Zhrnutie

- Na dopyty, ktoré presahujú možnosti `getAll()`, `getOne()` a `getCount()`, použite `Model::executeRawSQL($sql, $params)`; vráti pole
  asociatívnych polí.
- Hodnoty posielajte vždy ako parametre (`?` alebo `:nazov`), názvy stĺpcov a smer triedenia len zo zoznamu povolených hodnôt.
- Priame spojenie získate cez `Connection::getInstance()`; hodí sa na hromadné `UPDATE`/`DELETE` a transakcie.
- Vlastné dopyty zabaľte do statických metód modelu s výstižným názvom.

## Otázky a úlohy na precvičenie

1. Napíšte dopyt, ktorý pre každý príspevok vráti jeho text a počet komentárov (aj príspevky bez komentárov). Zobrazte výsledok v tabuľke.
2. Vysvetlite na príklade, ako funguje útok SQL injection a prečo ho pripravený príkaz zastaví.
3. Vytvorte filter príspevkov podľa viacerých autorov vybraných zaškrtávacími poľami (`authors[]`) s použitím podmienky `IN`. Ošetrite prípad,
   keď nie je vybraný žiadny autor.
4. Zabaľte dopyt z úlohy 1 do statickej metódy modelu `Post` a použite ju v kontroléri.
5. Prečo nemožno smer triedenia (`ASC`/`DESC`) odovzdať ako parameter `?` pripraveného príkazu? Ako to vyriešite bezpečne?
