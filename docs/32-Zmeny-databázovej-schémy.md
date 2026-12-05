# Zmeny databázovej schémy

Štruktúra databázy (tzv. __schéma__ – tabuľky, stĺpce, indexy, cudzie kľúče) sa počas semestra mení neustále. V prvom týždni máte tabuľku
`users`, o mesiac pribudnú príspevky, potom obrázok k príspevku, kategórie, štítky... Každá zmena pritom musí prebehnúť nielen vo vašej
databáze, ale aj u spolužiakov v tíme, na počítači vyučujúceho a nakoniec na serveri. Táto kapitola ukazuje, ako to vo Vaííčku robiť
spoľahlivo pomocou __migrácií__.

V tejto kapitole sa dozviete:

- prečo nestačí upraviť skripty v `docker/sql`,
- čo je migrácia a ako ju vytvoriť a vykonať nástrojom `tools/migrate.php`,
- ako zapísať typické zmeny príkazom `ALTER TABLE`,
- ako po zmene upraviť model,
- ako s migráciami pracovať v tíme cez git,
- kedy je v poriadku databázu vytvoriť celú znova a ako zálohovať a preniesť dáta.

## Prečo je zmena schémy problém

Docker konfigurácia frameworku vytvorí databázu podľa skriptov v adresári `docker/sql` (`01-schema.sql`, `02-data.sql`). Databázový kontajner
ich však spustí __len pri prvom štarte__, keď je jeho úložisko dát prázdne. Ak skript neskôr upravíte (napr. do `CREATE TABLE` pridáte
stĺpec), existujúca databáza sa nezmení – skript sa už nikdy nespustí.

Jediný spôsob, ako skripty spustiť znova, je databázu zmazať (`docker compose down -v`) a vytvoriť odznova. Tým však prídete o všetky dáta, ktoré
ste medzičasom zadali, a to isté musí urobiť každý člen tímu. Pri jednej-dvoch zmenách na začiatku projektu to nevadí, v polovici semestra
už áno. Navyše si nikto nepamätá, ktoré zmeny už vo svojej databáze má a ktoré nie.

## Migrácie

__Migrácia__ je SQL súbor, ktorý popisuje jednu zmenu schémy (napr. „pridaj do tabuľky `posts` stĺpec `image`“). Migrácie sú uložené v gite
spolu s kódom, takže ku každej verzii kódu patrí aj zodpovedajúca štruktúra databázy. Vo Vaííčku platí:

- Migrácie sú v adresári `migrations/` v koreni projektu, každá v samostatnom súbore s príponou `.sql`.
- Názov súboru začína __dátumom__ a poradovým číslom v rámci dňa, napr. `2026-12-05-01-add-posts-image.sql`. Nástroj vykonáva migrácie
  v abecednom poradí názvov, a vďaka dátumu na začiatku je to poradie, v akom vznikli.
- Nástroj `tools/migrate.php` vykoná každú migráciu __len raz__. Názvy vykonaných súborov si zapisuje do tabuľky `migrations` v databáze
  (vytvorí si ju sám pri prvom spustení), preto pri ďalšom spustení vykoná už len nové súbory.

Skripty v `docker/sql` teda vytvárajú __počiatočný stav__ databázy a migrácie všetky zmeny po ňom.

```mermaid
flowchart LR
    A["docker/sql/*.sql<br>(len pri prvom štarte)"] --> B[(databáza)]
    C["migrations/*.sql<br>(tools/migrate.php)"] --> B
    B --> D["tabuľka migrations<br>(čo už bolo vykonané)"]
```

### Vytvorenie a vykonanie migrácie

__1. Vytvorte súbor__ v adresári `migrations/`, napr. `migrations/2026-12-05-01-add-posts-image.sql`:

```sql
ALTER TABLE `posts` ADD COLUMN `image` VARCHAR(255) NULL AFTER `text`;
```

__2. Vykonajte migrácie.__ Nástroj beží v kontajneri `web` (tam je PHP a databáza je dostupná pod menom `db`). V koreňovom adresári projektu:

```bash
docker compose -f docker/docker-compose.yml exec web php tools/migrate.php
```

Ak ste v adresári `docker`, stačí `docker compose exec web php tools/migrate.php`. Výstup vyzerá takto:

```
Applying 2026-12-05-01-add-posts-image.sql ... OK
1 migration(s) applied.
```

