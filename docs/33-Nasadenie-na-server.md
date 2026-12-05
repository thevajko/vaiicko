# Nasadenie na server

Počas vývoja beží aplikácia v Dockeri na vašom počítači. Na odovzdanie alebo prezentáciu ju často treba nasadiť na skutočný server – školský,
hostingový alebo vlastný. Server sa od vývojového prostredia líši v niekoľkých veciach, ktoré spôsobujú väčšinu problémov pri nasadení:
nie je na ňom Docker, súbor `.env` z vášho počítača, databáza s vašimi dátami, často beží na Linuxe (iná citlivosť na veľkosť písmen)
a je dostupný z internetu, takže musí byť nastavený bezpečne.

Konkrétny postup (adresa servera, spôsob nahrania súborov, prístup k databáze) závisí od servera – riaďte sa pokynmi cvičiaceho. Táto kapitola
opisuje, čo treba urobiť pri každom serveri.

V tejto kapitole sa dozviete:

- čo skontrolovať pred nasadením,
- ako nastaviť web server (adresár `public` ako koreň webu) a súbor `.env`,
- ako preniesť databázu a aplikovať migrácie,
- na čo si dať pozor (práva k adresárom, HTTPS, veľkosť písmen, verzia PHP) a kde hľadať chyby.

## Kontrolný zoznam pred nasadením

1. [ ] __`APP_DEBUG=false`__ v súbore `.env` na serveri – detaily chýb nesmie vidieť návštevník (pozri [Bezpečnosť](27-Bezpečnosť.md)).
2. [ ] __`APP_URL`__ v `.env` nastavená na verejnú adresu aplikácie, ak aplikácia vytvára absolútne odkazy (napr. v e-mailoch).
3. [ ] __Nové heslá k databáze__ – nie hodnoty z `.env.example` (`dtb456`).
4. [ ] __Používateľ _admin_/_admin___ zo skriptu `docker/sql/02-data.sql` je zmazaný alebo má silné heslo. Rovnako ostatné testovacie účty.
5. [ ] __Testovacie dáta__ (skúšobné príspevky, účty spolužiakov) sú odstránené, ak nemajú byť súčasťou odovzdania.
6. [ ] __CSP je vynucovaná__ (`contentSecurityPolicyReportOnly: false` ako v šablóne) a konzola prehliadača (F12) nehlási jej porušenie.
7. [ ] __`showSqlQuery: false`__ v `App/Configuration.php`.
8. [ ] __Kontrolné nástroje__ nič nenahlásia:

   ```bash
   docker compose -f docker/docker-compose.yml exec web php tools/check-views.php
   docker compose -f docker/docker-compose.yml exec web php tools/routes.php
   ```

   Prvý hľadá výpisy bez `e()`, druhý vypíše všetky akcie (nesmie hlásiť `ERRORS` ani `!` pri akciách meniacich dáta).
9. [ ] Aplikácia prešla ručným testom podľa kapitoly [Testovanie aplikácie](34-Testovanie-aplikácie.md).

## Koreňový adresár webu je `public`

Z internetu má byť dostupný __len adresár `public`__ (`index.php`, CSS, JavaScript, obrázky, nahrané súbory). Všetko ostatné – `App`,
`Framework`, `docker/sql` a najmä súbor `.env` s heslami – musí zostať mimo dosahu prehliadača. V Dockeri to zabezpečuje premenná
`APACHE_DOCUMENT_ROOT=/var/www/html/public` v `docker/docker-compose.yml`, na serveri musíte __koreň webu (_document root_) nastaviť na
adresár `public`__ v nastaveniach web servera alebo hostingu.

Ak to server neumožňuje a projekt je nahraný celý do adresára dostupného z webu, poistkou sú dva súbory `.htaccess` (pre web server Apache):

- `.htaccess` v koreni projektu obsahuje `Require all denied` – zakáže prístup ku všetkému,
- `public/.htaccess` obsahuje `Require all granted` – povolí len adresár `public`.

