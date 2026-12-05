# Spracovanie URL GET parametrov

Pri prezeraní webu sa s GET parametrami stretávate neustále, aj keď si to možno neuvedomujete. Adresa výsledkov vyhľadávania
`https://www.google.com/search?q=vaiicko`, adresa produktu v e-shope `?id=1532` či druhá strana zoznamu `?page=2` – to všetko sú
__parametre poslané v URL adrese__. Umožňujú, aby jedna a tá istá akcia zobrazila rôzny obsah podľa toho, čo si používateľ vyžiadal.

V tejto kapitole sa dozviete:

- ako je zložená časť URL adresy s parametrami (_query string_),
- ako hodnoty parametrov vo frameworku Vaííčko prečítate z objektu `Request` metódami `getString()` a `getInt()`,
- prečo sú všetky parametre reťazce a ako s nimi bezpečne pracovať,
- kedy použiť GET parametre a kedy radšej metódu POST.

## Ako vyzerá URL adresa s parametrami

Časť URL adresy za znakom `?` sa nazýva __query string__. Obsahuje dvojice _názov=hodnota_ oddelené znakom `&`:

```
http://localhost/?c=home&a=greeting&name=Peter&lang=sk
                  └──────────────────┬──────────────────┘
                                query string
```

V tejto adrese sú štyri parametre: `c`, `a`, `name` a `lang`. Prvé dva už poznáte – podľa nich framework vyberá kontrolér a akciu (pozri
[Ako používať framework](05-Ako-používať-framework.md)). Ostatné sú určené pre vašu aplikáciu.

Niektoré znaky majú v URL adrese špeciálny význam (`&`, `=`, `?`, `#`, medzera) a znaky s diakritikou v nej priamo byť nemôžu. Preto sa
hodnoty parametrov __kódujú__ (angl. _URL encoding_): medzera sa zapíše ako `+` alebo `%20`, znak `&` ako `%26` a písmeno `č` ako `%C4%8D`.
Prehliadač aj PHP toto kódovanie robia automaticky – v akcii dostanete už dekódovanú hodnotu a pri tvorbe odkazov metódou `url()` sa
hodnoty zakódujú za vás (pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md)).

> __Pozor!__ Parametre `c` a `a` sú vo frameworku vyhradené na výber kontroléra a akcie. Vlastné parametre preto takto nenazývajte, inak by
> framework spustil inú akciu, než očakávate.

## Čítanie parametrov v akcii

Používateľ môže spolu s požiadavkou poslať v URL adrese aj ďalšie dáta, tzv. __GET parametre__. Vo frameworku sú dostupné v objekte
triedy `Request`, ktorý dostane každá akcia kontroléra ako parameter. Ukážeme si to na príklade.

1. Chceme vypísať pozdrav s menom, ktoré používateľ zadá. Vytvoríme akciu `greeting()` v triede `HomeController`:

```php
    public function greeting(Request $request): Response
    {
        // parameter "name" z URL adresy ako text
        $name = $request->getString('name');

        return $this->html(
            [
                'name' => $name
            ]
        );
    }
```

Metóda `getString()` vráti hodnotu parametra z URL adresy ako text a __nikdy nevráti `null`__:

- ak parameter chýba, vráti prázdny reťazec `''`, prípadne predvolenú hodnotu z druhého parametra, napr. `getString('name', 'návštevník')`,
- ak namiesto textu príde niečo iné (používateľ môže v adrese napísať `?name[]=x` a PHP z toho vytvorí pole), ukončí spracovanie chybou
  _400 Bad Request_. Bez tejto kontroly by výpis poľa skončil chybou 500.

Hodnotu nijako neupravuje (neodstraňuje medzery, nekontroluje dĺžku), to je na vás.

2. Pohľad `App/Views/Home/greeting.view.php` vyzerá takto:

```php
<?php

/** @var string $name */
?>

<div>
    Ahoj, <?= e($name) ?>
</div>
```

