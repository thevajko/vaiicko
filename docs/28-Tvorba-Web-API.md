# Tvorba Web API

Doteraz každá akcia, ktorú ste vytvorili, vracala prehliadaču hotovú HTML stránku, ktorú si používateľ prečítal. Moderné webové aplikácie však
často potrebujú vymieňať so serverom __dáta__, nie celé stránky: JavaScript na stránke si načíta zoznam príspevkov a vykreslí ho sám, mobilná
aplikácia zobrazí rovnaké dáta ako web, alebo iný systém automaticky odošle objednávku. Časť aplikácie, ktorá poskytuje dáta v strojovo
čitateľnej podobe iným programom, sa nazýva __API__ (_Application Programming Interface_) a ak komunikuje cez HTTP, hovoríme o __Web API__.

V tejto kapitole sa dozviete:

- čo je formát JSON a ako ho vo Vaííčku poslať klientovi a prijať od neho,
- aké sú zásady návrhu API v štýle REST a čo z nich adresy Vaííčka (`?c=...&a=...`) dokážu,
- ako vo Vaííčku vytvoriť kompletný API kontrolér a ako v ňom riešiť chyby, prihlásenie a CSRF token,
- ako API otestovať bez toho, aby ste museli písať klienta.

Ako takéto API zavolať z JavaScriptu na stránke, sa dozviete v nasledujúcej kapitole [JavaScript a AJAX](29-JavaScript-a-AJAX.md). Príklady
nadväzujú na tabuľku `posts` a model `Post` z kapitoly [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md).

## HTML stránka verzus dáta

Rozdiel medzi bežnou akciou a akciou API je len vo formáte odpovede. Celý životný cyklus požiadavky (smerovač, `authorize()`, kontrola HTTP
metódy a CSRF tokenu, akcia, odpoveď) je rovnaký, ako ho poznáte z kapitoly [Architektúra frameworku](04-Architektúra-frameworku.md).

| | Bežná akcia | Akcia API |
|---|---|---|
| Kto odpoveď spracuje | človek v prehliadači | program (JavaScript, mobilná aplikácia, iný server) |
| Formát odpovede | HTML (`Content-Type: text/html`) | JSON (`Content-Type: application/json`) |
| Metóda kontroléra | `$this->html()` | `$this->json()` |
| Chyby | chybová stránka | JSON objekt s kódom chyby + HTTP stavový kód |
| Po úspešnej zmene dát | presmerovanie (Post/Redirect/Get) | odpoveď s výsledkom a vhodným stavovým kódom |

__JSON__ (_JavaScript Object Notation_) je textový formát na zápis dátových štruktúr. Vychádza zo syntaxe objektov v JavaScripte, no dnes ho
podporuje prakticky každý programovací jazyk. Pozná objekty (`{...}`), polia (`[...]`), reťazce, čísla, logické hodnoty a `null`:

```json
[
    {"id": 1, "title": "Prvý príspevok", "published": true},
    {"id": 2, "title": "Druhý príspevok", "published": false}
]
```

V PHP prevádzajú dáta do a z formátu JSON funkcie `json_encode()` a `json_decode()`. Vo Vaííčku ich väčšinou nebudete volať priamo – použijú ich
metóda `json()` kontroléra a metóda `json()` triedy `Request`.

## Poslanie JSON dát na klienta

Ak má byť odpoveď akcie vo formáte JSON, vráťte ju metódou `json()` z triedy `BaseController`. Framework z dát vytvorí JSON (slovenské znaky
nechá čitateľné) a pošle ho s hlavičkou `Content-Type: application/json`. Asociatívne pole sa prevedie na JSON objekt, pole s indexmi
0, 1, 2, ... na JSON pole:

```php
return $this->json(['foo' => 'bar', 'count' => 3]); // {"foo":"bar","count":3}
return $this->json(['a', 'b', 'c']);                // ["a","b","c"]
```

Stavový kód odpovede zmeníte metódou `setStatusCode()`, napr. `return $this->json($data)->setStatusCode(201);`. Ak akcia nemá vrátiť žiadne
dáta (napr. po úspešnom zmazaní), vráti `new EmptyResponse()` (trieda `Framework\Http\Responses\EmptyResponse`) – prázdnu odpoveď so stavovým
kódom _204 No Content_.

## Ktoré údaje poslať klientovi

