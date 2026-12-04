# Ladenie SQL dopytov

Pri použití metód frameworku na spoluprácu s DB serverom vývojár nevidí, aký SQL dopyt framework zostaví. Je to pohodlné, kým všetko funguje.
Keď však stránka zobrazí iné dáta, ako ste čakali, zoznam je prázdny alebo sa záznam neuložil, prvá otázka znie: _Aký dopyt sa vlastne
vykonal?_ Najmä pri zložitejších dopytoch to môže predstavovať problém, pretože ani na úrovni databázy nie je jednoduché zistiť, aký dopyt bol presne
vykonaný a s akými hodnotami.

V tejto kapitole sa dozviete:

- ako zapnúť vo Vaííčku výpis vykonaných SQL dopytov,
- ako výpis čítať a ako ho využiť pri hľadaní chýb,
- ako sa pri zapnutom ladení správa presmerovanie a odpovede vo formáte JSON,
- aké ďalšie postupy pomáhajú pri ladení dopytov.

## Zapnutie výpisu SQL dopytov

Framework Vaííčko dokáže pomocou nastavenia v konfigurácii zapnúť ladenie SQL dopytov. Stačí, ak v metóde `framework()` triedy
`App\Configuration` (súbor `App/Configuration.php`) nastavíte parameter `showSqlQuery` na hodnotu `true`:

```php
    public static function framework(): Config
    {
        return new Config(
            // ...
            showSqlQuery: true,
            // ...
        );
    }
```

Po tejto zmene framework pri každej akcii, kde sa nachádza nejaký SQL dopyt, na konci stránky (za celým vygenerovaným HTML) zobrazí všetky SQL
dopyty, ktoré sa počas spracovania žiadosti vykonali (môže ich byť aj viac). Zároveň zastaví presmerovanie na inú akciu (ak bolo nejaké požadované) a
namiesto neho zobrazí odkaz, cez ktorý môžete pokračovať, aby vypísané SQL dopyty zostali zobrazené:

![Výstup ladenia SQL príkazov](images/sql_debugging.png "Výstup ladenia SQL príkazov")

> __Pozor!__ Pred odovzdaním aplikácie nezabudnite ladenie SQL dopytov opäť vypnúť.

## Ako výpis vzniká

Každý SQL príkaz, ktorý framework (alebo vy cez `Connection::getInstance()->prepare()`) vykoná, prechádza cez triedu `Framework\DB\DebugStatement`.
Tá po vykonaní príkazu zaznamená jeho text do zoznamu (logu) v triede `Connection`, a to aj vtedy, keď sa príkaz nepodaril. Dopyty sa
zaznamenávajú len pri zapnutom nastavení `showSqlQuery`, inak sa log vôbec nevytvára. Po odoslaní odpovede prehliadaču trieda `App` celý zoznam
vypíše – ale len za HTML stránku alebo za stránku s odkazom pri presmerovaní. Iné odpovede (napr. JSON) nechá bez zmeny.

Výpis neobsahuje len zástupné znaky `?` a `:nazov`, ale __dopyt aj s dosadenými hodnotami parametrov__. Takýto dopyt môžete skopírovať
a spustiť napr. v aplikácii _Adminer_. Hodnoty dosadzuje `DebugStatement` len pre výpis, do databázy sa posiela dopyt s parametrami ako
zvyčajne, takže výpis nemá vplyv na ochranu pred SQL injection.

Dosadené hodnoty často pochádzajú od používateľov (text príspevku, prihlasovacie meno), preto platia dve pravidlá:

- __Výpis je escapovaný.__ Framework ho vypisuje cez `htmlspecialchars()` rovnako ako `e()` v pohľadoch. Hodnota `<script>` sa teda zobrazí ako
  text a nevykoná sa (inak by zapnuté ladenie otvorilo dieru typu XSS).
