# Tvorba Web API

Doteraz každá akcia, ktorú ste vytvorili, vracala prehliadaču hotovú HTML stránku, ktorú si používateľ prečítal. Moderné webové aplikácie však
často potrebujú vymieňať so serverom __dáta__, nie celé stránky: JavaScript na stránke si načíta zoznam príspevkov a vykreslí ho sám, mobilná
aplikácia zobrazí rovnaké dáta ako web, alebo iný systém automaticky odošle objednávku. Časť aplikácie, ktorá poskytuje dáta v strojovo
čitateľnej podobe iným programom, sa nazýva __API__ (_Application Programming Interface_) a ak komunikuje cez HTTP, hovoríme o __Web API__.

V tejto kapitole sa dozviete:

- čo je formát JSON a ako ho vo Vaííčku poslať klientovi a prijať od neho,
- aké sú zásady návrhu API v štýle REST (HTTP metódy, stavové kódy),
- ako vo Vaííčku vytvoriť kompletný API kontrolér a ako v ňom riešiť chyby, prihlásenie a CSRF token,
- ako API otestovať bez toho, aby ste museli písať klienta.

Ako takéto API zavolať z JavaScriptu na stránke, sa dozviete v nasledujúcej kapitole [JavaScript a AJAX](29-JavaScript-a-AJAX.md).

## HTML stránka verzus dáta

Rozdiel medzi bežnou akciou a akciou API je len vo formáte odpovede. Celý životný cyklus žiadosti (smerovač, `authorize()`, akcia, odpoveď) je
rovnaký, ako ho poznáte z kapitoly [Architektúra frameworku](04-Architektúra-frameworku.md).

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
    {"id": 1, "text": "Prvý príspevok", "published": true},
    {"id": 2, "text": "Druhý príspevok", "published": false}
]
```

V PHP prevádzajú dáta do a z formátu JSON funkcie `json_encode()` a `json_decode()`. Vo Vaííčku ich väčšinou nebudete volať priamo – použijú ich
metóda `json()` kontroléra a metóda `json()` triedy `Request`.

## Poslanie JSON dát na klienta

Ak má byť odpoveď z nejakej akcie kontroléra vo formáte __JSON__, môžete na jej vytvorenie použiť pripravenú triedu `JsonResponse`, prípadne _helper_
metódu `json()`, ktorá je implementovaná v triede `Framework\Core\BaseController`. Z dát, ktoré metóde pošlete formou parametra, framework s pomocou PHP
funkcie `json_encode()` vytvorí JSON reprezentáciu a túto potom odošle na klienta ako odpoveď s hlavičkou `Content-Type: application/json`. Ak napr.
potrebujete vytvoriť objekt, ktorý chcete poslať ako JSON reprezentáciu, môžete využiť PHP prázdnu generickú triedu `stdClass` a dynamicky definovať
jej atribúty bez nutnosti deklarovania triedy.

```php
$object = new \stdClass();
$object->foo = 'bar';

return $this->json($object);
```

Rovnako dobre poslúži aj asociatívne pole. Pole s textovými kľúčmi sa prevedie na JSON objekt, pole s indexmi 0, 1, 2, ... na JSON pole:

```php
return $this->json(['foo' => 'bar', 'count' => 3]); // {"foo":"bar","count":3}
return $this->json(['a', 'b', 'c']);                // ["a","b","c"]
```

## Ktoré údaje poslať klientovi

Všetko, čo pošlete v JSON odpovedi, si môže ktokoľvek prečítať v záložke _Network_ vývojárskych nástrojov, aj keď to JavaScript na stránke
nezobrazí. Preto __rozhodnite sami, ktoré údaje klient potrebuje__, a pošlite len tie. Najjednoduchšie je zostaviť pole priamo v kontroléri:

```php
$post = Post::getOne(5);

