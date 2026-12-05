# Pripojenie k databázovému serveru

Väčšina webových aplikácií si potrebuje dáta niekam trvalo ukladať – príspevky, používateľov, objednávky, komentáre. Premenné v PHP žijú len počas
spracovania jednej HTTP požiadavky a po odoslaní odpovede zaniknú. Na trvalé uloženie dát preto aplikácia využíva __databázový server__. Skôr než
začnete vytvárať modely a čítať či zapisovať dáta, je dobré rozumieť tomu, ako sa aplikácia k databáze pripojí.

V tejto kapitole sa dozviete:

- ako spolu komunikujú PHP aplikácia a databázový server,
- čo je rozšírenie PDO a prečo ho framework používa,
- kde sa vo Vaííčku nastavujú prihlasovacie údaje k databáze (súbor `.env`) a prečo sa server volá `db`,
- prečo heslá nepatria do zdrojového kódu ani do gitu,
- kedy a ako sa framework k databáze pripojí,
- ako riešiť najčastejšie chyby pri pripájaní.

## Aplikácia a databázový server

Databázový server (v našom prípade __MariaDB__, ktorá je kompatibilná s MySQL) je samostatný program – samostatný proces, ktorý môže bežať na tom
istom počítači ako web server, ale aj na úplne inom stroji. PHP aplikácia sa k nemu správa ako __klient__: nadviaže sieťové spojenie, prihlási sa
menom a heslom, pošle SQL príkaz a dostane späť výsledok. Je to rovnaký princíp, aký poznáte z predmetov o databázach, keď ste sa k serveru
pripájali napríklad z konzoly alebo z grafického nástroja.

Na nadviazanie spojenia potrebuje klient štyri údaje:

| Údaj | Význam |
|---|---|
| __hostiteľ__ (_host_) | Sieťová adresa alebo meno počítača, na ktorom beží databázový server. |
| __názov databázy__ | Jeden databázový server môže spravovať viacero databáz, aplikácia pracuje s jednou z nich. |
| __používateľ__ | Meno účtu na databázovom serveri. |
| __heslo__ | Heslo k tomuto účtu. |

## Rozšírenie PDO

PHP ponúka na prácu s databázami niekoľko rozšírení. Framework Vaííčko používa rozšírenie __PDO__ (_PHP Data Objects_), ktoré poskytuje
jednotné objektové rozhranie pre rôzne databázové systémy. Spojenie sa vytvorí vytvorením inštancie triedy `PDO`, ktorej konštruktor dostane
tzv. __DSN__ (_Data Source Name_ – reťazec s typom databázy, hostiteľom a názvom databázy), meno používateľa a heslo:

```php
$db = new PDO('mysql:dbname=vaiicko_db;host=db', 'vaiicko_user', 'dtb456');
```

Nad takto vytvoreným spojením je potom možné pripravovať a vykonávať SQL príkazy. Najdôležitejšia vlastnosť PDO z pohľadu bezpečnosti sú
__pripravené príkazy__ (_prepared statements_): v texte SQL príkazu sú namiesto hodnôt zástupné znaky `?` a hodnoty sa odovzdávajú zvlášť,
v poli parametrov. Aplikácia teda hodnoty nikdy sama nepripája do textu príkazu. Vo Vaííčku ich PDO pred odoslaním na server správne ošetrí
(reťazce uzavrie do apostrofov a špeciálne znaky v nich zneškodní) a dosadí na miesto zástupných znakov. Hodnota od používateľa preto nikdy
nezmení štruktúru príkazu (viac v kapitole [Zložitejšie SQL dopyty](18-Zložitejšie-SQL-dopyty.md)).

Tento kód však vo Vaííčku písať nemusíte – presne toto za vás robí trieda `Framework\DB\Connection`.

## Konfigurácia pripojenia vo Vaííčku

Framework v súčasnosti podporuje spoluprácu s databázovým serverom MariaDB (MySQL). Pokiaľ by ste chceli komunikovať s iným DB serverom, bolo by
potrebné vykonať zmeny v triedach `Framework\DB\Connection` a `Framework\Core\Model` (prípadne si vytvoriť vlastné).