Aplikácia je potom dostupná na adrese končiacej `/public/`, napr. `https://server/~login/projekt/public/`, a súbor `.env` stiahnuť nejde.
Poistka však funguje len na Apache a len vtedy, ak server súbory `.htaccess` číta (direktíva `AllowOverride`). Overte to: otvorte
v prehliadači adresu `.../projekt/.env` – musíte dostať chybu _403_ alebo _404_, nie obsah súboru.

Aplikácia funguje aj v podadresári servera (napr. `/~login/projekt/public/`). Odkazy z `$link->url()` sú relatívne (`?c=post`), adresy
súborov z `$link->asset()` aj cesta cookie session sa odvodzujú z adresy skriptu `index.php` (premenná `SCRIPT_NAME`). Preto:

- adresy v pohľadoch vytvárajte len cez `$link->url()` a `$link->asset()`, nikdy natvrdo (`/css/styl.css`, `/?c=post`),
- adresu nahraného súboru vytvorte cez `$link->asset(App\Configuration::UPLOAD_URL . $post->getImage())`, konštanta `UPLOAD_URL` je
  relatívna cesta (`uploads/`), takže to funguje aj v podadresári.

## Súbor .env na serveri

Súbor `.env` nie je v gite (je v `.gitignore`), na server ho preto musíte vytvoriť sami – skopírujte `.env.example` do koreňa projektu
(vedľa adresárov `App` a `public`) pod názvom `.env` a nastavte hodnoty podľa servera:

```dotenv
APP_DEBUG=false
APP_URL=https://server.example/~login/projekt/public

# údaje k databáze, ktoré vám pridelil správca servera (podľa pokynov cvičiaceho)
DB_HOST=localhost
MARIADB_DATABASE=nazov_databazy
MARIADB_USER=pouzivatel
MARIADB_PASSWORD=silne-heslo
```

Premenná `DB_HOST` je v Dockeri `db` (názov služby), na serveri je to zvyčajne `localhost` alebo adresa databázového servera.
`MARIADB_ROOT_PASSWORD` aplikácia nepotrebuje (používa ju len Docker pri vytvorení databázy). Ak súbor `.env` chýba, aplikácia zobrazí
len správu _„The file .env is missing. Copy .env.example to .env ...“_. Premenné nastavené priamo v prostredí servera majú prednosť pred
súborom.

## Prenos databázy

Skripty v `docker/sql` vytvoria len počiatočnú databázu (tabuľku `users` a používateľa _admin_). Tabuľky z migrácií a vaše dáta treba
preniesť. Najjednoduchšie je exportovať celú databázu z Dockera a importovať ju na server:

- __Adminer__ (`http://localhost:8080`, server `db`, údaje z `.env`): _Export_ → formát _SQL_, výstup _save_. Na serveri súbor importujte
  cez Adminer alebo phpMyAdmin (ak ho server má) v časti _Import_.
- __Príkazový riadok__ – export z kontajnera databázy (meno, heslo a názov databázy si kontajner vezme zo svojich premenných, ktoré
  pochádzajú z `.env`; prepínač `-T` zabráni tomu, aby sa do súboru dostali riadiace znaky terminálu):

  ```bash
  docker compose -f docker/docker-compose.yml exec -T db sh -c 'mariadb-dump -u "$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' > databaza.sql
  ```

  a import na serveri: `mariadb -u pouzivatel -p nazov_databazy < databaza.sql` (na starších serveroch `mysqldump` a `mysql`).

> __Pozor!__ Export obsahuje všetky dáta vrátane používateľa _admin_ s heslom _admin_ a tabuľky `migrations`. Pred exportom alebo hneď po
> importe zmažte testovacie účty a dáta, alebo administrátorovi nastavte silné heslo (hash vytvoríte príkazom
> `php -r "echo password_hash('nove-heslo', PASSWORD_DEFAULT);"`).

### Migrácie

Ak databázu na serveri už máte a meníte len jej schému (nová tabuľka, nový stĺpec), nepreberajte ju celú, ale aplikujte nové migrácie
z adresára `migrations` (pozri [Zmeny databázovej schémy](32-Zmeny-databázovej-schémy.md)). Na serveri s prístupom na príkazový riadok
spustite v koreni projektu:

```bash
php tools/migrate.php --status    # ktoré migrácie sú aplikované
php tools/migrate.php             # aplikuje nové
```

