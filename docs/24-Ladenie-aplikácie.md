# Ladenie aplikácie

Pri vývoji aplikácie budete často potrebovať zistiť, aké hodnoty majú premenné, ktorou vetvou programu sa vykonávanie uberá, alebo prečo aplikácia
nefunguje podľa očakávania. V tejto kapitole nájdete niekoľko spôsobov, ako na to.

Ladenie (angl. _debugging_) je zručnosť, ktorá sa oplatí. Programátor strávi hľadaním chýb veľkú časť svojho času a rozdiel medzi začiatočníkom a
skúseným vývojárom často nie je v tom, koľko chýb urobí, ale v tom, ako rýchlo ich nájde.

V tejto kapitole sa dozviete:

- ako postupovať pri hľadaní chyby systematicky,
- prečo vo Vaííčku nefungujú výpisy v kontroléri a čo použiť namiesto nich,
- ako zapisovať ladiace informácie do logu,
- ako nastaviť a používať debugger _Xdebug_ v PhpStorme a vo Visual Studio Code,
- ako riešiť najčastejšie problémy (chyba 404, nefunkčný JavaScript, chyby SQL).

## Ako postupovať pri hľadaní chyby

Skôr ako začnete náhodne meniť kód, skúste postupovať ako pri vedeckom experimente:

1. __Zopakujte chybu.__ Zistite presný postup (URL adresu, zadané údaje, prihláseného používateľa), pri ktorom chyba nastane. Chybu, ktorú neviete
   zopakovať, neviete ani overiť, že ste ju opravili.
2. __Prečítajte si chybové hlásenie.__ Celé, vrátane súboru, riadku a pôvodných výnimiek pod hlavnou chybou. Hlásenie často presne hovorí, čo je zle.
3. __Vyslovte hypotézu.__ Napr. „Do akcie neprichádza parameter `id`.“ alebo „Dopyt nevracia žiadne riadky.“
4. __Overte ju.__ Pozrite sa na skutočné hodnoty premenných niektorým zo spôsobov popísaných nižšie. Hypotéza sa potvrdí alebo vyvráti.
5. __Zúžte problém.__ Postupne zmenšujte časť kódu, v ktorej sa chyba môže nachádzať, kým nenájdete konkrétny riadok.
6. __Opravte a overte.__ Po oprave zopakujte pôvodný postup a skontrolujte, že chyba zmizla a nič iné sa nepokazilo.

## Výpisy v kontroléri nefungujú

Prvé, čo zrejme skúsite, je vypísať hodnotu premennej v kontroléri príkazom `echo`, `print_r()` alebo `var_dump()`. Framework to však nedovolí a zobrazí
chybu:

```
500 - It is not allowed to send any output (e.g. echo) from the controller.
```

Kontrolér totiž nesmie generovať výstup priamo, všetko, čo sa posiela prehliadaču, musí byť súčasťou odpovede (pohľadu, JSON a pod.). To isté platí aj
pre modely a ďalšie triedy, ktoré kontrolér volá. Namiesto toho použite niektorý z nasledujúcich spôsobov.

Prečo je framework taký prísny? Pred spustením akcie zapne __vyrovnávanie výstupu__ (PHP funkcia `ob_start()`), takže všetko, čo by sa vypísalo,
sa namiesto odoslania prehliadaču zachytí do pamäte. Keď akcia vráti odpoveď, framework skontroluje, či je vyrovnávacia pamäť prázdna. Ak nie je,
vyhodí výnimku. Dôvody sú praktické: výpis pred odpoveďou by pokazil HTML stránku (text by sa objavil ešte pred značkou `<!DOCTYPE html>`), JSON
odpoveď by sa nedala spracovať v JavaScripte a po vypísaní čohokoľvek už nie je možné odoslať HTTP hlavičky, takže by prestalo fungovať napr.
presmerovanie alebo nastavenie cookie.

## Výpis v pohľade

Hodnotu premennej pošlite do pohľadu a vypíšte ju tam. V pohľade výpisy fungujú, značka `<pre>` zabezpečí čitateľné formátovanie:

```php
<pre><?php var_dump($post) ?></pre>
```

## Výpis vo forme JSON

Ak potrebujete rýchlo zistiť, aké dáta akcia pripravila, dočasne ich vráťte ako JSON. Prehliadač (napr. Firefox) ich zobrazí prehľadne:

```php
return $this->json(['post' => $post, 'request' => $request->post()]);
```

## Výnimka s hodnotou premennej

Ak chcete zastaviť vykonávanie programu na konkrétnom mieste a zobraziť hodnotu, vyhoďte výnimku. Framework ju zobrazí aj s miestom, kde vznikla:

```php
throw new \Exception(print_r($data, true));
```

## Zápis do logu

Funkcia `error_log()` zapíše text do logu web servera a aplikácia pritom normálne pokračuje. Je to vhodné napr. pri ladení presmerovaní alebo AJAX
volaní, kde výpis na obrazovke nevidno:

```php
error_log('Ukladám príspevok: ' . print_r($post, true));
```

V _Docker_ konfigurácii si log zobrazíte príkazom `docker compose logs -f web` (v adresári `docker`), alebo v aplikácii _Docker Desktop_ v detaile
kontajnera `web`.

## Xdebug

Najpohodlnejší spôsob ladenia je __debugger__, ktorý umožňuje zastaviť program na zvolenom riadku (_breakpoint_), krokovať ho a prezerať si hodnoty
všetkých premenných. Web server v _Docker_ konfigurácii obsahuje rozšírenie [Xdebug 3](https://xdebug.org/), ktoré je nastavené tak, že sa pri
__každej__ žiadosti pokúsi pripojiť k vývojovému prostrediu na porte __9003__. Stačí teda, aby vaše vývojové prostredie na tomto porte „počúvalo“.

### PhpStorm

1. V nastaveniach (_Settings → PHP → Debug_) skontrolujte, že port _Xdebug_ je __9003__.
2. V nastaveniach _Settings → PHP → Servers_ pridajte server s názvom `localhost`, hostiteľom `localhost` a portom `80`. Zaškrtnite _Use path mappings_
   a koreňovému adresáru projektu priraďte cestu na serveri `/var/www/html`.
3. Zapnite počúvanie ikonou telefónu _Start Listening for PHP Debug Connections_ (alebo cez menu _Run_).
4. Kliknutím vedľa čísla riadku nastavte _breakpoint_ a otvorte stránku v prehliadači.

> __Poznámka:__ Ak krok 2 vynecháte, PhpStorm sa pri prvom pripojení sám opýta na nastavenie servera a mapovanie ciest.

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
  do služby `web` v súbore `docker-compose.yml` pridať:

```yaml
    extra_hosts:
      - "host.docker.internal:host-gateway"
```

## Stránka sa nezobrazí alebo nefunguje

* __Chyba 404__ – framework nenašiel kontrolér alebo akciu. Skontrolujte parametre `c` a `a` v URL adrese, názov súboru kontroléra (aj veľké a malé
  písmená), to, či je metóda akcie `public` (a nie `static`), a či sa názov akcie v parametri `a` zhoduje s názvom metódy presne, vrátane veľkosti
  písmen. Pri zapnutom zobrazovaní detailov chýb (parameter `showExceptionDetails`) framework pod chybou vypíše aj presný dôvod.
* __Chyba 403 po odoslaní formulára__ – formulár pravdepodobne neobsahuje CSRF token `<?= $csrf->field() ?>`, alebo medzitým vypršala session
  (obnovte stránku s formulárom). Pri volaní `fetch()` skontrolujte hlavičku `X-CSRF-Token`. Pozri
  [Spracovanie formulárov](20-Spracovanie-formulárov.md#csrf-token-vo-formulári). Chyba __413__ znamená, že odoslané údaje (napr. súbor) prekročili
  limit PHP `post_max_size`.
* __JavaScript nefunguje, štýly alebo obrázky sa nenačítajú__ – otvorte konzolu vo vývojárskych nástrojoch prehliadača (F12) a pozrite si chybové
  hlásenia. Ak máte zapnutú ochranu _Content Security Policy_ a v konzole je hlásenie „Refused to ... because it violates the following Content
  Security Policy directive“ (bez predpony `[Report Only]`), zdroj zablokovala práve ona. Hlásenia s predponou `[Report Only]` nič neblokujú,
  upozorňujú však na kód, ktorý po vynútení pravidiel prestane fungovať. Najčastejšou príčinou je JavaScript alebo atribút `style` priamo v HTML
  kóde, alebo zdroj z iného servera. Pozri [Bezpečnosť](27-Bezpečnosť.md).

## Ladenie SQL dopytov a chýb

* Ak potrebujete vidieť, aké SQL dopyty framework vykonal, nastavte v metóde `App\Configuration::framework()` parameter `showSqlQuery: true`
  (pozri [Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md)).
  Výpis sa pripája len k HTML stránkam a presmerovaniam, odpovede vo formáte JSON zostanú neporušené. Ak potrebujete vidieť dopyty akcie API, môžete
  dočasne pridať do JSON odpovede výsledok metódy `Framework\DB\Connection::getQueryLog()` (zoznam sa plní len pri zapnutom `showSqlQuery`).
* Pri chybe framework zobrazí jej popis, súbor a riadok, kde vznikla, ak je zapnutý parameter `showExceptionDetails` (pozri [Ošetrovanie chýb](23-Ošetrovanie-chýb.md)).
  Pozorne si prečítajte celý výpis. Pod hlavnou chybou sú vypísané aj pôvodné výnimky (napr. `PDOException`), v ktorých je často skutočná príčina chyby.
* Pri ladení AJAX volaní použite vývojárske nástroje prehliadača (klávesa F12), kartu _Network_ (Sieť). Uvidíte tam každú žiadosť, jej parametre aj
  odpoveď servera, vrátane chybových hlásení.

## Ktorý spôsob kedy použiť

| Situácia | Vhodný spôsob |
|---|---|
| Chcem rýchlo vidieť hodnotu premennej, ktorá ide do pohľadu | výpis v pohľade (`var_dump()` v `<pre>`) |
| Chcem vidieť všetky údaje, ktoré akcia pripravila alebo dostala | dočasná odpoveď vo formáte JSON |
| Chcem zastaviť program na konkrétnom mieste | výnimka s hodnotou premennej |
| Ladím presmerovanie, AJAX alebo niečo, čo sa nezobrazuje | zápis do logu (`error_log()`) |
| Neviem, kde presne chyba vzniká, alebo potrebujem sledovať viac premenných naraz | debugger _Xdebug_ |
| Neviem, aký SQL dopyt sa vykonal | parameter `showSqlQuery: true` v konfigurácii |
| Problém je v prehliadači (JavaScript, CSS, AJAX) | vývojárske nástroje prehliadača (F12) |

## Časté chyby

- __Zabudnuté ladiace výpisy.__ Dočasný `var_dump()` v pohľade, `throw new \Exception(...)` alebo odpoveď `json()` namiesto `html()` sa ľahko
  zabudnú v kóde. Pred odovzdaním práce ich vyhľadajte a odstráňte.
- __Čítanie len prvého riadku chyby.__ Skutočná príčina býva v pôvodnej výnimke, ktorá je vypísaná nižšie.
- __Ladenie bez vývojárskych nástrojov.__ Pri chybách JavaScriptu, štýlov či AJAX volaní je prvým krokom vždy konzola a záložka _Network_
  v prehliadači, nie kód na serveri.
- __Nezhoda medzi kódom a tým, čo beží.__ Ak sa zmeny neprejavujú, skontrolujte, či upravujete správny súbor (správny projekt, správny kontajner)
  a či prehliadač nezobrazuje starú verziu zo svojej vyrovnávacej pamäte (obnovenie stránky so `Ctrl+F5`).
- __Debugger „nič nerobí“.__ Najčastejšie príčiny sú vypnuté počúvanie v IDE, nesprávne mapovanie ciest alebo zablokovaný port 9003. Pozri časť
  _Ak sa debugger nepripojí_.

## Zhrnutie

- Pri hľadaní chyby postupujte systematicky: zopakovať, prečítať hlásenie, vysloviť hypotézu, overiť, zúžiť, opraviť.
- Kontrolér nesmie nič vypisovať, framework to kontroluje. Hodnoty zobrazte v pohľade, ako JSON, vo výnimke alebo v logu.
- Funkcia `error_log()` zapíše text do logu web servera bez ovplyvnenia odpovede, log si zobrazíte príkazom `docker compose logs -f web`.
- Debugger _Xdebug_ je v _Docker_ konfigurácii pripravený, stačí v IDE zapnúť počúvanie na porte 9003 a nastaviť mapovanie ciest na `/var/www/html`.
- Na problémy v prehliadači používajte vývojárske nástroje (F12), na SQL dopyty parameter konfigurácie `showSqlQuery`.

## Otázky a úlohy na precvičenie

1. Vložte do ľubovoľnej akcie príkaz `echo 'test';` a pozrite sa, akú chybu framework zobrazí. Potom tú istú hodnotu zobrazte niektorým
   z povolených spôsobov.
2. Pridajte do akcie, ktorá ukladá formulár, zápis do logu pomocou `error_log()` a nájdite tento záznam vo výpise `docker compose logs`.
3. Nastavte vo svojom vývojovom prostredí _Xdebug_, nastavte _breakpoint_ v akcii `index` a krokujte ju. Pozrite si obsah objektu `$request`.
4. Zámerne urobte preklep v názve stĺpca v SQL dopyte modelu. Nájdite vo výpise chyby pôvodnú výnimku `PDOException` a jej popis.
5. Vysvetlite, prečo by výpis príkazom `echo` v kontroléri pokazil presmerovanie.
