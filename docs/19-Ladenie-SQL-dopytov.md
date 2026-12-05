# Ladenie SQL dopytov

Pri použití metód frameworku na spoluprácu s DB serverom vývojár nevidí, aký SQL dopyt framework zostaví. Je to pohodlné, kým všetko funguje.
Keď však stránka zobrazí iné dáta, ako ste čakali, zoznam je prázdny alebo sa záznam neuložil, prvá otázka znie: _Aký dopyt sa vlastne
vykonal a s akými hodnotami?_

V tejto kapitole sa dozviete:

- ako zapnúť vo Vaííčku výpis vykonaných SQL dopytov,
- ako výpis čítať a ako ho využiť pri hľadaní chýb,
- ako sa pri zapnutom ladení správa presmerovanie a odpovede vo formáte JSON,
- aké ďalšie postupy pomáhajú pri ladení dopytov.

## Zapnutie výpisu SQL dopytov

Výpis dopytov zapnete v metóde `framework()` triedy `App\Configuration` (súbor `App/Configuration.php`) nastavením parametra `showSqlQuery`
na hodnotu `true`:

```php
    public static function framework(): Config
    {
        // ...
        return new Config(
            // ...
            showSqlQuery: true,
            // ...
        );
    }
```

Po tejto zmene framework pod každou HTML stránkou (za celým vygenerovaným HTML) zobrazí všetky SQL dopyty, ktoré sa počas spracovania
požiadavky vykonali, v poradí, v akom sa vykonali. Zároveň zastaví presmerovanie (ak ho akcia vrátila) a namiesto neho zobrazí odkaz, cez ktorý
môžete pokračovať, aby vypísané SQL dopyty zostali zobrazené:

![Výstup ladenia SQL príkazov](images/sql_debugging.png "Výstup ladenia SQL príkazov")

> __Pozor!__ Pred odovzdaním aplikácie ladenie SQL dopytov opäť vypnite. Ak ho chcete mať zapnuté len pri vývoji, použite
> `showSqlQuery: $debug` – premenná `$debug` v metóde `framework()` obsahuje hodnotu `APP_DEBUG` zo súboru `.env`.

## Ako výpis čítať

Výpis neobsahuje len zástupné znaky `?` a `:nazov`, ale __dopyt aj s dosadenými hodnotami parametrov__. Takýto dopyt môžete skopírovať a spustiť
napr. v aplikácii _Adminer_. Pri zobrazení detailu príspevku (`Post::getOneOrFail(5)`) uvidíte pod stránkou:

```
DESCRIBE `posts`

SELECT `id`, `userId`, `title`, `text`, `published`, `createdAt` FROM `posts` WHERE `id`=5
```

- Dopyt `DESCRIBE` framework vykonáva, aby zistil stĺpce tabuľky modelu. Pre každý model sa vykoná najviac raz počas spracovania požiadavky.
- Hodnoty sú vypísané podľa typu, s akým ich framework odovzdal databáze: celé číslo bez apostrofov (`5`, napr. z `getInt()`), reťazec
  v apostrofoch (`'Ahoj'`), logická hodnota ako `0`/`1`, chýbajúca hodnota ako `NULL`.

Po uložení nového príspevku (`save()`) uvidíte napr.:

```
INSERT INTO `posts` (`userId`,`title`,`text`,`published`) VALUES (1,'Ahoj','Prvý text',0)

SELECT `createdAt` FROM `posts` WHERE `id`=7
```

Druhý dopyt načíta hodnotu, ktorú doplnila databáza (`DEFAULT CURRENT_TIMESTAMP`), späť do modelu (pozri
[Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md)).

Výpis vám pomôže odhaliť typické problémy:

| Čo vidíte vo výpise | Čo to znamená |
|---|---|
| Očakávaný dopyt chýba úplne | Kód s dopytom sa nevykonal (nesplnená podmienka v kontroléri, akcia skončila skôr). Pozor aj na `getOne(null)` – pri chýbajúcom `id` sa dopyt vôbec nevykoná. |
| Za chybovou stránkou je ako posledný práve tento dopyt | Tento dopyt databáza odmietla. Príčinu (napr. _Unknown column_) nájdete v texte výnimky _Query failed: ..._ |
| `WHERE` porovnáva s prázdnou hodnotou, napr. `` `title` LIKE '%%' `` alebo `` `login` = '' `` | Parameter nedorazil – preklep v názve poľa formulára alebo GET parametra (`getString()` pri chýbajúcom parametri vráti `''`). |
| Ten istý dopyt sa opakuje mnohokrát s inou hodnotou | Dopyt v cykle (problém N+1), napr. `getOne()` volané pre každý riadok zoznamu. Pozri [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md#pre-pokročilých). |
| `INSERT` namiesto očakávaného `UPDATE` | Model nebol načítaný z databázy, ale vytvorený príkazom `new`. Pozri [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md). |
| Dopyt je správny, ale vráti iné dáta | Skopírujte ho do _Admineru_ a skúmajte priamo nad dátami. |

### Citlivé hodnoty a bezpečnosť výpisu

Dosadené hodnoty často pochádzajú od používateľov (text príspevku, prihlasovacie meno), preto platia dve pravidlá:

- __Výpis je escapovaný__ rovnako ako `e()` v pohľadoch. Hodnota `<script>` sa teda zobrazí ako text a nevykoná sa.
- __Citlivé hodnoty sú skryté.__ Hodnota pomenovaného parametra, ktorého názov obsahuje napr. `password`, `heslo`, `pwd`, `token`, `secret`
  alebo `hash` (napr. stĺpec `password` pri `save()` modelu `User`), sa vo výpise zobrazí ako `'***'`. Pri pozičných parametroch `?`
  (napr. vo vlastnom dopyte cez `executeRawSQL()`) názov nie je známy, takže sa neskryjú – heslá a tokeny do takých dopytov radšej
  neposielajte, alebo použite pomenované parametre.

Dopyty sa zaznamenávajú len pri zapnutom `showSqlQuery`, inak sa záznam vôbec nevytvára.

## Presmerovanie pri zapnutom ladení

Akcia, ktorá spracúva formulár, končí zvyčajne presmerovaním (pozri [Presmerovanie akcie](10-Presmerovanie-akcie.md)). Prehliadač by po presmerovaní
okamžite načítal novú stránku a výpis dopytov z prvej požiadavky – napr. práve ten `INSERT` alebo `UPDATE`, ktorý vás zaujíma – by ste nikdy
nevideli. Preto framework pri zapnutom ladení presmerovanie nevykoná automaticky. Namiesto toho zobrazí text _In SQL debug mode you have to
follow redirect manually._ s odkazom a pod ním zoznam dopytov. Až keď si ich prezriete, kliknete na odkaz a pokračujete na cieľovú stránku.

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant S as Aplikácia
    P->>S: POST ?c=post&a=save
    alt showSqlQuery: false
        S-->>P: 302 + Location – prehliadač ihneď pokračuje
    else showSqlQuery: true
        S-->>P: odkaz „follow redirect“ + výpis dopytov
        P->>S: GET ?c=post (po kliknutí na odkaz)
    end
```

## Obmedzenia

- __Pri chybe je výpis až pod chybovou stránkou.__ Ak niektorý dopyt zlyhá, framework zobrazí chybovú stránku a pod ňou výpis; neúspešný dopyt
  je v ňom posledný. Samotnú príčinu nájdete v texte výnimky, ktorý začína _Query failed:_ a obsahuje chybovú hlášku databázy. Podrobnosti
  o výnimke sa zobrazia, ak je zapnuté nastavenie `showExceptionDetails` (v šablóne podľa `APP_DEBUG`, pozri [Ošetrovanie chýb](23-Ošetrovanie-chýb.md)).
- __Pri JSON odpovediach sa výpis nezobrazí.__ Zoznam dopytov sa pripája len k HTML stránkam a presmerovaniam. Odpovede vo formáte JSON
  (Web API, AJAX volania) zostanú platným JSON-om, ale dopyty vykonané pri ich spracovaní vo výpise neuvidíte. Pomôže dočasné pridanie
  `Connection::getQueryLog()` do JSON odpovede (pozri tip nižšie), alebo debugger (pozri [Ladenie aplikácie](24-Ladenie-aplikácie.md)).
- __Výpis je až za celým HTML.__ Ak má stránka pätičku alebo pevne umiestnené prvky, výpis môže byť schovaný úplne dole pod nimi – posuňte stránku
  na koniec.
- __Zaznamenajú sa len dopyty s hodnotami v `execute([...])`.__ Hodnoty nastavené pri vlastnom dopyte metódou `bindValue()` vo výpise nie sú.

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
- __Hľadanie výpisu pri AJAX volaní.__ K JSON odpovediam sa výpis nepripája; dopyty z AJAX volania uvidíte až po ich zobrazení iným spôsobom.

## Zhrnutie

- Výpis vykonaných SQL dopytov zapnete nastavením `showSqlQuery: true` v metóde `framework()` v súbore `App/Configuration.php`.
- Výpis obsahuje skutočné dopyty s dosadenými hodnotami parametrov, ktoré môžete spustiť aj v _Admineri_; citlivé pomenované parametre sú skryté.
- Pri zapnutom ladení sa presmerovanie nevykoná automaticky, ale cez odkaz _follow redirect_.
- Zaznamenajú sa aj neúspešné dopyty (výpis je pod chybovou stránkou); k JSON odpovediam sa výpis nepripája. Pred odovzdaním ladenie vypnite.

## Otázky a úlohy na precvičenie

1. Zapnite ladenie SQL dopytov a otvorte zoznam príspevkov. Koľko dopytov sa vykonalo a prečo je medzi nimi aj `DESCRIBE`?
2. Uložte nový príspevok cez formulár. Ako vyzerá dopyt `INSERT`? Prečo v ňom chýbajú stĺpce `id` a `createdAt` a čo robí dopyt za ním?
3. Upravte existujúci príspevok a porovnajte dopyt `UPDATE` s dopytom `INSERT` z predchádzajúcej úlohy. Podľa čoho framework vie, ktorý riadok
   má zmeniť?
4. Zobrazte zoznam 10 príspevkov s loginom autora pomocou `getOneRelated()`. Koľko dopytov na tabuľku `users` vidíte vo výpise? Vysvetlite prečo.
5. Zámerne urobte v podmienke metódy `getAll()` preklep v názve stĺpca. Kde vo výpise nájdete chybný dopyt a kde príčinu chyby?
6. Prihláste sa so zapnutým ladením ako _admin_ (pri presmerovaní po prihlásení pokračujte odkazom). Ako vyzerá vo výpise dopyt na tabuľku
   `users`? Prečo v ňom nie je zadané heslo ani jeho hash?

## Pre pokročilých

### Ako výpis vzniká

Každý SQL príkaz, ktorý framework (alebo vy cez `Connection::getInstance()->prepare()`) vykoná, prechádza cez triedu `Framework\DB\DebugStatement`,
ktorá obaľuje `PDOStatement`. Jej metóda `execute()` naviaže každú hodnotu metódou `bindValue()` s typom podľa hodnoty v PHP (`PARAM_INT`,
`PARAM_BOOL`, `PARAM_NULL`, inak `PARAM_STR`) a príkaz vykoná. V bloku `finally` – teda aj vtedy, keď príkaz zlyhal – zostaví statická metóda
`DebugStatement::interpolate()` text dopytu s dosadenými hodnotami (citlivé maskuje) a pridá ho do zoznamu v triede `Connection`. Tento text slúži
len na zobrazenie; databáze posiela príkaz PDO, ktoré hodnoty ošetruje a dosadzuje samo, takže výpis nemá vplyv na ochranu pred SQL injection.
Na konci spracovania požiadavky (po odoslaní odpovede) trieda `App` v metóde `printSqlLog()` zoznam vypíše cez `htmlspecialchars()`, ale len
za HTML stránku (aj chybovú) alebo za stránku s odkazom pri presmerovaní.