Nástroj číta údaje k databáze zo súboru `.env`, každú migráciu aplikuje len raz a zapamätá si ju v tabuľke `migrations`. Ak server príkazový
riadok nemá, spustite obsah nových súborov `.sql` ručne v Admineri či phpMyAdmine a ich názvy doplňte do tabuľky `migrations` (ak ju
na serveri používate).

## Adresár na nahrané súbory

Ak aplikácia ukladá nahrané súbory (pozri [Nahrávanie súborov](21-Nahrávanie-súborov.md)), web server musí mať právo zapisovať do adresára
`public/uploads`. Na Linuxe je to podľa nastavenia servera napr. `chmod 775 public/uploads` (ak adresár patrí skupine web servera) alebo
`chmod 777 public/uploads` – podľa pokynov cvičiaceho. Bez práva zápisu skončí `storeSafely()` chybou _„The uploaded file cannot be
stored...“_.

Súbor `public/uploads/.htaccess` musí byť na serveri tiež (je v gite). V adresári vypína PHP a zakazuje súbory, ktoré by sa mohli spustiť
(`.php`, `.html`, `.svg`, `.js` a pod.). Funguje len na Apache s povolenými súbormi `.htaccess`. Nahrané súbory z vývoja (ostatné súbory
v `public/uploads`) git neprenáša – ak sú súčasťou dát, skopírujte ich na server spolu s databázou.

Skontrolujte aj limity PHP `upload_max_filesize` a `post_max_size` na serveri – pri väčšom súbore framework vráti chybu _413_.

## HTTPS

Ak server beží na HTTPS (odporúčame vždy, keď sa v aplikácii prihlasuje), framework automaticky nastaví cookie session príznak `Secure`
– prehliadač ju nepošle nešifrovaným spojením. Framework rozpozná HTTPS podľa premenných servera (`HTTPS`, `REQUEST_SCHEME`, port 443).
Ak aplikácia beží za tzv. _reverse proxy_ (HTTPS ukončuje iný server), musí proxy túto informáciu odovzdať web serveru, inak framework
považuje spojenie za nešifrované. Adresu v `APP_URL` uveďte s `https://`.

## Veľkosť písmen v názvoch

Windows aj macOS pri názvoch súborov veľkosť písmen ignorujú, Linux na serveri nie. Čo funguje na vašom počítači, na serveri nemusí:

- __Kontroléry:__ adresa `?c=blogpost` pre triedu `BlogPostController` skončí chybou _404_ všade, aj vo Windows (chybová správa uvedie
  správny názov triedy). Adresy vytvárajte cez `$link->url()`, ten ich vytvorí správne.
- __Pohľady:__ adresár s pohľadmi musí mať rovnaký názov ako kontrolér (`App/Views/BlogPost`, nie `App/Views/Blogpost`) a súbor rovnaký názov
  ako akcia (`edit.view.php`, nie `Edit.view.php`). Na Linuxe inak dostanete chybu _„The view file ... was not found. Check ... the letter
  case“_.
- __Triedy:__ názov súboru musí presne zodpovedať názvu triedy (`Post.php` pre `class Post`) a aj riadky `use` musia mať správnu veľkosť
  písmen (`use App\Models\Post;`, nie `App\Models\post`).
- __Statické súbory:__ `$link->asset('images/Logo.png')` nenájde súbor `logo.png`.
- __Tabuľky v databáze:__ MariaDB na Linuxe (aj v Dockeri) zvyčajne rozlišuje veľkosť písmen v názvoch tabuliek (`posts` a `Posts` sú rôzne
  tabuľky). Pri databáze nainštalovanej priamo vo Windows (napr. XAMPP) to tak nie je.

## Verzia PHP a rozšírenia

Framework vyžaduje __PHP 8.2 alebo novšie__ s rozšíreniami `pdo_mysql`, `mbstring` a `fileinfo`. Docker obraz frameworku má PHP 8.5. Verziu
na serveri zistíte napr. dočasným súborom s `<?php phpinfo();` – po kontrole ho zmažte, prezrádza podrobnosti o serveri. Ak server používa
inú verziu PHP ako vy, vyskúšajte aplikáciu na serveri celú, nielen úvodnú stránku.

