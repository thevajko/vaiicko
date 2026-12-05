# JavaScript a AJAX

Pomocou JavaScriptu môže stránka komunikovať so serverom bez toho, aby sa celá znova načítala (tento prístup sa nazýva _AJAX_). Serverová časť je
opísaná v kapitole [Tvorba Web API](28-Tvorba-Web-API.md), táto kapitola sa venuje strane klienta. Príklady volajú kontrolér
`PostApiController` z kapitoly [Tvorba Web API](28-Tvorba-Web-API.md).

Z bežného používania webu poznáte množstvo príkladov: „lajk“ pod príspevkom sa započíta bez toho, aby stránka „preblikla“, vyhľadávanie ponúka
návrhy už počas písania, nové správy v chate sa objavia samy. Pri klasickom prístupe by každá takáto akcia znamenala odoslanie formulára alebo
kliknutie na odkaz a načítanie celej novej stránky zo servera – vrátane hlavičky, menu a pätičky, ktoré sa vôbec nezmenili.

V tejto kapitole sa dozviete:

- ako sa líši klasické načítanie stránky od AJAX požiadavky,
- kam vo Vaííčku umiestniť JavaScript a ako mu odovzdať URL adresy akcií,
- ako funkciou `fetch()` načítať dáta zo servera a odoslať mu dáta vo formáte JSON alebo celý formulár,
- prečo musí každá požiadavka meniaca dáta obsahovať CSRF token a ako ho poslať,
- ako dáta bezpečne zobraziť na stránke a ako riešiť prihlásenie (vypršanú session) a chyby.

## Princíp AJAX

Názov _AJAX_ pochádza zo slov _Asynchronous JavaScript and XML_. Dnes sa namiesto XML takmer výhradne používa JSON a namiesto staršieho objektu
`XMLHttpRequest` funkcia `fetch()`, ale pomenovanie zostalo. Podstatné sú dve slová:

- __JavaScript__ – požiadavku na server neodosiela prehliadač sám (kliknutím na odkaz), ale skript na stránke.
- __Asynchrónny__ – skript po odoslaní požiadavky nečaká „zamrznutý“ na odpoveď. Stránka ďalej reaguje na používateľa a keď odpoveď príde,
  zavolá sa kód, ktorý ju spracuje.

Odpoveď servera prehliadač nezobrazí ako novú stránku, ale odovzdá ju skriptu. Ten z nej zvyčajne vyberie dáta a upraví len príslušnú časť
stránky (DOM):

```mermaid
sequenceDiagram
    participant U as Používateľ
    participant J as JavaScript na stránke
    participant S as Server (Vaííčko)
    U->>J: klikne na tlačidlo „Načítať príspevky“
    J->>S: fetch: GET ?c=postApi, Accept: application/json
    S-->>J: 200 OK, [{"id": 1, "title": "..."}, ...]
    J-->>U: vloží príspevky do stránky (bez jej znovunačítania)
```

Celá stránka sa načíta len raz, pri ďalšej komunikácii sa prenášajú iba dáta. Aplikácia je preto rýchlejšia a pre používateľa príjemnejšia.
Daňou je, že časť logiky (vykreslenie dát, obsluha chýb) sa presúva do JavaScriptu.

### Krátko o async a await

Funkcia `fetch()` nevracia odpoveď priamo, ale objekt `Promise` – „prísľub“, že výsledok bude k dispozícii neskôr. Najprehľadnejšie sa s ním
pracuje pomocou kľúčových slov `async` a `await`:

- `await` pred výrazom počká na splnenie prísľubu a vráti jeho výsledok. Počas čakania prehliadač môže robiť iné veci (stránka nezamrzne).
- `await` je možné použiť __len vo funkcii označenej `async`__ (napr. v obsluhe udalosti `async (event) => { ... }`). Takáto funkcia sama
  vracia `Promise`. Mimo funkcie (priamo na najvyššej úrovni súboru `script.js`) skončí `await` aj `return` chybou _SyntaxError_ a nespustí
  sa nič z celého súboru.
- Ak prísľub skončí chybou (napr. server je nedostupný), `await` vyhodí výnimku, ktorú zachytíte blokom `try`/`catch`.

V príkladoch nižšie sa `await` používa dvakrát: raz pri čakaní na odpoveď servera (`await fetch(...)`) a druhýkrát pri čítaní a dekódovaní
jej tela (`await response.json()`), pretože aj telo odpovede môže prichádzať postupne.