return $this->json([
    'id' => $post->getId(),
    'text' => $post->getText(),
    'userId' => $post->getUserId(),
]); // {"id":5,"text":"Ahoj","userId":2}
```

Takýto zápis je bezpečný aj do budúcnosti: keď do modelu neskôr pridáte nový atribút (napr. e-mail, dátum narodenia alebo internú poznámku),
do API sa nedostane, kým ho do poľa sami nedoplníte. Ak rovnaké pole potrebujete vo viacerých akciách, zostavte ho v súkromnej metóde
kontroléra (pozri `postData()` v príklade nižšie).

### Automatický prevod modelu do JSON

Každá trieda modelu, ktorá dedí z framework triedy `Model`, implementuje rozhranie `JsonSerializable` (jeho jedinú metódu `jsonSerialize()`). Ak PHP
funkcii `json_encode()` pošlete ako parameter inštanciu modelu (alebo pole inštancií modelu), táto metóda sa zavolá. Model tak môžete poslať
aj priamo, napr. `return $this->json($post);`. Do JSON sa vtedy dostanú __všetky__ atribúty označené `protected` alebo `public` (okrem
interných atribútov frameworku `$_dbId` a `$_resultSet`) s dvomi výnimkami:

- atribúty, ktorých názov obsahuje `password`, `heslo`, `pwd`, `token`, `secret`, `hash` alebo `apiKey` (bez ohľadu na veľkosť písmen, úplný zoznam je v konštante
  `Model::SENSITIVE_NAME_PATTERN`), framework vynechá vždy,
- ďalšie atribúty môžete vynechať ich vymenovaním v statickom atribúte `$hidden`.

```php
class User extends Model implements IIdentity
{
    protected static ?array $hidden = ['email', 'note'];   // do JSON sa nedostanú (ani password, ten sa skrýva vždy)

    // ... atribúty a metódy z kapitoly Autentifikácia ...
}
```

> __Pozor!__ Skrývanie podľa názvu je len poistka. Atribút s citlivými údajmi, ktorého názov nič nenaznačuje (`email`, `birthDate`, `note`),
> sa do JSON dostane, ak ho do `$hidden` nedoplníte. Na to sa ľahko zabudne práve vtedy, keď atribút pridávate do modelu neskôr.

Bezpečnejšie je preto opačné riešenie – vymenovať atribúty, ktoré sa do JSON __dostať smú__, v statickom atribúte `$visible`. Ostatné, aj
neskôr pridané, sa do JSON nedostanú:

```php
class User extends Model implements IIdentity
{
    protected static ?array $visible = ['id', 'login', 'role'];   // do JSON len tieto atribúty

    // ... atribúty a metódy z kapitoly Autentifikácia ...
}
```

Atribúty z `$visible` sa do JSON dostanú vždy, aj keby ich názov obsahoval napr. `token` – uvádzate ich vedome. Ak JSON potrebujete upraviť
ešte viac (napr. atribúty premenovať alebo doplniť vypočítané hodnoty), implementujte v modeli vlastnú metódu `jsonSerialize()`, ktorá
vráti pole zostavené rovnako ako v príklade na začiatku tejto časti.

## Prijatie JSON dát z klienta

Ak klient (napr. skript v jazyku JavaScript) pošle dáta vo formáte JSON, framework ich dokáže spracovať zavolaním metódy `json()` z triedy
`Request`. Metóda vytvorí z dát (pomocou funkcie `json_decode()`) príslušné dátové štruktúry v jazyku PHP, s ktorými môžete potom pracovať. JSON objekty
sa prevedú na objekty triedy `stdClass` (nie na asociatívne polia). Ak dáta nie sú platný JSON, metóda vyhodí výnimku `JsonException`.

```php
$data = $request->json();
$name = $data->name;
```

Či klient poslal dáta vo formáte JSON, zistíte metódou `$request->isJson()`. Kontroluje hlavičku `Content-Type`, pričom ignoruje jej
parametre, takže uspeje aj s hodnotou `application/json; charset=utf-8`.

> __Poznámka:__ JSON dáta musí klient poslať v tele žiadosti, napr. metódou `JSON.stringify(data)`.

Prečo nestačí metóda `post()`? PHP automaticky spracuje do poľa `$_POST` (a teda do metódy `post()`) len telo vo formáte bežného HTML
formulára (`application/x-www-form-urlencoded` alebo `multipart/form-data`). Telo vo formáte JSON nechá nespracované a framework ho preto číta
priamo zo vstupu (`php://input`).