Ak nie je čo vykonať, nástroj vypíše _The database is up to date (N migration(s) applied)._

__3. Skontrolujte stav.__ Parameter `--status` nič nevykoná, len vypíše všetky migrácie a či už boli vykonané:

```bash
docker compose -f docker/docker-compose.yml exec web php tools/migrate.php --status
```

```
[applied] 2026-12-05-01-create-posts.sql
[pending] 2026-12-05-02-add-posts-image.sql
2 migration(s), 1 pending.
```

__4. Upravte model__ (pozri [Úprava modelu po zmene](#úprava-modelu-po-zmene)) a zmeny (migráciu aj model) commitnite spolu.

> __Poznámka:__ Bez Dockera (napr. pri XAMPP) spustite nástroj priamo v koreňovom adresári projektu: `php tools/migrate.php`. V súbore `.env`
> musí byť vtedy `DB_HOST=localhost`. Ak nástroj spustíte mimo kontajnera s `DB_HOST=db`, skončí hláškou _Cannot connect to the database:
> ..._ s radou spustiť ho v kontajneri `web`.

### Pravidlá pre migrácie

- __Jedna zmena v jednom súbore.__ Súbor síce môže obsahovať viac príkazov oddelených bodkočiarkou, ale ak niektorý z nich zlyhá, tie pred ním
  už zostanú vykonané (MariaDB každú zmenu štruktúry potvrdí okamžite, transakcia ju nevráti). Čím menší súbor, tým ľahšie sa takáto situácia
  opravuje. Tabuľku aj s počiatočnými dátami (`CREATE TABLE` + `INSERT`) je v poriadku dať do jedného súboru.
- __Vykonaný súbor už nikdy neupravujte.__ Nástroj ho druhýkrát nevykoná, takže vaša oprava by sa do žiadnej existujúcej databázy (ani
  k spolužiakom) nedostala a databázy by sa začali líšiť. Ak ste sa pomýlili, vytvorte __novú__ migráciu, ktorá chybu opraví.
- __Nemažte a nepremenúvajte vykonané súbory.__ Nástroj ich pozná podľa názvu; premenovaný súbor by považoval za novú migráciu.
- __Nepoužívajte `IF NOT EXISTS` na zakrytie chýb.__ Ak migrácia zlyhá, lebo tabuľka už existuje, zistite prečo (napr. ste ju predtým vytvorili
  ručne v _Admineri_).
- __Každú zmenu schémy robte migráciou,__ nie ručne v _Admineri_. To, čo si vyskúšate v _Admineri_, zapíšte do migrácie, inak ju spolužiaci
  nedostanú.

### Keď migrácia zlyhá

Pri chybe nástroj vypíše `FAILED`, chybovú hlášku databázy a _The following migrations were not applied._ Ďalšie migrácie nevykoná a skončí
s návratovým kódom 1. Zlyhaná migrácia sa __nezapíše__ ako vykonaná, takže:

1. Opravte súbor (ešte nebol nikde vykonaný, takže ho upraviť smiete).
2. Ak súbor obsahoval viac príkazov a niektoré pred chybou prebehli, vráťte ich ručne v _Admineri_ (alebo ich zo súboru odstráňte).
3. Spustite `tools/migrate.php` znova.

### Hranice nástroja

`tools/migrate.php` je zámerne jednoduchý nástroj: vykoná nové súbory SQL v abecednom poradí a zapamätá si ich názvy. Na semestrálnu prácu
stačí, ale veľké nástroje na migrácie (napr. _Doctrine Migrations_, _Phinx_) vedia viac. Počítajte s týmito hranicami:

- __Zmena sa nedá vrátiť.__ Nástroj nemá „spätné“ migrácie (_rollback_). Chybnú zmenu opravíte novou migráciou.
- __Zlyhaná migrácia môže zostať vykonaná čiastočne.__ Zmeny štruktúry (`CREATE`, `ALTER`, `DROP`) databáza potvrdí okamžite, preto platí
  pravidlo jedna zmena v jednom súbore (pozri vyššie).
- __Nekoordinuje súbežné spustenia.__ Ak nástroj spustíte dvakrát naraz (napr. v dvoch termináloch alebo ho spustí skript pri nasadení
  a súčasne vy ručne), obe spustenia vidia tie isté nevykonané migrácie a obe ich začnú vykonávať. Druhé zvyčajne skončí chybou (tabuľka
  alebo stĺpec už existuje), migrácia s príkazom `INSERT` však môže vložiť dáta dvakrát. Nástroj preto vždy spúšťajte len raz a počkajte,
  kým skončí. Ak sa to predsa stane, pozrite `--status` a skontrolujte údaje v _Admineri_.
- __Nepozná závislosti medzi migráciami__, len poradie podľa názvu. Preto názov začína dátumom a poradovým číslom.

## Typické zmeny: ALTER TABLE

Štruktúru existujúcej tabuľky mení príkaz `ALTER TABLE`. Najčastejšie zmeny v syntaxi MariaDB:

```sql
-- nová tabuľka
CREATE TABLE `categories` (
    `id`   INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL UNIQUE
);

-- pridanie stĺpca (NULL alebo s DEFAULT, aby ho dostali aj existujúce riadky)
ALTER TABLE `posts` ADD COLUMN `image` VARCHAR(255) NULL AFTER `text`;
ALTER TABLE `posts` ADD COLUMN `views` INT NOT NULL DEFAULT 0;

-- premenovanie stĺpca
ALTER TABLE `posts` RENAME COLUMN `text` TO `content`;

-- zmena typu alebo dĺžky stĺpca
ALTER TABLE `posts` MODIFY `title` VARCHAR(200) NOT NULL;

-- odstránenie stĺpca (dáta v ňom sa stratia!)
ALTER TABLE `posts` DROP COLUMN `views`;

-- index na rýchlejšie vyhľadávanie a triedenie
ALTER TABLE `posts` ADD INDEX `idx_posts_createdAt` (`createdAt`);

-- jedinečná hodnota
ALTER TABLE `users` ADD UNIQUE (`email`);

-- cudzí kľúč (stĺpec musí existovať a mať rovnaký typ ako primárny kľúč, na ktorý odkazuje)
ALTER TABLE `posts` ADD COLUMN `categoryId` INT NULL;
ALTER TABLE `posts` ADD CONSTRAINT `fk_posts_category`
    FOREIGN KEY (`categoryId`) REFERENCES `categories` (`id`) ON DELETE SET NULL;
```

Každý blok vyššie je samostatná zmena, teda samostatný súbor migrácie (napr. `...-01-create-categories.sql`,
`...-02-add-posts-category.sql`).

> __Pozor!__ Nový stĺpec `NOT NULL` bez `DEFAULT` v tabuľke, ktorá už obsahuje riadky, dostane pre existujúce riadky prázdnu hodnotu
> (napr. `''` alebo `0`), pri cudzom kľúči príkaz zlyhá. Pridajte stĺpec najskôr ako `NULL` (alebo s `DEFAULT`), v ďalšej migrácii doplňte
> hodnoty príkazom `UPDATE` a až potom ho prípadne zmeňte na `NOT NULL` príkazom `MODIFY`.

Migrácia môže meniť aj dáta, nielen štruktúru, napr. doplniť hodnotu novému stĺpcu: ``UPDATE `posts` SET `views` = 0 WHERE `views` IS NULL;``

## Úprava modelu po zmene

Framework porovnáva stĺpce tabuľky s vlastnosťami modelu (pozri [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md)). Po každej
migrácii preto upravte aj model:

| Zmena v databáze | Zmena v modeli |
|---|---|
| nový stĺpec `image` | nová vlastnosť `protected ?string $image = null;`, metódy `getImage()`, `setImage()`; ak sa nastavuje z formulára, pridajte ho do zoznamu pre `fill()` |
| premenovaný stĺpec `text` → `content` | premenujte vlastnosť (aj _get_/_set_ metódy, ich volania v kontroléroch a pohľadoch a názvy polí formulára) |
| odstránený stĺpec | odstráňte vlastnosť a jej metódy |
| nová tabuľka | nový model (podľa konvencie názvov) |

Ak na model zabudnete, pri prvom načítaní dát uvidíte chybu:

```
Database table `posts` contains columns that do not have corresponding properties in model class `App\Models\Post`: `image`.
Please add these properties to the model class or remove them from the database table.
```

Opačný prípad – vlastnosť, ku ktorej v tabuľke stĺpec nie je (napr. po `DROP COLUMN`) – chybu nespôsobí, framework ju pri načítaní ani
ukladaní jednoducho nepoužije. Zostala by však v modeli zbytočne a vždy by mala hodnotu `null`, preto ju odstráňte.

## Práca v tíme

Migrácie sú súčasťou kódu, a preto putujú medzi členmi tímu cez git:

1. Člen tímu vytvorí migráciu, vykoná ju u seba, upraví model a kód a všetko commitne a pushne.
2. Ostatní si stiahnu zmeny (`git pull`) a spustia `tools/migrate.php`. Nástroj vykoná len tie migrácie, ktoré u nich ešte neprebehli.

Ak po `git pull` uvidíte chybu _contains columns that do not have corresponding properties_ alebo naopak _Unknown column_, takmer vždy
ste zabudli spustiť migrácie. Pomôže `--status`.

> __Tip:__ Ak dvaja členovia tímu vytvoria migráciu v ten istý deň, môžu zvoliť rovnaké poradové číslo (`2026-12-05-01-...`). Súbory sa
> líšia ďalšou časťou názvu, takže sa obe vykonajú (v abecednom poradí). Problém nastane, len ak menia to isté – dohodnite sa v tíme, kto
> mení ktorú tabuľku.

Nový člen tímu (alebo vyučujúci pri hodnotení) si projekt naklonuje, spustí Docker, ktorý vytvorí počiatočnú databázu zo skriptov
v `docker/sql`, a potom `tools/migrate.php`, ktorý ju dostane do aktuálneho stavu.

## Kedy je v poriadku vytvoriť databázu znova

Na začiatku projektu, kým v databáze nemáte dáta, na ktorých vám záleží, je úplne v poriadku databázu kedykoľvek zahodiť a vytvoriť znova.
Rovnako vtedy, keď je v nej po testovaní neporiadok. V adresári `docker`:

```bash
docker compose down -v
docker compose up -d
docker compose exec web php tools/migrate.php
```

Prvé dva príkazy databázu zmažú a vytvoria znova podľa `docker/sql` (pozri [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md)),
tretí na ňu vykoná všetky migrácie. Databázový server sa pri prvom štarte niekoľko sekúnd inicializuje; ak tretí príkaz skončí chybou
_Cannot connect to the database_, chvíľu počkajte a spustite ho znova.

Ak sa takto databáza dá kedykoľvek vytvoriť z gitu, máte istotu, že ju dokáže vytvoriť aj ktokoľvek iný. Odporúčame to občas vyskúšať.

> __Poznámka:__ Na začiatku projektu, kým ste svoje tabuľky nikomu neposlali, ich môžete pokojne zapisovať aj priamo do skriptov v `docker/sql`
> (napr. `03-posts.sql`) a databázu vytvárať znova. Akonáhle s databázou pracuje aj niekto iný, prejdite na migrácie.

## Export a import dát

Migrácie prenášajú __štruktúru__, nie dáta, ktoré ste zadali v aplikácii. Ak si chcete dáta zálohovať pred `down -v` alebo ich preniesť
k spolužiakovi, máte dve možnosti.

__Adminer__ ([http://localhost:8080/](http://localhost:8080/), server `db`, údaje zo súboru `.env`): voľba __Export__ uloží vybrané tabuľky
(štruktúru, dáta alebo oboje) do SQL súboru, voľba __Import__ vykoná SQL súbor nad databázou. Na prenos dát do existujúcej databázy
exportujte len dáta (bez `CREATE TABLE`).

__Príkazový riadok__ – nástroj `mariadb-dump` v kontajneri `db` (údaje na prihlásenie si vezme z premenných prostredia kontajnera, ktoré
pochádzajú z `.env`). V adresári `docker`:

```bash
# export celej databázy do súboru zaloha.sql
docker compose exec -T db sh -c 'mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' > zaloha.sql

# import súboru do databázy
docker compose exec -T db sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' < zaloha.sql
```

> __Pozor!__ Tieto príkazy spúšťajte v _Git Bash_, v termináli Linuxu/macOS alebo vo Windows v `cmd`. Windows PowerShell 5.1 nepodporuje
> presmerovanie `<` a pri `>` uloží súbor v kódovaní UTF-16, ktoré MariaDB nenačíta. Export celej databázy obsahuje aj tabuľku `migrations`,
> takže po importe do čistej databázy nástroj `tools/migrate.php` správne vie, ktoré migrácie sú už vykonané.

Zálohy s dátami (najmä s heslami používateľov, aj keď hashovanými) necommitujte do gitu. Ak chcete mať v gite testovacie dáta pre celý tím,
pripravte ich ako skript v `docker/sql` alebo ako migráciu s príkazmi `INSERT`.

## Časté chyby

- __Úprava skriptu v `docker/sql` namiesto migrácie.__ Existujúca databáza sa nezmení. Zmenu zapíšte ako novú migráciu.
- __Úprava už vykonanej migrácie.__ Nástroj ju znova nevykoná a databázy v tíme sa rozídu. Vytvorte novú migráciu s opravou.
- __Zabudnuté `tools/migrate.php` po `git pull`.__ Prejaví sa chybou _contains columns that do not have corresponding properties_ alebo
  _Unknown column_. Spustite migrácie (`--status` ukáže, čo chýba).
- __Zabudnutá úprava modelu.__ Nový stĺpec bez vlastnosti v modeli skončí chybou _contains columns that do not have corresponding properties_.
- __Spustenie nástroja mimo kontajnera.__ `php tools/migrate.php` na vašom počítači s `DB_HOST=db` sa k databáze nepripojí; použite
  `docker compose ... exec web php tools/migrate.php`.
- __Zmeny „naklikané“ v _Admineri_.__ U vás fungujú, u spolužiakov nie. Každú zmenu schémy zapíšte do migrácie.
- __`NOT NULL` stĺpec bez `DEFAULT` v plnej tabuľke__ – existujúce riadky dostanú prázdne hodnoty alebo príkaz zlyhá. Pridajte stĺpec ako `NULL`
  alebo s `DEFAULT`.
- __Nesprávny tvar názvu.__ Súbor bez dátumu na začiatku (napr. `pridaj-obrazok.sql`) sa zaradí podľa abecedy kamkoľvek, aj pred migráciu, ktorá
  vytvára tabuľku, ktorú mení. Súbor bez prípony `.sql` nástroj ignoruje.

## Zhrnutie

- Skripty v `docker/sql` vytvoria databázu len pri prvom štarte (a po `docker compose down -v`); každú neskoršiu zmenu schémy zapíšte ako migráciu.
- Migrácia je SQL súbor v `migrations/` s dátumom na začiatku názvu, jedna zmena v jednom súbore; vykonaný súbor sa už nemení.
- Migrácie vykoná `docker compose -f docker/docker-compose.yml exec web php tools/migrate.php`, stav ukáže parameter `--status`;
  vykonané migrácie sú zapísané v tabuľke `migrations`.
- Po zmene tabuľky upravte model, inak framework ohlási chýbajúce vlastnosti.
- V tíme: migráciu commitnite spolu s kódom, ostatní po `git pull` spustia `tools/migrate.php`.
- Kým na dátach nezáleží, môžete databázu vytvoriť znova (`down -v`, `up -d`, migrácie); dáta zálohujete v _Admineri_ alebo nástrojom `mariadb-dump`.

## Otázky a úlohy na precvičenie

1. Spustite `tools/migrate.php --status`. Koľko migrácií vidíte? Pozrite sa v _Admineri_ na tabuľku `migrations` – kedy vznikla?
2. Vytvorte migráciu, ktorá vytvorí tabuľku `posts` podľa kapitoly [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md), vykonajte ju
   a overte v _Admineri_, že tabuľka existuje. Čo vypíše nástroj, keď ho spustíte druhýkrát?
3. Ďalšou migráciou pridajte do tabuľky `posts` stĺpec `image VARCHAR(255) NULL`. Otvorte zoznam príspevkov ešte pred úpravou modelu. Akú chybu
   uvidíte? Potom model upravte.
4. Zámerne napíšte migráciu s chybou (napr. `ALTER TABLE` neexistujúcej tabuľky). Čo vypíše nástroj, je migrácia v tabuľke `migrations` a čo
   urobíte, aby ste chybu opravili?
5. Exportujte databázu do súboru, vytvorte ju znova (`down -v`, `up -d`) a dáta importujte späť. Musíte po importe spustiť migrácie? Prečo?
6. Dohodnite sa so spolužiakom z tímu: jeden vytvorí migráciu a pushne ju, druhý si ju stiahne a vykoná. Overte príkazom `--status` u oboch.
