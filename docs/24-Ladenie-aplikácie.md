# Ladenie aplikácie

Pri vývoji budete často potrebovať zistiť, aké hodnoty majú premenné, ktorou vetvou program prechádza, alebo prečo aplikácia nefunguje podľa
očakávania. Táto kapitola je užitočná od prvého dňa – nemusíte poznať zvyšok dokumentácie, stačí vedieť spustiť aplikáciu
([Inštalácia](01-Inštalácia.md)). Ak už máte konkrétne chybové hlásenie, pozrite si najskôr kapitolu
[Časté chyby a ich riešenie](35-Časté-chyby-a-ich-riešenie.md).

Ladenie (angl. _debugging_) je zručnosť, ktorá sa oplatí. Rozdiel medzi začiatočníkom a skúseným vývojárom často nie je v tom, koľko chýb urobí,
ale v tom, ako rýchlo ich nájde.

V tejto kapitole sa dozviete:

- ako postupovať pri hľadaní chyby systematicky,
- ako zapnúť podrobné chybové stránky (`APP_DEBUG`) a kde nájsť log,
- prečo vo Vaííčku nefungujú výpisy v kontroléri a čo použiť namiesto nich,
- ako nastaviť a používať debugger _Xdebug_ v PhpStorme a vo Visual Studio Code,
- ako zobraziť vykonané SQL dopyty a skontrolovať akcie a pohľady nástrojmi v adresári `tools`,
- ako riešiť najčastejšie problémy (chyba 404, 403, nefunkčný JavaScript).

## Ako postupovať pri hľadaní chyby

Skôr ako začnete náhodne meniť kód, skúste postupovať ako pri vedeckom experimente:

1. __Zopakujte chybu.__ Zistite presný postup (URL adresu, zadané údaje, prihláseného používateľa), pri ktorom chyba nastane. Chybu, ktorú neviete
   zopakovať, neviete ani overiť, že ste ju opravili.
2. __Prečítajte si chybové hlásenie.__ Celé, vrátane súboru, riadku a pôvodných výnimiek pod hlavnou chybou. Hlásenie často presne hovorí, čo je
   zle a ako to opraviť.
3. __Vyslovte hypotézu.__ Napr. „Do akcie neprichádza parameter `id`.“ alebo „Dopyt nevracia žiadne riadky.“
4. __Overte ju.__ Pozrite sa na skutočné hodnoty premenných niektorým zo spôsobov popísaných nižšie. Hypotéza sa potvrdí alebo vyvráti.
5. __Zúžte problém.__ Postupne zmenšujte časť kódu, v ktorej sa chyba môže nachádzať, kým nenájdete konkrétny riadok.
6. __Opravte a overte.__ Po oprave zopakujte pôvodný postup a skontrolujte, že chyba zmizla a nič iné sa nepokazilo.

## Podrobné chybové stránky: APP_DEBUG

Pri chybe framework zobrazí chybovú stránku s nadpisom, napr. _500 - Internal Server Error_. Či sa pod nadpisom zobrazia aj __detaily__ – trieda
a správa pôvodnej výnimky, súbor, riadok a zásobník volaní –, určuje premenná `APP_DEBUG` v súbore `.env` v koreňovom adresári projektu.
Šablóna `.env.example` má `APP_DEBUG=false` (bezpečná hodnota pre server), pri vývoji si vo svojom `.env` nastavte:

```
APP_DEBUG=true
```

