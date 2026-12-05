# Tvorba vlastného modelu

Ak chcete, aby vaša aplikácia spolupracovala s databázou, je potrebné si vytvoriť __model__. Model predstavuje entitu (napr. príspevok,
používateľa, objednávku), ktorá má zvyčajne reprezentáciu v databáze vo forme __tabuľky__. Jedna aplikácia zvyčajne obsahuje viacero modelov a aj
v databáze sa bude nachádzať viacero DB tabuliek.

V tejto kapitole sa dozviete:

- čo je objektovo-relačné mapovanie a vzor _Active Record_,
- ako vytvoriť triedu modelu a aké pravidlá musí spĺňať,
- ako framework odvodí z názvu triedy názov tabuľky a čo robiť, keď sa tabuľka volá inak,
- aké dátové typy vlastností zvoliť podľa typov stĺpcov,
- ako zapísať väzbu medzi tabuľkami,
- na aké chyby si pri tvorbe modelov dať pozor.

## Objekty v PHP, riadky v databáze

V PHP pracujete s __objektmi__, ktoré majú vlastnosti a metódy. Relačná databáza pozná __tabuľky__ so stĺpcami a riadkami. Ak chcete príspevok
z databázy zobraziť, musíte riadok tabuľky preniesť do objektu, a ak chcete nový príspevok uložiť, musíte hodnoty vlastností objektu preniesť do
SQL príkazu `INSERT`. Tento prevod sa nazýva __objektovo-relačné mapovanie__ (angl. _Object-Relational Mapping_, ORM).

| Svet PHP | Svet databázy |
|---|---|
| trieda `Post` | tabuľka `posts` |
| inštancia `$post` | jeden riadok tabuľky |
| vlastnosť `$post->title` | stĺpec `title` |
| vlastnosť `$post->id` | primárny kľúč `id` |

Bez frameworku by ste museli pre každú tabuľku písať SQL príkazy a ručne kopírovať hodnoty medzi poľami a objektmi. Vaííčko to robí za vás.
Používa pritom prístup nazývaný __Active Record__: model nesie dáta jedného riadku a zároveň vie sám seba načítať, uložiť a zmazať
(`Post::getOne()`, `$post->save()`, `$post->delete()`). Rovnaký prístup používajú aj veľké frameworky, napr. _Eloquent_ v Laraveli. Všetky tieto
schopnosti model zdedí od spoločného predka `Framework\Core\Model`, a preto môže byť vaša trieda modelu veľmi jednoduchá.

## Pravidlá pre triedu modelu

Súbor s triedou modelu je potrebné umiestniť do adresára `App/Models` (menný priestor `App\Models`). Ak chcete, aby model mal schopnosť čítať a
zapisovať z/do databázy, musí mať ako predka triedu `Framework\Core\Model`. Trieda modelu musí spĺňať tieto požiadavky:

* Model musí mať konštruktor bez parametrov (alebo žiadny).
* Vlastnosti modelu musia byť označené `protected` (alebo `public`). Vlastnosť označenú `private` framework nedokáže načítať ani uložiť, preto
  ohlási chybu _The property $title of the model App\Models\Post is private. Properties of a model must be protected (or public)..._
* Pre __každý__ stĺpec DB tabuľky musí model obsahovať vlastnosť s rovnakým názvom. Ak v tabuľke existuje stĺpec, ku ktorému v modeli nie je
  vlastnosť, framework pri načítaní dát vyhodí výnimku so zoznamom chýbajúcich vlastností.
* Typované vlastnosti inicializujte (napr. `= null`), inak čítanie vlastnosti nového modelu skončí chybou _must not be accessed before
  initialization_.

Prečo práve tieto požiadavky? Pri načítaní dát framework vytvára inštancie modelu sám, a preto nemôže konštruktoru odovzdať žiadne parametre.
Hodnoty vlastností číta a nastavuje kód triedy `Model`, teda predka – a ten k vlastnostiam označeným `private` v potomkovi nemá prístup.

### Názov tabuľky

Názov tabuľky nemusíte nikde nastavovať, framework ho odvodí z názvu triedy: prevedie ho na malé písmená a vytvorí __anglické množné číslo__.
Preto platia tieto odporúčania:

* názov triedy modelu píšte v angličtine a v jednotnom čísle (`Post`, `Category`, `User`),
* tabuľku pomenujte v angličtine, v množnom čísle a malými písmenami (`posts`, `categories`, `users`),
* primárny kľúč pomenujte `id` a označte ho `AUTO_INCREMENT`.