Prihlasovacie údaje k DB serveru nie sú v zdrojovom kóde aplikácie, ale v súbore `.env` v koreňovom adresári projektu. Súbor obsahuje
tzv. __premenné prostredia__ (angl. _environment variables_) v tvare `NÁZOV=hodnota`. V repozitári frameworku nájdete len jeho šablónu
`.env.example`. Hneď po naklonovaní projektu si z nej preto vytvorte vlastný súbor `.env` (vo Windows príkazom `copy .env.example .env`):

```bash
cp .env.example .env
```

Obsah súboru `.env` vyzerá takto (riadok `APP_DEBUG` ste pri inštalácii zmenili na `true`, šablóna má `false`):

```dotenv
APP_DEBUG=true
DB_HOST=db
MARIADB_DATABASE=vaiicko_db
MARIADB_USER=vaiicko_user
MARIADB_PASSWORD=dtb456
MARIADB_ROOT_PASSWORD=dtb456
```

| Premenná | Význam |
|---|---|
| `APP_DEBUG` | Vývojový režim: `true` zobrazí pri chybe jej detaily, na serveri musí byť `false` (pozri [Ošetrovanie chýb](23-Ošetrovanie-chýb.md)). |
| `APP_URL` | Nepovinná verejná adresa aplikácie pre absolútne odkazy (napr. v e-mailoch). Na verejnom serveri ju nastavte, pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md). |
| `DB_HOST` | Hostiteľ databázového servera. V Dockeri `db` (názov služby, pozri nižšie), bez Dockera zvyčajne `localhost`. Ak chýba, použije sa `localhost`. |
| `MARIADB_DATABASE` | Názov databázy. |
| `MARIADB_USER` | Meno používateľa, ktorým sa aplikácia prihlasuje. |
| `MARIADB_PASSWORD` | Heslo tohto používateľa. |
| `MARIADB_ROOT_PASSWORD` | Heslo správcu (`root`) databázového servera. Aplikácia ho nepoužíva, potrebuje ho len Docker pri vytvorení servera. |

Ten istý súbor `.env` čítajú dvaja „čitatelia“:

- __Docker__ – databázová služba `db` v súbore `docker/docker-compose.yml` ho načíta (`env_file: ../.env`) a pri __prvom__ štarte podľa
  premenných `MARIADB_*` vytvorí databázu a používateľa s daným heslom.
- __Aplikácia__ – súbor `public/index.php` ho načíta volaním `Env::load()` (trieda `Framework\Support\Env`) a trieda `Connection` si z neho
  prečíta údaje na pripojenie. Vďaka tomu súbor funguje aj bez Dockera.

Keďže obe strany čítajú ten istý súbor, údaje sa nemôžu „rozísť“. Ak súbor `.env` chýba, `docker compose up` skončí chybou, že súbor `../.env`
neexistuje, a aplikácia namiesto stránky vypíše len text _The file .env is missing. Copy .env.example to .env in the project root
(cp .env.example .env) and set the values there._ Ak súbor existuje, ale niektorá z povinných premenných v ňom chýba, prvý pokus o prácu
s databázou skončí výnimkou _Environment variable MARIADB_DATABASE is not set. Copy the file .env.example to .env in the project root and set
the value there._ (s názvom chýbajúcej premennej).

> __Pozor!__ Hodnoty z `.env` použije MariaDB len pri __vytvorení__ databázy (pri prvom štarte s prázdnym úložiskom dát). Ak neskôr zmeníte
> heslo v `.env`, aplikácia sa bude prihlasovať novým heslom, no v databáze zostane staré. Je preto potrebné úložisko databázy zmazať príkazom
> `docker compose down -v` (zmažú sa aj všetky dáta!) a kontajnery vytvoriť znova, alebo heslo zmeniť aj priamo v databáze (pozri
> [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md)).

Premenné prostredia si môžete prečítať aj vo vlastnom kóde metódami triedy `Framework\Support\Env`: `Env::get('KLUC', 'predvolená')` vráti
hodnotu alebo predvolenú hodnotu (prípadne `null`), `Env::getBool('KLUC')` vráti logickú hodnotu (`true`, `false`, `1`, `0` a pod.)
a `Env::require('KLUC')` vyhodí výnimku, ak premenná nie je nastavená. Premenné nastavené priamo prostredím (napr. web serverom alebo Dockerom)
majú prednosť pred hodnotami zo súboru `.env`.