Všetko, čo pošlete v JSON odpovedi, si môže ktokoľvek prečítať v záložke _Network_ vývojárskych nástrojov, aj keď to JavaScript na stránke
nezobrazí. Preto __rozhodnite sami, ktoré údaje klient potrebuje__, a pošlite len tie. Najjednoduchšie je zostaviť pole priamo v kontroléri:

```php
$post = Post::getOneOrFail($request->getInt('id', min: 1));

return $this->json([
    'id' => $post->getId(),
    'title' => $post->getTitle(),
    'text' => $post->getText(),
    'userId' => $post->getUserId(),
]); // {"id":5,"title":"Ahoj","text":"...","userId":2}
```

Takýto zápis je bezpečný aj do budúcnosti: keď do modelu neskôr pridáte novú vlastnosť (napr. e-mail alebo internú poznámku), do API sa
nedostane, kým ju do poľa sami nedoplníte. Ak rovnaké pole potrebujete vo viacerých akciách, zostavte ho v súkromnej metóde kontroléra
(pozri `postData()` v príklade nižšie).

### Model priamo v JSON: zoznam `$visible`

Každý model implementuje rozhranie `JsonSerializable`, takže ho môžete poslať aj priamo, napr. `return $this->json($post);`. Framework však
vyžaduje, aby ste v modeli __vymenovali vlastnosti, ktoré sa do JSON dostať smú__, v statickej vlastnosti `$visible`:

```php
class Post extends Model
{
    protected static ?array $visible = ['id', 'title', 'text', 'userId', 'createdAt'];   // do JSON len tieto vlastnosti
    // ...
}
```

Ostatné vlastnosti, aj tie, ktoré do modelu pridáte neskôr, sa do JSON nedostanú. Ak model zoznam `$visible` nemá, `$this->json($post)`
skončí chybou _Model App\Models\Post has no list of properties for JSON..._ – framework tak zabráni tomu, aby ste klientovi poslali všetko,
čo model obsahuje.