| Model | Tabuľka |
|---|---|
| `Post`, `User`, `Comment` | `posts`, `users`, `comments` |
| `Category`, `Reply` | `categories`, `replies` |
| `BlogPost` | `blogposts` (veľké písmená v strede názvu sa nezachovajú a podčiarnik sa nepridá) |

Tento princíp sa nazýva __konvencia pred konfiguráciou__ (_convention over configuration_): ak dodržíte dohodnuté pravidlá pomenovania, nemusíte
nič nastavovať. Názvy tried, tabuliek a stĺpcov preto píšte anglicky; texty, ktoré vidí používateľ (nadpisy, tlačidlá, chybové hlášky), slovensky.

Ak sa tabuľka volá inak, než by framework odvodil (napr. pracujete s existujúcou databázou), nastavte jej názov v modeli statickou vlastnosťou
`$tableName`:

```php
class Article extends Model
{
    protected static ?string $tableName = 'clanky';   // namiesto odvodeného názvu "articles"
    // ...
}
```

Ak tabuľka s odvodeným názvom neexistuje, framework vypíše, aký názov odvodil, a poradí, ako chybu opraviť:

```
The table `clanoks` for the model App\Models\Clanok does not exist. The name of the table is derived from the name of the class as an
English plural (e.g. Post -> posts, Category -> categories, but Clanok -> clanoks). Create the table, or set its name in the model:
protected static ?string $tableName = 'clanoks';
```

> __Poznámka:__ Model nemusí nutne spolupracovať s databázou (napr. trieda, ktorá len drží údaje z kontaktného formulára). Potom ani nemusí mať
> predka `Framework\Core\Model`.

## Príklad: model príspevku krok za krokom

Model príspevku z tohto príkladu používajú aj nasledujúce kapitoly. Celú aplikáciu s príspevkami (zoznam, pridanie, úprava, zmazanie) postupne
vytvoríte v kapitole [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md).

__1. Vytvorte tabuľku.__ Každý príspevok má autora – stĺpec `userId` odkazuje na používateľa v tabuľke `users`, ktorú obsahuje už šablóna
aplikácie. Autora budú ďalšie kapitoly potrebovať, aby príspevok mohol upraviť a zmazať len ten, kto ho napísal. Stĺpec `published` určuje, či
je príspevok zverejnený, a `createdAt` čas vytvorenia, ktorý doplní databáza sama:

```sql
CREATE TABLE `posts` (
    `id`        INT AUTO_INCREMENT PRIMARY KEY,
    `userId`    INT NOT NULL,
    `title`     VARCHAR(100) NOT NULL,
    `text`      TEXT NOT NULL,
    `published` TINYINT(1) NOT NULL DEFAULT 0,
    `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`userId`) REFERENCES `users` (`id`) ON DELETE CASCADE
);

-- skúšobné príspevky používateľa admin (id 1 zo šablóny)
INSERT INTO `posts` (`userId`, `title`, `text`, `published`)
VALUES (1, 'Prvý príspevok', 'Text prvého príspevku.', 1),
       (1, 'Druhý príspevok', 'Text druhého príspevku.', 0);
```

Príkazy uložte do nového súboru v adresári `migrations/`, napr. `migrations/2026-12-05-01-create-posts.sql`, a spustite nástroj, ktorý ho
v databáze vykoná:

```bash
docker compose -f docker/docker-compose.yml exec web php tools/migrate.php
```

Takto tabuľka vznikne bez straty existujúcich dát a vaši spolužiaci z tímu ju po stiahnutí zmien z gitu vytvoria rovnakým príkazom. Podrobnosti
nájdete v kapitole [Zmeny databázovej schémy](32-Zmeny-databázovej-schémy.md).

__2. Vytvorte triedu modelu.__ Model obsahuje vlastnosti pre všetky stĺpce a ich _get_ a _set_ metódy. Okrem toho môže obsahovať ďalšie metódy,
ktoré pripravujú dáta na zobrazenie (napr. metódu, ktorá vráti skrátený text do zoznamu), nemal by však obsahovať aplikačnú logiku. Súbor
`App/Models/Post.php`:

```php
<?php

namespace App\Models;

use Framework\Core\Model;

