# Ako používať framework

V predchádzajúcich kapitolách ste framework nainštalovali a zoznámili ste sa s jeho architektúrou. Teraz je čas pozrieť sa prakticky, ako
framework spracuje konkrétnu požiadavku – úvodnú stránku, ktorú vidíte hneď po inštalácii. Ak pochopíte, ako vznikne táto jedna stránka, budete
rozumieť aj tomu, ako vytvoriť ľubovoľnú ďalšiu.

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

Napriek tomu, že v URL adrese, ktorú ste zadali, nie sú žiadne parametre, framework zobrazil stránku. Ak parametre chýbajú, použijú sa predvolené
hodnoty, takže adresa `http://localhost/` znamená to isté ako `http://localhost/?c=home&a=index`. Môžete to vyskúšať jej zadaním do prehliadača.

URL adresa obsahuje za otáznikom dva GET parametre, ktoré pre framework znamenajú:

| Parameter | Význam | Predvolená hodnota |
|---|---|---|
| `c` | názov kontroléra (_controller_) | `home` |
| `a` | názov akcie (_action_) | `index` |

V skratke sa s požiadavkou deje toto:

1. Framework z parametra `c` odvodí triedu kontroléra: prvé písmeno zmení na veľké a pridá `Controller`. Z `home` vznikne
   `App\Controllers\HomeController` v súbore `App/Controllers/HomeController.php`.
2. Metóda kontroléra `authorize()` rozhodne, či môže aktuálny používateľ akciu vykonať. Ak ju kontrolér neprepíše, akciu môže vykonať len
   prihlásený používateľ.
3. Framework zavolá metódu, ktorá sa volá ako parameter `a` (tu `index()`) – __akciu__. Akcia dostane objekt `Request` s údajmi o požiadavke a vráti
   odpoveď.
4. Ak akcia vráti `$this->html()`, odpoveďou je pohľad `App/Views/Home/index.view.php` (adresár podľa kontroléra, súbor podľa akcie), vložený do
   spoločného rozloženia stránky `App/Views/Layouts/root.layout.view.php`.
5. Odpoveď sa pošle prehliadaču. Akcia môže namiesto pohľadu vrátiť aj presmerovanie alebo dáta vo formáte JSON.