> __Pozor!__ Dáta z JSON tela žiadosti sú rovnako nedôveryhodné ako dáta z formulára. Celé telo nemusí byť objekt (napr. `5` alebo `[]`),
> atribút, ktorý očakávate, nemusí existovať (`$data->text` potom vyvolá varovanie, ktoré framework zmení na chybu 500), alebo môže mať iný
> typ (číslo, pole, objekt). Pretypovanie `(string)` to nevyrieši – pole by skončilo chybou 500 a číslo `5` by sa ticho stalo textom `"5"`.
> Najskôr overte __typ__ (`is_object()`, `is_string()`, `is_int()`), potom __formát a rozsah__ a pri chybe vráťte stavový kód 400 alebo 422,
> ako v metóde `fillFromJson()` v príklade nižšie.

## Chyby vo Web API

Ak klient v žiadosti uvedie v hlavičke `Accept` typ `application/json` (samotný, alebo v zozname, napr. `Accept: application/json, text/plain`),
framework mu v prípade chyby (napr. `throw new HttpException(404)`) nevráti HTML stránku,
ale JSON objekt s atribútmi `code` a `status` (a pri povolenom zobrazovaní detailov aj `stack`). HTTP stavový kód odpovede zodpovedá kódu chyby.
Viac v článku [Ošetrovanie chýb](23-Ošetrovanie-chýb.md).

Napríklad pri `throw new HttpException(422, 'Text must have 1 to 1000 characters')` dostane klient odpoveď so stavovým kódom 422 a telom:

```json
{"code": 422, "status": "Text must have 1 to 1000 characters"}
```

> __Poznámka:__ Prehliadač pri bežnom otvorení stránky posiela hlavičku `Accept` so zoznamom typov (napr. `text/html,...,*/*;q=0.8`), v ktorom
> `application/json` nie je. Zástupný znak `*/*` sa za požiadavku na JSON nepovažuje, takže pri bežnej návšteve stránky sa chyba zobrazí ako HTML.

> __Poznámka:__ Ak akcia nemá vrátiť žiadne dáta (napr. po úspešnom zmazaní), môže vrátiť `new EmptyResponse()` (trieda
> `Framework\Http\Responses\EmptyResponse`), ktorá pošle prázdnu odpoveď so stavovým kódom _204 - No Content_. Stavový kód ľubovoľnej odpovede
> je možné zmeniť metódou `setStatusCode()`, napr. `return $this->json($this->postData($post))->setStatusCode(201);`.

## Návrh API

Ak má byť API zrozumiteľné pre ostatných vývojárov (aj pre vás o pol roka), oplatí sa dodržiavať zaužívané konvencie. Najrozšírenejší je štýl
__REST__ (_Representational State Transfer_). Jeho hlavné myšlienky sú:

- API pracuje so __zdrojmi__ (angl. _resources_), napr. príspevky, používatelia, objednávky. Každý zdroj má svoju adresu.
- Druh operácie neurčuje názov v adrese, ale __HTTP metóda__ žiadosti.
- Výsledok operácie vyjadruje __stavový kód__ odpovede.
- Server si medzi žiadosťami nepamätá stav klienta – každá žiadosť obsahuje všetko potrebné (výnimkou je prihlásenie cez session, ktoré je
  v jednoduchých aplikáciách bežným kompromisom).

Pri návrhu API je zvykom, že druh operácie určuje __HTTP metóda__ žiadosti a výsledok operácie __stavový kód__ odpovede:

| HTTP metóda | Operácia | Stavový kód pri úspechu |
|---|---|---|
| `GET` | načítanie dát | _200 OK_ |
| `POST` | vytvorenie nového záznamu | _201 Created_ |
| `PUT` | zmena existujúceho záznamu | _200 OK_ |
| `DELETE` | zmazanie záznamu | _204 No Content_ |