class Post extends Model
{
    protected ?int $id = null;
    protected ?int $userId = null;        // autor príspevku (cudzí kľúč do tabuľky users)
    protected ?string $title = null;
    protected ?string $text = null;
    protected ?bool $published = null;
    protected ?string $createdAt = null;  // doplní databáza (DEFAULT CURRENT_TIMESTAMP)

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function setUserId(int $userId): void
    {
        $this->userId = $userId;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    public function setText(string $text): void
    {
        $this->text = $text;
    }

    public function isPublished(): bool
    {
        return $this->published === true;
    }

    public function setPublished(bool $published): void
    {
        $this->published = $published;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }
}
```

> __Poznámka:__ Metódy `setId()` a `setCreatedAt()` zvyčajne nevytvárate. Hodnotu primárneho kľúča vygeneruje databáza pri vložení záznamu
> (`AUTO_INCREMENT`) a čas vytvorenia doplní predvolená hodnota stĺpca. Framework obe hodnoty po uložení sám načíta do modelu.

__3. Vyskúšajte model.__ Najrýchlejšie overíte, či model funguje, v ľubovoľnej akcii kontroléra: všetky príspevky pošlete do pohľadu. Metóda
`Post::getAll()` vráti pole všetkých príspevkov (podrobne v kapitole [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md)):

```php
use App\Models\Post;

// ...