### Prečo heslá nepatria do kódu ani do gitu

Zdrojový kód aplikácie sa ukladá do repozitára (git) a často sa zverejňuje, napr. na GitHube. Heslo zapísané priamo v kóde (napr. v súbore
`App/Configuration.php`) by tak videl každý, kto má prístup k repozitáru, a to aj vtedy, keby ste ho neskôr zmazali – v histórii repozitára
zostane navždy. Preto platí:

- Súbor `.env` je uvedený v súbore `.gitignore`, a preto sa do repozitára __necommituje__. Do repozitára patrí len šablóna `.env.example`
  s ukážkovými hodnotami.
- Každé prostredie (váš počítač, školský server, produkčný server) má vlastný súbor `.env` s vlastnými údajmi. Kód aplikácie je všade rovnaký.
- Na verejnom serveri vždy použite iné, silné heslá, ako sú v `.env.example`.
- Súbor `.env` nie je dostupný z webu, pretože koreňovým adresárom web servera (_document root_) je adresár `public`. Súbor `.htaccess`
  v koreni projektu (`Require all denied`) je len poistka pre prípad, že by web server sprístupnil celý projekt.

### Prečo sa server volá `db` a nie `localhost`?

Pri práci s _Dockerom_ beží web server (s PHP) aj databázový server každý vo vlastnom __kontajneri__. Každý kontajner je z pohľadu siete
samostatný „počítač“. Keby PHP v kontajneri `web` hľadalo databázu na adrese `localhost`, hľadalo by ju vo vlastnom kontajneri, kde žiadna
nebeží. Docker však kontajnerom v jednej konfigurácii vytvorí spoločnú sieť, v ktorej sa navzájom nájdu podľa __názvu služby__ zo súboru
`docker/docker-compose.yml`. Databázová služba sa tam volá `db`, preto je v súbore `.env` nastavené `DB_HOST=db`.

```yaml
services:
  web:
    # ... web server s PHP
  db:
    image: mariadb
    env_file: ../.env
    volumes:
      - ./sql:/docker-entrypoint-initdb.d
    ports:
      - "127.0.0.1:3306:3306"
```

Riadok `ports` navyše sprístupní port `3306` databázového servera aj na vašom počítači. Ak sa teda chcete k databáze pripojiť z nástroja
spusteného __mimo__ Dockera (napr. z databázového okna vo vašom vývojovom prostredí), použijete hostiteľa `localhost` (resp. `127.0.0.1`) a port
`3306`. Aplikácia _Adminer_ naopak beží v kontajneri, a preto sa v nej ako server zadáva `db`.

Ak nepoužívate _Docker_, ale vlastný web server (napr. XAMPP), databázový server zvyčajne beží na tom istom počítači. V súbore `.env` vtedy
nastavte `DB_HOST=localhost` a do premenných `MARIADB_DATABASE`, `MARIADB_USER` a `MARIADB_PASSWORD` údaje k databáze, ktorú ste si na
svojom serveri vytvorili. Postup je popísaný v kapitole [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md).

## Kedy sa framework pripojí

Framework sa k databázovému serveru pripojí automaticky vtedy, keď začnete s databázou komunikovať, napr. keď model prvýkrát načíta dáta. Ak
spojenie ešte neexistuje, framework ho vytvorí; ak už existuje, použije ho znova. Počas spracovania jednej HTTP požiadavky teda existuje
najviac jedno spojenie a všetky modely ho zdieľajú. Databázový server samozrejme musí bežať (napr. máte spustenú _Docker_ konfiguráciu
frameworku).

Výhodou tohto prístupu, nazývaného aj _lazy_ (lenivé) pripojenie, je, že stránky, ktoré databázu nepotrebujú, sa k nej vôbec nepripájajú a
zbytočne nezaťažujú server. Po skončení spracovania požiadavky PHP spojenie automaticky zatvorí, takže sa o odpájanie tiež nemusíte starať.