Pri chybe API vráti stavový kód 4xx: _400 Bad Request_ (neplatné dáta, napr. poškodený JSON), _401 Unauthorized_ (používateľ nie je prihlásený),
_403 Forbidden_ (nemá oprávnenie), _404 Not Found_ (záznam neexistuje), _405 Method Not Allowed_ (nesprávna HTTP metóda) alebo
_422 Unprocessable Entity_ (dáta nesplnili validáciu). Kódy 5xx znamenajú chybu na strane servera (napr. výnimka v kóde) a klient ich
nemôže opraviť zmenou žiadosti.

HTTP metódu žiadosti zistíte volaním `$request->server('REQUEST_METHOD')`. Údaje poslané metódami `PUT` a `DELETE` PHP nespracuje do metódy `post()`,
preto ich klient musí poslať ako JSON a vy ich prečítate metódou `$request->json()`. Parametre z URL adresy (napr. `id`) sú dostupné metódou
`$request->get()` pri všetkých HTTP metódach.

> __Poznámka:__ V „čistom“ REST API by adresy vyzerali napr. `GET /posts/5` alebo `DELETE /posts/5`. Vaííčko používa adresy s parametrami
> `?c=...&a=...`, preto je v nich aj názov akcie (`?c=postApi&a=delete&id=5`). Princíp – správna HTTP metóda a správny stavový kód – však
> dodržať môžete aj tak a práve to je pre klienta API podstatné.

## Príklad API

Kontrolér `PostApiController` (URL adresy `?c=postApi&a=...`) poskytuje operácie s modelom `Post`. Celá komunikácia pri vytvorení nového
príspevku vyzerá takto:

```mermaid
sequenceDiagram
    participant J as JavaScript v prehliadači
    participant S as PostApiController
    participant DB as Databáza
    J->>S: POST ?c=postApi&a=create, Content-Type: application/json, X-CSRF-Token, {"text": "Ahoj"}
    S->>DB: po kontrole prihlásenia, CSRF tokenu, metódy a dát: INSERT INTO posts ...
    DB-->>S: nové id
    S-->>J: 201 Created, {"id": 3, "text": "Ahoj"}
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

class PostApiController extends BaseController
{
    // čítať príspevky smie každý, ostatné akcie len prihlásený používateľ
    public function authorize(Request $request, string $action): bool
    {
        return in_array($action, ['index', 'detail'], true) || $this->user->isLoggedIn();
    }

    // GET ?c=postApi – zoznam príspevkov
    #[AllowedMethods('GET')]
    public function index(Request $request): Response
    {
        return $this->json(array_map(fn(Post $post) => $this->postData($post), Post::getAll()));
    }

    // GET ?c=postApi&a=detail&id=5 – jeden príspevok
    #[AllowedMethods('GET')]
    public function detail(Request $request): Response
    {
        return $this->json($this->postData($this->getPostOr404($request)));
    }

    // POST ?c=postApi&a=create, telo: {"text": "..."}
    #[AllowedMethods('POST')]
    public function create(Request $request): Response
    {
        $post = new Post();
        $this->fillFromJson($post, $request);
        $post->setUserId($this->user->getId()); // vlastník je prihlásený používateľ
        $post->save();
        return $this->json($this->postData($post))->setStatusCode(201);
    }

    // PUT ?c=postApi&a=update&id=5, telo: {"text": "..."}
    #[AllowedMethods('PUT')]
    public function update(Request $request): Response
    {
        $post = $this->getPostOr404($request);
        $this->requireOwner($post);
        $this->fillFromJson($post, $request);
        $post->save();
        return $this->json($this->postData($post));
    }

    // DELETE ?c=postApi&a=delete&id=5
    #[AllowedMethods('DELETE')]
    public function delete(Request $request): Response
    {
        $post = $this->getPostOr404($request);
        $this->requireOwner($post);
        $post->delete();
        return new EmptyResponse();
    }

    // údaje príspevku, ktoré dostane klient – nový atribút modelu sa do API nedostane, kým ho sem nedoplníte
    private function postData(Post $post): array
    {
        return [
            'id' => $post->getId(),
            'text' => $post->getText(),
            'userId' => $post->getUserId(),
        ];
    }

    private function requireOwner(Post $post): void
    {
        // upravovať a mazať môže len vlastník príspevku (pozri kapitolu Autorizácia)
        if ($post->getUserId() !== $this->user->getId()) {
            throw new HttpException(403);
        }
    }

    private function getPostOr404(Request $request): Post
    {
        // getInt(): len celé číslo od 1, inak chyba 400 (nie pretypovanie, ktoré by z "5abc" urobilo 5)
        $post = Post::getOne($request->getInt('id', min: 1));
        if ($post === null) {
            throw new HttpException(404);
        }
        return $post;
    }

    private function fillFromJson(Post $post, Request $request): void
    {
        try {
            $data = $request->json();
        } catch (\JsonException $e) {
            throw new HttpException(400, 'Invalid JSON');
        }
        // najskôr typ: telo musí byť objekt a text reťazec, inak je žiadosť chybná (400)
        if (!is_object($data) || !is_string($data->text ?? null)) {
            throw new HttpException(400, 'Expected a JSON object with the string "text"');
        }
        // potom formát a rozsah: neplatnú hodnotu klient opraví (422)
        $text = trim($data->text);
        if ($text === '' || mb_strlen($text) > 1000) {
            throw new HttpException(422, 'Text must have 1 to 1000 characters');
        }
        $post->setText($text);
    }
}
```