- __Citlivé hodnoty sú skryté.__ Hodnota pomenovaného parametra, ktorého názov obsahuje `password`, `heslo`, `pwd`, `token`, `secret`, `hash` alebo `apiKey` (napr. stĺpec
  `password` pri `save()` modelu), sa vo výpise zobrazí ako `'***'`. Pri parametroch `?` (napr. vo vlastnom dopyte cez `executeRawSQL()`) názov
  stĺpca nie je známy, takže sa neskryjú – heslá a tokeny do takých dopytov radšej neposielajte, alebo použite pomenované parametre.

## Ako výpis čítať

Pri zobrazení detailu príspevku (`Post::getOne(5)`) uvidíte pod stránkou napríklad:

```
DESCRIBE `posts`

SELECT `id`, `text` FROM `posts` WHERE `id`=5
```

- Dopyt `DESCRIBE` framework vykonáva, aby zistil stĺpce tabuľky modelu. Pre každý model sa vykoná najviac raz počas spracovania žiadosti.
- Reťazcová hodnota parametra je uzavretá v apostrofoch (`'5'`). Hodnota z formulára alebo URL je vždy reťazec, aj keď obsahuje číslo,
  databáza ju pri porovnaní s číselným stĺpcom prevedie. Bez apostrofov sa zobrazí číslo (napr. po `(int)`) a `NULL`.

Výpis vám pomôže odhaliť typické problémy:

| Čo vidíte vo výpise | Čo to znamená |
|---|---|
| Dopyt chýba úplne | Kód s dopytom sa vôbec nevykonal (napr. nesplnená podmienka v kontroléri alebo akcia skončila skôr). |
| Posledný dopyt vo výpise a pod ním chybová stránka | Tento dopyt databáza odmietla. Porovnajte ho s textom výnimky _Query failed: ..._ |
| `WHERE` porovnáva s prázdnou hodnotou, napr. `` `id`='0' `` | Parameter nedorazil – preklep v názve poľa formulára alebo GET parametra, `(int)` z prázdnej hodnoty dalo `0`. |
| Ten istý dopyt sa opakuje mnohokrát s inou hodnotou | Problém N+1 dopytov – dopyt v cykle. Pozri [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md). |
| `INSERT` namiesto očakávaného `UPDATE` | Model nebol načítaný metódou `getOne()`, ale vytvorený príkazom `new`. Pozri [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md). |
| Dopyt je správny, ale vráti iné dáta | Skopírujte ho do _Admineru_ a skúmajte priamo nad dátami. |

## Presmerovanie pri zapnutom ladení

Akcia, ktorá spracúva formulár, končí zvyčajne presmerovaním (pozri [Presmerovanie akcie](10-Presmerovanie-akcie.md)). Prehliadač by po presmerovaní
okamžite načítal novú stránku a výpis dopytov z prvej žiadosti – napr. práve ten `INSERT` alebo `UPDATE`, ktorý vás zaujíma – by ste nikdy nevideli.
Preto framework pri zapnutom ladení presmerovanie nevykoná automaticky. Namiesto toho zobrazí text _In SQL debug mode you have to follow redirect
manually._ s odkazom a pod ním zoznam dopytov. Až keď si ich prezriete, kliknete na odkaz a pokračujete na cieľovú stránku.

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant S as Aplikácia
    P->>S: POST ?c=post&a=save
    alt showSqlQuery: false
        S-->>P: 302 + Location – prehliadač ihneď pokračuje
    else showSqlQuery: true
        S-->>P: odkaz „follow redirect“ + výpis dopytov
        P->>S: GET ?c=post&a=index (po kliknutí na odkaz)
    end
