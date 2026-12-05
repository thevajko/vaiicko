# Dokumentácia k frameworku Vaííčko

Vitajte v dokumentácii k frameworku Vaííčko. Nájdete tu základné informácie o tom, ako framework používať. Informácie sú usporiadané tak, aby
pokrývali základné funkcie frameworku, ktoré predpokladáme, že môžete potrebovať pri vypracovaní Vašej semestrálnej práce.

> __Táto dokumentácia platí pre verziu frameworku 4.__ Dokumentácia je súčasťou repozitára, takže vždy zodpovedá kódu, ktorý máte
> stiahnutý (vetva alebo verzia v Gite). Verziu frameworku vidíte na úvodnej stránke aplikácie (konštanta `Framework\Core\App::VERSION`).
> Ak používate verziu 3.x, pozrite si [wiki stránky](https://github.com/thevajko/vaiicko/wiki). Ak prechádzate z verzie 3 na verziu 4,
> začnite návodom [Prechod z verzie 3 na verziu 4](../UPGRADING.md).

Ak nájdete v textoch nejakú chybu, alebo nepresnosť, kontaktujte nás mailom, alebo cez MS Teams.

__Ako čítať dokumentáciu:__ prejdite kapitoly 00 až 06 a potom kapitolu
[31 Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md) – je to odporúčaná cesta, na ktorej postavíte celú malú aplikáciu.
Ostatné kapitoly sú príručka: čítajte ich, keď danú tému potrebujete. Pre bežné úlohy použite zoznam [Ako urobiť…](#ako-urobiť).

## Obsah

### Začíname

0. [Základné informácie o frameworku](00-Základné-informácie-o-frameworku.md)
1. [Inštalácia](01-Inštalácia.md)
2. [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md)
3. [Štruktúra projektu a konvencie](03-Štruktúra-projektu-a-konvencie.md)
4. [Architektúra frameworku](04-Architektúra-frameworku.md)
5. [Ako používať framework](05-Ako-používať-framework.md)
6. [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md)

31\. [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md) – __odporúčaná cesta__: zoznam, formulár, prihlásenie a kontrola
vlastníka v jednej aplikácii

### Kontroléry a pohľady

7. [Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md)
8. [Spracovanie URL GET parametrov](08-Spracovanie-URL-GET-parametrov.md)
9. [Vytváranie URL adries](09-Vytváranie-URL-adries.md)
10. [Presmerovanie akcie](10-Presmerovanie-akcie.md)
11. [Tvorba zložitejších pohľadov](11-Tvorba-zložitejších-pohľadov.md)
12. [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md)

### Databáza a modely

13. [Pripojenie k databázovému serveru](13-Pripojenie-k-databáze.md)
14. [Tvorba vlastného modelu](14-Tvorba-vlastných-modelov.md)
15. [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md)
16. [Ukladanie dát modelu do DB](16-Ukladanie-modelu-do-DB.md)
17. [Zmazanie dát modelu z DB](17-Zmazanie-dát-modelu-z-DB.md)
18. [Zložitejšie SQL dopyty](18-Zložitejšie-SQL-dopyty.md)
19. [Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md)

32\. [Zmeny databázovej schémy](32-Zmeny-databázovej-schémy.md)

### Formuláre, session a chyby

20. [Spracovanie formulárov](20-Spracovanie-formulárov.md)
21. [Nahrávanie súborov](21-Nahrávanie-súborov.md)
22. [Session a cookies](22-Session-a-cookies.md)
23. [Ošetrovanie chýb](23-Ošetrovanie-chýb.md)
24. [Ladenie aplikácie](24-Ladenie-aplikácie.md)

35\. [Časté chyby a ich riešenie](35-Časté-chyby-a-ich-riešenie.md)

### Používatelia a bezpečnosť

25. [Autentifikácia](25-Autentifikácia.md)
26. [Autorizácia](26-Autorizácia.md)
27. [Bezpečnosť](27-Bezpečnosť.md)

### API a JavaScript

28. [Tvorba Web API](28-Tvorba-Web-API.md)
29. [JavaScript a AJAX](29-JavaScript-a-AJAX.md)

### Nasadenie a testovanie

33. [Nasadenie na server](33-Nasadenie-na-server.md)
34. [Testovanie aplikácie](34-Testovanie-aplikácie.md)

### Prílohy

30. [Prehľad API frameworku](30-Prehľad-tried-Request-a-Response.md)

Návod na prechod z verzie 3 nie je súčasťou dokumentácie, je v súbore [UPGRADING.md](../UPGRADING.md) v koreni repozitára.

## Ako urobiť…

| Úloha | Kapitola |
|---|---|
| Chrániť stránku pred neprihlásenými používateľmi | [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md) (metóda `authorize()`), [Autorizácia](26-Autorizácia.md) |
| Zobraziť a upravovať len svoje záznamy (kontrola vlastníka) | [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md), [Autorizácia](26-Autorizácia.md) |
| Overiť údaje z formulára a zobraziť chyby pri poliach | [Spracovanie formulárov](20-Spracovanie-formulárov.md) |
| Nahrať obrázok | [Nahrávanie súborov](21-Nahrávanie-súborov.md) |
| Stránkovať zoznam | [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md) |
| Zmeniť tabuľku v databáze (nový stĺpec, nová tabuľka) | [Zmeny databázovej schémy](32-Zmeny-databázovej-schémy.md) |
| Vrátiť dáta vo formáte JSON | [Tvorba Web API](28-Tvorba-Web-API.md) |
| Poslať požiadavku z JavaScriptu (AJAX, `fetch()`) | [JavaScript a AJAX](29-JavaScript-a-AJAX.md) |
| Pridať rolu administrátora | [Autorizácia](26-Autorizácia.md) |
| Nastaviť titulok stránky | [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md) (`$view->setTitle()`) |
| Zvýrazniť aktívnu položku menu | [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md) (`$link->isCurrent()`) |
| Odhlásiť používateľa | [Autentifikácia](25-Autentifikácia.md) |
| Nasadiť aplikáciu na server | [Nasadenie na server](33-Nasadenie-na-server.md) |
| Otestovať aplikáciu | [Testovanie aplikácie](34-Testovanie-aplikácie.md) |
| Nájsť príčinu chyby | [Časté chyby a ich riešenie](35-Časté-chyby-a-ich-riešenie.md), [Ladenie aplikácie](24-Ladenie-aplikácie.md) |
