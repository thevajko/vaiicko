# Spracovanie URL GET parametrov

Pri prezeraní webu sa s GET parametrami stretávate neustále, aj keď si to možno neuvedomujete. Adresa výsledkov vyhľadávania
`https://www.google.com/search?q=vaiicko`, adresa produktu v e-shope `?id=1532` či druhá strana zoznamu `?page=2` – to všetko sú
__parametre poslané v URL adrese__. Umožňujú, aby jedna a tá istá akcia zobrazila rôzny obsah podľa toho, čo si používateľ vyžiadal.

V tejto kapitole sa dozviete:

- ako je zložená časť URL adresy s parametrami (_query string_),
- ako hodnoty parametrov vo frameworku Vaííčko prečítate z objektu `Request`,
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

Používateľ môže spolu so žiadosťou poslať v URL adrese aj ďalšie dáta. Tieto dáta (nazývané aj __GET__ parametre) môžu obsahovať doplňujúcu informáciu k
žiadosti. V frameworku sú dostupné v inštancii triedy `Request`, ktorú dostane každá akcia kontroléra ako parameter. Ukážeme si to nasledovnom príklade.

1. Chceme vypísať pozdrav, ktorý používateľ zadá. Vytvoríme metódu `greeting()` v triede `HomeController`:

```php
    public function greeting(Request $request): Response
    {
        // získanie parametra z GET časti žiadosti (z URL adresy) ako textu
        $name = $request->getString('name');
        
        return $this->html(
            [
                'name' => $name
            ]
        );
    }
```

> __Poznámka:__ Metóda `getString()` vráti hodnotu parametra z URL adresy ako text. Ak parameter chýba, vráti prázdny reťazec (alebo
> predvolenú hodnotu z druhého parametra, napr. `getString('name', 'návštevník')`). Ak namiesto textu príde niečo iné – používateľ môže
> v adrese napísať `?name[]=x` a PHP z toho vytvorí pole –, ukončí spracovanie chybou _400 Bad Request_. Bez tejto kontroly by výpis poľa
> skončil chybou 500. Ďalšie metódy na čítanie parametrov sú v prehľade nižšie.

2. Pohľad `greeting.view.php` vyzerá takto:

```php
<?php

/** @var string|null $name */
?>

<div>
    Ahoj, <?= e($name) ?>
</div>

```