```

## Obmedzenia

- __Neúspešný dopyt je vo výpise, ale chybu nevysvetlí.__ Dopyt, ktorý databáza odmietla (napr. syntaktická chyba, neexistujúci stĺpec), sa
  zaznamená tiež – je posledný v zozname, pod chybovou stránkou. Samotnú príčinu však nájdete v texte výnimky, ktorý začína _Query failed:_
  a obsahuje chybovú hlášku databázy. Podrobnosti o výnimke sa zobrazia, ak je zapnuté nastavenie `showExceptionDetails` (pozri
  [Ošetrovanie chýb](23-Ošetrovanie-chýb.md)).
- __Pri JSON odpovediach sa výpis nezobrazí.__ Zoznam dopytov sa pripája len k HTML stránkam a presmerovaniam. Odpovede vo formáte JSON
  (Web API, AJAX volania) zostanú platným JSON-om, ale dopyty vykonané pri ich spracovaní vo výpise neuvidíte. Pri ladení API si preto pomôžte
  napr. dočasným pridaním `Connection::getQueryLog()` do JSON odpovede (pozri tip nižšie), alebo debuggerom (pozri [Tvorba Web API](28-Tvorba-Web-API.md)
  a [JavaScript a AJAX](29-JavaScript-a-AJAX.md)).
- __Výpis je až za celým HTML.__ Ak má stránka pätičku alebo pevne umiestnené prvky, výpis môže byť schovaný úplne dole pod nimi – posuňte stránku
  na koniec.

> __Tip:__ Zoznam zaznamenaných dopytov je dostupný aj programovo, metódou `Connection::getQueryLog()` (trieda `Framework\DB\Connection`).
> Vracia pole dopytov s dosadenými hodnotami. Zoznam je naplnený len pri zapnutom `showSqlQuery`.

## Ďalšie postupy pri ladení dopytov

- __Vyskúšajte dopyt v _Admineri_.__ Zložitejší dopyt (najmä s `JOIN` a `GROUP BY`) si najskôr odlaďte v aplikácii _Adminer_
  ([http://localhost:8080/](http://localhost:8080/)) s konkrétnymi hodnotami a až potom ho prepíšte do PHP s parametrami.
- __Overte dáta.__ Mnoho „chýb v dopyte“ je v skutočnosti chybou v dátach – v tabuľke chýba očakávaný záznam alebo cudzí kľúč odkazuje inam.
- __Použite debugger.__ Krokovaním v debuggeri _Xdebug_ zistíte, s akými hodnotami sa metódy modelu volajú (pozri
  [Ladenie aplikácie](24-Ladenie-aplikácie.md)).

## Časté chyby

- __Zabudnuté zapnuté ladenie.__ Odovzdaná aplikácia s výpisom SQL dopytov prezrádza štruktúru databázy a presmerovanie v nej nefunguje automaticky.
- __Ignorovanie textu výnimky.__ Neúspešný dopyt je síce posledný vo výpise, no príčinu (napr. _Unknown column_) prezradí až text výnimky.
- __Hľadanie výpisu pri AJAX volaní.__ K JSON odpovediach sa výpis nepripája; dopyty z AJAX volania uvidíte až po ich zobrazení iným spôsobom.

## Zhrnutie

- Výpis vykonaných SQL dopytov zapnete nastavením `showSqlQuery: true` v metóde `framework()` v súbore `App/Configuration.php`.
- Výpis obsahuje skutočné dopyty s dosadenými hodnotami parametrov, ktoré môžete spustiť aj v _Admineri_.
- Pri zapnutom ladení sa presmerovanie nevykoná automaticky, ale cez odkaz _follow redirect_.
- Zaznamenajú sa aj neúspešné dopyty; výpis sa pripája len k HTML stránkam a presmerovaniam, JSON odpovede nemení. Pred odovzdaním ladenie vypnite.

## Otázky a úlohy na precvičenie

1. Zapnite ladenie SQL dopytov a otvorte zoznam príspevkov. Koľko dopytov sa vykonalo a prečo je medzi nimi aj `DESCRIBE`?
2. Uložte nový príspevok cez formulár. Ako vyzerá dopyt `INSERT`? Prečo v ňom chýba stĺpec `id`?
3. Upravte existujúci príspevok a porovnajte dopyt `UPDATE` s dopytom `INSERT` z predchádzajúcej úlohy. Podľa čoho framework vie, ktorý riadok
   má zmeniť?
4. Zobrazte zoznam 10 príspevkov s autorom pomocou `getOneRelated()`. Koľko dopytov na tabuľku `users` vidíte vo výpise? Vysvetlite prečo.
5. Zámerne urobte v podmienke metódy `getAll()` preklep v názve stĺpca. Kde vo výpise nájdete chybný dopyt a kde príčinu chyby?
