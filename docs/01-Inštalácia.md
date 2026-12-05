# Inštalácia

Skôr ako napíšete prvý riadok vlastného kódu, potrebujete framework stiahnuť a spustiť. Webová aplikácia v PHP na rozdiel od desktopovej aplikácie
nebeží sama osebe – potrebuje __webový server__, ktorý prijíma HTTP požiadavky z prehliadača, __interpret PHP__, ktorý vykoná váš kód, a väčšinou aj
__databázový server__, v ktorom sú uložené dáta. Tejto trojici sa hovorí _behové prostredie_ aplikácie.

V tejto kapitole sa dozviete:

- aké sú systémové požiadavky frameworku,
- ako framework stiahnuť a prepojiť s vlastným git repozitárom,
- prečo odporúčame používať _Docker_ a čo obsahuje pripravená konfigurácia,
- ako overiť, že je všetko správne nainštalované, a čo robiť, keď nie.

## Systémové požiadavky

- Ľubovoľný operačný systém, kde je možné spustiť _Docker_.

Alternatívne je možné vytvoriť vlastné behové prostredie s týmito SW komponentami:

- Webový server s nainštalovanou podporou PHP (napr. Apache z balíka _XAMPP_), ktorého _document root_ môžete nastaviť na adresár `public`
  (pozri nižšie)
- PHP vo verzii __8.2__ alebo vyššej s rozšíreniami `pdo_mysql`, `mbstring` a `fileinfo`. Odporúčame rovnakú verziu, ako obsahuje _Docker_
  konfigurácia (PHP 8.3 – presnú verziu zistíte postupom uvedeným nižšie).
- MariaDB v10 (MySQL v5.7) a vyššia

## Prečo Docker?

Behové prostredie si môžete poskladať aj sami, napríklad nainštalovaním balíka _XAMPP_. Každý študent by však potom mal trochu iné prostredie: inú
verziu PHP, iné nastavenie servera, iný operačný systém. Výsledkom je známa situácia _„u mňa to funguje“_ – aplikácia beží na vašom počítači, ale
na počítači vyučujúceho nie.

_Docker_ tento problém rieši pomocou __kontajnerov__. Kontajner si môžete predstaviť ako ľahký, izolovaný „mini počítač“, v ktorom beží jedna služba
(napr. web server) aj so všetkým, čo potrebuje. Kontajner sa vytvára z __obrazu__ (angl. _image_) – šablóny, ktorá presne určuje, aký softvér a
v akej verzii kontajner obsahuje. Keďže všetci používajú rovnaké obrazy, všetci majú rovnaké prostredie. Navyše si nemusíte nič inštalovať priamo do
svojho operačného systému a celé prostredie odstránite jedným príkazom.

Viac kontajnerov, ktoré spolu tvoria jednu aplikáciu, sa popisuje v súbore `docker-compose.yml`. Nástroj _Docker Compose_ podľa neho všetky
kontajnery naraz vytvorí, prepojí do spoločnej siete a spustí.

## Stiahnutie frameworku