Toto je zjednodušený prehľad. Celý životný cyklus požiadavky – vrátane toho, čo sa stane, keď `authorize()` vráti `false`, kontroly metódy HTTP a
CSRF tokenu a spracovania chýb – opisuje podrobne kapitola [Architektúra frameworku](04-Architektúra-frameworku.md#životný-cyklus-požiadavky).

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
- Kontrolér má dve akcie: `index` a `contact`. Každá akcia je __verejná metóda s návratovým typom `Response`__ (`: Response`). Obe len zavolajú
  metódu `html()`, ktorá vytvorí odpoveď z pohľadu. Keďže metóde `html()` neodovzdávame názov pohľadu, použije sa pohľad podľa názvu akcie:
  `App/Views/Home/index.view.php`, resp. `App/Views/Home/contact.view.php`.

Druhú akciu si môžete hneď vyskúšať na adrese [http://localhost/?c=home&a=contact](http://localhost/?c=home&a=contact), prípadne kliknutím na
položku _Kontakt_ v menu. Menu, hlavička a logo nie sú súčasťou pohľadu `contact.view.php`, ale rozloženia `App/Views/Layouts/root.layout.view.php`,
ktoré je spoločné pre všetky stránky.

## Experimentujte s URL adresou

Najlepší spôsob, ako pochopiť smerovanie, je skúšať rôzne URL adresy a pozorovať výsledok. Nasledujúca tabuľka ukazuje, ako framework reaguje
na niektoré z nich:

| URL adresa | Výsledok |
|---|---|
| `http://localhost/` | úvodná stránka (kontrolér `Home`, akcia `index`) |
| `http://localhost/?c=home` | úvodná stránka – prvé písmeno sa zmení na veľké, hľadá sa `HomeController` |
| `http://localhost/?a=contact` | stránka _Kontakt_ – parameter `c` chýba, použije sa `home` |
| `http://localhost/?c=home&a=contact` | stránka _Kontakt_ |
| `http://localhost/?c=HOME` | chyba _404 - Not Found_ – hľadá sa trieda `HOMEController`, ale trieda sa volá `HomeController` |
| `http://localhost/?c=products` | chyba _404 - Not Found_ – kontrolér `ProductsController` neexistuje |
| `http://localhost/?a=about` | chyba _404 - Not Found_ – akcia `about` v kontroléri `Home` neexistuje |
| `http://localhost/?a=Contact` | chyba _404 - Not Found_ – názov akcie sa musí s názvom metódy `contact()` zhodovať presne, vrátane veľkosti písmen |
| `http://localhost/?a=html` | chyba _404 - Not Found_ – metóda `html()` nie je verejná, nie je to akcia |
| `http://localhost/?a=authorize` | chyba _404 - Not Found_ – verejná metóda predka `BaseController` nie je akcia |

## Čo sa stane, ak kontrolér alebo akcia neexistuje?

Ak framework nenájde kontrolér alebo akciu, zobrazí chybu _404 - Not Found_. Vo vývojovom režime (`APP_DEBUG=true` v súbore `.env`) sa pod
chybou zobrazí aj presný dôvod, napr. ktorý súbor kontroléra sa nenašiel alebo ktorá akcia v kontroléri chýba. Ak sa vaša stránka nezobrazí,
prejdite si tento zoznam:

- __Názov kontroléra v URL adrese__ sa po zmene prvého písmena na veľké musí zhodovať s názvom triedy presne, vrátane veľkých a malých písmen
  (`?c=myFirst` pre `MyFirstController`, nie `?c=myfirst`).
- __Súbor kontroléra__ je v adresári `App/Controllers`, volá sa ako trieda (`MyFirstController.php`) a má `namespace App\Controllers;`.
- __Názov akcie__ v parametri `a` sa zhoduje s názvom metódy presne, vrátane veľkých a malých písmen.
- __Metóda je akcia__: je verejná (`public`), nie je statická a má __návratový typ `Response`__
  (`public function contact(Request $request): Response`). Verejná metóda bez návratového typu `Response` nie je akcia – framework ju z URL adresy
  nezavolá. Akciou nie je ani verejná metóda zdedená od predka `BaseController` (napr. `authorize()`).
- __Názvy sú platné identifikátory__: obsahujú len písmená bez diakritiky, číslice a podčiarnik a nezačínajú číslicou.

Kontrola platného identifikátora nie je samoúčelná. Hodnoty parametrov `c` a `a` zadáva používateľ a môže do nich napísať čokoľvek. Keďže framework
z nich skladá názov triedy a metódy, musí zabezpečiť, aby sa do nich nedostalo nič nebezpečné (napr. cesta k inému súboru). Vďaka pravidlu
o návratovom type `Response` sa zase z URL adresy nedá omylom zavolať pomocná metóda kontroléra. Pomocné metódy aj tak označujte ako `private`.

## Vzorový príklad: príspevky

Šablóna frameworku je zámerne takmer prázdna, aby ste na nej mohli priamo stavať svoju semestrálnu prácu. Ako na nej krok za krokom postaviť
malú aplikáciu so zoznamom príspevkov, prihlásením, formulárom s overením údajov a kontrolou autora záznamu, ukazuje kapitola
[Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md). Odporúčame ju prejsť hneď po nasledujúcej kapitole.

> __Poznámka:__ Ďalšiu, rozsiahlejšiu ukážkovú aplikáciu nájdete v samostatnom repozitári
> [crud-example](https://github.com/thevajko/crud-example). Je to doplnkový materiál – ak sa niečím líši od tejto dokumentácie, platí dokumentácia.

## Časté chyby

- __Nesprávne veľké a malé písmená v parametri `a`.__ Adresa `?a=Contact` skončí chybou 404, hoci metóda `contact()` existuje. Framework
  vyžaduje presnú zhodu názvu akcie s názvom metódy, pretože podľa rovnakého názvu potom hľadá aj súbor pohľadu (a ten sa na serveri s Linuxom
  s iným zápisom nenájde).
- __Viac veľkých písmen v parametri `c`.__ Framework mení na veľké len prvé písmeno. Adresa `?c=HOME` hľadá triedu `HOMEController` a skončí
  chybou 404 na každom operačnom systéme. Adresy preto nepíšte ručne, ale vytvárajte ich metódou `$link->url()` (pozri
  [Vytváranie URL adries](09-Vytváranie-URL-adries.md)).
- __Pohľad uložený v nesprávnom adresári.__ Pohľad akcie `contact` kontroléra `Home` musí byť presne v súbore `App/Views/Home/contact.view.php`.
- __Akcia, ktorá nevracia odpoveď.__ Metóda akcie musí vždy vrátiť objekt `Response`, najčastejšie výsledok metódy `$this->html()`. Ak zabudnete
  na príkaz `return`, skončí akcia chybou.

## Zhrnutie

- URL adresa `?c=<kontrolér>&a=<akcia>` určuje, ktorý kontrolér a ktorá jeho metóda (akcia) sa vykoná. Predvolené hodnoty sú `home` a `index`.
- Akcia je verejná metóda kontroléra, ktorá prijme objekt `Request` a má návratový typ `Response`. Iné verejné metódy z URL adresy zavolať nemožno.
- Ak akcia vráti `$this->html()`, zobrazí sa pohľad `App/Views/<Kontrolér>/<akcia>.view.php` vložený do rozloženia stránky.
- Neexistujúci kontrolér alebo akcia vedie k chybe _404 - Not Found_, presný dôvod uvidíte vo vývojovom režime.
- Podrobný životný cyklus požiadavky je v kapitole [Architektúra frameworku](04-Architektúra-frameworku.md).

## Otázky a úlohy na precvičenie

1. Vyskúšajte všetky URL adresy z tabuľky v časti [Experimentujte s URL adresou](#experimentujte-s-url-adresou) a porovnajte výsledky.
2. Upravte text v pohľade `App/Views/Home/contact.view.php` a overte zmenu v prehliadači.
3. Ktorý súbor s kontrolérom a ktorý pohľad bude framework hľadať pre adresu `?c=article&a=list`?
4. Pridajte do kontroléra `HomeController` verejnú pomocnú metódu `helper()` s návratovým typom `string` a zavolajte ju cez URL adresu
   `?a=helper`. Čo sa stane a čo prezradia podrobnosti chyby? Potom metódu zmeňte na `private`.
5. Zmeňte v súbore `.env` hodnotu `APP_DEBUG` na `false` a potom späť na `true` a porovnajte, ako vyzerá chyba _404_ v oboch prípadoch.
   Ktoré nastavenie v `App\Configuration::framework()` sa touto premennou riadi?
6. Zakomentujte v kontroléri `HomeController` metódu `authorize()` a otvorte úvodnú stránku ako neprihlásený používateľ. Čo sa stane a prečo?
   Potom metódu vráťte späť.

V nasledujúcej kapitole [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md) si vytvoríte vlastnú akciu, pohľad aj kontrolér.
