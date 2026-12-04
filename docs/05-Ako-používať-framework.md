# Ako používať framework

V predchádzajúcich kapitolách ste framework nainštalovali a zoznámili ste sa s jeho architektúrou. Teraz je čas pozrieť sa, ako framework
spracuje konkrétnu žiadosť – úvodnú stránku, ktorú vidíte hneď po inštalácii. Ak pochopíte, ako vznikne táto jedna stránka, budete rozumieť aj
tomu, ako vytvoriť ľubovoľnú ďalšiu.

V tejto kapitole sa dozviete:

- ako framework z URL adresy určí, ktorý kód sa vykoná,
- ako spolu súvisia URL adresa, kontrolér, akcia a pohľad,
- čo sa stane, ak kontrolér alebo akcia neexistuje,
- na čo si dať pozor pri písaní URL adries a pomenovaní súborov.

## Overenie inštalácie

Predpokladajme, že framework máte nainštalovaný a spustený. Overíte to tak, že po zadaní URL adresy [http://localhost/](http://localhost/) sa v prehliadači
zobrazí úvodná stránka frameworku:

![Úvodná stránka frameworku](images/uvodna_strana_fw_vaiicko.png "Úvodná stránka frameworku")

Ak sa stránka nezobrazí, vráťte sa ku kapitole [Inštalácia](01-Inštalácia.md), kde nájdete aj najčastejšie problémy a ich riešenie.

## Ako framework pracuje?

Napriek tomu, že v URL adrese, ktorú ste zadali, nie je špecifikovaná žiadna adresa, framework zobrazil nejakú stránku. Pokiaľ nezadáte žiadne parametre použije
sa nasledovná URL adresa:  `http://localhost/?c=Home&a=index`. Môžete to vyskúšať jej zadaním do prehliadača.

URL adresa obsahuje za otáznikom dva GET parametre, ktoré pre framework znamenajú:

| Parameter | Význam | Predvolená hodnota |
|---|---|---|
| `c` | názov kontroléra (_controller_) | `Home` |
| `a` | názov akcie (_action_) | `index` |

Proces spracovania požiadavky až po vrátenie odpovede je nasledovný:

1. Keď framework dostane žiadosť od používateľa, najskôr na základe žiadosti odvodí názov triedy controllera na základe parametra `c` (c ako
   _controller_) a to tak, že za názov špecifikovaný v parametri `c` pridá `Controller` (prvé písmeno názvu zmení na veľké). V našom prípade získame triedu
   `HomeController`. Plne kvalifikovaný názov triedy je na základe konvencií použitých v frameworku `App\Controllers\HomeController`, tým pádom táto trieda musí byť 
   umiestnená v súbore `App/Controllers/HomeController.php`.
2. V tejto triede hľadá metódu podľa obsahu parametra `a` (a ako _action_), našom prípade `index`. Metóda danej triedy kontroléra zodpovedá akcii. Pred
   spustením akcie framework zavolá metódu kontroléra `authorize()`, ktorá rozhodne, či je možné akciu vykonať. Ak ju kontrolér neprepíše, akciu
   môže vykonať len prihlásený používateľ (viac v článku [Autorizácia](26-Autorizácia.md)).
3. Metóda akcie dostane ako parameter inštanciu triedy `Request` s údajmi o žiadosti, vo svojom tele vykoná definovanú aplikačnú logiku a vyberie pohľad,
   ktorý sa má poslať ako odpoveď na žiadosť používateľa. Ak neuvediete, aký pohľad sa má použiť, štandardne sa použije pohľad, ktorý sa nachádza v adresári
   `App/Views/` v podadresári, ktorý sa volá rovnako ako názov kontroléra. Súbor sa volá rovnako ako názov akcie, ku ktorému sa pridá prípona `.view.php`.
   V našom prípade teda sa použije pohľad `App/Views/Home/index.view.php`.
4. Daný pohľad sa zakomponuje do vybraného rozloženia webovej stránky podľa nastavenia v konfigurácii aplikácie (rozloženia sú súbory `*.layout.view.php` v
   adresári `App/Views/Layouts/`) a takto sformovaná odpoveď sa pošle používateľovi ako odpoveď na jeho žiadosť.
5. Odpoveď (inštancia triedy `Response`, ktorú vrátila akcia) sa pošle prehliadaču. Akcia namiesto pohľadu môže vrátiť aj iný typ odpovede, napr.
   presmerovanie alebo dáta vo formáte JSON. Prehľad všetkých typov odpovedí nájdete v článku [Prehľad tried Request a Response](30-Prehľad-tried-Request-a-Response.md).

Podrobnejší popis s diagramom nájdete v článku [Architektúra frameworku](04-Architektúra-frameworku.md).

## Pozrime sa do kódu

Otvorte si súbor `App/Controllers/HomeController.php`. Okrem komentárov v ňom nájdete toto:

```php
<?php

namespace App\Controllers;

use Framework\Core\BaseController;
use Framework\Http\Request;
use Framework\Http\Responses\Response;

class HomeController extends BaseController
{
    public function authorize(Request $request, string $action): bool
    {
        return true;
    }

    public function index(Request $request): Response
    {
        return $this->html();
    }

    public function contact(Request $request): Response
    {
        return $this->html();
    }
}
```

Všimnite si niekoľko vecí:

- Trieda je v mennom priestore `App\Controllers` a dedí z triedy `BaseController`. To platí pre každý kontrolér.
- Metóda `authorize()` vracia vždy `true` – všetky akcie tohto kontroléra môže spustiť ktokoľvek, aj neprihlásený používateľ. Bez nej by
  platila predvolená implementácia z `BaseController`, ktorá povoľuje akcie len prihláseným používateľom, a neprihlásený návštevník by bol
  namiesto úvodnej stránky presmerovaný na prihlásenie.
- Kontrolér má dve akcie: `index` a `contact`. Obe len zavolajú metódu `html()`, ktorá vytvorí odpoveď z pohľadu. Keďže metóde `html()`
  neodovzdávame názov pohľadu, použije sa pohľad podľa názvu akcie: `App/Views/Home/index.view.php`, resp. `App/Views/Home/contact.view.php`.

Druhú akciu si môžete hneď vyskúšať na adrese [http://localhost/?c=Home&a=contact](http://localhost/?c=Home&a=contact), prípadne kliknutím na
položku _Contact_ v menu. Menu, hlavička a logo nie sú súčasťou pohľadu `contact.view.php`, ale rozloženia `App/Views/Layouts/root.layout.view.php`,
ktoré je spoločné pre všetky stránky.

## Experimentujte s URL adresou

Najlepší spôsob, ako pochopiť smerovanie, je skúšať rôzne URL adresy a pozorovať výsledok. Nasledujúca tabuľka ukazuje, ako framework reaguje
na niektoré z nich:

| URL adresa | Výsledok |
|---|---|
| `http://localhost/` | úvodná stránka (kontrolér `Home`, akcia `index`) |
| `http://localhost/?c=home` | úvodná stránka – prvé písmeno sa zmení na veľké, hľadá sa `HomeController` |
| `http://localhost/?a=contact` | stránka _Contact_ – parameter `c` chýba, použije sa `Home` |
| `http://localhost/?c=Home&a=contact` | stránka _Contact_ |
| `http://localhost/?c=Products` | chyba _404 Not Found_ – kontrolér `ProductsController` neexistuje |
| `http://localhost/?a=about` | chyba _404 Not Found_ – akcia `about` v kontroléri `Home` neexistuje |
| `http://localhost/?a=html` | chyba _404 Not Found_ – metóda `html()` nie je verejná, nie je to akcia |
| `http://localhost/?a=Contact` | chyba _404 Not Found_ – názov akcie sa musí s názvom metódy `contact()` zhodovať presne, vrátane veľkosti písmen |
| `http://localhost/?a=authorize` | chyba _404 Not Found_ – verejná metóda predka `BaseController` nie je akcia |

## Čo sa stane, ak kontrolér alebo akcia neexistuje?

Ak súbor s triedou kontroléra neexistuje, alebo kontrolér nemá verejnú metódu s názvom akcie, framework zobrazí chybu _404 - Not Found_. Názov
akcie v URL adrese sa musí s názvom metódy zhodovať __presne, vrátane veľkých a malých písmen__. Akciou nie je ani statická metóda, ani verejná
metóda zdedená od predka `BaseController` (napr. `authorize()` či `setApp()`). Rovnako
zareaguje, ak názov kontroléra alebo akcie v URL adrese nie je platný identifikátor (môže obsahovať len písmená bez diakritiky, číslice a podčiarnik
a nesmie začínať číslicou). Ak sa vaša stránka nezobrazí, skontrolujte názov kontroléra a akcie v URL adrese, názov súboru a veľké a malé písmená.
Ak máte v konfigurácii zapnuté zobrazovanie detailov chýb (nastavenie `showExceptionDetails`), pod chybou sa zobrazí aj presný dôvod, napr. ktorý súbor
kontroléra sa nenašiel alebo ktorá akcia v kontroléri chýba.

Kontrola platného identifikátora nie je samoúčelná. Hodnoty parametrov `c` a `a` zadáva používateľ a môže do nich napísať čokoľvek. Keďže framework
z nich skladá názov triedy a metódy, musí zabezpečiť, aby sa do nich nedostalo nič nebezpečné (napr. cesta k inému súboru).

> __Pozor!__ Ako akciu je možné cez parameter `a` zavolať __ľubovoľnú verejnú metódu__ vášho kontroléra. Pomocné metódy, ktoré nie sú akciami,
> preto v kontroléri označte ako `private` alebo `protected`.

## Vzorový príklad: príspevky

Šablóna aplikácie obsahuje okrem úvodnej stránky aj kompletný vzorový príklad – správu príspevkov (stránka _Posts_ v menu). Príspevky vidí
každý, pridávať ich môže prihlásený používateľ a upravovať či mazať len ich autor alebo administrátor. Príklad ukazuje odporúčaný spôsob
práce s frameworkom na jednom mieste a môžete ho použiť ako vzor pre vlastné časti aplikácie:

| Súbor | Čo v ňom nájdete |
|---|---|
| `App/Controllers/PostController.php` | autorizáciu (`authorize()`), kontrolu vlastníka záznamu, akcie len pre POST (`#[AllowedMethods('POST')]`), validáciu, presmerovanie s flash správou, nahrávanie obrázka cez `storeSafely()` |
| `App/Models/Post.php` | model so zoznamom `$fillable` a vzťahom k autorovi (`getAuthor()`) |
| `App/Views/Post/index.view.php` | výpis s funkciou `e()`, tlačidlá podľa oprávnení, mazanie formulárom s CSRF tokenom |
| `App/Views/Post/form.view.php` | formulár pre pridanie aj úpravu, zobrazenie chýb a zadaných hodnôt, nahrávanie súboru |
| `App/Models/User.php`, `App/Auth/DbAuthenticator.php` | prihlasovanie používateľov z databázy (pozri [Autentifikácia](25-Autentifikácia.md)) |
| `docker/sql/01-schema.sql`, `02-data.sql` | tabuľky `users` a `posts` a vzorové údaje |

Prihláste sa ako _admin_ (heslo _admin_) alebo _user_ (heslo _user_) a vyskúšajte, čo kto môže. Jednotlivé techniky sú podrobne vysvetlené
v ďalších kapitolách. Keď príklad nebudete potrebovať, zmažte jeho súbory, odkaz _Posts_ v rozložení `root.layout.view.php` a tabuľku
`posts` v skripte `docker/sql/01-schema.sql`.

> __Pozor!__ Vzoroví používatelia _admin_/_admin_ a _user_/_user_ slúžia len na vývoj. Ich heslá pozná každý, kto videl šablónu frameworku.
> Pred nasadením aplikácie na verejný server ich zo skriptu `docker/sql/02-data.sql` odstráňte (alebo im zmeňte heslá na silné). Aplikácia na to
> upozorní: po prihlásení s heslom rovnakým ako login zobrazí varovanie.

> __Poznámka:__ Na nahrávanie obrázkov musí mať web server právo zapisovať do adresára `public/uploads`. Ak ho nemá, formulár zobrazí chybu
> _The image cannot be saved_. V _Dockeri_ to vyriešite príkazom `chmod 777 public/uploads` (pozri [Nahrávanie súborov](21-Nahrávanie-súborov.md)).

## Časté chyby

- __Nesprávne veľké a malé písmená v parametri `a`.__ Adresa `?a=Contact` skončí chybou 404, hoci metóda `contact()` existuje. Framework
  vyžaduje presnú zhodu názvu akcie s názvom metódy, pretože podľa rovnakého názvu potom hľadá aj súbor pohľadu (a ten sa v Linuxe s iným
  zápisom nenájde). Píšte preto názvy akcií v URL adrese presne tak, ako sú pomenované metódy.
- __Viac veľkých písmen v parametri `c`.__ Framework mení na veľké len prvé písmeno. Adresa `?c=HOME` hľadá súbor `HOMEController.php`, ktorý
  v _Docker_ kontajneri neexistuje.
- __Pohľad uložený v nesprávnom adresári.__ Pohľad akcie `contact` kontroléra `Home` musí byť presne v súbore `App/Views/Home/contact.view.php`.
- __Akcia, ktorá nevracia odpoveď.__ Metóda akcie musí vždy vrátiť objekt `Response`, najčastejšie výsledok metódy `$this->html()`. Ak zabudnete
  na príkaz `return`, skončí akcia chybou.

## Zhrnutie

- URL adresa `?c=<kontrolér>&a=<akcia>` určuje, ktorý kontrolér a ktorá jeho metóda (akcia) sa vykoná. Predvolené hodnoty sú `Home` a `index`.
- Akcia je verejná metóda kontroléra, ktorá prijme objekt `Request` a vráti objekt `Response`.
- Ak akcia vráti `$this->html()`, zobrazí sa pohľad `App/Views/<Kontrolér>/<akcia>.view.php` vložený do rozloženia stránky.
- Neexistujúci kontrolér alebo akcia vedie k chybe _404 Not Found_.

## Otázky a úlohy na precvičenie

1. Vyskúšajte všetky URL adresy z tabuľky v časti [Experimentujte s URL adresou](#experimentujte-s-url-adresou) a porovnajte výsledky.
2. Upravte text v pohľade `App/Views/Home/contact.view.php` a overte zmenu v prehliadači.
3. Ktorý súbor s kontrolérom a ktorý pohľad bude framework hľadať pre adresu `?c=article&a=list`?
4. Pridajte do kontroléra `HomeController` verejnú pomocnú metódu (napr. `helper()`), ktorá vráti reťazec, a zavolajte ju cez URL adresu
   `?a=helper`. Čo sa stane? Potom metódu zmeňte na `private` a skúste to znova.
5. Zmeňte v súbore `.env` hodnotu `APP_DEBUG` na `false` a potom späť na `true` a porovnajte, ako vyzerá chyba _404_ v oboch prípadoch.
   Ktoré nastavenie v `App\Configuration::framework()` sa touto premennou riadi?
6. Zakomentujte v kontroléri `HomeController` metódu `authorize()` a otvorte úvodnú stránku ako neprihlásený používateľ. Čo sa stane a prečo?
   Potom metódu vráťte späť.

V nasledujúcej kapitole [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md) si vytvoríte vlastnú akciu, pohľad aj kontrolér.