Prečo zoznam povolených, a nie zoznam zakázaných vlastností? Zakázané vlastnosti by framework musel rozpoznať podľa názvu, napr. `password`
alebo `token`. Osobné údaje však majú zvyčajne nevinné názvy (`email`, `phone`, `birthDate`, `note`) a vlastnosť pridaná do modelu neskôr by
sa do API dostala potichu. Je to rovnaký princíp ako pri metóde `fill()`: aj tam vymenúvate, čo je povolené (pozri
[Spracovanie formulárov](20-Spracovanie-formulárov.md#nastavenie-modelu-metódou-fill)).

`$visible` platí pre model vo všetkých akciách. Ak rôzne akcie potrebujú rôzne údaje (napr. zoznam len nadpisy, detail aj text), zostavte
pole v kontroléri, ako v predchádzajúcej časti.

> __Poznámka:__ Povinnosť zoznamu `$visible` určuje parameter `modelRequireVisible` v `App\Configuration::framework()`. Ak ho nastavíte na
> `false`, model bez `$visible` sa do JSON dostane celý okrem vlastností s citlivým názvom (`password`, `heslo`, `token`, `secret`, `hash`
> a pod., konštanta `Model::SENSITIVE_NAME_PATTERN`) a okrem vlastností vymenovaných v `$hidden`. Neodporúčame to, takýto filter napr.
> e-mail nerozpozná.

## Prijatie JSON dát z klienta

Ak klient (napr. JavaScript) pošle dáta vo formáte JSON, prečítate ich metódou `json()` triedy `Request`. JSON objekty sa prevedú na objekty
triedy `stdClass` (nie na asociatívne polia). Ak telo nie je platný JSON, metóda vyhodí výnimku `JsonException`. Surové telo požiadavky vráti
metóda `body()`.

```php
$data = $request->json();      // napr. {"title": "Ahoj", "text": "..."}
$title = $data->title;
```

Či klient poslal dáta vo formáte JSON, zistíte metódou `$request->isJson()` (kontroluje hlavičku `Content-Type`, pričom ignoruje jej
parametre, takže uspeje aj s hodnotou `application/json; charset=utf-8`).

Prečo nestačí metóda `post()`? PHP automaticky spracuje do poľa `$_POST` (a teda do metódy `post()`) len telo vo formáte bežného HTML
formulára (`application/x-www-form-urlencoded` alebo `multipart/form-data`) a len pri metóde _POST_. Telo vo formáte JSON nechá nespracované
a framework ho preto číta priamo zo vstupu (`php://input`).

> __Pozor!__ Dáta z JSON tela požiadavky sú rovnako nedôveryhodné ako dáta z formulára. Celé telo nemusí byť objekt (napr. `5` alebo `[]`),
> vlastnosť, ktorú očakávate, nemusí existovať (`$data->text` potom vyvolá varovanie, ktoré framework zmení na chybu 500), alebo môže mať iný
> typ (číslo, pole, objekt). Najskôr overte __typ__ (`is_object()`, `is_string()`, `is_int()`) a pri chybe vráťte 400, potom __formát
> a rozsah__ (validátor) a pri chybe vráťte 422 – ako v metódach `readPostJson()` a `postValidator()` v príklade nižšie.

## Chyby vo Web API

Ak klient v hlavičke `Accept` uvedie typ `application/json` (samotný, alebo v zozname, napr. `Accept: application/json, text/plain`),
framework mu v prípade chyby nevráti HTML stránku, ale JSON objekt s vlastnosťami `code` a `status` (pri `APP_DEBUG=true` aj `stack`
s podrobnosťami). HTTP stavový kód odpovede zodpovedá kódu chyby. Platí to pre všetky chyby: pre `HttpException` z vášho kódu, pre 404
z `getOneOrFail()`, 400 z `getInt()`, 401 a 403 z autorizácie, 405, chybu CSRF tokenu aj pre chybu 500 vo vašom kóde. Napríklad pri
`throw new HttpException(409, 'Príspevok už bol zverejnený.')` dostane klient odpoveď so stavovým kódom 409 a telom:

```json
{"code": 409, "status": "Príspevok už bol zverejnený."}
```

> __Pozor!__ Rozhoduje len hlavička `Accept`. Klient, ktorý ju nepošle (napr. `fetch()` bez nej), dostane pri chybe HTML chybovú stránku
> a pokus o jej spracovanie ako JSON v JavaScripte zlyhá. Prehliadač pri bežnom otvorení stránky posiela `Accept` so zoznamom typov (napr.
> `text/html,...,*/*;q=0.8`), v ktorom `application/json` nie je, preto chybu pri bežnej návšteve vidí ako HTML. Viac v kapitole
> [Ošetrovanie chýb](23-Ošetrovanie-chýb.md).

## Návrh API

Ak má byť API zrozumiteľné pre ostatných vývojárov (aj pre vás o pol roka), oplatí sa dodržiavať zaužívané konvencie. Najrozšírenejší je štýl
__REST__ (_Representational State Transfer_). Jeho hlavné myšlienky sú:

- API pracuje so __zdrojmi__ (angl. _resources_), napr. príspevky, používatelia, objednávky. Každý zdroj má svoju adresu, napr. `/posts/5`.
- Druh operácie neurčuje názov v adrese, ale __HTTP metóda__ požiadavky.
- Výsledok operácie vyjadruje __stavový kód__ odpovede.

| HTTP metóda | Operácia | Stavový kód pri úspechu |
|---|---|---|
| `GET` | načítanie dát | _200 OK_ |
| `POST` | vytvorenie nového záznamu | _201 Created_ |
| `PUT` | zmena existujúceho záznamu | _200 OK_ |
| `DELETE` | zmazanie záznamu | _204 No Content_ |

Pri chybe API vráti stavový kód 4xx: _400 Bad Request_ (neplatná požiadavka, napr. poškodený JSON), _401 Unauthorized_ (používateľ nie je
prihlásený), _403 Forbidden_ (nemá oprávnenie), _404 Not Found_ (záznam neexistuje), _405 Method Not Allowed_ (nesprávna HTTP metóda) alebo
_422 Unprocessable Entity_ (dáta nesplnili validáciu). Kódy 5xx znamenajú chybu na strane servera a klient ich nemôže opraviť zmenou
požiadavky.

### Čo adresy Vaííčka nedokážu

Vaííčko smeruje požiadavky podľa parametrov `?c=...&a=...` – každá akcia má __vlastnú adresu__. „Čisté“ REST adresy, pri ktorých má
jeden zdroj __jednu adresu__ a operáciu určuje len HTTP metóda, s ním vytvoriť nemôžete:

| „Čisté“ REST API | API vo Vaííčku |
|---|---|
| `GET /posts` | `GET ?c=postApi` |
| `GET /posts/5` | `GET ?c=postApi&a=detail&id=5` |
| `POST /posts` | `POST ?c=postApi&a=create` |
| `PUT /posts/5` | `PUT ?c=postApi&a=update&id=5` |
| `DELETE /posts/5` | `DELETE ?c=postApi&a=delete&id=5` |

Framework nemá smerovanie podľa cesty v URL ani podľa HTTP metódy – jedna adresa (napr. `?c=postApi&a=item&id=5`) nemôže pri _GET_ spustiť
inú akciu ako pri _DELETE_. Ak by ste to naozaj potrebovali, museli by ste HTTP metódu rozlíšiť v jednej akcii
(`$request->server('REQUEST_METHOD')`), čo kód zneprehľadní. Odporúčame preto kompromis z pravého stĺpca: __jedna akcia pre jednu operáciu__,
s atribútom `#[AllowedMethods(...)]`, ktorý určí správnu HTTP metódu. Pre klienta API sú podstatné správna HTTP metóda a správny stavový
kód – a tie dodržať môžete.

Údaje poslané metódami `PUT` a `DELETE` PHP nespracuje do metódy `post()`, preto ich klient posiela ako JSON a vy ich prečítate metódou
`$request->json()`. Parametre z URL adresy (napr. `id`) prečítate metódou `getInt()` pri všetkých HTTP metódach.

## Príklad API

Kontrolér `PostApiController` (adresy `?c=postApi&a=...`) poskytuje operácie s modelom `Post`. Celá komunikácia pri vytvorení nového
príspevku vyzerá takto:

```mermaid
sequenceDiagram
    participant J as JavaScript v prehliadači
    participant S as PostApiController
    participant DB as Databáza
    J->>S: POST ?c=postApi&a=create, Content-Type: application/json, X-CSRF-Token, {"title": "Ahoj", "text": "..."}
    S->>DB: po kontrole prihlásenia, metódy, CSRF tokenu a dát: INSERT INTO posts ...
    DB-->>S: nové id
    S-->>J: 201 Created, {"id": 3, "title": "Ahoj", ...}
```

```php
<?php

namespace App\Controllers;

use App\Models\Post;
use Framework\Core\BaseController;
use Framework\Http\AllowedMethods;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Responses\EmptyResponse;
use Framework\Http\Responses\Response;
use Framework\Support\Validator;

class PostApiController extends BaseController
{
    // čítať príspevky smie každý, ostatné akcie len prihlásený používateľ (vlastníka kontrolujú akcie)
    public function authorize(Request $request, string $action): bool
    {
        return in_array($action, ['index', 'detail'], true) || $this->user->isLoggedIn();
    }

    // GET ?c=postApi – zoznam príspevkov
    #[AllowedMethods('GET')]
    public function index(Request $request): Response
    {
        $posts = Post::getAll(orderBy: '`createdAt` DESC');
        return $this->json(array_map(fn(Post $post) => $this->postData($post), $posts));
    }

    // GET ?c=postApi&a=detail&id=5 – jeden príspevok
    #[AllowedMethods('GET')]
    public function detail(Request $request): Response
    {
        $post = Post::getOneOrFail($request->getInt('id', min: 1));      // neexistuje → 404
        return $this->json($this->postData($post));
    }

    // POST ?c=postApi&a=create, telo: {"title": "...", "text": "..."}
    #[AllowedMethods('POST')]
    public function create(Request $request): Response
    {
        $data = $this->readPostJson($request);
        $validator = $this->postValidator($data);
        if ($validator->fails()) {
            return $this->json(['errors' => $validator->errors()])->setStatusCode(422);
        }
        $post = new Post();
        $post->setTitle($data['title']);
        $post->setText($data['text']);
        $post->setUserId($this->user->getId());   // autor je prihlásený používateľ, nikdy hodnota od klienta
        $post->save();
        return $this->json($this->postData($post))->setStatusCode(201);
    }

    // PUT ?c=postApi&a=update&id=5, telo: {"title": "...", "text": "..."}
    #[AllowedMethods('PUT')]
    public function update(Request $request): Response
    {
        $post = Post::getOneOrFail($request->getInt('id', min: 1));
        $this->abortUnless($post->getUserId() === $this->user->getId());   // cudzí → 403
        $data = $this->readPostJson($request);
        $validator = $this->postValidator($data);
        if ($validator->fails()) {
            return $this->json(['errors' => $validator->errors()])->setStatusCode(422);
        }
        $post->setTitle($data['title']);
        $post->setText($data['text']);
        $post->save();
        return $this->json($this->postData($post));
    }

    // DELETE ?c=postApi&a=delete&id=5
    #[AllowedMethods('DELETE')]
    public function delete(Request $request): Response
    {
        $post = Post::getOneOrFail($request->getInt('id', min: 1));
        $this->abortUnless($post->getUserId() === $this->user->getId());
        $post->delete();
        return new EmptyResponse();
    }

    // údaje príspevku, ktoré dostane klient – nová vlastnosť modelu sa do API nedostane, kým ju sem nedoplníte
    private function postData(Post $post): array
    {
        return [
            'id' => $post->getId(),
            'title' => $post->getTitle(),
            'text' => $post->getText(),
            'userId' => $post->getUserId(),
            'createdAt' => $post->getCreatedAt(),
        ];
    }

    // najskôr typ: telo musí byť JSON objekt s textami title a text, inak je požiadavka chybná (400)
    private function readPostJson(Request $request): array
    {
        try {
            $data = $request->json();
        } catch (\JsonException $e) {
            throw new HttpException(400, 'Invalid JSON.');
        }
        if (!is_object($data) || !is_string($data->title ?? null) || !is_string($data->text ?? null)) {
            throw new HttpException(400, 'Expected a JSON object with the strings "title" and "text".');
        }
        return ['title' => $data->title, 'text' => $data->text];
    }

    // potom formát a rozsah: rovnaké pravidlá ako vo formulári, chyby klient opraví (422)
    private function postValidator(array $data): Validator
    {
        $validator = new Validator($data, ['title' => 'Nadpis', 'text' => 'Text']);
        return $validator->required('title')->maxLength('title', 100)
                         ->required('text')->maxLength('text', 5000);
    }
}
```

Všimnite si, ako je kód štruktúrovaný:

- Každá akcia je krátka a čitateľná. Povolenú HTTP metódu určuje atribút `#[AllowedMethods(...)]` nad akciou – nezabudnite na riadok
  `use Framework\Http\AllowedMethods;`, bez neho framework skončí chybou. Pri inej metóde framework vráti _405_.
- Neexistujúci príspevok, cudzí príspevok aj neplatné `id` sa riešia rovnako ako v bežných akciách (`getOneOrFail()`, `abortUnless()`,
  `getInt()`), framework z nich vytvorí JSON odpoveď so správnym stavovým kódom. Poradie je dôležité: najskôr _401_ (nie je prihlásený,
  rieši `authorize()`), potom _404_ (príspevok neexistuje) a až potom _403_ (príspevok patrí niekomu inému).
- Chyby validácie sa vracajú ako JSON s chybami pri jednotlivých poliach (`{"errors": {"title": ["Pole „Nadpis“ je povinné."]}}`) a kódom
  _422_, takže JavaScript ich môže zobraziť pri poliach formulára.
- Pri vytvorení záznamu sa vráti nový objekt aj s prideleným `id` a kódom _201_, takže klient hneď vie, pod akým identifikátorom bol uložený.
- Autora príspevku (`userId`) nastaví akcia `create` z prihláseného používateľa, nikdy nie z dát od klienta (pozri
  [Bezpečnosť](27-Bezpečnosť.md)).
- Privátne metódy (`postData()`, `readPostJson()`, `postValidator()`) nie je možné zavolať ako akciu z URL adresy.

> __Poznámka:__ Ak metóda `authorize()` vráti `false` pre neprihláseného používateľa, framework pri bežnom otvorení stránky presmeruje na
> prihlasovaciu stránku. Požiadavky z JavaScriptu (`fetch()`, AJAX), požiadavky s hlavičkou `Accept: application/json` či s telom vo formáte
> JSON však rozpozná a namiesto presmerovania vráti chybu _401 Unauthorized_. Klient tak nedostane namiesto dát HTML prihlasovacej stránky
> a môže na chybu sám zareagovať (pozri [JavaScript a AJAX](29-JavaScript-a-AJAX.md)).

## CSRF token a API

Požiadavky, ktoré menia dáta (`POST`, `PUT`, `PATCH`, `DELETE`), musia aj pri API obsahovať platný CSRF token, inak framework akciu nespustí
a vráti chybu _403_ (pozri [Bezpečnosť](27-Bezpečnosť.md#zmena-dát-metódou-get-a-csrf)). Kontrola prebieha až po `authorize()`, takže
neprihlásený používateľ dostane najskôr _401_. JavaScript na stránkach vašej aplikácie posiela token v hlavičke `X-CSRF-Token`, ktorú naplní
funkcia `csrfToken()` zo súboru `public/js/script.js`:

```javascript
fetch('?c=postApi&a=create', {
    method: 'POST',
    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrfToken()},
    body: JSON.stringify({title: 'Ahoj', text: 'Prvý príspevok cez API'})
});
```

Ak akciu nevolá JavaScript z vašich stránok, ale __iná aplikácia__ – typicky _webhook_, ktorým vám platobná brána alebo iná služba oznamuje
udalosť –, token nepozná a nemá ako ho získať. Kontrolu tokenu pre takú akciu vypnete prekrytím metódy `requiresCsrfToken()` v kontroléri:

```php
// akciu webhook volá iná služba, nie stránky tejto aplikácie
public function requiresCsrfToken(string $action): bool
{
    return $action !== 'webhook';
}
```

> __Pozor!__ CSRF token chráni pred tým, aby cudzia stránka zneužila cookie so session prihláseného používateľa. Akcia bez kontroly tokenu
> preto nesmie spoliehať na prihlásenie cez session, ale musí byť zabezpečená inak – napr. tajným kľúčom v hlavičke požiadavky, ktorý
> akcia porovná funkciou `hash_equals()` s kľúčom uloženým v `.env`. Takú akciu treba povoliť aj v `authorize()` (služba nie je prihlásená).
> API, ktoré volá len JavaScript z vašich stránok, nechajte s kontrolou tokenu.

## Testovanie API

API môžete vyskúšať skôr, než napíšete JavaScript, ktorý ho bude volať (všeobecný postup testovania aplikácie opisuje kapitola
[Testovanie aplikácie](34-Testovanie-aplikácie.md)):

- __Požiadavky `GET`__ otvorte priamo v prehliadači, napr. `http://localhost/?c=postApi`. Firefox JSON odpoveď prehľadne naformátuje.
- __Ostatné metódy__ pošlite z konzoly vo vývojárskych nástrojoch (F12) __na stránke vašej aplikácie__. Prehliadač pripojí cookie so session
  (ak ste prihlásení, API vás „pozná“) a funkcia `csrfToken()` zo `script.js` je dostupná aj v konzole. Konzola prehliadačov Chrome
  a Firefox dovoľuje `await` priamo v príkaze:

  ```javascript
  const response = await fetch('?c=postApi&a=create', {
      method: 'POST',
      headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrfToken()},
      body: JSON.stringify({title: 'Test', text: 'Z konzoly'})
  });
  console.log(response.status, await response.json());
  ```

- __Nástroj `curl`__ v termináli posiela požiadavky bez cookie so session, teda ako neprihlásený používateľ. Hodí sa na overenie verejných
  akcií a chybových stavov:

  ```bash
  curl -i -H "Accept: application/json" "http://localhost/?c=postApi&a=detail&id=1"
  curl -i -H "Accept: application/json" "http://localhost/?c=postApi&a=detail&id=999"                  # 404
  curl -i -X DELETE -H "Accept: application/json" "http://localhost/?c=postApi&a=delete&id=1"          # 401
  ```

  Prepínač `-i` zobrazí aj stavový kód a hlavičky odpovede. (Vo Windows PowerShell píšte `curl.exe` namiesto `curl`.)

Ako takéto API volať z JavaScriptu, je opísané v kapitole [JavaScript a AJAX](29-JavaScript-a-AJAX.md).

## Časté chyby

- __Výpis pomocou `echo json_encode(...)`.__ Kontrolér nesmie nič vypisovať priamo, framework by zobrazil chybu 500. Vždy vráťte
  `return $this->json(...)`.
- __Presmerovanie v API akcii.__ Klient očakáva JSON, nie presmerovanie na HTML stránku. Po úspešnej operácii vráťte dáta alebo `EmptyResponse`,
  pri chybe vyhoďte `HttpException` (alebo vráťte JSON s chybami a kódom 422).
- __Chýbajúca hlavička `Accept: application/json`__ na strane klienta. Chyba potom príde ako HTML stránka a pokus o jej spracovanie ako JSON
  v JavaScripte zlyhá s hláškou typu _„Unexpected token '<'“_.
- __Chýbajúca hlavička `X-CSRF-Token`__ pri požiadavkách `POST`, `PUT` a `DELETE`. Framework vráti chybu _403_ s hláškou
  _„Invalid or missing CSRF token...“_.
- __Zabudnutá metóda `authorize()`__ vo verejnom API. Bez nej sú všetky akcie len pre prihlásených a neprihlásený klient dostane _401_.
- __Chýbajúca kontrola vlastníka__ v akciách `update` a `delete` – stačí zmeniť `id` v požiadavke.
- __Čítanie JSON dát metódou `post()`.__ Pri tele vo formáte JSON vráti `null`. Použite `$request->json()`.
- __Model bez `$visible` v JSON.__ `$this->json($model)` skončí chybou _... has no list of properties for JSON_. Pole pre klienta zostavte
  v kontroléri, alebo v modeli vymenujte vlastnosti pre JSON v `$visible`.
- __Stále kód 200.__ Ak API pri chybe vráti kód 200 s textom chyby v tele, klient (napr. kontrola `response.ok` v JavaScripte) chybu
  nespozná. Chyby signalizujte stavovým kódom.

## Zhrnutie

- Web API poskytuje dáta (najčastejšie vo formáte JSON) iným programom, nie hotové stránky ľuďom.
- Odpoveď vo formáte JSON vytvoríte metódou `$this->json($data)`. Údaje pre klienta vyberte sami – zostavte pole len s tým, čo klient potrebuje.
  Model priamo v JSON (`$this->json($post)`) vyžaduje zoznam povolených vlastností `$visible`.
- Dáta vo formáte JSON od klienta prečítate metódou `$request->json()` a vždy ich overte: typ (400), formát a rozsah (422).
- Druh operácie vyjadruje HTTP metóda (`GET`, `POST`, `PUT`, `DELETE`), výsledok stavový kód (`200`, `201`, `204`, `4xx`). Vo Vaííčku má
  každá operácia vlastnú akciu a adresu, správnu HTTP metódu určí `#[AllowedMethods(...)]`.
- Klient s hlavičkou `Accept: application/json` dostane každú chybu vo formáte JSON. Neprihlásený klient API dostane _401_ (nie presmerovanie).
- Požiadavky meniace dáta posielajú hlavičku `X-CSRF-Token`; akcie pre iné služby (webhook) vypnú kontrolu metódou `requiresCsrfToken()`
  a zabezpečia sa inak.

## Otázky a úlohy na precvičenie

1. Vytvorte v kontroléri `HomeController` akciu `time`, ktorá vráti aktuálny dátum a čas servera vo formáte JSON, napr.
   `{"time": "2026-10-26 10:15:00"}`, a otvorte ju v prehliadači.
2. Vytvorte kontrolér `PostApiController` podľa príkladu a otestujte všetky jeho akcie z konzoly prehliadača. Pri každej si v záložke _Network_
   overte stavový kód odpovede.
3. Čo vráti akcia `delete`, ak ju ako prihlásený používateľ otvoríte v prehliadači (metóda `GET`)? A čo ako neprihlásený? Prečo je to tak
   správne?
4. Pošlite na akciu `create` neplatný JSON (napr. `{title: "bez úvodzoviek"}`), objekt bez vlastnosti `text` a prázdny nadpis. Aké stavové
   kódy a aké telá odpovedí dostanete?
5. Pošlite príkazom `curl` požiadavku na neexistujúci príspevok raz s hlavičkou `Accept: application/json` a raz bez nej. Porovnajte odpovede.
6. Vráťte cez API model `User` priamo (`$this->json($user)`). Akú chybu dostanete? Doplňte do modelu `$visible` so zoznamom `id`, `login`
   a `role` a overte, že sa hash hesla do JSON nedostal. Potom do tabuľky aj modelu pridajte vlastnosť `email`. Objaví sa v odpovedi? Prečo
   je zoznam povolených vlastností bezpečnejší ako zoznam zakázaných?
