# Práca s Dockerom a databázou

V tejto kapitole nájdete praktické informácie o tom, ako pracovať s _Docker_ konfiguráciou frameworku, ako pripraviť databázu pre vašu aplikáciu a ako
riešiť najčastejšie problémy.

Dozviete sa:

- ako fungujú kontajnery frameworku a ako medzi sebou komunikujú,
- akými príkazmi kontajnery spúšťate, zastavujete a odstraňujete a čo sa pri tom deje s dátami,
- ako pripraviť štruktúru databázy a testovacie dáta pomocou SQL skriptov,
- ako pracovať s databázou v aplikácii _Adminer_,
- ako riešiť najčastejšie problémy.

## Ako konfigurácia funguje

Súbor `docker/docker-compose.yml` definuje tri __služby__ (angl. _services_): `web` (Apache s PHP), `db` (MariaDB) a `adminer`. Pre každú službu
_Docker Compose_ vytvorí jeden kontajner a všetky kontajnery pripojí do spoločnej virtuálnej siete. V tejto sieti sa kontajnery navzájom nájdu
__podľa názvu služby__. Preto je v súbore `App/Configuration.php` ako adresa databázového servera uvedené `db`, a nie `localhost`:

```php
public const DB_HOST = 'db';  // Hostname for the database service (defined in docker/docker-compose.yml)
```

Z pohľadu PHP kódu bežiaceho v kontajneri `web` by `localhost` znamenal samotný kontajner `web`, v ktorom žiadna databáza nebeží. Rovnako sa
_Adminer_ pripája na server `db`.

Prihlasovacie údaje k databáze nie sú zapísané priamo v `docker-compose.yml`, ale v súbore `docker/.env`. _Docker Compose_ tento súbor načíta
automaticky a hodnoty dosadí za zápisy v tvare `${MARIADB_DATABASE}`:

```ini
# Name of the docker stack
COMPOSE_PROJECT_NAME=vaiicko_fw_v3

MARIADB_ROOT_PASSWORD=dtb456
MARIADB_DATABASE=vaiicko_db
MARIADB_USER=vaiicko_user
MARIADB_PASSWORD=dtb456
```

Pri prvom spustení databázový kontajner podľa týchto premenných vytvorí databázu `vaiicko_db` a používateľa `vaiicko_user`, ktorý k nej má
prístup. Rovnaké údaje sú uvedené v konštantách `DB_NAME`, `DB_USER` a `DB_PASS` v súbore `App/Configuration.php`. Premenná `COMPOSE_PROJECT_NAME`
určuje názov celej skupiny kontajnerov (zobrazí sa napr. v aplikácii _Docker Desktop_) a je súčasťou názvov kontajnerov.

