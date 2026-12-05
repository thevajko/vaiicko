# Základné informácie o frameworku

Tento framework vznikol na podporu výučby predmetu _vývoj aplikácií pre intranet a internet (VAII)_
na [Fakulte riadenia a informatiky](https://www.fri.uniza.sk/) [Žilinskej univerzity v Žiline](https://www.uniza.sk/).
Je založený na architektonickom vzore MVC (_Model View Controller_) a jeho cieľom je ľahšie
pochopenie, ako MVC architektúra funguje. Bol navrhnutý ako pomocný nástroj pri vyučovaní a pri tvorbe semestrálnych
prác.

V tejto kapitole sa dozviete:

- čo je webový framework a prečo sa oplatí ho používať,
- aké sú ciele a obmedzenia frameworku Vaííčko,
- čo všetko vám framework uľahčí a čo zostane na vás,
- aké znalosti budete pri práci s ním potrebovať a ako postupovať pri čítaní tejto dokumentácie.

> __Poznámka:__ Táto dokumentácia platí pre verziu frameworku 4. Ak máte projekt vytvorený vo verzii 3, prečítajte si najskôr návod
> [Prechod z verzie 3 na verziu 4](https://github.com/thevajko/vaiicko/blob/v4/UPGRADING.md) (súbor `UPGRADING.md` v koreni repozitára).

## Čo je webový framework a prečo ho používať

Z predchádzajúcich predmetov už viete vytvoriť webovú stránku v HTML a CSS a pravdepodobne ste už napísali aj jednoduchý PHP skript, ktorý napríklad
spracoval formulár. Pri malom skripte to funguje dobre. Keď však aplikácia narastie na desiatky stránok, ktoré pracujú s databázou, prihlasovaním
používateľov a formulármi, začnú sa opakovať stále tie isté problémy:

- Ako zistiť, ktorý kód sa má pre danú URL adresu vykonať?
- Kde a ako sa pripojiť k databáze, aby sa to nemuselo robiť v každom súbore?
- Ako oddeliť HTML kód od PHP logiky, aby sa v súboroch dalo vyznať?
- Ako jednotne ošetriť chyby, prihlásenie používateľa či presmerovanie?

Ak každý z týchto problémov riešite zakaždým odznova, vznikne kód, v ktorom sa SQL dopyty, HTML značky a podmienky miešajú v jednom súbore. Takémuto
kódu sa často hovorí _špagetový kód_ – ťažko sa číta, ťažko sa v ňom hľadajú chyby a každá zmena môže niečo pokaziť na inom mieste.

__Framework__ (doslova „rámec“) je hotová kostra aplikácie, ktorá tieto opakujúce sa problémy rieši za vás jednotným spôsobom. Neposkytuje len knižnicu
funkcií, ktoré voláte vy, ale riadi celý beh aplikácie a __váš kód volá sám__ vo chvíli, keď je to potrebné. Tomuto princípu sa hovorí _inverzia
riadenia_ (angl. _Inversion of Control_): vy napíšete napríklad metódu kontroléra a framework rozhodne, kedy ju zavolá. Vďaka tomu sa môžete sústrediť
na to podstatné – na logiku vašej aplikácie.

## Ciele frameworku Vaííčko

Framework je vytvorený v jazyku `PHP` pomocou paradigmy objektovo orientovaného programovania. V niektorých častiach sa
inšpiroval fungovaním frameworku
[Laravel](https://laravel.com). Samozrejme však porovnávať tieto frameworky nie je možné, framework Vaííčko bol
vytvorený za účelom výučby a nie je určený
na tvorbu produkčných aplikácií. Jeho cieľom je uľahčiť pochopenie princípov tvorby webových aplikácií postavených na
architektúre MVC.

Prečo sa teda neučiť rovno na profesionálnom frameworku? Profesionálne frameworky sú rozsiahle a veľa vecí v nich prebieha „magicky“ – výsledok
funguje, ale je ťažké zistiť prečo. Vaííčko je naopak zámerne malé: celé jadro frameworku (adresár `Framework`) tvorí približne štyridsať
súborov a necelé tri tisícky riadkov kódu bez komentárov. Zdrojový kód je podrobne komentovaný a dá sa prečítať za jedno popoludnie. Ak teda
neviete, prečo sa niečo deje, môžete sa pozrieť priamo do kódu frameworku a uvidíte to na vlastné oči.

Keď pochopíte princípy na Vaííčku, prechod na profesionálny framework bude oveľa jednoduchší, pretože základné pojmy sú rovnaké:

| Pojem | Vaííčko | Laravel (pre porovnanie) |
|---|---|---|
| Kontrolér | trieda v `App/Controllers`, potomok `BaseController` | trieda v `app/Http/Controllers` |
| Pohľad (šablóna) | súbor `*.view.php` s čistým PHP | šablóna _Blade_ (`*.blade.php`) |
| Model | potomok triedy `Framework\Core\Model` | model _Eloquent ORM_ |
| Smerovanie (routing) | podľa URL parametrov `c` a `a` | definované pravidlá v súbore `routes/web.php` |
| Štruktúra databázy | SQL skripty v `docker/sql` a jednoduché migrácie v SQL (`migrations/`) | migrácie v PHP |

## Čo vám framework uľahčí

Vaííčko obsahuje všetko, čo budete potrebovať pri tvorbe semestrálnej práce:

- __smerovanie požiadaviek__ – podľa URL adresy zavolá správny kontrolér a jeho akciu,
- __pohľady a rozloženia__ – oddelenie HTML kódu od logiky a spoločné rozloženie (hlavička, menu, pätička) pre všetky stránky,
- __rôzne typy odpovedí__ – HTML stránka, presmerovanie alebo dáta vo formáte JSON pre JavaScript,
- __modely a práca s databázou__ – načítanie, uloženie a zmazanie záznamov bez ručného písania väčšiny SQL dopytov,
- __formuláre__ – overenie zadaných údajov (trieda `Validator`), jednorazové správy pre používateľa a stránkovanie zoznamov,
- __autentifikáciu a autorizáciu__ – prihlásenie používateľa a obmedzenie prístupu k akciám,
- __ošetrovanie chýb__ – jednotné zobrazenie chybových stránok a podrobné informácie pri ladení,
- __základné bezpečnostné mechanizmy__ – napr. funkciu `e()` na ošetrenie výstupu proti útoku XSS, parametrizované SQL dopyty, ochranu
  formulárov proti útoku CSRF a bezpečné ukladanie nahraných súborov.

## Konvencie namiesto konfigurácie

Framework používa mnohé konvencie, ktoré slúžia na uľahčenie práce. Niektoré z nich je možné zmeniť, iné sú napevno
nastavené v zdrojových kódoch. Zvyčajne je
lepšie prispôsobiť sa konvenciám, ako vytvárať vlastné pravidlá a modifikácie existujúcich spôsobov práce frameworku.

Tento prístup sa nazýva _konvencia pred konfiguráciou_ (angl. _convention over configuration_). Namiesto toho, aby ste frameworku v konfiguračnom
súbore vysvetľovali, kde nájde pohľad pre akciu `index` kontroléra `Home`, stačí ho uložiť na miesto, kde ho framework očakáva
(`App/Views/Home/index.view.php`). Konvencie sa naučíte postupne, ich prehľad nájdete v kapitole
[Štruktúra projektu a konvencie](03-Štruktúra-projektu-a-konvencie.md).

## Štýl kódu

Syntax frameworku splňuje pravidlá uvedené v
špecifikácii [PSR-12: Extended Coding Style](https://www.php-fig.org/psr/psr-12/), čo môže byť inšpiráciou ako
dodržiavať štýl programovania.

PSR (_PHP Standards Recommendations_) sú odporúčania, na ktorých sa dohodla komunita PHP vývojárov. PSR-12 určuje napríklad odsadenie kódu štyrmi
medzerami, umiestnenie zložených zátvoriek alebo pomenovanie tried a metód. Jednotný štýl nie je samoúčelný – kód, ktorý vyzerá všade rovnako, sa
ľahšie číta vám, vašim spolužiakom aj vyučujúcemu, ktorý bude hodnotiť vašu semestrálnu prácu. Väčšina vývojových prostredí (napr. _PhpStorm_ alebo
_Visual Studio Code_ s rozšírením pre PHP) dokáže kód podľa PSR-12 naformátovať automaticky.

## Čo by ste mali vedieť skôr, ako začnete

Dokumentácia predpokladá, že ovládate:

- __HTML a CSS__ – štruktúru stránky, formuláre, základy rozloženia stránky (framework štandardne používa knižnicu _Bootstrap_),
- __základy PHP__ – premenné, polia, podmienky, cykly, funkcie,
- __objektovo orientované programovanie__ – triedy, dedičnosť, viditeľnosť (`public`, `protected`, `private`), menné priestory (`namespace`),
- __základy SQL__ – príkazy `SELECT`, `INSERT`, `UPDATE`, `DELETE` a návrh tabuliek,
- __princíp protokolu HTTP__ – požiadavka a odpoveď, metódy `GET` a `POST`.

Ak si v niektorej oblasti nie ste istí, oplatí sa ju zopakovať – ušetríte si veľa času pri hľadaní chýb.

## Ako čítať túto dokumentáciu

Dokumentácia má dve časti. Prvé kapitoly (00 až 06) vás prevedú inštaláciou, spustením frameworku a vytvorením prvej stránky. Potom odporúčame
pokračovať kapitolou [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md): v nej postupne vytvoríte celú malú aplikáciu
(zoznam príspevkov, pridanie, úprava a zmazanie, prihlásenie, overenie formulára) a pri každom kroku nájdete odkaz na kapitolu, ktorá danú tému
vysvetľuje podrobne. Ostatné kapitoly sú __príručka__ – čítajte ich vtedy, keď danú tému potrebujete. Kapitolu
[Prehľad API frameworku](30-Prehľad-tried-Request-a-Response.md) môžete používať na rýchle vyhľadávanie a kapitolu
[Časté chyby a ich riešenie](35-Časté-chyby-a-ich-riešenie.md) vtedy, keď niečo nefunguje. V [obsahu dokumentácie](README.md) nájdete aj
zoznam „Ako urobiť…“, ktorý pre bežné úlohy rovno ukáže správnu kapitolu.

Príklady v textoch si vždy vyskúšajte. Programovanie sa nedá naučiť len čítaním – najviac sa naučíte, keď príklad upravíte, niečo pokazíte a budete
hľadať príčinu. Na konci väčšiny kapitol nájdete otázky a úlohy, ktoré vám pomôžu overiť si, či ste látke porozumeli.

## Zhrnutie

- Vaííčko je malý výučbový MVC framework v jazyku PHP, ktorý vznikol pre predmet VAII na FRI UNIZA.
- Framework rieši opakujúce sa úlohy webovej aplikácie (smerovanie, pohľady, databázu, prihlasovanie, chyby) a riadi beh aplikácie – váš kód volá sám.
- Nie je určený na produkčné nasadenie, jeho cieľom je pochopenie princípov, ktoré využívajú aj profesionálne frameworky.
- Framework stavia na konvenciách – oplatí sa ich dodržiavať.
- Odporúčaná cesta: kapitoly 00 až 06 a potom [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md).