Zmena sa prejaví hneď pri ďalšej požiadavke, kontajnery netreba reštartovať. Ak pri chybe vidíte len nadpis bez podrobností (alebo len text
„Internal Server Error. The details are in the server log.“), máte `APP_DEBUG=false` – zapnite ho, alebo si príčinu pozrite v logu (pozri
nižšie). Na verejnom serveri musí byť `APP_DEBUG=false`, podrobnosti sú v kapitole [Ošetrovanie chýb](23-Ošetrovanie-chýb.md#detaily-chýb-a-app_debug).

Výpis čítajte celý. Pri chybe 500 je pod nadpisom pôvodná výnimka (napr. `PDOException` s popisom chyby SQL alebo `LogicException` s návodom,
ako chybu opraviť) a pri chybe 404 dôvod, prečo framework kontrolér alebo akciu nenašiel.

## Log web servera

Chyby 500 framework vždy zapíše do logu web servera (s predponou `Vaiicko:`, aj s pôvodnou výnimkou a zásobníkom volaní), aj keď sa
používateľovi nezobrazia. Tam nájdete aj chyby, ktoré vzniknú pri presmerovaní alebo pri volaní z JavaScriptu, keď chybovú stránku nevidíte.

V _Docker_ konfigurácii si log zobrazíte príkazom (v koreňovom adresári projektu):

```
docker compose -f docker/docker-compose.yml logs -f web
```

alebo v adresári `docker` príkazom `docker compose logs -f web`. Parameter `-f` priebežne vypisuje nové riadky, ukončíte ho `Ctrl+C`. Log vidíte
aj v aplikácii _Docker Desktop_ v detaile kontajnera `web`.

Do logu môžete zapisovať aj sami funkciou `error_log()`. Aplikácia pritom normálne pokračuje, takže je to vhodné napr. pri ladení presmerovaní
alebo AJAX volaní, kde výpis na obrazovke nevidno:

```php
error_log('Ukladám príspevok: ' . print_r($post, true));
```

## Výpisy v kontroléri nefungujú

Prvé, čo zrejme skúsite, je vypísať hodnotu premennej v kontroléri príkazom `echo`, `print_r()` alebo `var_dump()`. Framework to však nedovolí
a zobrazí chybu:

```
500 - It is not allowed to send any output (e.g. echo) from the controller.
```

Kontrolér nesmie generovať výstup priamo, všetko, čo sa posiela prehliadaču, musí byť súčasťou odpovede (pohľadu, JSON a pod.). To isté platí aj
pre modely a ďalšie triedy, ktoré kontrolér volá. Framework pred spracovaním požiadavky zapne __vyrovnávanie výstupu__ (PHP funkcia
`ob_start()`), takže všetko, čo by sa vypísalo, sa zachytí do pamäte, a pri odosielaní odpovede skontroluje, či je vyrovnávacia pamäť prázdna.
Výpis pred odpoveďou by totiž pokazil HTML stránku, JSON odpoveď by sa nedala spracovať v JavaScripte a po vypísaní čohokoľvek už nie je možné
odoslať HTTP hlavičky (presmerovanie, cookie).

> __Tip:__ Rovnakú chybu spôsobí aj medzera, prázdny riadok alebo neviditeľný znak BOM pred `<?php` v súbore kontroléra či modelu. Súbory
> s triedami preto nekončite značkou `?>` a ukladajte ich v kódovaní UTF-8 bez BOM.

Namiesto výpisu v kontroléri použite niektorý z nasledujúcich spôsobov.

### Výpis v pohľade

Hodnotu premennej pošlite do pohľadu a vypíšte ju tam. V pohľade výpisy fungujú, značka `<pre>` zabezpečí čitateľné formátovanie:

```php
<pre><?php var_dump($post) ?></pre>
```

### Výpis vo forme JSON

Ak potrebujete rýchlo zistiť, aké dáta akcia pripravila alebo dostala, dočasne ich vráťte ako JSON. Prehliadač (napr. Firefox) ich zobrazí
prehľadne:

```php
return $this->json(['post' => $post, 'request' => $request->post()]);
```

### Výnimka s hodnotou premennej

Ak chcete zastaviť vykonávanie programu na konkrétnom mieste a zobraziť hodnotu, vyhoďte výnimku. Framework ju zobrazí (pri `APP_DEBUG=true`)
aj s miestom, kde vznikla:

```php
throw new \Exception(print_r($data, true));
```

## Xdebug

Najpohodlnejší spôsob ladenia je __debugger__, ktorý umožňuje zastaviť program na zvolenom riadku (_breakpoint_), krokovať ho a prezerať si hodnoty
všetkých premenných. Web server v _Docker_ konfigurácii obsahuje rozšírenie [Xdebug 3](https://xdebug.org/), ktoré sa pri __každej__ požiadavke
pokúsi pripojiť k vývojovému prostrediu na porte __9003__. Stačí teda, aby vaše vývojové prostredie na tomto porte „počúvalo“. Ak nepočúva,
požiadavka sa spracuje normálne.

### PhpStorm

1. V nastaveniach (_Settings → PHP → Debug_) skontrolujte, že port _Xdebug_ je __9003__.
2. V nastaveniach _Settings → PHP → Servers_ pridajte server s názvom `localhost`, hostiteľom `localhost` a portom `80`. Zaškrtnite _Use path mappings_
   a koreňovému adresáru projektu priraďte cestu na serveri `/var/www/html`.
3. Zapnite počúvanie ikonou _Start Listening for PHP Debug Connections_ (alebo cez menu _Run_).
4. Kliknutím vedľa čísla riadku nastavte _breakpoint_ a otvorte stránku v prehliadači.

Ak krok 2 vynecháte, PhpStorm sa pri prvom pripojení sám opýta na nastavenie servera a mapovanie ciest.

### Visual Studio Code

1. Nainštalujte rozšírenie __PHP Debug__ (autor _Xdebug_).
2. V projekte vytvorte súbor `.vscode/launch.json`:

```json
{
    "version": "0.2.0",
    "configurations": [
        {
            "name": "Listen for Xdebug",
            "type": "php",
            "request": "launch",
            "port": 9003,
            "pathMappings": {
                "/var/www/html": "${workspaceFolder}"
            }
        }
    ]
}
```

3. Spustite ladenie (_Run and Debug → Listen for Xdebug_), nastavte _breakpoint_ a otvorte stránku v prehliadači.

### Ak sa debugger nepripojí

* Skontrolujte, či počúvate na porte 9003 a či ho neblokuje firewall.
* Skontrolujte mapovanie ciest. Adresár projektu je v kontajneri pripojený ako `/var/www/html`.
* _Xdebug_ sa pripája na adresu `host.docker.internal`. Na Windows a macOS (_Docker Desktop_) funguje automaticky. V OS Linux s _Docker Engine_ je potrebné
  do služby `web` v súbore `docker/docker-compose.yml` pridať:

```yaml
    extra_hosts:
      - "host.docker.internal:host-gateway"
```

* Služba `web` má v `docker/docker-compose.yml` nastavenú premennú prostredia `XDEBUG_CONFIG=log_level=0`. Vďaka nej _Xdebug_ nezapisuje do logu
  hlásenie „Could not connect to debugging client“ pri každej požiadavke, keď žiadne vývojové prostredie nepočúva. Zároveň však skryje aj
  hlásenia, ktoré by vám pri hľadaní problému s pripojením pomohli. Ak potrebujete vidieť, prečo sa _Xdebug_ nepripojí, dočasne zmeňte hodnotu
  na `XDEBUG_CONFIG=log_level=7`, kontajner znova vytvorte (`docker compose -f docker/docker-compose.yml up -d`) a pozrite si log. Do tej istej
  premennej môžete pridať aj ďalšie nastavenia oddelené medzerou, napr. `XDEBUG_CONFIG=log_level=0 client_host=192.168.1.10`.

## Ladenie SQL dopytov

Ak potrebujete vidieť, aké SQL dopyty framework vykonal, nastavte v metóde `App\Configuration::framework()` parameter `showSqlQuery: true`.
Dopyty sa potom vypíšu pod stránkou, aj s dosadenými hodnotami. Výpis sa pripája len k HTML stránkam; presmerovanie sa v tomto režime nevykoná
automaticky – namiesto neho sa zobrazí odkaz „follow redirect“, aby ste dopyty akcie, ktorá presmeruje (napr. `save`), stihli prečítať.
Odpovede vo formáte JSON zostanú neporušené. Podrobnosti sú v kapitole [Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md).

Pri chybe SQL hľadajte v podrobnostiach chyby pôvodnú výnimku `PDOException` – jej správa (napr. „Unknown column 'titel' in 'field list'“) presne
hovorí, čo je zle. Parameter `showSqlQuery` po ladení vypnite, výpis obsahuje údaje používateľov.

## Nástroje v adresári tools

Projekt obsahuje dva pomocné skripty, ktoré spustíte v kontajneri web servera (príkaz `php` na vašom počítači nemusí byť nainštalovaný, alebo
môže mať inú verziu). V koreňovom adresári projektu:

```
docker compose -f docker/docker-compose.yml exec web php tools/routes.php
docker compose -f docker/docker-compose.yml exec web php tools/check-views.php
```

* `tools/routes.php` vypíše všetky akcie aplikácie: ich URL adresu, metódu kontroléra a povolené HTTP metódy. Ak sa vaša akcia v zozname
  nenachádza, framework ju z URL adresy nezavolá (najčastejšie chýba návratový typ `: Response`). Značka `!` upozorňuje na akciu, ktorá
  prijíma GET, hoci jej názov naznačuje, že mení dáta. Akcie s atribútom `#[AllowedMethods]` bez riadku `use Framework\Http\AllowedMethods;`
  vypíše v časti `ERRORS` (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md#bez-riadku-use-je-atribút-chybou)).
* `tools/check-views.php` prejde pohľady v `App/Views` a nájde vypisované hodnoty, ktoré nie sú ošetrené funkciou `e()` (možná zraniteľnosť
  XSS, pozri [Bezpečnosť](27-Bezpečnosť.md)). Je to pomôcka, nie dôkaz bezpečnosti.

Oba skripty skončia s kódom 1, ak nájdu chybu, takže ich môžete spúšťať aj automaticky (napr. v CI).

## Stránka sa nezobrazí alebo nefunguje

* __Chyba 404__ – framework nenašiel kontrolér alebo akciu. Pri `APP_DEBUG=true` pod chybou vypíše presný dôvod. Skontrolujte:
  - parametre `c` a `a` v URL adrese (URL adresy vytvárajte metódou `$link->url()`),
  - názov súboru kontroléra: `App/Controllers/PostController.php` s triedou `PostController` v mennom priestore `App\Controllers`,
  - veľkosť písmen: `?c=blogPost` pre `BlogPostController`, nie `?c=blogpost` (chyba na každom operačnom systéme),
  - že metóda akcie je `public`, nie je `static` a __deklaruje návratový typ `: Response`__ – bez neho nie je akciou,
  - že sa názov akcie v parametri `a` zhoduje s názvom metódy presne, vrátane veľkosti písmen.
  Vlastné akcie si overíte nástrojom `tools/routes.php`.
* __Presmerovanie na prihlasovaciu stránku namiesto vašej stránky__ – kontrolér nemá metódu `authorize()`, alebo vracia `false`. Predvolene
  sú akcie prístupné len prihláseným používateľom (pozri [Autorizácia](26-Autorizácia.md)).
* __Chyba 403 po odoslaní formulára__ – formulár neobsahuje CSRF token `<?= $csrf->field() ?>`, alebo bol otvorený pred prihlásením či
  odhlásením v inej karte, alebo medzitým vypršala session (obnovte stránku). Pri volaní `fetch()` skontrolujte hlavičku `X-CSRF-Token`. Pozri
  [Spracovanie formulárov](20-Spracovanie-formulárov.md#csrf-token-vo-formulári). Chyba __413__ znamená, že odoslané údaje (napr. súbor)
  prekročili limit PHP `post_max_size`.
* __Chyba 405__ – akciu, ktorá prijíma len POST, ste zavolali odkazom (GET). Použite formulár s `method="post"`.
* __JavaScript nefunguje, štýly alebo obrázky sa nenačítajú__ – otvorte konzolu vo vývojárskych nástrojoch prehliadača (F12). Aplikácia posiela
  hlavičku _Content Security Policy_, ktorá blokuje JavaScript priamo v HTML (`<script>...</script>`, `onclick="..."`), atribút `style` a zdroje
  z iných serverov okrem povolenej cesty Bootstrapu. Každé zablokovanie prehliadač ohlási v konzole hlásením „Refused to execute inline script
  because it violates the following Content Security Policy directive ...“ (alebo „Refused to load ...“, „Refused to apply inline style ...“).
  JavaScript presuňte do súboru v `public/js` a štýly do `public/css`, iný server povoľte v parametri `contentSecurityPolicy`
  v `App\Configuration::framework()`. Pozri [Bezpečnosť](27-Bezpečnosť.md) a [JavaScript a AJAX](29-JavaScript-a-AJAX.md).
* __AJAX volanie nefunguje__ – vo vývojárskych nástrojoch (F12) na karte _Network_ (Sieť) uvidíte každú požiadavku, jej parametre aj odpoveď
  servera, vrátane chybového hlásenia vo formáte JSON.

## Ktorý spôsob kedy použiť

| Situácia | Vhodný spôsob |
|---|---|
| Neviem, prečo je chyba 500 | `APP_DEBUG=true` v `.env`, alebo log (`docker compose logs web`) |
| Chcem rýchlo vidieť hodnotu premennej, ktorá ide do pohľadu | výpis v pohľade (`var_dump()` v `<pre>`) |
| Chcem vidieť všetky údaje, ktoré akcia pripravila alebo dostala | dočasná odpoveď vo formáte JSON |
| Chcem zastaviť program na konkrétnom mieste | výnimka s hodnotou premennej |
| Ladím presmerovanie, AJAX alebo niečo, čo sa nezobrazuje | zápis do logu (`error_log()`) |
| Neviem, kde presne chyba vzniká, alebo potrebujem sledovať viac premenných naraz | debugger _Xdebug_ |
| Neviem, aký SQL dopyt sa vykonal | parameter `showSqlQuery: true` v konfigurácii |
| Akcia sa nedá zavolať (404) alebo neviem, aké metódy prijíma | `tools/routes.php` |
| Problém je v prehliadači (JavaScript, CSS, AJAX, CSP) | vývojárske nástroje prehliadača (F12) |

## Časté chyby

- __Ladenie s `APP_DEBUG=false`.__ Bez detailov hádate. Vo svojom `.env` majte pri vývoji `APP_DEBUG=true`.
- __Zabudnuté ladiace výpisy.__ Dočasný `var_dump()` v pohľade, `throw new \Exception(...)`, `showSqlQuery: true` alebo odpoveď `json()` namiesto
  `html()` sa ľahko zabudnú v kóde. Pred odovzdaním práce ich vyhľadajte a odstráňte.
- __Čítanie len prvého riadku chyby.__ Skutočná príčina býva v pôvodnej výnimke, ktorá je vypísaná nižšie.
- __Ladenie bez vývojárskych nástrojov.__ Pri chybách JavaScriptu, štýlov či AJAX volaní je prvým krokom vždy konzola a záložka _Network_
  v prehliadači, nie kód na serveri.
- __Nezhoda medzi kódom a tým, čo beží.__ Ak sa zmeny neprejavujú, skontrolujte, či upravujete správny súbor (správny projekt, správny kontajner)
  a či prehliadač nezobrazuje starú verziu zo svojej vyrovnávacej pamäte (obnovenie stránky so `Ctrl+F5`). Názov projektu v _Docker Compose_
  je pevný (`vaiicko_fw_v4`), takže dve kópie projektu zdieľajú tie isté kontajnery – beží tá, ktorú ste spustili naposledy.
- __Debugger „nič nerobí“.__ Najčastejšie príčiny sú vypnuté počúvanie v IDE, nesprávne mapovanie ciest alebo zablokovaný port 9003. Pozri časť
  [Ak sa debugger nepripojí](#ak-sa-debugger-nepripojí).

## Zhrnutie

- Pri hľadaní chyby postupujte systematicky: zopakovať, prečítať hlásenie, vysloviť hypotézu, overiť, zúžiť, opraviť.
- Pri vývoji majte v `.env` `APP_DEBUG=true`, chybová stránka potom ukáže príčinu chyby. Chyby 500 sú vždy aj v logu
  (`docker compose -f docker/docker-compose.yml logs -f web`).
- Kontrolér nesmie nič vypisovať, framework to kontroluje. Hodnoty zobrazte v pohľade, ako JSON, vo výnimke alebo v logu (`error_log()`).
- Debugger _Xdebug_ je v _Docker_ konfigurácii pripravený, stačí v IDE zapnúť počúvanie na porte 9003 a nastaviť mapovanie ciest na `/var/www/html`.
- SQL dopyty zobrazí parameter `showSqlQuery`, akcie aplikácie nástroj `tools/routes.php`, neošetrené výpisy v pohľadoch `tools/check-views.php`.
- Na problémy v prehliadači (JavaScript, CSP, AJAX) používajte vývojárske nástroje (F12).

## Otázky a úlohy na precvičenie

1. Vložte do akcie `HomeController::index` príkaz `echo 'test';` a pozrite sa, akú chybu framework zobrazí. Potom tú istú hodnotu zobrazte
   niektorým z povolených spôsobov a príkaz odstráňte.
2. Vyvolajte v akcii `HomeController::index` chybu (napr. `throw new \Exception('test');`) raz s `APP_DEBUG=true` a raz s `APP_DEBUG=false`.
   Čo uvidíte v prehliadači? Nájdite chybu v logu príkazom `docker compose -f docker/docker-compose.yml logs web`.
3. Pridajte do akcie `AuthController::login` zápis do logu pomocou `error_log()` (napr. zadané prihlasovacie meno, nikdy nie heslo) a nájdite
   tento záznam v logu.
4. Nastavte vo svojom vývojovom prostredí _Xdebug_, nastavte _breakpoint_ v akcii `HomeController::index` a krokujte ju. Pozrite si obsah
   objektu `$request`.
5. Spustite `tools/routes.php`. Potom v kontroléri `HomeController` dočasne odstráňte z akcie `contact` návratový typ `: Response`, spustite
   nástroj znova a otvorte stránku Kontakt. Čo sa zmenilo?
6. Zapnite `showSqlQuery: true`, prihláste sa a pozrite si, aké dopyty sa pri prihlásení vykonali. Prečo sa po odoslaní formulára zobrazil odkaz
   „follow redirect“ namiesto presmerovania?
7. Pridajte do pohľadu `App/Views/Home/index.view.php` riadok `<script>alert('test')</script>`. Spustí sa skript? Aké hlásenie nájdete
   v konzole prehliadača? Riadok potom odstráňte.