```mermaid
sequenceDiagram
    participant C as Kontrolér
    participant M as Model (Post)
    participant K as Connection
    participant D as MariaDB
    C->>M: Post::getAll()
    M->>K: Connection::getInstance()
    alt spojenie ešte neexistuje
        K->>D: new PDO(...) – pripojenie a prihlásenie
    end
    K-->>M: spojenie
    M->>D: SELECT ... FROM posts
    D-->>M: riadky výsledku
    M-->>C: pole modelov Post
```

Ak spojenie potrebujete priamo vo vlastnom kóde (napr. na transakciu), získate ho volaním `Connection::getInstance()` (pozri
[Zložitejšie SQL dopyty](18-Zložitejšie-SQL-dopyty.md)). Bežne ho však nepotrebujete – s databázou pracujete cez modely.

## Inicializácia databázy

Docker konfigurácia pri __prvom__ štarte databázového servera (s prázdnym úložiskom dát) spustí SQL skripty z adresára `docker/sql` v abecednom
poradí. Šablóna tam už obsahuje dva skripty: `01-schema.sql` vytvorí tabuľku `users` a `02-data.sql` do nej vloží používateľa _admin_ (heslo
_admin_, len na vývoj). Ako skripty pripraviť a ako pracovať s aplikáciou _Adminer_, nájdete v kapitole
[Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md).

Pri ďalších štartoch sa skripty už nespúšťajú. Keď počas semestra potrebujete pridať tabuľku alebo stĺpec, použite migrácie v adresári
`migrations/` a nástroj `tools/migrate.php` (pozri [Zmeny databázovej schémy](32-Zmeny-databázovej-schémy.md)).

## Časté chyby

Ak sa pripojenie nepodarí, framework vyhodí výnimku so správou, ktorá začína textom _Connection failed:_ a pokračuje chybovou hláškou databázy.
Pôvodná výnimka `PDOException` (aj s kódom chyby) je dostupná cez metódu `getPrevious()`. Najčastejšie uvidíte tieto hlášky:

| Hláška (skrátene) | Pravdepodobná príčina |
|---|---|
| `SQLSTATE[HY000] [2002] ...` | Databázový server nebeží, ešte sa inicializuje (prvé spustenie trvá niekoľko sekúnd), alebo je zle nastavený `DB_HOST`. |
| `SQLSTATE[HY000] [1045] Access denied for user ...` | Nesprávne meno alebo heslo – napr. ste zmenili heslo v `.env` až po vytvorení databázy. |
| `SQLSTATE[HY000] [1049] Unknown database ...` | Databáza s názvom `MARIADB_DATABASE` neexistuje (napr. ste ho zmenili v `.env` bez opätovného vytvorenia databázy). |

Ďalšie typické omyly:

- __Chýbajúci súbor `.env`.__ Po naklonovaní projektu zabudnete vytvoriť súbor `.env` príkazom `cp .env.example .env`. Aplikácia potom
  vypíše len hlášku _The file .env is missing..._
- __`localhost` v Dockeri.__ Pri behu v Dockeri musí byť `DB_HOST=db`. Naopak, pri vlastnom web serveri bez Dockera hostiteľ `db` neexistuje.
- __Heslá v repozitári.__ Prihlasovacie údaje nezapisujte do kódu (napr. do `App/Configuration.php`) a súbor `.env` nepridávajte do gitu.
  Na verejnom serveri použite iné, silné heslo.
- __Pripájanie „na vlastnú päsť“.__ Nevytvárajte v kontroléroch vlastné inštancie `PDO`. Používajte modely, a ak naozaj potrebujete priamy prístup,
  spojenie získajte cez `Connection::getInstance()`.

## Zhrnutie

- Aplikácia je voči databázovému serveru klientom, na pripojenie potrebuje hostiteľa, názov databázy, meno a heslo.
- Vaííčko používa rozšírenie PDO a údaje na pripojenie berie z premenných `DB_HOST`, `MARIADB_DATABASE`, `MARIADB_USER` a
  `MARIADB_PASSWORD` v súbore `.env`, ktorý vytvoríte zo šablóny `.env.example`.
- Súbor `.env` s heslami sa necommituje do gitu, každé prostredie má vlastný.
- V Dockeri sa databázový server volá `db` podľa názvu služby v `docker/docker-compose.yml`.
- Framework sa pripojí automaticky pri prvej práci s databázou a jedno spojenie zdieľa celá požiadavka.
- Skripty v `docker/sql` vytvoria databázu len pri prvom štarte, neskoršie zmeny robte migráciami.