Framework sa nachádza v repozitári [https://github.com/thevajko/vaiicko](https://github.com/thevajko/vaiicko) na serveri [github.com](https://github.com).
Odporúčame buď z projektu spraviť `fork` a ten si naklonovať (`git clone`), alebo si projekt stiahnuť ako `.zip` a rozbaliť ho do adresára, ktorý najskôr
prepojíte so svojím git repozitárom. Ak máte nainštalovaný _Docker_, môže byť umiestnenie adresára ľubovoľné. Ak používate vlastný web server (napr. XAMPP), postupujte podľa
časti [Vlastný web server (XAMPP)](#vlastný-web-server-xampp).

Postup pri použití _forku_ môže vyzerať takto:

1. Na stránke repozitára kliknite na tlačidlo __Fork__. Na vašom účte vznikne kópia repozitára, do ktorej môžete zapisovať.
2. Kópiu si naklonujte na svoj počítač (adresu nahraďte adresou vášho forku):

```bash
git clone https://github.com/<vas-ucet>/vaiicko.git moja-semestralka
cd moja-semestralka
```

3. Svoje zmeny priebežne ukladajte príkazmi `git add`, `git commit` a `git push`. Vďaka tomu máte zálohu a históriu zmien a vyučujúci môže vašu prácu
   priebežne kontrolovať.

> __Tip:__ Výhodou _forku_ je, že zostáva prepojený s pôvodným repozitárom. Ak autori vo frameworku opravia chybu, môžete si opravu do svojho
> projektu jednoducho stiahnuť.

> __Pozor!__ Verejne dostupný má byť len adresár `public`, v ktorom sa nachádza vstupný skript `index.php`. V _Dockeri_ je to už nastavené,
> pri vlastnom web serveri musíte __document root__ nastaviť na adresár `<root>/public` sami.

Prečo je dôležité sprístupniť len adresár `public`? V ostatných adresároch sú zdrojové kódy a konfigurácia aplikácie vrátane prihlasovacích údajov
k databáze (súbor `.env` v koreňovom adresári projektu) a SQL skriptov s heslami používateľov (`docker/sql`). Ak by bol verejný celý projekt,
útočník by si mohol niektoré z týchto súborov priamo stiahnuť alebo spustiť. Keď je verejný len adresár `public`, jedinou cestou do aplikácie je
vstupný skript `index.php`, ktorý všetko riadi.

## Docker

Framework obsahuje konfiguráciu pre spustenie v prostredí _Docker_. Predtým však musíte mať _Docker_  nainštalovaný a spustený. Inštalácia a konfigurácia napr.
_Docker desktop_ pre MS Windows je mimo rozsahu tohto manuálu.

Konfigurácia pre _Docker_ sa nachádza v adresári `<root>/docker`. Obsahuje základnú konfiguráciu pre spustenie a ladenie aplikácií. Všetky potrebné služby sú
definované v súbore `docker-compose.yml`.

### Prvé spustenie

1. Uistite sa, že _Docker_ beží (napr. v MS Windows musí byť spustená aplikácia _Docker Desktop_).
2. V koreňovom adresári projektu vytvorte súbor `.env` skopírovaním šablóny `.env.example`. Súbor obsahuje názov databázy a prihlasovacie údaje
   k nej (pozri [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md#heslá-a-súbor-env)):

```bash
cp .env.example .env
```

   Vo Windows (príkazový riadok `cmd`) použite príkaz `copy .env.example .env`. Potom v súbore `.env` zmeňte riadok `APP_DEBUG=false`
   na `APP_DEBUG=true` – zapnete tak vývojový režim, v ktorom sa pri chybe zobrazí jej popis, súbor a riadok. Šablóna má zámerne `false`,
   aby sa kópia nasadená na server nikdy nespustila vo vývojovom režime. Tento krok stačí urobiť raz, po naklonovaní projektu.
3. V termináli prejdite do adresára `docker` vo vašom projekte a spustite všetky kontajnery:

```bash
cd docker
docker compose up -d
```

4. Pri prvom spustení si _Docker_ stiahne potrebné obrazy z internetu, čo môže chvíľu trvať. Pri ďalších spusteniach už obrazy má a kontajnery sa
   spustia za pár sekúnd.
5. Otvorte v prehliadači adresu [http://localhost/](http://localhost/). Ak sa zobrazí úvodná stránka frameworku s jeho logom a verziou, inštalácia
   je úspešná.
6. Pri prvom spustení databáza vykoná skripty z adresára `docker/sql`, ktoré vytvoria tabuľku používateľov a používateľa _admin_
   s heslom _admin_. Prihlásiť sa môžete cez položku _Prihlásiť sa_ v menu. Ako na framework postaviť vlastnú aplikáciu, ukazuje kapitola
   [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md).

Ak používate vývojové prostredie _PhpStorm_ alebo _Visual Studio Code_, kontajnery môžete spúšťať aj priamo z neho (po otvorení súboru
`docker-compose.yml`). Ďalšie príkazy na zastavenie a správu kontajnerov nájdete v kapitole
[Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md).

### Čo konfigurácia obsahuje

Niekoľko doplňujúcich informácií ku konfigurácii:

- __www document root__ je nastavený na adresár `public` v adresári projektu. Aplikácia je dostupná na adrese [http://localhost/](http://localhost/)
- __web server__ je vytvorený z obrazu [ghcr.io/thevajko/vaii-web-server:main](https://github.com/thevajko/vaii-web-server) a obsahuje Apache s __PHP 8.3__
  a rozšírením __Xdebug 3__ na ladenie PHP kódu (port __9003__, režim "auto-start"). Premenná `XDEBUG_CONFIG=log_level=0` v `docker-compose.yml`
  vypína hlásenie _Could not connect to debugging client_, ktoré by sa inak zapisovalo pri každej požiadavke, keď vo vývojovom prostredí
  nebeží ladenie.
- __databázový server__ je MariaDB server, pri prvom spustení kontajnera sa vytvorí databáza, jej meno a prihlasovacie údaje k nej sú uvedené
  v súbore `.env` v koreňovom adresári projektu. Potom sa vykonajú SQL skripty z adresára `docker/sql`: `01-schema.sql` vytvorí tabuľku
  `users` a `02-data.sql` do nej vloží používateľa _admin_. Skripty sa spustia len raz, pri vytvorení databázy, pri reštarte kontajnera už nie
  (ako meniť štruktúru existujúcej databázy, sa dozviete v kapitole [Zmeny databázovej schémy](32-Zmeny-databázovej-schémy.md)).
  Databázový server je lokálne dostupný na porte __3306__.
- __adminer__ (webová aplikácia na správu DB) beží na porte __8080__ a je dostupná cez prehliadač na adrese [http://localhost:8080/](http://localhost:8080/)

Konfigurácia teda vytvorí tri kontajnery, ktoré spolu komunikujú takto:

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant W as web (Apache + PHP)
    participant D as db (MariaDB)
    P->>W: GET http://localhost/ (spustí sa public/index.php)
    W->>D: SQL dopyt (server „db“, port 3306)
    D-->>W: výsledok dopytu
    W-->>P: HTML stránka
```

Adresár projektu je do kontajnera `web` pripojený priamo (nie skopírovaný). Každá zmena, ktorú uložíte vo svojom editore, sa preto v aplikácii
prejaví okamžite, stačí obnoviť stránku v prehliadači. Kontajnery nie je potrebné po zmene kódu reštartovať.

> __Poznámka:__ Všetky porty sú v konfigurácii sprístupnené len na adrese `127.0.0.1`. Aplikácia je teda dostupná iba z vášho počítača, nie
> z ostatných počítačov v sieti.

> __Tip:__ Presnú verziu PHP v kontajneri zistíte príkazom `docker compose exec web php -v` (spusteným v adresári `docker`). Príkaz
> `docker compose exec web <príkaz>` vo všeobecnosti spustí ľubovoľný príkaz vo vnútri kontajnera `web`.

Podrobnejšie informácie o práci s _Docker_ konfiguráciou a databázou nájdete v kapitole [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md).
Nastavenie ladenia pomocou _Xdebug_ je popísané v kapitole [Ladenie aplikácie](24-Ladenie-aplikácie.md).

## Vlastný web server (XAMPP)

_Docker_ odporúčame, framework však funguje aj na vlastnom web serveri, napr. v balíku _XAMPP_. Postup:

1. Projekt umiestnite do ľubovoľného adresára (napr. `C:\projekty\moja-semestralka`).
2. V konfigurácii web servera nastavte __document root__ na jeho adresár `public` (v _XAMPP_ v súbore `apache/conf/httpd.conf` direktívy
   `DocumentRoot` a `<Directory ...>`, napr. `DocumentRoot "C:/projekty/moja-semestralka/public"`) a web server reštartujte.
3. Vytvorte súbor `.env` (`copy .env.example .env`) a nastavte v ňom prístup k vášmu databázovému serveru, databázu vytvorte ručne
   (pozri [Vlastný web server](02-Práca-s-Dockerom-a-databázou.md#vlastný-web-server-xampp-a-pod)).
4. Aplikácia je dostupná na adrese `http://localhost/`.

> __Pozor!__ Nerozbaľujte projekt do adresára `htdocs` (WWW root) tak, aby bol verejný celý. V koreňovom adresári projektu je síce súbor
> `.htaccess` s pravidlom `Require all denied`, ktorý web serveru Apache zakáže vydať čokoľvek mimo adresára `public` (súbor `.env`, adresáre
> `App`, `docker/sql`...), je to však len __poistka__ pre prípad chybného nastavenia. Funguje len v Apache, ktorý súbory `.htaccess` číta.
> Správne nastavenie je _document root_ = adresár `public`.

## Časté problémy pri inštalácii

- __Príkaz `docker` sa nenašiel alebo hlási, že sa nevie pripojiť k démonovi__ (_Cannot connect to the Docker daemon_) – _Docker_ nie je
  nainštalovaný alebo nie je spustený. V MS Windows spustite aplikáciu _Docker Desktop_ a počkajte, kým sa úplne naštartuje.
- __Príkaz `docker compose up` skončí chybou, že súbor `../.env` neexistuje__ (_env file … not found_) – v koreňovom adresári projektu chýba
  súbor `.env`. Vytvorte ho príkazom `cp .env.example .env` (krok 2 v časti [Prvé spustenie](#prvé-spustenie)) a kontajnery spustite znova.
- __Aplikácia zobrazí len text _The file .env is missing. Copy .env.example to .env in the project root…___ – aplikácia nenašla súbor `.env`.
  Skontrolujte, či súbor `.env` existuje v koreňovom adresári projektu (nie v adresári `docker`). Ak súbor existuje, ale chýba v ňom niektorá
  premenná, aplikácia skončí chybou s jej názvom (napr. _Environment variable MARIADB_USER is not set…_) – doplňte ju podľa šablóny `.env.example`.
- __Pri chybe sa zobrazí len _Internal Server Error_ alebo _500 - Internal Server Error_ bez podrobností__ – v súbore `.env` je
  `APP_DEBUG=false` (hodnota zo šablóny). Pri vývoji ho zmeňte na `APP_DEBUG=true`. Podrobnosti chyby sú vždy aj vo výpise
  `docker compose logs web`.
- __Kontajner `web` sa nespustí, port 80 je obsadený__ – na počítači už beží iný web server (napr. XAMPP, IIS) alebo iný projekt
  v _Dockeri_ (napr. projekt z cvičenia). Zastavte ho, prípadne zmeňte port podľa návodu v kapitole
  [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md).
- __Prehliadač zobrazí zoznam súborov alebo zdrojový kód PHP__ – pri vlastnom web serveri nie je správne nastavený _document root_ alebo
  nie je zapnutá podpora PHP.
- __Prehliadač zobrazí chybu _403 Forbidden_ (od web servera, nie od aplikácie)__ – pri vlastnom web serveri je _document root_ nastavený na
  koreňový adresár projektu a zasiahla poistka v súbore `.htaccess`. Nastavte _document root_ na adresár `public`.
- __Kontajnery iného projektu sa „prepíšu“__ – názov projektu je v `docker-compose.yml` pevne nastavený (`name: vaiicko_fw_v4`), preto dve
  kópie frameworku (napr. cvičenie a semestrálna práca) zdieľajú tie isté kontajnery. Pozri
  [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md#najčastejšie-problémy).

## Zhrnutie

- Webová aplikácia potrebuje behové prostredie: webový server, interpret PHP a databázový server.
- Odporúčaný spôsob je _Docker_ – všetci majú rovnaké prostredie a celé sa spustí príkazom `docker compose up -d` v adresári `docker`.
- Pred prvým spustením vytvorte v koreňovom adresári projektu súbor `.env` zo šablóny: `cp .env.example .env`.
- Framework si stiahnite ako _fork_ repozitára a zmeny priebežne ukladajte do gitu.
- Verejný má byť len adresár `public`, ostatné súbory musia byť pre prehliadač nedostupné.
- Aplikácia beží na adrese `http://localhost/`, _Adminer_ na adrese `http://localhost:8080/`.

## Otázky a úlohy na precvičenie

1. Vytvorte si _fork_ repozitára frameworku, naklonujte ho a spustite ho v _Dockeri_. Overte, že sa zobrazí úvodná stránka.
2. Zistite, akú verziu PHP obsahuje kontajner `web`, a porovnajte ju s verziou frameworku uvedenou na úvodnej stránke.
3. Zmeňte v súbore `App/Views/Home/index.view.php` ľubovoľný text, uložte súbor a obnovte stránku. Bolo potrebné reštartovať kontajnery? Prečo?
4. Vysvetlite, prečo nie je bezpečné nastaviť _document root_ na koreňový adresár projektu namiesto adresára `public`.
5. Prihláste sa do aplikácie _Adminer_ (údaje nájdete v súbore `.env` v koreňovom adresári projektu) a prezrite si vytvorenú databázu.