Všimnite si, ako je kód štruktúrovaný:

- Každá akcia je krátka a čitateľná. Povolenú HTTP metódu určuje atribút `#[AllowedMethods(...)]` nad akciou (pri inej metóde framework vráti
  _405_, pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md#obmedzenie-http-metódy-akcie)), opakujúce sa kontroly sú v privátnych
  metódach (`requireOwner()`, `getPostOr404()`). Privátne metódy nie je možné zavolať ako akciu z URL adresy.
- Chyby sa neriešia vracaním odpovede, ale __vyhodením výnimky__ `HttpException`. Vykonávanie akcie sa okamžite preruší a framework z výnimky
  vytvorí JSON odpoveď so správnym stavovým kódom. Kód akcie sa tak nemusí zaoberať chybovými vetvami.
- Pri vytvorení záznamu sa vráti nový objekt aj s pridelením `id` a kódom _201_, takže klient hneď vie, pod akým identifikátorom bol záznam uložený.
- V metóde `fillFromJson()` sa nastavuje len atribút `text`. Vlastníka príspevku (`userId`) nastaví akcia `create` z prihláseného
  používateľa, nikdy nie z dát od klienta, inak by mohol ktokoľvek vytvoriť príspevok v mene iného používateľa (pozri
  [Bezpečnosť](27-Bezpečnosť.md)).

- Metóda `authorize()` povoľuje bez prihlásenia len čítanie (`index`, `detail`). Keby ste ju vynechali, predvolená implementácia v `BaseController`
  by povolila všetky akcie len prihláseným používateľom – aj zoznam príspevkov (pozri [Autorizácia](26-Autorizácia.md)).

> __Poznámka:__ Ak metóda `authorize()` vráti `false` pre neprihláseného používateľa, framework ho pri bežnom otvorení stránky presmeruje na
> prihlasovaciu stránku. Žiadosti z JavaScriptu (`fetch()`, AJAX) alebo žiadosti s hlavičkou `Accept: application/json` či s telom vo formáte JSON
> však framework rozpozná a namiesto presmerovania vráti chybu _401 - Unauthorized_ (pri hlavičke `Accept: application/json` vo formáte JSON).
> Klient tak nedostane namiesto dát HTML prihlasovacej stránky a môže na chybu sám zareagovať (pozri [JavaScript a AJAX](29-JavaScript-a-AJAX.md)).

> __Poznámka:__ Kontrola vlastníka záznamu (pozri [Autorizácia](26-Autorizácia.md)) platí pre API rovnako ako pre bežné akcie. Akcie `update`
> a `delete` preto po načítaní príspevku zavolajú `requireOwner()`, ktorá porovná `userId` príspevku s identifikátorom prihláseného
> používateľa a pri cudzom príspevku vyhodí `HttpException(403)`. Poradie kontrol je dôležité: najskôr _401_ (nie je prihlásený, rieši
> `authorize()`), potom _404_ (príspevok neexistuje) a až potom _403_ (príspevok patrí niekomu inému). Bez tejto kontroly by stačilo v požiadavke zmeniť
> `id` a upraviť alebo zmazať ľubovoľný cudzí príspevok.

## CSRF token a API

Žiadosti, ktoré menia dáta (`POST`, `PUT`, `PATCH`, `DELETE`), musia aj pri API obsahovať platný CSRF token, inak framework akciu nespustí
a vráti chybu _403_ (pozri [Bezpečnosť](27-Bezpečnosť.md#zmena-dát-metódou-get-a-csrf)). Kontrola prebieha až po `authorize()`, takže
neprihlásený používateľ dostane najskôr _401_. JavaScript na stránkach vašej aplikácie posiela token v hlavičke `X-CSRF-Token`, ktorú naplní
funkcia `csrfToken()` zo súboru `public/js/script.js`:

```javascript
fetch('?c=postApi&a=create', {
    method: 'POST',
    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrfToken()},
    body: JSON.stringify({text: 'Ahoj'})
});
```

Ak API nevolá JavaScript z vašich stránok, ale __iná aplikácia__ (mobilná aplikácia, iný server, _webhook_), token nepozná a nemá ako ho získať.
Pre takéto akcie môžete kontrolu tokenu vypnúť prekrytím metódy `requiresCsrfToken()` v kontroléri:

```php
// akcie tohto kontroléra volajú iné aplikácie, nie stránky tejto aplikácie
public function requiresCsrfToken(string $action): bool
{
    return false;
}
```

> __Pozor!__ CSRF token chráni pred tým, aby cudzia stránka zneužila cookie so session prihláseného používateľa. Ak kontrolu tokenu vypnete,
> takéto akcie nesmú spoliehať na prihlásenie cez session (cookie), ale musia byť zabezpečené inak – napr. tajným kľúčom (API kľúčom)
> v hlavičke žiadosti, ktorý akcia overí. API, ktoré volá len JavaScript z vašich stránok, nechajte s kontrolou tokenu.

## Testovanie API

API môžete vyskúšať skôr, než napíšete JavaScript, ktorý ho bude volať:

- __Žiadosti `GET`__ otvorte priamo v prehliadači, napr. `http://localhost/?c=postApi`. Firefox JSON odpoveď prehľadne naformátuje.
- __Ostatné metódy__ môžete poslať z konzoly vo vývojárskych nástrojoch (F12) na stránke vašej aplikácie. Prehliadač automaticky pripojí aj cookie
  so session, takže ak ste prihlásení, API vás „pozná“. Funkcia `csrfToken()` je na stránkach aplikácie dostupná aj v konzole:

  ```javascript
  await (await fetch('?c=postApi&a=create', {
      method: 'POST',
      headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-Token': csrfToken()},
      body: JSON.stringify({text: 'Test z konzoly'})
  })).json();
  ```

- __Nástroj `curl`__ v termináli (bez cookie so session, teda ako neprihlásený používateľ):

  ```bash
  curl -i -H "Accept: application/json" "http://localhost/?c=postApi&a=detail&id=1"
  curl -i -X DELETE -H "Accept: application/json" "http://localhost/?c=postApi&a=delete&id=1"   # očakávaná odpoveď 401
  ```

  Prepínač `-i` zobrazí aj stavový kód a hlavičky odpovede.

Ako takéto API volať z JavaScriptu, je popísané v článku [JavaScript a AJAX](29-JavaScript-a-AJAX.md).

## Časté chyby

- __Výpis pomocou `echo json_encode(...)`.__ Kontrolér nesmie nič vypisovať priamo, framework by zobrazil chybu. Vždy vráťte
  `return $this->json(...)`.
- __Presmerovanie v API akcii.__ Klient očakáva JSON, nie presmerovanie na HTML stránku. Po úspešnej operácii vráťte dáta alebo `EmptyResponse`,
  pri chybe vyhoďte `HttpException`.
- __Chýbajúca hlavička `Accept: application/json`__ na strane klienta. Chyba potom príde ako HTML stránka a pokus o jej spracovanie ako JSON
  v JavaScripte zlyhá s hláškou typu _„Unexpected token '<'“_.
- __Chýbajúca hlavička `X-CSRF-Token`__ pri žiadostiach `POST`, `PUT` a `DELETE`. Framework vráti chybu _403_ s hláškou
  _„Invalid or missing CSRF token...“_.
- __Zabudnutá metóda `authorize()`__ vo verejnom API. Bez nej sú všetky akcie len pre prihlásených a neprihlásený klient dostane _401_.
- __Čítanie JSON dát metódou `post()`.__ Pri tele vo formáte JSON vráti `null`. Použite `$request->json()`.
- __Únik citlivých údajov.__ Model poslaný priamo metódou `json($model)` obsahuje všetky `protected` atribúty okrem tých, ktorých názov
  obsahuje `password`, `heslo`, `pwd`, `token`, `secret`, `hash` alebo `apiKey`. E-mail, dátum narodenia či interná poznámka sa do odpovede dostanú. Pole pre klienta
  zostavte sami, alebo v modeli uveďte `$visible`.
- __Stále kód 200.__ Ak API pri chybe vráti kód 200 s textom chyby v tele, klient (napr. kontrola `response.ok` v JavaScripte) chybu
  nespozná. Chyby signalizujte stavovým kódom.

## Zhrnutie

- Web API poskytuje dáta (najčastejšie vo formáte JSON) iným programom, nie hotové stránky ľuďom.
- Odpoveď vo formáte JSON vytvoríte metódou `$this->json($data)`. Údaje pre klienta vyberte sami – zostavte pole len s tým, čo klient potrebuje.
- Dáta vo formáte JSON od klienta prečítate metódou `$request->json()` a vždy ich overte.
- Druh operácie vyjadruje HTTP metóda (`GET`, `POST`, `PUT`, `DELETE`), výsledok stavový kód (`200`, `201`, `204`, `4xx`).
- Chyby vyhadzujte ako `HttpException` – klient s hlavičkou `Accept: application/json` ich dostane vo formáte JSON.
- Neprihlásený klient API dostane _401_ (nie presmerovanie). Žiadosti meniace dáta posielajú hlavičku `X-CSRF-Token`; API pre iné aplikácie
  vypne kontrolu metódou `requiresCsrfToken()` a zabezpečí sa inak.

## Otázky a úlohy na precvičenie

1. Vytvorte akciu, ktorá vráti aktuálny dátum a čas servera vo formáte JSON, napr. `{"time": "2026-10-26 10:15:00"}`, a otvorte ju v prehliadači.
2. Vytvorte kontrolér `PostApiController` podľa príkladu a otestujte všetky jeho akcie z konzoly prehliadača. Pri každej si v záložke _Network_
   overte stavový kód odpovede.
3. Čo vráti akcia `delete`, ak ju ako prihlásený používateľ zavoláte metódou `GET` (napr. otvorením adresy v prehliadači)? A čo ako neprihlásený? Prečo je to tak správne?
4. Upravte metódu `requireOwner()` tak, aby príspevok mohol upraviť alebo zmazať aj používateľ s rolou `admin` (pozri
   [Autorizácia](26-Autorizácia.md)). Overte, že bežný používateľ pri cudzom príspevku stále dostane chybu _403_.
5. Pošlite na akciu `create` neplatný JSON (napr. `{text: "bez úvodzoviek"}`) a prázdny text. Aké stavové kódy dostanete?
6. Vráťte cez API model `User` priamo (`$this->json($user)`) a overte, že sa hash hesla do JSON nedostal. Potom do tabuľky aj modelu
   pridajte atribút `email` a pozrite sa, či sa v odpovedi objaví. Ako mu zabránite pomocou `$hidden`, `$visible` a pomocou poľa
   zostaveného v kontroléri? Ktorý spôsob ochráni aj atribúty pridané v budúcnosti?