## Otázky a úlohy na precvičenie

1. Prečo nemôže byť v Dockeri v premennej `DB_HOST` hodnota `localhost`? Kedy by naopak `localhost` bol správny?
2. Pripojte sa k databáze `vaiicko_db` z databázového nástroja vo vašom vývojovom prostredí (napr. PhpStorm alebo rozšírenie pre VS Code). Aký
   hostiteľ a port použijete?
3. Zámerne zmeňte v súbore `.env` heslo `MARIADB_PASSWORD` na nesprávne a otvorte stránku, ktorá pracuje s databázou (napr. prihlásenie).
   Akú chybu uvidíte? Prečo sa databáza neprihlási novým heslom? Potom heslo vráťte späť.
4. Overte príkazom `git status`, že súbor `.env` nie je sledovaný gitom. Vysvetlite, prečo by heslá nemali byť v repozitári, ani keď je súkromný.
5. Otvorí sa spojenie s databázou aj pri zobrazení stránky, ktorá s databázou vôbec nepracuje (napr. úvodnej stránky)? Zdôvodnite odpoveď
   podľa kódu metódy `Connection::getInstance()`.
6. Vysvetlite vlastnými slovami, čo je návrhový vzor Singleton (pozri časť _Pre pokročilých_) a prečo je vhodný práve na správu databázového
   spojenia.

## Pre pokročilých

### Trieda Connection a vzor Singleton

Spojenie vytvára a uchováva statická metóda `Connection::getInstance()`. Trieda `Connection` je napísaná podľa návrhového vzoru __Singleton__:
prvé volanie spojenie vytvorí a uloží do statickej vlastnosti, každé ďalšie vráti tú istú inštanciu. Nie je to však „prísny“ singleton –
konštruktor triedy je verejný (dostane hotový objekt `PDO`), sami ho však nevolajte, inak by vzniklo druhé spojenie mimo frameworku.

```php
    public static function getInstance(): Connection
    {
        if (self::$instance == null) {
            $db = new PDO(
                'mysql:dbname=' . Env::require('MARIADB_DATABASE') . ';host=' . Env::get('DB_HOST', 'localhost')
                . ';charset=utf8mb4',
                Env::require('MARIADB_USER'),
                Env::require('MARIADB_PASSWORD')
            );
            $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $db->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
            self::$instance = new self($db);
        }
        return self::$instance;
    }
```

(Kód je mierne zjednodušený, v skutočnosti je obalený blokom `try`/`catch`, ktorý chybu pripojenia zabalí do výnimky _Connection failed: ..._)
Nastavenia spojenia:

- `charset=utf8mb4` v reťazci DSN – komunikácia s databázou prebieha v kódovaní UTF-8 (vrátane 4-bajtových znakov, napr. emoji). Vďaka tomu
  sa slovenská diakritika uloží a načíta správne aj na serveri, ktorý má iné predvolené kódovanie (napr. staršie inštalácie XAMPP).
- `PDO::ERRMODE_EXCEPTION` – pri chybe v SQL príkaze PDO vyhodí výnimku, namiesto toho, aby ticho vrátilo `false`. Chyba sa tak neprehliadne.
- `PDO::ATTR_EMULATE_PREPARES` – pripravené príkazy __emuluje__ PDO na strane klienta: hodnoty parametrov správne ošetrí a dosadí do SQL
  príkazu samo a databáze pošle hotový príkaz. Aplikácia hodnoty do textu príkazu nikdy nepripája, takže ochrana pred SQL injection platí rovnako.
  Framework každú hodnotu odovzdá s jej typom v PHP (celé číslo ako číslo, `null` ako `NULL`, `bool` ako `0`/`1`, ostatné ako reťazec),
  preto funguje aj `LIMIT ?` s celým číslom.

Ostatné metódy objektu `Connection` (napr. `beginTransaction()`, `lastInsertId()`) sa cez magickú metódu `__call()` prepošlú objektu `PDO`.
Metóda `prepare()` však nevráti `PDOStatement`, ale objekt triedy `Framework\DB\DebugStatement`, ktorý vykonané príkazy zaznamenáva pre ladenie
(pozri [Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md)).