> __Pozor!__ Ak zmeníte údaje v súbore `.env`, musíte ich zmeniť aj v súbore `App/Configuration.php`. Navyše sa nové údaje prejavia až pri
> __vytvorení novej databázy__ (pozri časť [Ako skripty spustiť znova](#ako-skripty-spustiť-znova)), pretože databázový kontajner ich používa len pri
> prvej inicializácii.

## Spustenie a zastavenie

Všetky príkazy spúšťajte v adresári `<root>/docker`, kde sa nachádza súbor `docker-compose.yml` (prípadne použite tlačidlá vo vašom vývojovom prostredí
alebo v aplikácii _Docker Desktop_).

| Príkaz | Čo urobí |
|---|---|
| `docker compose up -d` | Vytvorí (ak ešte neexistujú) a spustí všetky kontajnery na pozadí. |
| `docker compose stop` | Zastaví kontajnery. Dáta v databáze zostanú zachované. |
| `docker compose start` | Opäť spustí zastavené kontajnery. |
| `docker compose down` | Zastaví a __zmaže__ kontajnery. Pri ďalšom `up` sa vytvorí __nová prázdna databáza__. |
| `docker compose logs web` | Zobrazí výpis (log) web servera, užitočné pri hľadaní chýb. |
| `docker compose ps` | Zobrazí kontajnery projektu a ich stav (či bežia). |
| `docker compose exec web bash` | Otvorí príkazový riadok vo vnútri kontajnera `web` (ukončíte ho príkazom `exit`). |

Parameter `-d` (_detached_) znamená, že kontajnery bežia na pozadí a terminál zostane voľný. Bez neho by sa do terminálu priebežne vypisovali logy
všetkých kontajnerov a ich zastavenie by ste vykonali klávesmi `Ctrl+C`.

Rozdiel medzi __zastavením__ a __zmazaním__ kontajnera je podobný ako rozdiel medzi vypnutím počítača a jeho preinštalovaním. Zastavený kontajner
si pamätá všetko, čo sa v ňom zmenilo, a po spustení pokračuje tam, kde skončil. Zmazaný kontajner zmizne aj so všetkými zmenami a pri ďalšom `up`
sa vytvorí nový, čistý kontajner z obrazu.

> __Pozor!__ Databáza nemá v konfigurácii pomenovaný zväzok (_volume_), preto sa po príkaze `docker compose down` (alebo po zmazaní kontajnera v _Docker
> Desktop_) všetky dáta v databáze stratia. Štruktúru databázy a testovacie dáta si preto vždy udržiavajte v SQL skriptoch (pozri nižšie). Ak chcete
> zachovať dáta, používajte príkazy `stop` a `start`.

Na zdrojové kódy aplikácie sa to nevzťahuje. Adresár projektu je do kontajnera `web` iba pripojený, súbory sú stále uložené na vašom disku a
príkazom `down` o ne neprídete.

## Inicializácia databázy SQL skriptami

Pri prvom spustení (vytvorení) databázového kontajnera sa automaticky vykonajú všetky skripty s príponou `.sql` z adresára `docker/sql`, a to
v abecednom poradí. Preto je vhodné ich pomenovať s číselnou predponou, napr. `01-schema.sql` (vytvorenie tabuliek) a `02-data.sql` (testovacie dáta).
Skripty sa vykonávajú v databáze uvedenej v súbore `docker/.env` (štandardne `vaiicko_db`).

Ako to funguje? V súbore `docker-compose.yml` je adresár `docker/sql` pripojený do databázového kontajnera ako adresár
`/docker-entrypoint-initdb.d`:

```yaml
  db:
    image: mariadb
    volumes:
      - ./sql:/docker-entrypoint-initdb.d
```

Oficiálny obraz _MariaDB_ pri štarte kontroluje, či už má databázu inicializovanú. Ak nie (kontajner sa spúšťa prvýkrát), vytvorí databázu a
používateľa podľa premenných prostredia a potom vykoná všetky skripty, ktoré nájde v adresári `/docker-entrypoint-initdb.d`. Pri ďalších
štartoch už je databáza inicializovaná, a tak sa skripty nespúšťajú.

> __Poznámka:__ Adresár `docker/sql` je v repozitári frameworku pripravený prázdny (obsahuje len súbor `.gitkeep`, vďaka ktorému ho _git_
> uchováva). Svoje skripty doň vložte pred prvým spustením kontajnerov.

Príklad skriptu `docker/sql/01-schema.sql`:

```sql
CREATE TABLE `users`
(
    `id`       INT AUTO_INCREMENT PRIMARY KEY,
    `login`    VARCHAR(100) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `role`     VARCHAR(20)  NOT NULL DEFAULT 'user'
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE `posts`
(
    `id`   INT AUTO_INCREMENT PRIMARY KEY,
    `text` TEXT NOT NULL
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
```

Príklad skriptu `docker/sql/02-data.sql` (heslo používateľa `admin` je `admin`, v DB je uložený jeho _hash_):

```sql
INSERT INTO `users` (`login`, `password`, `role`)
VALUES ('admin', '$2y$10$GRA8D27bvZZw8b85CAwRee9NH5nj4CQA6PDFMc90pN9Wi4VAWq3yq', 'admin');

INSERT INTO `posts` (`text`)
VALUES ('Prvý príspevok'),
       ('Druhý príspevok');
```

Prečo je v databáze uložený _hash_, a nie samotné heslo? Heslá sa nikdy neukladajú v čitateľnej podobe. Ak by útočník získal obsah databázy, mal
by k dispozícii heslá všetkých používateľov. _Hash_ je výsledok jednosmernej funkcie, z ktorého pôvodné heslo nie je možné spätne vypočítať. Hash
pre vlastné heslo vytvoríte PHP funkciou `password_hash()`, napr. príkazom
`docker compose exec web php -r "echo password_hash('mojeheslo', PASSWORD_DEFAULT);"`. Viac sa dozviete v kapitole
[Autentifikácia](25-Autentifikácia.md).

> __Poznámka:__ Na uloženie textov s diakritikou používajte znakovú sadu `utf8mb4`.

Názvy tabuliek a stĺpcov v príkladoch nie sú náhodné. Framework podľa nich automaticky prepojí tabuľky s modelmi (napr. tabuľka `posts` patrí
modelu `Post`). Pravidlá pomenovania nájdete v kapitole [Štruktúra projektu a konvencie](03-Štruktúra-projektu-a-konvencie.md).

### Ako skripty spustiť znova

Skripty sa spúšťajú __len pri vytvorení__ databázového kontajnera. Ak skript zmeníte, existujúca databáza sa nezmení. Máte dve možnosti:

* zmazať kontajnery príkazom `docker compose down` a znova ich vytvoriť príkazom `docker compose up -d` (databáza sa vytvorí znova a skripty sa vykonajú),
* zmenu vykonať ručne, napr. v aplikácii _Adminer_ (a nezabudnúť ju zapísať aj do skriptu).

> __Pozor!__ Ak skript obsahuje chybu, databázový kontajner sa nemusí spustiť. Príčinu nájdete vo výpise `docker compose logs db`.

> __Tip:__ Zvyknite si na pravidlo, že __SQL skripty sú jediným zdrojom pravdy__ o štruktúre databázy. Ak ich budete priebežne udržiavať, kedykoľvek
> (aj na inom počítači alebo u vyučujúceho) vytvoríte databázu v rovnakom stave dvomi príkazmi. Skripty sú navyše uložené v gite spolu s kódom.

## Adminer

Webová aplikácia _Adminer_ je dostupná na adrese [http://localhost:8080/](http://localhost:8080/). Prihlasovacie údaje:

| Položka | Hodnota |
|---|---|
| Systém | MySQL / MariaDB |
| Server | `db` |
| Používateľ | `vaiicko_user` |
| Heslo | `dtb456` |
| Databáza | `vaiicko_db` |

V _Admineri_ môžete vytvárať a meniť tabuľky, prezerať a upravovať dáta a spúšťať SQL príkazy. Cez voľbu __Export__ si môžete aktuálnu štruktúru
a dáta databázy uložiť do SQL súboru a ten potom umiestniť do adresára `docker/sql`.

Aj _Adminer_ beží vo vlastnom kontajneri v rovnakej sieti ako databáza, preto sa na ňu pripája cez názov služby `db`.

### Pripojenie z vývojového prostredia

Databázový server je sprístupnený aj na vašom počítači na adrese `127.0.0.1` a porte `3306`. Môžete sa k nemu preto pripojiť aj nástrojmi mimo
_Dockera_, napr. databázovým nástrojom vo vývojovom prostredí _PhpStorm_ (_Database_) alebo vo _Visual Studio Code_. Použite rovnaké prihlasovacie
údaje ako v _Admineri_, len ako server zadajte `127.0.0.1` (namiesto `db`), pretože k databáze pristupujete zvonka, nie z kontajnerovej siete.

## Najčastejšie problémy

* __Port 80 (alebo 3306, 8080) je obsadený__ – na počítači už beží iný web server (napr. XAMPP, IIS) alebo databázový server. Buď ho zastavte, alebo
  v súbore `docker-compose.yml` zmeňte port, napr. `"127.0.0.1:8000:80"`. Aplikácia potom bude dostupná na adrese `http://localhost:8000/`.
* __Zmeny v PHP súboroch sa neprejavujú__ – adresár projektu je do kontajnera pripojený priamo, zmeny sa prejavia okamžite. Skontrolujte, či máte
  súbor uložený a či upravujete súbor v správnom adresári.
* __Chyba „Connection failed“__ – databázový kontajner nebeží alebo sa ešte len inicializuje (pri prvom spustení to môže trvať niekoľko sekúnd).
* __Beží mi projekt z cvičenia a nespustí sa semestrálna práca__ – oba projekty používajú rovnaké porty (80, 3306, 8080). Na jednom počítači
  môže naraz bežať len jeden z nich. Pred spustením druhého projektu prvý zastavte príkazom `docker compose stop` v jeho adresári `docker`.
* __Tabuľka v databáze chýba, hoci je v skripte__ – databáza bola vytvorená skôr, ako ste skript pridali alebo upravili. Skripty sa vykonajú len
  pri vytvorení databázy (pozri [Ako skripty spustiť znova](#ako-skripty-spustiť-znova)).
* __Diakritika sa v databáze zobrazuje zle__ – tabuľka nebola vytvorená so znakovou sadou `utf8mb4`.

## Vlastný web server (XAMPP a pod.)

Ak nepoužívate _Docker_, musíte databázu vytvoriť ručne (napr. v aplikácii phpMyAdmin), spustiť v nej vaše SQL skripty a v súbore `App/Configuration.php`
nastaviť prihlasovacie údaje k vášmu databázovému serveru, napr.:

```php
public const DB_HOST = 'localhost';
public const DB_NAME = 'vaiicko_db';
public const DB_USER = 'root';
public const DB_PASS = '';
```

V tomto prípade beží databázový server priamo na vašom počítači, preto je jeho adresa `localhost`.

## Zhrnutie

- Konfigurácia vytvorí tri kontajnery (`web`, `db`, `adminer`), ktoré sa v spoločnej sieti nájdu podľa názvu služby – preto je adresa databázy `db`.
- Prihlasovacie údaje k databáze sú v súbore `docker/.env` a musia sa zhodovať s konštantami v `App/Configuration.php`.
- `stop`/`start` dáta v databáze zachovajú, `down` ich zmaže.
- Štruktúru a testovacie dáta databázy udržiavajte v SQL skriptoch v adresári `docker/sql`. Vykonajú sa len pri vytvorení databázového kontajnera.
- _Adminer_ (`http://localhost:8080/`) slúži na prezeranie a úpravu databázy a na export jej obsahu do SQL skriptu.

## Otázky a úlohy na precvičenie

1. Vložte do adresára `docker/sql` skripty z tejto kapitoly. Zmažte a znova vytvorte kontajnery a v _Admineri_ overte, že tabuľky aj dáta existujú.
2. Pridajte v _Admineri_ do tabuľky `posts` nový záznam. Kontajnery zastavte a znova spustite (`stop`, `start`). Je záznam stále v databáze? Čo sa
   stane po príkazoch `down` a `up -d`?
3. Vysvetlite, prečo sa PHP aplikácia pripája k serveru `db`, ale databázový nástroj vo vašom vývojovom prostredí k serveru `127.0.0.1`.
4. Úmyselne urobte v SQL skripte syntaktickú chybu, vytvorte databázu znova a nájdite chybové hlásenie vo výpise `docker compose logs db`.
5. Vytvorte hash pre vlastné heslo pomocou funkcie `password_hash()` a pridajte do skriptu ďalšieho používateľa.