3. Na spustenie celej akcie stačí do prehliadača zadať URL adresu
   [http://localhost/?c=home&a=greeting&name=Peter](http://localhost/?c=home&a=greeting&name=Peter). Názov parametra v kóde sa musí
   presne zhodovať s tým v URL adrese, v tomto prípade `name`.

> __Pozor!__ Hodnotu, ktorú poslal používateľ, nikdy nevypisujte priamo. Vždy ju ošetrite funkciou `e()` ako v príklade vyššie, inak je stránka
> zraniteľná útokom XSS (pozri [Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md#bezpečný-výpis-dát-funkciou-e)).

## Hodnoty parametrov sú vždy reťazce

Protokol HTTP prenáša len text. Aj keď v adrese `?id=5` vidíte číslo, PHP dostane __reťazec__ `"5"`. A ani to nie je isté: používateľ môže
poslať `?id=abc`, `?id=5abc` alebo `?id[]=5`. Hodnotu preto najskôr __overte__ (je to celé číslo? je v povolenom rozsahu?) a až potom s ňou
pracujte. Presne to robí metóda `getInt()`:

```php
    public function detail(Request $request): Response
    {
        $id = $request->getInt('id', min: 1);         // "5" → 5, chýbajúci parameter → null, "abc" alebo "0" → chyba 400
        $page = $request->getInt('page', 1, min: 1);  // predvolená hodnota 1, ak parameter chýba alebo je prázdny
        // ...
    }
```

Metóda prijme len zápis celého čísla (`"5"`, `"-3"`). Pri inom vstupe aj pri čísle mimo rozsahu `min`/`max` ukončí akciu chybou
_400 Bad Request_ – požiadavka je chybná a nemá zmysel ju spracovať ďalej. Ak parameter chýba alebo je prázdny, vráti predvolenú hodnotu
(druhý parameter, inak `null`). S hodnotou `null` preto pri povinnom parametri počítajte. Ako z identifikátora načítať záznam a pri
neexistujúcom zobraziť chybu 404, ukazuje kapitola [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md).

> __Prečo nie `(int)`?__ Pretypovanie `(int)$_GET['id']` neplatný vstup neodmietne, ale __zmení ho na iné platné číslo__: `"abc"` na `0`,
> `"5abc"` na `5` a pole `["x"]` dokonca na `1`. Akcia potom pokojne pracuje so záznamom, ktorý nikto nežiadal. Pretypovanie preto
> nepoužívajte na overenie vstupu.

Chybu 400 vyvolá výnimka `HttpException`, ktorá ukončí spracovanie akcie a zobrazí chybovú stránku s daným stavovým kódom. Viac
v kapitole [Ošetrovanie chýb](23-Ošetrovanie-chýb.md).

> __Prečo nie `$_GET`?__ Hodnoty by ste mohli čítať aj priamo zo superglobálnej premennej `$_GET['name']`. Chýbajúci parameter by však
> spôsobil varovanie _Undefined array key_ (a chybu 500) a typ hodnoty by ste museli kontrolovať sami. Metódy `getString()` a `getInt()`
> to robia za vás. Pre údaje z formulára odoslaného metódou POST existujú rovnaké metódy `postString()` a `postInt()` (pozri
> [Spracovanie formulárov](20-Spracovanie-formulárov.md)). Kompletný prehľad metód triedy `Request` nájdete v kapitole
> [Prehľad API frameworku](30-Prehľad-tried-Request-a-Response.md).

### Viac hodnôt jedného parametra

Ak názov parametra končí hranatými zátvorkami, PHP z jeho hodnôt vytvorí pole. Adresa `?c=home&a=filter&tags[]=php&tags[]=mvc` pošle
parameter `tags` ako pole `['php', 'mvc']`. Takto napr. prehliadač posiela zaškrtnuté políčka formulára s rovnakým názvom. Metódy
`getString()` a `getInt()` na pole odpovedia chybou 400. Pole prečítate metódou `get()` (pozri
[Prehľad API frameworku](30-Prehľad-tried-Request-a-Response.md)). Pamätajte však, že používateľ môže adresu upraviť a namiesto
poľa poslať reťazec, preto typ overte (napr. funkciou `is_array()`).

## Používateľovi neverte

Celú URL adresu má používateľ pod kontrolou – stačí ju prepísať v adresnom riadku. Do parametra môže zadať čokoľvek: záporné číslo,
veľmi dlhý text, HTML kód, identifikátor cudzieho záznamu. Preto platí základné pravidlo bezpečnosti webových aplikácií:

> __Každý vstup od používateľa je potenciálne nebezpečný.__ Hodnoty parametrov pred použitím overte (je to číslo? je v povolenom rozsahu?
> patrí záznam prihlásenému používateľovi?) a pri výpise ich ošetrite funkciou `e()`.

Podrobne sa týmto témam venujú kapitoly [Bezpečnosť](27-Bezpečnosť.md) a [Autorizácia](26-Autorizácia.md).

## GET, alebo POST?

Dáta môže prehliadač serveru poslať v URL adrese (metóda GET), alebo v tele požiadavky (metóda POST, typicky pri odoslaní formulára).
Voľba nie je náhodná:

| | GET | POST |
|---|---|---|
| Kde sú dáta | v URL adrese | v tele požiadavky |
| Viditeľnosť | v adresnom riadku, histórii prehliadača a logoch servera | nie sú vidieť v adrese |
| Uloženie do záložiek, zdieľanie odkazu | áno | nie |
| Obnovenie stránky (`F5`) | bez problémov | prehliadač sa pýta na opätovné odoslanie |
| Typické použitie | __čítanie__ dát: zobrazenie detailu, vyhľadávanie, filtrovanie, stránkovanie | __zmena__ dát: uloženie, úprava, zmazanie, prihlásenie |

Pravidlo, ktoré si treba zapamätať: __požiadavka GET nesmie meniť dáta__ (prečo a ako to framework vynucuje, vysvetľuje kapitola
[Spracovanie formulárov](20-Spracovanie-formulárov.md)). Heslá a iné citlivé údaje tiež nikdy neposielajte metódou GET, pretože by sa uložili
do histórie prehliadača a do logov servera.

## Časté chyby

- __Rozdielny názov parametra.__ V URL adrese je `?Name=Peter`, v kóde `getString('name')`. Názvy parametrov rozlišujú veľké a malé písmená.
- __Pretypovanie namiesto overenia.__ `(int)$_GET['id']` zmení neplatný vstup na iné číslo (`"5abc"` na `5`, pole na `1`). Použite `getInt()`.
- __Zabudnutý `null`.__ `getInt('id')` vráti `null`, ak parameter v adrese nie je. Buď zadajte predvolenú hodnotu (`getInt('page', 1)`),
  alebo `null` ošetrite.
- __Test na `null` pri texte.__ `getString()` nikdy nevráti `null`, chýbajúci parameter je `''`. Podmienka `if ($name === null)` preto nikdy
  neplatí, použite `if ($name === '')`.
- __Vlastný parameter s názvom `c` alebo `a`.__ Framework ho použije na výber kontroléra alebo akcie.
- __Výpis bez `e()`.__ Adresa `?c=home&a=greeting&name=<script>alert(1)</script>` je klasický test, či je stránka zraniteľná útokom XSS.

## Zhrnutie

- GET parametre sú dvojice _názov=hodnota_ v časti URL adresy za znakom `?`, oddelené znakom `&`.
- V akcii ich čítate z objektu `Request`: text metódou `getString()` (nikdy nevráti `null`), celé číslo metódou `getInt()` (pri chýbajúcom
  parametri predvolená hodnota alebo `null`).
- Hodnoty sú vždy reťazce (prípadne polia). Typ a rozsah overí `getInt('id', min: 1)`, neplatný vstup skončí chybou 400. Pretypovanie
  `(int)` neplatný vstup neodmietne, ale zmení na iné číslo.
- Parametre môže používateľ ľubovoľne zmeniť – vždy ich overte a pri výpise ošetrite funkciou `e()`.
- GET slúži na čítanie dát, na ich zmenu používajte POST.

## Otázky a úlohy na precvičenie

1. Upravte akciu `greeting` tak, aby pri chýbajúcom parametri `name` pozdravila „Ahoj, neznámy“ (použite druhý parameter `getString()`).
2. Vytvorte akciu `sum`, ktorá z adresy `?c=home&a=sum&x=3&y=4` vypočíta súčet a zobrazí ho. Čo sa stane, ak namiesto čísla zadáte text?
   Čo sa stane, ak parameter `y` vynecháte?
3. Otvorte adresu `?c=home&a=greeting&name=Ján Novák & syn`. Akú hodnotu dostane akcia? Prečo? Ako musí byť adresa zapísaná, aby sa preniesol
   celý text?
4. Otvorte adresu `?c=home&a=greeting&name[]=Peter`. Akú chybu dostanete a prečo je lepšia než chyba 500?
5. Vysvetlite, prečo by sa vyhľadávací formulár mal odosielať metódou GET a prihlasovací formulár metódou POST.