    public function index(Request $request): Response
    {
        return $this->html(['posts' => Post::getAll()]);
    }
```

Ak framework nenájde tabuľku alebo sa model nezhoduje s tabuľkou, uvidíte výnimku s popisom problému (pozri [Časté chyby](#časté-chyby)). Ako
s dátami ďalej pracovať, sa dozviete v kapitolách [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md),
[Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md) a [Zmazanie dát modelu z DB](17-Zmazanie-dát-modelu-z-DB.md).

## Dátové typy

Pri načítaní z databázy framework vloží hodnoty stĺpcov do vlastností modelu. Typy vlastností zvoľte podľa typu stĺpca:

| Typ stĺpca v DB | Typ vlastnosti v PHP | Poznámka |
|---|---|---|
| `INT`, `BIGINT` | `?int` | |
| `FLOAT`, `DOUBLE` | `?float` | |
| `DECIMAL` | `?string` | Hodnota príde ako reťazec, napr. `"12.50"`, aby sa nestratila presnosť. |
| `VARCHAR`, `TEXT` | `?string` | |
| `TINYINT(1)` (logická hodnota) | `?bool` | V DB je `0` alebo `1`, v modeli `false` alebo `true`. _Get_ metódu pomenujte napr. `isPublished()`. |
| `DATE`, `DATETIME`, `TIMESTAMP` | `?string` | Napr. `"2026-03-15 14:30:00"`. Pri ukladaní použite rovnaký formát, napr. `date('Y-m-d H:i:s')`. |

Dátum v pohľade naformátujete napr. takto: `<?= date('j. n. Y', strtotime($post->getCreatedAt())) ?>` (vypíše `15. 3. 2026`).

> __Prečo `?int` a nie `int`, keď je stĺpec `NOT NULL`?__ Nový model, ktorý ešte nie je uložený v databáze, primárny kľúč nemá – jeho hodnota je
> `null` až do zavolania `save()`. Podobne vlastnosti, ktoré ešte používateľ nevyplnil. Typ s `?` vám umožní model vytvoriť „prázdny“ a naplniť
> ho postupne.

## Vlastnosti, ktoré nie sú v databáze

Model môže obsahovať aj vlastnosti, ktoré nemajú zodpovedajúci stĺpec v DB tabuľke (napr. pomocné hodnoty). Framework ich pri načítaní ani
ukladaní nepoužije. Do JSON reprezentácie modelu sa dostanú, len ak ich vymenujete v zozname `$jsonFields` (pozri
[Tvorba Web API](28-Tvorba-Web-API.md#model-priamo-v-json-zoznam-jsonfields)).

## Väzby medzi tabuľkami

Väzby medzi tabuľkami sa v relačnej databáze vytvárajú pomocou __cudzích kľúčov__. Pri väzbe 1:N (napr. jeden používateľ napíše veľa príspevkov)
má tabuľka na strane „N“ stĺpec, ktorý obsahuje primárny kľúč záznamu na strane „1“. Presne tak vyzerá tabuľka `posts` z príkladu vyššie:
stĺpec `userId` obsahuje `id` autora z tabuľky `users` a riadok ``FOREIGN KEY (`userId`) REFERENCES `users` (`id`)`` z neho robí cudzí kľúč.
V modeli je takýto stĺpec obyčajnou vlastnosťou (`protected ?int $userId`) s metódami `getUserId()` a `setUserId()`.

Stĺpec s cudzím kľúčom pomenujte podľa konvencie: názov modelu s malým začiatočným písmenom a `Id` (`userId`, `categoryId`, `postId`). Framework
potom vie súvisiace záznamy (napr. autora príspevku) načítať bez ďalšieho nastavovania – ako, sa dozviete v kapitole
[Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md#načítanie-súvisiacich-záznamov).

> __Tip:__ Obmedzenie `FOREIGN KEY` v databáze nie je pre framework povinné, ale odporúčame ho. Databáza potom sama zabráni uloženiu príspevku
> s neexistujúcim používateľom. Časť `ON DELETE CASCADE` určuje, že pri zmazaní používateľa sa zmažú aj jeho príspevky (pozri
> [Zmazanie dát modelu z DB](17-Zmazanie-dát-modelu-z-DB.md)).

Väzbu „mnoho k mnohým“ (M:N, napr. príspevok má viac štítkov a štítok patrí viacerým príspevkom) vytvoríte pomocou spojovacej tabuľky
s vlastným modelom. Ako ju vytvoriť, čítať a zapisovať, nájdete v kapitole [Zložitejšie SQL dopyty](18-Zložitejšie-SQL-dopyty.md#väzba-mn).

## Práca s modelom v kontroléri

Všetky operácie s modelom by sa mali vykonávať v samostatnom kontroléri určenom pre daný model. Preto je napríklad vhodné, aby model `Post` mal svoj
kontrolér `PostController`, ktorý bude obsahovať všetku aplikačnú logiku spojenú s týmto modelom.

> __Pozor!__ Nový kontrolér je predvolene prístupný len prihláseným používateľom. Ak majú byť niektoré jeho akcie (napr. zoznam príspevkov)
> dostupné aj bez prihlásenia, prepíšte v ňom metódu `authorize()`, napr. `return $action === 'index' || $this->user->isLoggedIn();`.
> Pozri [Autorizácia](26-Autorizácia.md).

Hranica medzi „prípravou dát“ a „aplikačnou logikou“ nie je vždy ostrá. Ako pomôcka poslúži otázka: _Týka sa metóda len údajov jedného záznamu?_
Metóda `getShortText()`, ktorá skráti text príspevku na 100 znakov, alebo `getFullName()`, ktorá spojí meno a priezvisko, patria do modelu.
Rozhodnutie, či smie používateľ príspevok upraviť, čo sa stane po uložení alebo kam sa má presmerovať, patria do kontroléra.

## Časté chyby

- __Tabuľka neexistuje.__ Výnimka _The table \`...\` for the model ... does not exist_ znamená, že framework odvodil iný názov tabuľky, ako máte
  v databáze, alebo ste tabuľku ešte nevytvorili (nespustili ste migráciu). Skontrolujte názov triedy, alebo nastavte `$tableName`.
- __V tabuľke je stĺpec navyše.__ Výnimka _Database table \`posts\` contains columns that do not have corresponding properties in model class..._
  vymenúva stĺpce, ku ktorým v modeli chýba vlastnosť. Typicky ste pridali stĺpec do tabuľky a zabudli upraviť model. Doplňte vlastnosť (aj
  s _get_ a _set_ metódou).
- __Vlastnosť je `private`.__ Framework ohlási chybu _The property $... of the model ... is private_. Používajte `protected`.
- __Neinicializovaná typovaná vlastnosť.__ Zápis `protected ?string $text;` bez `= null` spôsobí chybu _must not be accessed before
  initialization_ pri čítaní vlastnosti nového modelu.
- __Slovenské názvy tried.__ Z modelu `Prispevok` vznikne tabuľka `prispevoks`. Pomenúvajte modely anglicky, alebo nastavte `$tableName`.
- __Zabudnutý menný priestor alebo `use`.__ Trieda modelu musí mať `namespace App\Models;` a v kontroléri ju musíte importovať
  (`use App\Models\Post;`), inak PHP triedu nenájde.

## Zhrnutie

- Model je trieda v `App/Models`, ktorá dedí od `Framework\Core\Model` a reprezentuje jednu tabuľku; jedna inštancia zodpovedá jednému riadku.
- Každý stĺpec tabuľky musí mať v modeli vlastnosť s rovnakým názvom, označenú `protected` (alebo `public`) a inicializovanú.
- Názov tabuľky sa odvodí z anglického názvu triedy v množnom čísle; iný názov nastavíte vlastnosťou `$tableName`.
- Väzby 1:N vytvoríte cudzím kľúčom pomenovaným podľa konvencie (`userId`).
- Model pripravuje dáta, aplikačná logika patrí do kontroléra.

## Otázky a úlohy na precvičenie

1. Aké tabuľky odvodí framework pre modely `Category`, `Person`, `Address` a `OrderItem`? Overte si odpoveď vytvorením modelu bez tabuľky a
   prečítaním chybovej hlášky.
2. Vytvorte (migráciou) tabuľku `products` so stĺpcami `id`, `name` (`VARCHAR`), `price` (`DECIMAL(10,2)`), `inStock` (`TINYINT(1)`) a
   `createdAt` (`DATETIME`) a k nej model `Product` so správnymi typmi vlastností a _get_ metódou `isInStock(): bool`.
3. Pridajte do tabuľky `posts` nový stĺpec bez toho, aby ste upravili model. Akú chybu uvidíte a prečo ju framework hlási?
4. Zmeňte v modeli `Post` jednu vlastnosť na `private` a otvorte zoznam príspevkov. Akú chybu uvidíte? Vysvetlite, prečo framework nedokáže
   pracovať s vlastnosťou označenou `private`, ale s vlastnosťou označenou `protected` áno.
5. Navrhnite tabuľky a modely pre jednoduchý systém hodnotenia filmov: používatelia, filmy a hodnotenia (každý používateľ môže hodnotiť veľa filmov
   a každý film môže mať veľa hodnotení). Aké cudzie kľúče budú tabuľky obsahovať?

## Pre pokročilých

### Nepravidelné množné čísla

O preklad názvu modelu na názov tabuľky sa stará pomocná trieda `Framework\Support\Inflect`. Pozná nielen pravidelné tvary, ale aj niektoré
výnimky: `Person` → `people`, `Child` → `children`, `News` → `news`, `Address` → `addresses`, `Status` → `statuses`. Jej pravidlá však nepokrývajú
všetky slová a niekedy vytvoria nesprávny tvar (napr. z modelu `Human` vznikne tabuľka `humen`). Ak si nie ste istí, nastavte `$tableName`.

### Odlišné názvy primárneho kľúča a stĺpcov

Okrem `$tableName` môžete v modeli nastaviť aj názov primárneho kľúča a mapovanie stĺpcov na vlastnosti:

```php
class Post extends Model
{
    protected static ?string $tableName = 'articles';        // názov DB tabuľky (namiesto odvodeného posts)
    protected static ?string $primaryKey = 'post_id';        // názov stĺpca s primárnym kľúčom
    protected static array $columnsMap = [                   // mapovanie: stĺpec v DB => vlastnosť modelu
        'post_id' => 'id',
        'created_at' => 'createdAt',
    ];