## Kam umiestniť JavaScript a CSS

Statické súbory patria do adresára `public`: JavaScript do `public/js`, štýly do `public/css`. Obe rozloženia frameworku už načítavajú súbory
`public/js/script.js` a `public/css/styl.css`, do ktorých môžete písať kód spoločný pre celú aplikáciu. Súbor `script.js` zo šablóny už
obsahuje dve veci, ktoré využijete:

- funkciu `csrfToken()`, ktorá vráti CSRF token stránky (pozri [CSRF token](#csrf-token)),
- obsluhu atribútu `data-confirm`: formulár `<form method="post" ... data-confirm="Naozaj zmazať?">` sa pred odoslaním opýta na potvrdenie.

Skript potrebný len na jednej stránke načítajte priamo v pohľade:

```php
<script src="<?= $link->asset('js/posts.js') ?>" defer></script>
```

> __Pozor!__ Súbor `script.js` sa v rozložení načítava v hlavičke stránky, teda skôr, ako prehliadač spracuje jej obsah. Kód, ktorý pracuje
> s prvkami stránky, preto spúšťajte až po jej načítaní, napr. `document.addEventListener('DOMContentLoaded', () => { ... });`, alebo pri
> vlastných skriptoch použite atribút `defer`.

> __Pozor!__ JavaScript zapisujte len do samostatných súborov, nikdy priamo do HTML kódu (značky `<script>` s kódom, atribúty `onclick="..."`,
> `onsubmit="..."`, odkazy `href="javascript:..."`). Šablóna aplikácie posiela hlavičku _Content Security Policy_, ktorá takýto kód
> __blokuje__ – prehliadač ho nespustí a do konzoly (F12) vypíše hlásenie _„Refused to execute inline script...“_. Udalosti obsluhujte
> metódou `addEventListener()`:
>
> ```javascript
> document.getElementById('save-button').addEventListener('click', () => { ... });
> ```
>
> Zablokované sú aj volania `fetch()` na iné servery a skripty z iných serverov – z CDN je povolená len cesta k Bootstrapu
> (`https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/`). Ako doplniť ďalšiu knižnicu, je opísané v kapitole [Bezpečnosť](27-Bezpečnosť.md#content-security-policy).

## URL adresy pre JavaScript

URL adresy nepíšte v JavaScripte ručne. Vytvorte ich v pohľade metódou `$link->url()` a skriptu ich odovzdajte cez atribút `data-`:

```php
<div id="posts" data-url="<?= $link->url('postApi.index') ?>"
     data-create-url="<?= $link->url('postApi.create') ?>"
     data-login-url="<?= $link->url('auth.login') ?>"></div>
```

```javascript
const postsElement = document.getElementById('posts');
const url = postsElement.dataset.url;             // ?c=postApi
const createUrl = postsElement.dataset.createUrl; // ?c=postApi&a=create
```

Rovnako odovzdáte skriptu aj iné dáta zo servera (napr. `data-post-id="<?= e($post->getId()) ?>"`) – hodnotu ošetrite funkciou `e()` ako
každý iný výpis.

## Načítanie dát zo servera

Na komunikáciu so serverom použite funkciu `fetch()`:

```javascript
async function loadPosts(url) {
    const response = await fetch(url, {
        headers: {'Accept': 'application/json'}
    });
    if (!response.ok) {
        throw new Error(`Server vrátil chybu ${response.status}`);
    }
    return await response.json(); // pole objektov, napr. [{id: 1, title: "...", text: "..."}, ...]
}
```

> __Pozor!__ Nezabudnite na hlavičku `Accept: application/json`. Podľa nej framework spozná, že klient chce prípadnú chybu dostať vo formáte
> JSON, a nie ako HTML stránku.

Všimnite si kontrolu `response.ok`. Funkcia `fetch()` vyhodí výnimku len vtedy, keď sa požiadavku vôbec nepodarí odoslať (napr. server nebeží).
Odpoveď so stavovým kódom 404 alebo 500 je pre ňu „úspešne prijatá odpoveď“. Vlastnosť `ok` má hodnotu `true` len pri stavových kódoch
200 – 299, a preto ju treba kontrolovať vždy.

## CSRF token

Framework vyžaduje pri každej požiadavke, ktorá môže meniť dáta (metódy `POST`, `PUT`, `PATCH` a `DELETE`), platný CSRF token. Bez neho akciu
nespustí a vráti chybu _403_ (prečo, vysvetľuje kapitola [Bezpečnosť](27-Bezpečnosť.md#zmena-dát-metódou-get-a-csrf)). Formuláre posielajú
token v skrytom poli (`<?= $csrf->field() ?>`), požiadavky z JavaScriptu ho posielajú v HTTP hlavičke `X-CSRF-Token`.

Obe rozloženia (`root.layout.view.php` aj `auth.layout.view.php`) vkladajú token do hlavičky stránky volaním `<?= $csrf->meta() ?>`:

```html
<meta name="csrf-token" content="3f9a1c...">
```

Funkcia `csrfToken()` zo súboru `public/js/script.js` token z tejto značky prečíta. Stačí ju použiť v každej požiadavke meniacej dáta:

```javascript
headers: {'X-CSRF-Token': csrfToken()}
```

Požiadavky `GET` token nepotrebujú, framework ich nekontroluje. Ak si vytvoríte vlastné rozloženie, nezabudnite doň `<?= $csrf->meta() ?>`
vložiť, inak funkcia `csrfToken()` vráti prázdny reťazec.

## Odoslanie dát vo formáte JSON

```javascript
async function createPost(url, title, text) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-Token': csrfToken()
        },
        body: JSON.stringify({title: title, text: text})
    });
    if (response.status === 422) {
        const data = await response.json();      // {errors: {title: ["Pole „Nadpis“ je povinné."]}}
        throw new Error(Object.values(data.errors).flat().join(' '));
    }
    if (!response.ok) {
        const error = await response.json();     // {code: 403, status: "Forbidden"}
        throw new Error(error.status);
    }
    return await response.json();                // nový príspevok aj s id
}
```

Rovnako sa posielajú aj požiadavky metódami `PUT` a `DELETE`, stačí zmeniť hodnotu `method` (hlavičku `X-CSRF-Token` ponechajte). Pri metóde
`DELETE` sa telo požiadavky zvyčajne neposiela, identifikátor záznamu je súčasťou URL adresy:

```javascript
async function deletePost(deleteUrl) {
    const response = await fetch(deleteUrl, {
        method: 'DELETE',
        headers: {'Accept': 'application/json', 'X-CSRF-Token': csrfToken()}
    });
    return response.ok;   // 204 No Content
}
```

## Odoslanie formulára

Ak chcete odoslať bežný HTML formulár bez znovunačítania stránky (napr. aj so súbormi), použite objekt `FormData`. Na serveri sú potom údaje
dostupné rovnako ako pri bežnom odoslaní formulára (`$request->post()`, `postString()`, `$request->file()`):

```javascript
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('post-form')?.addEventListener('submit', async (event) => {
        event.preventDefault(); // zabráni bežnému odoslaniu formulára
        const form = event.target;
        const response = await fetch(form.action, {
            method: 'POST',
            headers: {'Accept': 'application/json', 'X-CSRF-Token': csrfToken()},
            body: new FormData(form)
        });
        // akcia, ktorá formulár spracuje, by mala vrátiť JSON (napr. $this->json(...)), nie presmerovanie
        // ... spracovanie odpovede
    });
});
```

Ak formulár obsahuje `<?= $csrf->field() ?>` (ako každý formulár odosielaný metódou _POST_), `FormData` pošle token aj v poli `_token`. Hlavička
`X-CSRF-Token` však neuškodí a požiadavka funguje aj s formulárom, ktorý token neobsahuje.

## Zobrazenie dát na stránke

Dáta zo servera vkladajte do stránky cez vlastnosť `textContent`, nie `innerHTML`. Vlastnosť `innerHTML` by text interpretovala ako HTML kód
a umožnila by XSS útok (pozri [Bezpečnosť](27-Bezpečnosť.md)):

```javascript
function renderPosts(element, posts) {
    element.replaceChildren();
    for (const post of posts) {
        const div = document.createElement('div');
        div.className = 'card card-body mb-2';
        const title = document.createElement('h2');
        title.className = 'h5';
        title.textContent = post.title;
        const text = document.createElement('p');
        text.textContent = post.text;
        div.append(title, text);
        element.appendChild(div);
    }
}

document.addEventListener('DOMContentLoaded', async () => {
    const element = document.getElementById('posts');
    if (element === null) {
        return; // skript je v script.js, ktorý sa načíta na každej stránke
    }
    try {
        renderPosts(element, await loadPosts(element.dataset.url));
    } catch (e) {
        element.textContent = 'Príspevky sa nepodarilo načítať: ' + e.message;
    }
});
```

## Prihlásenie a AJAX

Požiadavky odoslané funkciou `fetch()` na rovnaký server automaticky obsahujú cookie so _session_, takže server vie, ktorý používateľ je
prihlásený.

Ak metóda `authorize()` neprihlásenému používateľovi akciu nepovolí, framework ho pri bežnom otvorení stránky presmeruje na prihlásenie.
Požiadavku z funkcie `fetch()` však framework rozpozná (prehliadač k nej automaticky pridáva hlavičku `Sec-Fetch-Dest: empty`, rozhodujú aj
hlavičky `X-Requested-With: XMLHttpRequest`, `Accept: application/json` alebo telo vo formáte JSON) a namiesto presmerovania vráti chybu
_401 Unauthorized_. Funkcia `fetch()` totiž presmerovanie automaticky nasleduje a namiesto JSON by dostala HTML prihlasovaciu stránku so
stavovým kódom 200 – skript by si chybu ani nevšimol.

> __Poznámka:__ Hlavičku `Sec-Fetch-Dest` posiela prehliadač len pri HTTPS alebo na adrese `localhost`. Aby framework požiadavku spoľahlivo
> rozpoznal všade, posielajte vo `fetch()` vždy aj hlavičku `Accept: application/json` (ako v príkladoch v tejto kapitole).

Typická situácia: používateľ nechá stránku otvorenú, session mu medzitým vyprší (alebo sa odhlási v inej záložke) a potom klikne na tlačidlo,
ktoré odošle AJAX požiadavku. Pri chybe _401_ si framework __nezapamätá__, z ktorej stránky požiadavka prišla – po prihlásení by používateľ
skončil na nástenke. Skript preto musí reagovať sám, napr. presmerovaním na prihlásenie v obsluhe udalosti:

```javascript
document.getElementById('save-button')?.addEventListener('click', async () => {
    const element = document.getElementById('posts');
    const response = await fetch(element.dataset.createUrl, {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrfToken()},
        body: JSON.stringify({title: 'Ahoj', text: 'Text príspevku'})
    });
    if (response.status === 401) {
        // session vypršala alebo používateľ nie je prihlásený
        window.location.href = element.dataset.loginUrl;
        return;
    }
    // ... spracovanie úspešnej odpovede
});
```

Ak stránka, na ktorej skript beží, sama vyžaduje prihlásenie, môžete namiesto toho stránku obnoviť (`window.location.reload()`). Bežná
požiadavka _GET_ na túto stránku používateľa presmeruje na prihlásenie a framework si stránku zapamätá, takže sa naň po prihlásení vráti.

> __Poznámka:__ Ak session vypršala, je neplatný aj CSRF token na stránke. Ak je akcia prístupná aj neprihláseným, požiadavka skončí chybou
> _403_ (neplatný token). Riešením je obnoviť stránku.

> __Tip:__ Ak vám AJAX volanie nefunguje, otvorte vývojárske nástroje prehliadača (F12): na karte _Network_ (Sieť) si pozrite odoslanú
> požiadavku a odpoveď servera, na karte _Console_ chyby JavaScriptu a hlásenia CSP. Pozri aj [Ladenie aplikácie](24-Ladenie-aplikácie.md).

## Časté chyby

- __Zabudnutý `await`.__ Bez neho premenná neobsahuje odpoveď, ale objekt `Promise`, a napr. `response.ok` má hodnotu `undefined`. V konzole
  uvidíte výpis `Promise {<pending>}`.
- __`await` mimo funkcie `async`.__ Celý súbor skončí chybou _SyntaxError_ a nefunguje nič z neho (ani `csrfToken()`). Kód dajte do obsluhy
  udalosti alebo funkcie označenej `async`.
- __Chýbajúca kontrola `response.ok`.__ Skript sa pokúsi spracovať chybovú odpoveď ako dáta a chyba sa prejaví až o niekoľko riadkov neskôr
  na nečakanom mieste.
- __Chýbajúca hlavička `X-CSRF-Token`.__ Požiadavka `POST`, `PUT` alebo `DELETE` skončí chybou _403_ s hláškou _„Invalid or missing CSRF
  token...“_. Doplňte `'X-CSRF-Token': csrfToken()` do hlavičiek.
- __Chyba _„Unexpected token '<'“_ pri volaní `response.json()`.__ Server vrátil HTML namiesto JSON – typicky chybovú stránku (chýba hlavička
  `Accept: application/json`), alebo akcia omylom vracia `html()` či presmerovanie. Pozrite si odpoveď na karte _Network_.
- __JavaScript v HTML (`onclick="..."`, `<script>` s kódom).__ Prehliadač ho kvôli CSP nespustí. Presuňte ho do súboru v `public/js`.
- __Skript pracuje s prvkom, ktorý ešte neexistuje.__ `document.getElementById()` vráti `null`, pretože skript sa spustil pred spracovaním
  obsahu stránky. Použite atribút `defer` alebo udalosť `DOMContentLoaded`.
- __Bežné odoslanie formulára.__ Bez `event.preventDefault()` prehliadač formulár odošle klasicky a stránka sa znovu načíta, takže odpoveď
  na AJAX požiadavku už nikto nespracuje.
- __Vkladanie dát cez `innerHTML`.__ Otvára cestu útokom XSS. Použite `textContent` a vytváranie prvkov cez `document.createElement()`.
- __Spoliehanie sa len na kontrolu v JavaScripte.__ Overenie vstupov alebo skrytie tlačidla v JavaScripte je len pre pohodlie používateľa.
  Server musí všetko overiť znova, pretože požiadavku môže ktokoľvek poslať aj bez vašej stránky.

## Zhrnutie

- AJAX umožňuje stránke vymieňať si so serverom dáta bez jej znovunačítania. Prehliadač odpoveď nezobrazí, ale odovzdá ju skriptu.
- JavaScript patrí len do súborov v `public/js` (CSP blokuje kód v HTML), URL adresy akcií mu odovzdajte z pohľadu cez atribúty `data-`.
- Na komunikáciu použite `fetch()` s `async`/`await` (vnútri funkcie `async`), vždy nastavte hlavičku `Accept: application/json`
  a kontrolujte `response.ok`.
- JSON dáta posielajte s hlavičkou `Content-Type: application/json` a telom z `JSON.stringify()`, formuláre pomocou `FormData`.
- Každá požiadavka meniaca dáta (`POST`, `PUT`, `DELETE`) musí obsahovať hlavičku `'X-CSRF-Token': csrfToken()`.
- Dáta zobrazujte cez `textContent`, nie `innerHTML`.
- Neprihlásený používateľ dostane pri AJAX požiadavke 401 a framework si stránku nezapamätá – JavaScript má reagovať sám, napr. presmerovaním
  na prihlásenie.

## Otázky a úlohy na precvičenie

Úlohy predpokladajú tabuľku `posts` a model `Post` z kapitoly [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md)
a kontrolér `PostApiController` z kapitoly [Tvorba Web API](28-Tvorba-Web-API.md).

1. Vytvorte stránku (napr. akciu `ajax` v kontroléri `PostController` s pohľadom), ktorá po načítaní zobrazí príspevky z akcie
   `postApi.index`. Na karte _Network_ nájdite požiadavku na API. Aký má stavový kód a čo obsahuje hlavička `Content-Type` odpovede?
2. Doplňte na stránku formulár na pridanie príspevku, ktorý ho odošle funkciou `createPost()` a po úspechu nový príspevok pridá do zoznamu
   bez znovunačítania stránky. Pri chybe validácie zobrazte hlášky zo servera.
3. Odhláste sa (v inej záložke) a skúste pridať príspevok. Aký stavový kód vráti server? Upravte stránku tak, aby používateľa pri tomto kóde
   presmerovala na prihlásenie.
4. Uložte príspevok s textom `<b>test</b>` a overte, že sa zobrazí ako text, nie tučným písmom. Potom dočasne zmeňte `textContent` na
   `innerHTML` a porovnajte výsledok.
5. Doplňte ku každému príspevku (len pri vlastných príspevkoch prihláseného používateľa) tlačidlo _Zmazať_, ktoré zavolá akciu
   `postApi.delete` metódou `DELETE` a po úspechu príspevok odstráni zo stránky.
6. Odstráňte z funkcie `createPost()` hlavičku `X-CSRF-Token`. Akú chybu vráti server? Nájdite ju na karte _Network_.
7. Pridajte do pohľadu tlačidlo s atribútom `onclick="alert(1)"`. Čo sa stane po kliknutí a čo vypíše konzola? Prepíšte ho na
   `addEventListener()` v súbore `public/js/script.js`.
