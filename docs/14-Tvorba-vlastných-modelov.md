# Tvorba vlastného modelu

Ak chcete, aby vaša aplikácia spolupracovala s databázou, je potrebné si vytvoriť __model__. Model predstavuje entitu (napr. príspevok,
používateľa, objednávku), ktorá má zvyčajne reprezentáciu v databáze vo forme __tabuľky__. Jedna aplikácia zvyčajne obsahuje viacero modelov a aj
v databáze sa bude nachádzať viacero DB tabuliek.

V tejto kapitole sa dozviete:

- čo je objektovo-relačné mapovanie a vzor _Active Record_,
- ako vytvoriť triedu modelu a aké pravidlá musí spĺňať,
- ako framework odvodí z názvu triedy názov tabuľky a ako túto konvenciu zmeniť,
- aké dátové typy atribútov zvoliť podľa typov stĺpcov,
- ako modelovať väzby medzi tabuľkami vrátane väzby M:N,
- na aké chyby si pri tvorbe modelov dať pozor.

## Objekty v PHP, riadky v databáze

V PHP pracujete s __objektmi__, ktoré majú atribúty a metódy. Relačná databáza pozná __tabuľky__ so stĺpcami a riadkami. Ak chcete príspevok
z databázy zobraziť, musíte riadok tabuľky preniesť do objektu, a ak chcete nový príspevok uložiť, musíte hodnoty atribútov objektu preniesť do
SQL príkazu `INSERT`. Tento prevod sa nazýva __objektovo-relačné mapovanie__ (angl. _Object-Relational Mapping_, ORM).

| Svet PHP | Svet databázy |
|---|---|
| trieda `Post` | tabuľka `posts` |
| inštancia `$post` | jeden riadok tabuľky |
| atribút `$post->text` | stĺpec `text` |
| atribút `$post->id` | primárny kľúč `id` |

Bez frameworku by ste museli pre každú tabuľku písať SQL príkazy a ručne kopírovať hodnoty medzi poľami a objektmi. Vaííčko to robí za vás.
Používa pritom prístup nazývaný __Active Record__: model nesie dáta jedného riadku a zároveň vie sám seba načítať, uložiť a zmazať
(`Post::getOne()`, `$post->save()`, `$post->delete()`). Rovnaký prístup používajú aj veľké frameworky, napr. _Eloquent_ v Laraveli. Všetky tieto
schopnosti model zdedí od spoločného predka `Framework\Core\Model`, a preto môže byť vaša trieda modelu veľmi jednoduchá.

## Ako si vytvoriť vlastný model

Súbor s triedou modelu je potrebné umiestniť do adresára `App/Models` (menný priestor `App\Models`). Ak chcete, aby model mal schopnosť čítať a
zapisovať z/do databázy, je potrebné, aby mal ako predka triedu `Framework\Core\Model`. Trieda modelu musí spĺňať tieto požiadavky:

* Model musí mať konštruktor bez parametrov (alebo žiadny),
* atribúty modelov musia byť označené `protected` (alebo `public`), atribúty označené `private` framework nedokáže uložiť do DB,
* pre __každý__ stĺpec DB tabuľky musí model obsahovať atribút s rovnakým názvom. Ak v tabuľke existuje stĺpec, ku ktorému v modeli nie je atribút,
  framework pri načítaní dát vyhodí výnimku so zoznamom chýbajúcich atribútov.

Prečo práve tieto požiadavky? Pri načítaní dát framework vytvára inštancie modelu sám (pomocou PDO v režime `PDO::FETCH_CLASS`), a preto nemôže
konštruktoru odovzdať žiadne parametre. Hodnoty atribútov pri ukladaní číta kód triedy `Model`, teda predka – a ten k atribútom označeným
`private` v potomkovi nemá prístup. Zoznam stĺpcov tabuľky si framework zistí príkazom `DESCRIBE` a výsledok si pre každý model zapamätá, takže
sa tento dopyt vykoná najviac raz za žiadosť.

Ďalšie konvencie nie sú povinné, ale značne vám zjednodušia prácu s modelom:

* Atribút modelu predstavujúci primárny kľúč je vhodné pomenovať `id`, v DB tabuľke by mal byť primárny kľúč označený atribútom `AUTO_INCREMENT`,
* názov triedy by mal byť v angličtine a v jednotnom čísle,
* názov tabuľky v DB by mal byť v angličtine, v množnom čísle a malými písmenami (napr. model `Post` a tabuľka `posts`), potom je framework schopný
  automaticky prepojiť model a DB tabuľku.