3. Na spustenie celej akcie stačí do prehliadača zadať URL adresu [http://localhost/?a=greeting&name=Peter](http://localhost/?a=greeting&name=Peter). Názov
   parametra sa musí zhodovať s tým, ktorý sa nachádza v URL adrese, v tomto prípade `name`. Ak je parametrov viac, oddeľujú sa znakom `&`.

> __Pozor!__ Nie je dobré v pohľade zobraziť priamo to, čo používateľ poslal v požiadavke. Je potrebné pred zobrazením poslaných dát ich upraviť, aby ste sa vyhli
> možnému XSS útoku. Framework na to poskytuje funkciu `e()`, ktorá je dostupná v každom pohľade, ako je to v príklade vyššie. Funkcia nahradí znaky
> so špeciálnym významom v HTML (`<`, `>`, `&`, `"`, `'`) ich HTML entitami (interne používa PHP funkciu
> [htmlspecialchars()](https://www.php.net/manual/en/function.htmlspecialchars.php)) a hodnotu `null` vypíše ako prázdny reťazec.
> Viac v článku [Bezpečnosť](27-Bezpečnosť.md).

### Prehľad metód na čítanie parametrov

| Metóda | Čo vráti |
|--------|----------|
| `$request->getString('name')` | Parameter z URL adresy ako text, ak chýba, tak `''`. Ak to nie je text (napr. pole), chyba 400. |
| `$request->getInt('id', min: 1)` | Parameter z URL adresy ako celé číslo, ak chýba alebo je prázdny, tak `null`. Ak to nie je celé číslo v rozsahu, chyba 400. |
| `$request->postString('text')`, `postInt('id')` | To isté pre parametre z tela žiadosti POST (formulár). |
| `$request->value('name')` | Hodnotu parametra z POST, ak tam nie je, tak z GET. Ak chýba v oboch, `null`. |
| `$request->get('name')` | Hodnotu parametra len z URL adresy (GET), alebo `null`. |
| `$request->get()` | Všetky GET parametre ako asociatívne pole. |
| `$request->post('name')` | Hodnotu parametra len z tela žiadosti POST (formulár), alebo `null`. |
| `$request->hasValue('name')` | `true`, ak parameter existuje v POST alebo GET (aj keď je jeho hodnota prázdny reťazec). |

> __Prečo nie `$_GET`?__ Hodnoty by ste mohli čítať aj priamo zo superglobálnej premennej `$_GET['name']`. Objekt `Request` však ponúka
> jednotné rozhranie: neexistujúci parameter nespôsobí varovanie _Undefined array key_, ale vráti `null`, a všetky údaje o žiadosti (parametre,
> súbory, cookies, hlavičky) nájdete na jednom mieste. Kompletný prehľad metód nájdete v kapitole
> [Prehľad tried Request a Response](30-Prehľad-tried-Request-a-Response.md).

## Hodnoty parametrov sú vždy reťazce

Protokol HTTP prenáša len text. Aj keď v adrese `?id=5` vidíte číslo, metóda `get('id')` vráti __reťazec__ `"5"`. A ani to nie je isté:
používateľ môže poslať `?id=abc`, `?id=5abc` alebo `?id[]=5` a metóda vráti iný reťazec alebo pole. Hodnotu preto najskôr __overte__
(je to celé číslo? je v povolenom rozsahu?) a až potom s ňou pracujte. Presne to robí metóda `getInt()`:

```php
    public function detail(Request $request): Response
    {
        $id = $request->getInt('id', min: 1);       // "5" → 5, chýbajúci parameter → null, "abc" alebo "0" → chyba 400
        $page = $request->getInt('page', 1);         // predvolená hodnota 1, ak parameter chýba alebo je prázdny
        // ...
    }
```

Metóda prijme len zápis celého čísla (`"5"`, `"-3"`), pri inom vstupe aj pri čísle mimo rozsahu `min`/`max` ukončí akciu chybou
_400 Bad Request_ – žiadosť je chybná a nemá zmysel ju spracovať ďalej.

> __Prečo nie `(int)`?__ Pretypovanie `(int)$request->get('id')` neplatný vstup neodmietne, ale __zmení ho na iné platné číslo__: `"abc"` na `0`,
> `"5abc"` na `5` a pole `["x"]` dokonca na `1`. Akcia potom pokojne pracuje so záznamom, ktorý nikto nežiadal. Pretypovanie preto
> nepoužívajte na overenie vstupu.

Trieda `HttpException` (z menného priestoru `Framework\Http`), ktorú `getInt()` pri chybe vyhodí, ukončí spracovanie akcie a zobrazí chybovú
stránku s daným stavovým kódom. Môžete ju vyhodiť aj sami, viac v kapitole [Ošetrovanie chýb](23-Ošetrovanie-chýb.md).

### Viac hodnôt jedného parametra

Ak názov parametra končí hranatými zátvorkami, PHP z jeho hodnôt vytvorí pole. Adresa `?a=filter&tags[]=php&tags[]=mvc` spôsobí, že
`$request->value('tags')` vráti pole `['php', 'mvc']`. Takto napr. prehliadač posiela zaškrtnuté políčka formulára s rovnakým názvom.
Pamätajte však, že používateľ môže adresu upraviť a namiesto poľa poslať reťazec, alebo naopak. Ak očakávate jeden typ, overte ho
(napr. funkciou `is_array()`).

## Používateľovi neverte

Celú URL adresu má používateľ pod kontrolou – stačí ju prepísať v adresnom riadku. Do parametra môže zadať čokoľvek: záporné číslo,
veľmi dlhý text, HTML kód, identifikátor cudzieho záznamu. Preto platí základné pravidlo bezpečnosti webových aplikácií:

> __Každý vstup od používateľa je potenciálne nebezpečný.__ Hodnoty parametrov pred použitím overte (je to číslo? je v povolenom rozsahu?
> patrí záznam prihlásenému používateľovi?) a pri výpise ich ošetrite funkciou `e()`.

Podrobne sa týmto témam venujú kapitoly [Bezpečnosť](27-Bezpečnosť.md) a [Autorizácia](26-Autorizácia.md).

## GET, alebo POST?

Dáta môže prehliadač serveru poslať v URL adrese (metóda GET), alebo v tele žiadosti (metóda POST, typicky pri odoslaní formulára).
Voľba nie je náhodná:

| | GET | POST |
|---|---|---|
| Kde sú dáta | v URL adrese | v tele žiadosti |
| Viditeľnosť | v adresnom riadku, histórii prehliadača a logoch servera | nie sú vidieť v adrese |
| Uloženie do záložiek, zdieľanie odkazu | áno | nie |
| Obnovenie stránky (`F5`) | bez problémov | prehliadač sa pýta na opätovné odoslanie |
| Typické použitie | __čítanie__ dát: zobrazenie detailu, vyhľadávanie, filtrovanie, stránkovanie | __zmena__ dát: uloženie, úprava, zmazanie, prihlásenie |

Pravidlo, ktoré si treba zapamätať: __požiadavka GET nesmie meniť dáta__. Odkaz typu `?c=post&a=delete&id=5` je nebezpečný – prehliadač ho
môže načítať vopred, môže ho otvoriť vyhľadávač, alebo ho útočník podstrčí používateľovi. Prečo a ako to robiť správne, vysvetľujú kapitoly
[Spracovanie formulárov](20-Spracovanie-formulárov.md) a [Bezpečnosť](27-Bezpečnosť.md). Heslá a iné citlivé údaje tiež nikdy neposielajte
metódou GET, pretože by sa uložili do histórie prehliadača.

## Časté chyby

- __Rozdielny názov parametra.__ V URL adrese je `?Name=Peter`, v kóde `value('name')`. Názvy parametrov rozlišujú veľké a malé písmená.
- __Porovnanie s číslom.__ Výraz `$request->get('id') === 5` je vždy `false`, pretože hodnota je reťazec `"5"`. Použite `getInt('id')`.
- __Pretypovanie namiesto overenia.__ `(int)$request->get('id')` zmení neplatný vstup na iné číslo (`"5abc"` na `5`, pole na `1`). Použite `getInt()`.
- __Chýbajúci parameter.__ Ak parameter v adrese nie je, `value()` vráti `null`. Počítajte s tým, napr. predvolenou hodnotou cez operátor `??`.
- __Vlastný parameter s názvom `c` alebo `a`.__ Framework ho použije na výber kontroléra alebo akcie.
- __Výpis bez `e()`.__ Adresa `?a=greeting&name=<script>alert(1)</script>` je klasický test, či je stránka zraniteľná útokom XSS.

## Zhrnutie

- GET parametre sú dvojice _názov=hodnota_ v časti URL adresy za znakom `?`, oddelené znakom `&`.
- V akcii ich čítate z objektu `Request`: text metódou `getString()`, celé číslo metódou `getInt()`, surovú hodnotu metódami `get()`,
  `post()` a `value()`. Existenciu overíte metódou `hasValue()`.
- Hodnoty sú vždy reťazce (prípadne polia). Najskôr overte typ a rozsah (`getInt('id', min: 1)`), pretypovanie `(int)` neplatný vstup
  neodmietne, ale zmení na iné číslo.
- Parametre môže používateľ ľubovoľne zmeniť – vždy ich overte a pri výpise ošetrite funkciou `e()`.
- GET slúži na čítanie dát, na ich zmenu používajte POST.

## Otázky a úlohy na precvičenie

1. Upravte akciu `greeting` tak, aby pri chýbajúcom parametri `name` pozdravila „Ahoj, neznámy“.
2. Vytvorte akciu `sum`, ktorá z adresy `?a=sum&x=3&y=4` vypočíta súčet a zobrazí ho. Čo sa stane, ak namiesto čísla zadáte text?
   Upravte akciu tak, aby v takom prípade zobrazila chybu 400.
3. Otvorte adresu `?a=greeting&name=Ján Novák & syn`. Akú hodnotu dostane akcia? Prečo? Ako musí byť adresa zapísaná, aby sa preniesol celý text?
4. Vytvorte akciu, ktorá zobrazí všetky GET parametre žiadosti v tabuľke (použite `$request->get()` bez parametra).
5. Vysvetlite, prečo by sa vyhľadávací formulár mal odosielať metódou GET a prihlasovací formulár metódou POST.