    protected ?int $id = null;
    protected ?string $text = null;
    protected ?string $createdAt = null;
}
```

Statické vlastnosti patria triede, nie jednotlivým inštanciám, a framework ich preto pri načítaní ani ukladaní dát nepovažuje za stĺpce.

### Konvencie SnakeConventions a vlastné konvencie

Ak v DB používate názvy stĺpcov v tvare `snake_case` (napr. `created_at`) a v modeloch `camelCase` (napr. `createdAt`), nemusíte mapovanie uvádzať
pre každý stĺpec. Stačí v metóde `framework()` v súbore `App/Configuration.php` nastaviť `dbConventionsClass: \Framework\DB\SnakeConventions::class`.
Porovnanie oboch konvencií:

| | `DefaultConventions` (predvolená) | `SnakeConventions` |
|---|---|---|
| model `BlogPost` → tabuľka | `blogposts` | `blog_posts` |
| stĺpec → vlastnosť | `createdAt` → `createdAt` (bez zmeny) | `created_at` → `createdAt` |
| primárny kľúč | `id` | `id` |
| cudzí kľúč na model `User` | `userId` | `user_id` |

Pri `SnakeConventions` teda názov vlastnosti __nie je__ rovnaký ako názov stĺpca. Konvenciu si zvoľte na začiatku projektu a dodržiavajte ju vo
všetkých tabuľkách. Ak by ste potrebovali úplne vlastné pravidlá, môžete si vytvoriť triedu implementujúcu rozhranie `Framework\DB\IDbConvention`
a nastaviť ju v parametri `dbConventionsClass`. Ak trieda neexistuje alebo rozhranie neimplementuje, framework hneď pri štarte vyhodí výnimku
`InvalidArgumentException` so zrozumiteľnou správou.

### Dátum ako objekt

Vlastnosti typu objekt (napr. `DateTime`) framework do DB uložiť nevie. Ak chcete s dátumom pracovať ako s objektom, ponechajte vlastnosť typu
`?string` a objekt vytvorte v samostatnej metóde:

```php
    public function getCreatedAtDate(): ?\DateTimeImmutable
    {
        return $this->createdAt === null ? null : new \DateTimeImmutable($this->createdAt);
    }
```