Tento princíp sa nazýva __konvencia pred konfiguráciou__ (_convention over configuration_): ak dodržíte dohodnuté pravidlá pomenovania, nemusíte
nič nastavovať. Nastavovať musíte len to, čím sa od konvencie odchyľujete.

O preklad názvu modelu na názov tabuľky sa stará pomocná trieda `Framework\Support\Inflect`. Názov triedy prevedie na malé písmená a pomocou
pravidiel anglickej gramatiky vytvorí jeho množné číslo. Preto je dôležité, aby názvy modelov boli v angličtine. Trieda pozná nielen pravidelné
tvary, ale aj niektoré výnimky:

| Model | Tabuľka |
|---|---|
| `Post`, `User`, `Comment` | `posts`, `users`, `comments` |
| `Category`, `Reply` | `categories`, `replies` |
| `Address`, `Status` | `addresses`, `statuses` |
| `Person`, `Child` | `people`, `children` |
| `News` | `news` |
| `BlogPost` | `blogposts` (predvolená konvencia veľké písmená v strede názvu nezachová a podčiarnik nepridá; s konvenciou `SnakeConventions` vznikne `blog_posts`) |

> __Pozor!__ Pravidlá triedy `Inflect` nepokrývajú všetky slová a niekedy vytvoria nesprávny tvar (napr. z modelu `Human` vznikne tabuľka `humen`).
> Ak si nie ste istí, aký názov tabuľky framework odvodí, alebo sa vám odvodený názov nepáči, nastavte ho v modeli priamo pomocou statického atribútu
> `$tableName` (pozri časť [Odlišné názvy tabuliek a stĺpcov](#odlišné-názvy-tabuliek-a-stĺpcov)). Na základe názvu triedy sa názov tabuľky odvodí
> len vtedy, ak `$tableName` nie je nastavený.

> __Poznámka:__ Model nemusí nutne spolupracovať s databázou (napr. trieda, ktorá len drží údaje z kontaktného formulára). Potom ani nemusí mať
> predka `Framework\Core\Model`.

## Príklad: model príspevku krok za krokom

> __Tip:__ Hotovú a úplnú verziu modelu príspevku, ktorý v tejto a nasledujúcich kapitolách postupne vytvoríme, nájdete vo vzorovom
> príklade [crud-example](https://github.com/thevajko/crud-example) (pozri [Ako používať framework](05-Ako-používať-framework.md#vzorový-príklad-príspevky)).

__1. Vytvorte tabuľku.__ Najskôr pripravte tabuľku v databáze, ideálne v SQL skripte v adresári `docker/sql` (pozri
[Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md)). Každý príspevok má autora – stĺpec `userId` odkazuje na používateľa
v tabuľke `users`, ktorú obsahuje už šablóna aplikácie (väzbám medzi tabuľkami sa venuje časť [Väzby medzi tabuľkami](#väzby-medzi-tabuľkami)).
Autora budú ďalšie kapitoly potrebovať, aby príspevok mohol upraviť a zmazať len ten, kto ho napísal:

```sql
CREATE TABLE `posts`
(
    `id`     INT AUTO_INCREMENT PRIMARY KEY,
    `text`   TEXT NOT NULL,
    `userId` INT  NOT NULL,
    FOREIGN KEY (`userId`) REFERENCES `users` (`id`)
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- skúšobné príspevky používateľa admin (id 1 zo šablóny)
INSERT INTO `posts` (`text`, `userId`)
VALUES ('Prvý príspevok', 1),
       ('Druhý príspevok', 1);
```

__2. Vytvorte triedu modelu.__ Model by mal obsahovať všetky atribúty a ich _get_ a _set_ metódy. Okrem toho môže obsahovať ďalšie metódy, ktorých
úlohou je pripraviť dáta pre aplikačnú logiku kontroléra (napr. metódu, ktorá vráti skrátený text na zobrazenie v zozname). Nemal by však obsahovať
žiadnu aplikačnú logiku! Súbor `App/Models/Post.php`:

```php
<?php

namespace App\Models;

use Framework\Core\Model;

class Post extends Model
{
    protected ?int $id = null;
    protected ?string $text = null;
    protected ?int $userId = null;   // autor príspevku (cudzí kľúč do tabuľky users)

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    public function setText(string $text): void
    {
        $this->text = $text;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function setUserId(int $userId): void
    {
        $this->userId = $userId;
    }
}
```

> __Poznámka:__ `setId()` metódu zvyčajne nevytvárate, pretože o vkladanie správnej hodnoty do tohto atribútu sa stará DB server pri vkladaní modelu do DB
> (ak má primárny kľúč v DB tabuľke nastavený atribút `AUTO_INCREMENT`).

> __Pozor!__ Typované atribúty inicializujte (napr. `= null`). Ak by ste napr. pri novom modeli čítali neinicializovaný atribút, PHP vyhodí chybu.

__3. Vyskúšajte model.__ Najrýchlejšie overíte, či model funguje, v ľubovoľnej akcii kontroléra, napr. tak, že všetky príspevky pošlete do
pohľadu:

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

## Odlišné názvy tabuliek a stĺpcov

Niekedy konvenciu dodržať nemôžete, napr. ak pracujete s existujúcou databázou. Ak sa názov tabuľky, primárneho kľúča alebo stĺpcov líši od
konvencií, môžete ich v modeli nastaviť pomocou statických atribútov:

```php
class Post extends Model
{
    protected static ?string $tableName = 'articles';        // názov DB tabuľky (namiesto odvodeného posts)
    protected static ?string $primaryKey = 'post_id';        // názov stĺpca s primárnym kľúčom
    protected static array $columnsMap = [                   // mapovanie: stĺpec v DB => atribút modelu
        'post_id' => 'id',
        'created_at' => 'createdAt',
    ];

    protected ?int $id = null;
    protected ?string $text = null;
    protected ?string $createdAt = null;
}
```

Statické atribúty patria triede, nie jednotlivým inštanciám, a framework ich preto pri načítaní ani ukladaní dát nepovažuje za stĺpce.

Ak v DB používate názvy stĺpcov v tvare `snake_case` (napr. `created_at`) a v modeloch `camelCase` (napr. `createdAt`), nemusíte mapovanie uvádzať pre
každý stĺpec. Stačí v metóde `framework()` v súbore `App/Configuration.php` nastaviť
`dbConventionsClass: \Framework\DB\SnakeConventions::class` (alebo triedu importovať príkazom `use`). Porovnanie oboch konvencií:

| | `DefaultConventions` (predvolená) | `SnakeConventions` |
|---|---|---|
| model `BlogPost` → tabuľka | `blogposts` | `blog_posts` |
| stĺpec → atribút | `createdAt` → `createdAt` (bez zmeny) | `created_at` → `createdAt` |
| primárny kľúč | `id` | `id` |
| cudzí kľúč na model `User` | `userId` | `user_id` |

> __Poznámka:__ `SnakeConventions` názov modelu najskôr prevedie na `snake_case` a až potom na množné číslo, takže z modelu `BlogPost` vznikne
> tabuľka `blog_posts`. Ak sa vaša tabuľka volá inak (napr. `blogposts`), nastavte v modeli `$tableName`.

Konvenciu si zvoľte na začiatku projektu a dodržiavajte ju vo všetkých tabuľkách. Ak by ste potrebovali úplne vlastné pravidlá, môžete si vytvoriť
triedu implementujúcu rozhranie `Framework\DB\IDbConvention` a nastaviť ju v parametri `dbConventionsClass`. Ak trieda neexistuje alebo
rozhranie neimplementuje, framework hneď pri štarte vyhodí výnimku `InvalidArgumentException` so zrozumiteľnou správou.

## Dátové typy

Pri načítaní z databázy framework vloží hodnoty stĺpcov do atribútov modelu. Typy atribútov zvoľte podľa typu stĺpca:

| Typ stĺpca v DB | Typ atribútu v PHP | Poznámka |
|---|---|---|
| `INT`, `BIGINT` | `?int` | |
| `FLOAT`, `DOUBLE` | `?float` | |
| `DECIMAL` | `?string` | Hodnota príde ako reťazec, napr. `"12.50"`, aby sa nestratila presnosť. |
| `VARCHAR`, `TEXT` | `?string` | |
| `DATE`, `DATETIME`, `TIMESTAMP` | `?string` | Napr. `"2024-03-15 14:30:00"`. Pri ukladaní použite rovnaký formát, napr. `date('Y-m-d H:i:s')`. |
| `TINYINT(1)` (logická hodnota) | `?int` | V DB je `0` alebo `1`. _Get_ metóda môže vracať `bool`, napr. `return $this->active === 1;` |

Ak stĺpec v DB môže obsahovať hodnotu `NULL`, atribút musí byť typu, ktorý `null` pripúšťa (napr. `?string`). Atribúty typu objekt (napr. `DateTime`)
framework do DB uložiť nevie. Ak chcete s dátumom pracovať ako s objektom, ponechajte atribút typu `?string` a objekt vytvorte v _get_ metóde:

```php
    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt === null ? null : new \DateTimeImmutable($this->createdAt);
    }
```

> __Prečo `?int` a nie `int`, keď je stĺpec `NOT NULL`?__ Nový model, ktorý ešte nie je uložený v databáze, primárny kľúč nemá – jeho hodnota je
> `null` až do zavolania `save()`. Podobne atribúty, ktoré ešte používateľ nevyplnil. Typ s `?` vám umožní model vytvoriť „prázdny“ a naplniť ho
> postupne.

## Atribúty, ktoré nie sú v databáze

Model môže obsahovať aj atribúty, ktoré nemajú zodpovedajúci stĺpec v DB tabuľke (napr. pomocné hodnoty). Framework ich pri načítaní ani ukladaní
nepoužije. Pozor však, ak sú `protected` alebo `public`, objavia sa v JSON reprezentácii modelu (pozri [Tvorba Web API](28-Tvorba-Web-API.md)).

## Väzby medzi tabuľkami

Väzby medzi tabuľkami sa v relačnej databáze vytvárajú pomocou __cudzích kľúčov__. Pri väzbe 1:N (napr. jeden používateľ napíše veľa príspevkov)
má tabuľka na strane „N“ stĺpec, ktorý obsahuje primárny kľúč záznamu na strane „1“. Presne tak vyzerá tabuľka `posts` z príkladu vyššie:
stĺpec `userId` obsahuje `id` autora z tabuľky `users` a riadok ``FOREIGN KEY (`userId`) REFERENCES `users` (`id`)`` z neho robí cudzí kľúč.
V modeli je takýto stĺpec obyčajným atribútom (`protected ?int $userId`) s metódami `getUserId()` a `setUserId()`.

Ak pomenujete stĺpec s cudzím kľúčom podľa konvencie (názov modelu s malým začiatočným písmenom + `Id`, pri `SnakeConventions` `user_id`),
framework vie súvisiace záznamy načítať bez ďalšieho nastavovania metódami `getOneRelated()` a `getAllRelated()` (pozri
[Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md)).

> __Tip:__ Obmedzenie `FOREIGN KEY` v databáze nie je pre framework povinné, ale odporúčame ho. Databáza potom sama zabráni uloženiu príspevku
> s neexistujúcim používateľom alebo zmazaniu používateľa, ktorý má príspevky.

### Väzba M:N

Väzbu „mnoho k mnohým“ (napr. príspevok môže mať viac štítkov a štítok môže byť pri viacerých príspevkoch) vytvoríte pomocou spojovacej tabuľky, ktorá
má vlastný model. Framework nepodporuje zložené primárne kľúče, preto aj spojovacia tabuľka musí mať vlastný primárny kľúč `id`:

```sql
CREATE TABLE `posttags`
(
    `id`     INT AUTO_INCREMENT PRIMARY KEY,
    `postId` INT NOT NULL,
    `tagId`  INT NOT NULL
);
```

Model `PostTag` (tabuľka `posttags`) bude mať atribúty `id`, `postId` a `tagId`. Štítky príspevku potom načítate takto:

```php
$tags = [];
foreach ($post->getAllRelated(PostTag::class) as $postTag) {
    $tags[] = $postTag->getOneRelated(Tag::class);
}
```

Viac o načítaní súvisiacich záznamov nájdete v článku [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md).

> __Poznámka:__ Model môže obsahovať aj statický atribút `$fillable` so zoznamom atribútov, ktoré je možné nastaviť z formulára metódou
> `setFromRequest()`. Pozri [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md).

## Práca s modelom v kontroléri

Všetky operácie s modelom by sa mali vykonávať v samostatnom kontroléri určenom pre daný model. Preto je napríklad vhodné, aby model `Post` mal svoj
kontrolér `PostController`, ktorý bude obsahovať všetku aplikačnú logiku spojenú s týmto modelom.

> __Poznámka:__ Nezabudnite, že aplikačnú logiku by ste mali v architektúre MVC vždy riešiť vo vrstve kontrolérov!

> __Pozor!__ Nový kontrolér je predvolene prístupný len prihláseným používateľom. Ak majú byť niektoré jeho akcie (napr. zoznam príspevkov)
> dostupné aj bez prihlásenia, prepíšte v ňom metódu `authorize()`, napr. `return $action === 'index' || $this->user->isLoggedIn();`.
> Pozri [Autorizácia](26-Autorizácia.md).

Hranica medzi „prípravou dát“ a „aplikačnou logikou“ nie je vždy ostrá. Ako pomôcka poslúži otázka: _Týka sa metóda len údajov jedného záznamu?_
Metóda `getShortText()`, ktorá skráti text príspevku na 100 znakov, alebo `getFullName()`, ktorá spojí meno a priezvisko, patria do modelu.
Rozhodnutie, či smie používateľ príspevok upraviť, čo sa stane po uložení alebo kam sa má presmerovať, patria do kontroléra.

## Časté chyby

- __Tabuľka neexistuje.__ Výnimka _Query failed: SQLSTATE[42S02]: Base table or view not found: 1146 Table 'vaiicko_db.xyz' doesn't exist_
  znamená, že framework odvodil iný názov tabuľky, ako máte v databáze. Skontrolujte názov triedy, pravidlá triedy `Inflect`, alebo nastavte
  `$tableName`.
- __V tabuľke je stĺpec navyše.__ Výnimka _Database table `posts` contains columns that do not have corresponding properties in model class..._
  vymenúva stĺpce, ku ktorým v modeli chýba atribút. Doplňte atribút, alebo stĺpec z tabuľky odstráňte.
- __Atribút je `private`.__ Dáta sa síce načítajú, ale pri ukladaní framework hodnotu nevidí a do databázy uloží `NULL` (alebo príkaz zlyhá na
  obmedzení `NOT NULL`). Používajte `protected`.
- __Neinicializovaný typovaný atribút.__ Zápis `protected ?string $text;` bez `= null` spôsobí chybu _must not be accessed before initialization_
  pri čítaní atribútu nového modelu.
- __Slovenské názvy tried.__ Z modelu `Prispevok` vznikne tabuľka `prispevoks`. Pomenúvajte modely anglicky, alebo nastavte `$tableName`.
- __Zabudnutý menný priestor alebo `use`.__ Trieda modelu musí mať `namespace App\Models;` a v kontroléri ju musíte importovať
  (`use App\Models\Post;`), inak PHP triedu nenájde.

## Zhrnutie

- Model je trieda v `App/Models`, ktorá dedí od `Framework\Core\Model` a reprezentuje jednu tabuľku; jedna inštancia zodpovedá jednému riadku.
- Každý stĺpec tabuľky musí mať v modeli atribút s rovnakým názvom, označený `protected` (alebo `public`) a inicializovaný.
- Názov tabuľky sa odvodí z anglického názvu triedy v množnom čísle; odlišnosti nastavíte atribútmi `$tableName`, `$primaryKey` a `$columnsMap`.
- Väzby 1:N vytvoríte cudzím kľúčom pomenovaným podľa konvencie, väzby M:N spojovacou tabuľkou s vlastným primárnym kľúčom `id`.
- Model pripravuje dáta, aplikačná logika patrí do kontroléra.

## Otázky a úlohy na precvičenie

1. Aké tabuľky odvodí framework pre modely `Category`, `Person`, `Address` a `OrderItem`? Overte si odpoveď vytvorením modelu bez tabuľky a
   prečítaním chybovej hlášky.
2. Vytvorte tabuľku `products` so stĺpcami `id`, `name` (`VARCHAR`), `price` (`DECIMAL(10,2)`), `inStock` (`TINYINT(1)`) a `createdAt`
   (`DATETIME`) a k nej model `Product` so správnymi typmi atribútov a _get_ metódou `isInStock(): bool`.
3. Pridajte do tabuľky `posts` nový stĺpec bez toho, aby ste upravili model. Akú chybu uvidíte a prečo ju framework hlási?
4. Vysvetlite, prečo framework nedokáže uložiť atribút označený `private`, ale atribút označený `protected` áno.
5. Navrhnite tabuľky a modely pre jednoduchý systém hodnotenia filmov: používatelia, filmy a hodnotenia (každý používateľ môže hodnotiť veľa filmov
   a každý film môže mať veľa hodnotení). Aké cudzie kľúče budú tabuľky obsahovať?