## Logy a hľadanie chýb

Na serveri je `APP_DEBUG=false`, takže pri chybe návštevník vidí len všeobecnú chybovú stránku. Podrobnosti chýb 500 (správa, súbor, riadok,
zásobník volaní) framework vždy zapíše do __logu chýb web servera__ s predponou `Vaiicko:`. V Dockeri ich vidíte príkazom
`docker compose -f docker/docker-compose.yml logs web`, na serveri v súbore logu (napr. `error.log` Apache) – kde ho nájdete, závisí od
servera (pozri pokyny cvičiaceho alebo administráciu hostingu). Ak log nemáte k dispozícii, môžete na krátky čas nastaviť `APP_DEBUG=true`,
chybu zistiť a hneď ho vrátiť na `false`.

Do logu sa zapisujú aj problémy, ktoré aplikáciu nezastavia, napr. nezapisovateľný dočasný adresár pre počítadlá neúspešných prihlásení.

Časté príčiny chýb po nasadení:

| Príznak | Príčina |
|---|---|
| _„The file .env is missing ...“_ | Súbor `.env` nie je v koreni projektu na serveri. |
| Chyba 500, v logu _„Connection failed“_ | Zlé údaje k databáze v `.env` (`DB_HOST`, meno, heslo, názov databázy). |
| Chyba 500, v logu _„The table ... does not exist“_ alebo _„Unknown column“_ | Databáza na serveri nemá všetky tabuľky – importujte ju, alebo aplikujte migrácie. |
| Stránka funguje, ale chýbajú štýly a obrázky | Adresy napísané natvrdo namiesto `$link->asset()`, alebo zlá veľkosť písmen v názve súboru. |
| Chyba 404 len na serveri | Veľkosť písmen v názve adresára s pohľadmi, súboru alebo triedy. |
| Prehliadač zobrazí zoznam súborov projektu alebo obsah `.env` | Koreň webu nie je `public` a `.htaccess` sa neuplatňuje – okamžite opravte a zmeňte heslá. |
| Nahratie súboru končí chybou | Web server nemá právo zápisu do `public/uploads`, alebo súbor prekročil limity PHP. |

## Zhrnutie

- Pred nasadením: `APP_DEBUG=false`, nové heslá, žiadny _admin_/_admin_, vynucovaná CSP, nástroje `check-views.php` a `routes.php` bez chýb.
- Koreň webu je adresár `public`, `.htaccess` v koreni projektu je len poistka. Adresy vytvárajte cez `$link->url()` a `$link->asset()`,
  potom aplikácia funguje aj v podadresári.
- Súbor `.env` vytvorte na serveri z `.env.example`, databázu preneste exportom a importom, ďalšie zmeny schémy migráciami
  (`php tools/migrate.php`).
- Web server musí smieť zapisovať do `public/uploads`; HTTPS zapne príznak `Secure` cookie session.
- Na Linuxe záleží na veľkosti písmen v názvoch súborov, adresárov aj tabuliek. Chyby hľadajte v logu servera.

## Otázky a úlohy na precvičenie

1. Prejdite kontrolný zoznam pred nasadením na svojej semestrálnej práci.
2. Exportujte databázu svojej aplikácie príkazom `mariadb-dump` a pozrite sa, čo súbor obsahuje. Nájdete v ňom hash hesla používateľa _admin_?
3. Premenujte dočasne adresár `App/Views/Home` na `App/Views/home` a otvorte úvodnú stránku. Funguje na vašom počítači? Prečo by na Linuxe
   nefungovala? Premenovanie vráťte.
4. Nastavte v `.env` `APP_DEBUG=false` a dočasne vložte do akcie `HomeController::contact()` riadok `throw new \Exception('Test logu');`.
   Čo uvidí návštevník? Nájdite podrobnosti chyby v logu príkazom `docker compose -f docker/docker-compose.yml logs web`. Zapíše sa do logu
   aj neexistujúca akcia `?c=home&a=nic` (chyba 404)? Riadok potom odstráňte.
5. Nasaďte aplikáciu na server podľa pokynov cvičiaceho a overte, že adresa `.../.env` nie je dostupná.
