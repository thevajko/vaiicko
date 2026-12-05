# Spracovanie formulárov

Formuláre sú hlavným spôsobom, ako používateľ do aplikácie zadáva dáta. Táto kapitola je __referenciou__ pre prácu s formulármi vo Vaííčku:
ako prehliadač formulár odosiela, ako ho akcia prečíta, skontroluje a uloží, ako sa chrániť pred útokom CSRF a ako spracovať rôzne prvky
formulára. Postup krok za krokom, v ktorom vytvoríte celú správu príspevkov (zoznam, pridanie, úprava, zmazanie – tzv. _CRUD_) od tabuľky až
po hotové stránky, nájdete v kapitole [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md). Táto kapitola používa ten istý
kontrolér a ten istý formulár a vysvetľuje ich do hĺbky.

V tejto kapitole sa dozviete:

- ako prehliadač odosiela údaje z formulára a kedy použiť metódu GET a kedy POST,
- prečo sa po úspešnom uložení presmerúva (Post/Redirect/Get) a ako zobraziť flash správu,
- prečo musí mať každá akcia, ktorá mení dáta, atribút `#[AllowedMethods('POST')]` a čo sa stane, keď zabudnete na riadok `use`,
- ako funguje CSRF token a kedy dostane používateľ chybu 403,
- ako údaje skontrolovať triedou `Validator` a zobraziť chyby pri jednotlivých poliach bez straty zadaných údajov,
- ako nastaviť model z formulára metódou `fill()`,
- ako spracovať zaškrtávacie pole, výber zo zoznamu, prepínače, dátum a číslo.

## Ako prehliadač odosiela formulár

Prehliadač zoberie všetky prvky formulára, ktoré majú __atribút `name`__, a z ich názvov a hodnôt zostaví dvojice `názov=hodnota`. Kam a ako
ich pošle, určujú atribúty značky `<form>`:

- `action` – URL adresa, na ktorú sa údaje pošlú (adresa akcie kontroléra, vytvorte ju metódou `$link->url()`),
- `method` – HTTP metóda, `get` alebo `post`.

Požiadavka po odoslaní formulára s príspevkom vyzerá zjednodušene takto:

```http
POST /?c=post&a=save HTTP/1.1
Host: localhost
Content-Type: application/x-www-form-urlencoded

_token=3f9c...e1&id=&title=Prv%C3%BD+pr%C3%ADspevok&text=Ahoj&published=1
```

Hodnoty sú zakódované (medzera je `+`, znaky s diakritikou sú zapísané ako `%C3%BD` a pod.), dekódovanie za vás urobí PHP. Parametre `c` a `a`
sú aj pri metóde POST v URL adrese, smerovač ich preto nájde rovnako ako pri obyčajnom odkaze. Parameter `_token` je CSRF token
(pozri [CSRF token vo formulári](#csrf-token-vo-formulári)).

### GET, alebo POST

| | GET | POST |
|---|---|---|
| Kde sú údaje | v URL adrese (`?c=post&a=search&q=vaiicko`) | v tele požiadavky, v URL adrese ich nevidno |
| Záložka, odkaz, história | výsledok sa dá uložiť ako záložku a poslať odkazom | nie, údaje sa nezachovajú |
| Opakovanie (F5, Späť) | prehliadač ju zopakuje bez opýtania | prehliadač sa opýta, či má údaje poslať znova |
| CSRF token | framework ho __nekontroluje__ | framework ho kontroluje |
| Použitie | vyhľadávanie, filtrovanie, stránkovanie – formulár, ktorý __nič nemení__ | uloženie, úprava, zmazanie, prihlásenie, odhlásenie – všetko, čo __mení dáta__ |

Pravidlo je jednoduché: __čo mení dáta, ide metódou POST__. Prečo je to také dôležité, vysvetľuje časť
[Obmedzenie HTTP metódy akcie](#obmedzenie-http-metódy-akcie).

### Čítanie údajov v akcii

Údaje z formulára čítate z objektu `Request`, ktorý dostane každá akcia ako parameter:

- jednotlivé polia metódami `$request->postString('title')` (text, ak pole chýba, tak `''`) a `$request->postInt('id', min: 1)` (celé číslo,
  ak pole chýba alebo je prázdne, tak `null`). Ak hodnota nemá správny typ (napr. pole namiesto textu alebo `abc` namiesto čísla), skončí
  požiadavka chybou __400__ – bežný formulár takú hodnotu poslať nemôže,
- celý formulár naraz metódou `$request->post()` bez parametra – pole všetkých odoslaných hodnôt, ktoré odovzdáte triede `Validator` a metóde
  `fill()` modelu (pozri nižšie).

Prehľad všetkých metód triedy `Request` je v kapitole [Prehľad API frameworku](30-Prehľad-tried-Request-a-Response.md).

> __Pozor!__ Všetky hodnoty z formulára sú __reťazce__, aj keď používateľ písal do poľa číslo. Prázdne textové pole pošle prázdny reťazec `''`,
> nie `null`. Pretypovanie `(int)` na kontrolu nestačí: `"5abc"` zmení na `5` a pole na `1`.

## Kontrolér

Toto je vzorový kontrolér `App/Controllers/PostController.php` pre správu príspevkov. Pracuje s tabuľkou `posts` a modelom `App\Models\Post`
(vlastnosti `id`, `userId`, `title`, `text`, `published`, `createdAt`, pozri [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md)).
Ako ho vytvoriť krok za krokom, ukazuje kapitola [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md).

```php
<?php

namespace App\Controllers;

use App\Models\Post;
use Framework\Core\BaseController;
use Framework\Http\AllowedMethods;
use Framework\Http\Request;
use Framework\Http\Responses\Response;
use Framework\Support\Validator;

class PostController extends BaseController
{
    // zoznam vidí každý, ostatné akcie len prihlásený používateľ (vlastníka kontrolujú akcie)
    public function authorize(Request $request, string $action): bool
    {
        return $action === 'index' || $this->user->isLoggedIn();
    }

    public function index(Request $request): Response
    {
        return $this->html(['posts' => Post::getAll(orderBy: '`createdAt` DESC')]);
    }

    public function add(Request $request): Response
    {
        return $this->html(['post' => new Post(), 'errors' => []], 'form');
    }

    public function edit(Request $request): Response
    {
        $post = Post::getOneOrFail($request->getInt('id', min: 1));           // neexistuje → 404
        $this->abortUnless($post->getUserId() === $this->user->getId());     // cudzí → 403
        return $this->html(['post' => $post, 'errors' => []], 'form');
    }

    #[AllowedMethods('POST')]
    public function save(Request $request): Response
    {
        $id = $request->postInt('id', min: 1);
        if ($id !== null) {
            $post = Post::getOneOrFail($id);
            $this->abortUnless($post->getUserId() === $this->user->getId());
        } else {
            $post = new Post();
            $post->setUserId($this->user->getId());   // autor je prihlásený používateľ, nikdy hodnota z formulára
        }

        $validator = new Validator($request->post(),
            ['title' => 'Nadpis', 'text' => 'Text', 'published' => 'Zverejnený']);
        $validator->required('title')->maxLength('title', 100)
                  ->required('text')->maxLength('text', 5000);
        // fill() vráti polia, ktorých hodnota sa nezmestí do typu (napr. published=abc): aj to sú chyby formulára
        $validator->addInvalid($post->fill($request->post(), ['title', 'text', 'published']));

        if ($validator->fails()) {
            // formulár znova, s chybami a so zadanými údajmi
            return $this->html(['post' => $post, 'errors' => $validator->errors()], 'form');
        }
        $post->save();
        $this->flash('success', 'Príspevok bol uložený.');
        return $this->redirect($this->url('post.index'));
    }

    #[AllowedMethods('POST')]
    public function delete(Request $request): Response
    {
        $post = Post::getOneOrFail($request->postInt('id', min: 1));
        $this->abortUnless($post->getUserId() === $this->user->getId());
        $post->delete();
        $this->flash('success', 'Príspevok bol zmazaný.');
        return $this->redirect($this->url('post.index'));
    }
}
```

Všimnite si:

* Akcie `add`, `edit` a `save` používajú __jeden spoločný pohľad__ `form.view.php` (druhý parameter metódy `html()`). Nový a existujúci
  príspevok sa rozlišujú podľa skrytého poľa `id`: prázdne pole znamená nový príspevok.
* Každá akcia, ktorá pracuje s existujúcim príspevkom (`edit`, `save`, `delete`), ho načíta metódou `getOneOrFail()` (neexistuje → chyba 404)
  a overí vlastníka metódou `abortUnless()` (cudzí príspevok → chyba 403). Kontrola musí byť aj v `edit`, nielen v `save`, inak by si ktokoľvek
  mohol cudzí príspevok aspoň prečítať vo formulári. Podrobnosti sú v kapitole [Autorizácia](26-Autorizácia.md).
* Autora nového príspevku nastaví akcia z prihláseného používateľa (`$this->user->getId()`). Formulár pole `userId` nemá a ani nesmie mať –
  hodnotu z formulára by si používateľ mohol zmeniť. Preto `userId` nie je ani v zozname povolených polí metódy `fill()`.
* Metóda `authorize()` pustí k zoznamu každého a k ostatným akciám len prihláseného používateľa, neprihláseného framework presmeruje na
  prihlásenie. Prihlásiť sa môžete hneď (používateľ _admin_, heslo _admin_), podrobnosti sú v kapitole [Autentifikácia](25-Autentifikácia.md).
* Akcie `save` a `delete` menia dáta, preto majú atribút `#[AllowedMethods('POST')]` a na začiatku súboru riadok
  `use Framework\Http\AllowedMethods;`.

## Pohľad s formulárom

Pohľad `App/Views/Post/form.view.php`:

```php
<?php

/** @var \App\Models\Post $post */
/** @var array<string, string[]> $errors */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Http\Csrf $csrf */
/** @var \Framework\Support\View $view */

$view->setTitle($post->getId() === null ? 'Nový príspevok' : 'Úprava príspevku');
?>

<form method="post" action="<?= $link->url('post.save') ?>">
    <?= $csrf->field() ?>
    <input type="hidden" name="id" value="<?= e($post->getId()) ?>">

    <div class="mb-3">
        <label for="title" class="form-label">Nadpis</label>
        <input type="text" id="title" name="title" value="<?= e($post->getTitle()) ?>"
               class="form-control <?= isset($errors['title']) ? 'is-invalid' : '' ?>">
        <?php foreach ($errors['title'] ?? [] as $error) : ?>
            <div class="invalid-feedback"><?= e($error) ?></div>
        <?php endforeach ?>
    </div>

    <div class="mb-3">
        <label for="text" class="form-label">Text</label>
        <textarea id="text" name="text" rows="6"
                  class="form-control <?= isset($errors['text']) ? 'is-invalid' : '' ?>"><?= e($post->getText()) ?></textarea>
        <?php foreach ($errors['text'] ?? [] as $error) : ?>
            <div class="invalid-feedback"><?= e($error) ?></div>
        <?php endforeach ?>
    </div>

    <div class="form-check mb-3">
        <input type="checkbox" id="published" name="published" value="1"
               class="form-check-input <?= isset($errors['published']) ? 'is-invalid' : '' ?>"
            <?= $post->isPublished() ? 'checked' : '' ?>>
        <label for="published" class="form-check-label">Zverejnený</label>
        <?php foreach ($errors['published'] ?? [] as $error) : ?>
            <div class="invalid-feedback"><?= e($error) ?></div>
        <?php endforeach ?>
    </div>

    <button type="submit" class="btn btn-primary">Uložiť</button>
    <a href="<?= $link->url('post.index') ?>" class="btn btn-secondary">Späť</a>
</form>
```

* Formulár má `method="post"` a hneď na začiatku `<?= $csrf->field() ?>` – skryté pole s CSRF tokenom.
* Každá hodnota sa vypisuje cez `e()`, aj v atribúte `value` a v `<textarea>`. Inak by napr. úvodzovky v nadpise pokazili HTML kód formulára
  a otvorili cestu pre útok XSS (pozri [Bezpečnosť](27-Bezpečnosť.md)).
* Hodnoty polí sa berú z modelu `$post`. Pri pridaní je model prázdny, pri úprave načítaný z databázy a po neúspešnej validácii obsahuje to,
  čo používateľ zadal. Jeden pohľad tak slúži pre všetky tri situácie.
* Chyby sa zobrazujú pri jednotlivých poliach (pozri [Zobrazenie chýb pri poliach](#zobrazenie-chýb-pri-poliach)).
* Titulok stránky nastavuje `$view->setTitle()` (pozri [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md)).
* Zaškrtávacie pole _Zverejnený_ len uloží príznak `published` do databázy. __Viditeľnosť príspevku samo neobmedzuje__ – akcia `index`
  v tomto príklade zobrazuje všetky príspevky každému návštevníkovi. Ak majú byť nezverejnené príspevky skryté, musí ich vynechať dopyt
  v akcii (napr. `` Post::getAll('`published` = 1') ``), pozri úlohu 1 v kapitole
  [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md#úlohy-na-precvičenie).

## Post/Redirect/Get a flash správy

Spracovanie formulára má vždy rovnaký priebeh:

1. Používateľ otvorí stránku s formulárom (akcia `add` alebo `edit`, metóda GET).
2. Formulár odošle metódou POST na akciu `save`.
3. Akcia údaje skontroluje. Ak nie sú v poriadku, __znova zobrazí formulár__ s chybami a so zadanými údajmi (nepresmerúva, inak by používateľ
   prišiel o všetko, čo napísal).
4. Ak sú v poriadku, uloží ich, uloží flash správu a __presmeruje__ používateľa na inú stránku.

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant S as PostController
    participant D as Databáza
    P->>S: GET ?c=post&a=add
    S-->>P: 200 OK (prázdny formulár)
    P->>S: POST ?c=post&a=save (nadpis je prázdny)
    S-->>P: 200 OK (formulár s chybou pri poli Nadpis)
    P->>S: POST ?c=post&a=save (všetko vyplnené)
    S->>D: INSERT príspevku
    S-->>P: 302 Found, Location: ?c=post
    P->>S: GET ?c=post
    S-->>P: 200 OK (zoznam príspevkov a správa „Príspevok bol uložený.“)
```

Presmerovanie po úspešnom uložení je dôležité. Ak by akcia `save` po uložení priamo zobrazila pohľad, používateľ by obnovením stránky (F5)
poslal formulár znova a príspevok by sa uložil dvakrát. Po presmerovaní je posledná požiadavka obyčajný GET, ktorý sa dá bezpečne zopakovať.
Tento postup sa nazýva _Post/Redirect/Get_ (PRG), viac o presmerovaní je v kapitole [Presmerovanie akcie](10-Presmerovanie-akcie.md).

Presmerovanie je nová požiadavka, premenné z akcie `save` v nej už neexistujú. Správu „Príspevok bol uložený.“ preto akcia uloží do session
metódou `$this->flash('success', '...')` a rozloženie stránky ju na nasledujúcej stránke zobrazí a odstráni. Typ správy (`success`, `danger`,
`warning`, `info`) zodpovedá triedam _alert_ v Bootstrape. Ako flash správy fungujú, je vysvetlené v kapitole
[Session a cookies](22-Session-a-cookies.md#oznámenia-po-presmerovaní-flash-správy).

## Obmedzenie HTTP metódy akcie

Zápis `#[AllowedMethods('POST')]` nad metódou je _atribút_ jazyka PHP (angl. _attribute_). Atribút dopĺňa k metóde informáciu, ktorú si
prečíta niekto iný – tu framework. Pred spustením akcie framework zistí, či má atribút `AllowedMethods`, a ak áno, porovná ho s metódou
požiadavky. Ak sa nezhoduje, akciu nespustí a vráti chybu __405 Method Not Allowed__ s hlásením „Action save accepts only the POST method,
not GET. ...“ (a s hlavičkou `Allow`, ktorá uvádza povolené metódy).

```php
use Framework\Http\AllowedMethods;   // na začiatku súboru kontroléra, bez neho atribút nefunguje (pozri nižšie)

#[AllowedMethods('POST')]            // len POST
#[AllowedMethods('GET', 'POST')]     // GET aj POST (GET automaticky povoľuje aj HEAD)
```

Akcia __bez atribútu prijme ľubovoľnú metódu__.

### Prečo nesmie akcia, ktorá mení dáta, prijímať GET

Framework kontroluje CSRF token (pozri nižšie) len pri požiadavkách, ktoré môžu meniť dáta – POST, PUT, PATCH a DELETE. Požiadavky GET
nekontroluje, pretože sa posielajú pri každom odkaze, obrázku či zadaní adresy do prehliadača. Ak by akcia `delete` prijímala GET, stačil by
na cudzej stránke odkaz `<a href="http://localhost/?c=post&a=delete&id=5">` alebo len obrázok `<img src="...">`. Prehliadač prihláseného
používateľa by pri ňom poslal aj cookie session, akcia by sa vykonala v jeho mene a CSRF token by ju nezastavil. Navyše niektoré prehliadače
a rozšírenia odkazy vopred načítavajú, takže by sa akcia mohla vykonať aj bez kliknutia.

Jedinou ochranou je, že akcia GET vôbec neprijme. Preto platí: __každá akcia, ktorá mení dáta (uloženie, zmazanie, odhlásenie, hlasovanie,
pridanie do košíka...), musí mať `#[AllowedMethods('POST')]`__ a volá sa formulárom s `method="post"` (alebo cez `fetch()` metódou POST),
nikdy odkazom.

Akcia, ktorá formulár zobrazuje aj spracúva (napr. prihlásenie `AuthController::login`), má `#[AllowedMethods('GET', 'POST')]` a vo vnútri
rozlišuje `if ($request->isPost())`. Pri GET len zobrazí formulár a nič nemení. Iné akcie takto nerozlišujte, oddeľte zobrazenie formulára
(`add`, `edit`) od jeho spracovania (`save`).

### Bez riadku `use` je atribút chybou

Atribút sa v PHP zapisuje krátkym názvom triedy a ten sa dopĺňa podľa riadkov `use` rovnako ako pri `new` alebo pri type parametra. Ak riadok
`use Framework\Http\AllowedMethods;` chýba, zápis `#[AllowedMethods('POST')]` v kontroléri z menného priestoru `App\Controllers` znamená
triedu `App\Controllers\AllowedMethods`, ktorá neexistuje. PHP to samo neohlási – triedu atribútu overí, až keď sa niekto pokúsi atribút
použiť. V starších verziách frameworku sa preto taký atribút potichu ignoroval: akcia prijímala aj GET, a teda nebola chránená CSRF tokenom,
hoci kód vyzeral správne.

Teraz framework takú akciu odmietne spustiť. Pri jej zavolaní vznikne výnimka `LogicException` a zobrazí sa chybová stránka 500 s hlásením:

```
The attribute #[AllowedMethods] of the action save() means the class App\Controllers\AllowedMethods, which does not exist.
Add the line "use Framework\Http\AllowedMethods;" at the beginning of the controller, otherwise the restriction of the HTTP
method would be ignored.
```

Chybu nájdete aj bez klikania: nástroj `tools/routes.php` vypíše všetky akcie aplikácie s povolenými metódami a takéto akcie uvedie na konci
v časti `ERRORS` (a skončí s kódom 1):

```
docker compose -f docker/docker-compose.yml exec web php tools/routes.php
```

Výpis sa oplatí pozrieť po každej zmene kontrolérov. Značka `!` v ňom upozorňuje na akciu, ktorá prijíma GET, hoci jej názov (`save`, `delete`,
`logout`...) naznačuje, že mení dáta.

> __Poznámka:__ Framework kontroluje metódu až po metóde `authorize()`. Neprihlásený používateľ, ktorého `authorize()` nepustí, je presmerovaný
> na prihlásenie skôr, než sa chyba s chýbajúcim `use` prejaví. Nástroj `tools/routes.php` ju nájde vždy.

## CSRF token vo formulári

Riadok `<?= $csrf->field() ?>` vloží do formulára skryté pole `<input type="hidden" name="_token" value="...">` s náhodným __CSRF tokenom__.
Token je uložený v session používateľa a framework pri každej požiadavke POST (aj PUT, PATCH a DELETE) skontroluje, či prišiel a či sa
zhoduje. Chráni to pred útokom _CSRF_ (_Cross-Site Request Forgery_): cudzia stránka môže prehliadač prihláseného používateľa prinútiť odoslať
formulár do vašej aplikácie (prehliadač pritom pošle aj cookie session), ale token nepozná, lebo cudzia stránka nemôže čítať stránky vašej
aplikácie. Podrobne je útok vysvetlený v kapitole [Bezpečnosť](27-Bezpečnosť.md).

Pravidlá pre vás:

- __Každý formulár s `method="post"` musí obsahovať `<?= $csrf->field() ?>`__, aj malý formulár s jediným tlačidlom (zmazanie, odhlásenie).
  Premenná `$csrf` je dostupná vo všetkých pohľadoch aj rozloženiach.
- Formulár s `method="get"` token nepotrebuje (a nemal by ho obsahovať, token by sa zobrazil v URL adrese).
- Pri volaní `fetch()` z JavaScriptu sa token posiela v hlavičke `X-CSRF-Token`, pomocná funkcia `csrfToken()` je pripravená v súbore
  `public/js/script.js` (pozri [JavaScript a AJAX](29-JavaScript-a-AJAX.md)).

Ak token chýba alebo nesedí, framework akciu vôbec nezavolá a vráti chybu __403__:

```
403 - Invalid or missing CSRF token. Insert <?= $csrf->field() ?> into the form, or send the token in the X-CSRF-Token header.
The page may also have been open too long (the session expired) - reload it and try again.
```

### Kedy token prestane platiť

Jeden token platí pre celú session (nie pre jeden formulár), takže tlačidlo Späť ani viac otvorených kariet bežne nevadí. Neplatným sa stane
v týchto situáciách:

- __Prihlásenie a odhlásenie.__ Pri prihlásení aj odhlásení framework vygeneruje nový token (ochrana pred zneužitím tokenu známeho pred
  prihlásením). Formuláre v iných kartách, ktoré boli otvorené pred prihlásením či odhlásením, majú starý token a ich odoslanie skončí chybou
  403. Stačí stránku obnoviť (F5) a formulár vyplniť znova.
- __Vypršanie session.__ Ak používateľ dlhšie nič neurobí (predvolene hodinu, parameter `sessionIdleTimeout`, pozri
  [Session a cookies](22-Session-a-cookies.md#vypršanie-session)), framework session zahodí aj s tokenom a používateľa odhlási. Čo sa stane po
  odoslaní formulára, závisí od akcie:
  - akcia len pre prihlásených (napr. `save` vyššie): `authorize()` sa vyhodnocuje __pred__ kontrolou tokenu, takže používateľ nedostane
    chybu 403, ale je __presmerovaný na prihlásenie__ so správou „Boli ste odhlásení po 60 minútach nečinnosti. Prihláste sa znova.“
    Po prihlásení sa vráti na stránku s formulárom, ale __údaje, ktoré do formulára napísal, sú stratené__ – presmerovaním sa odoslaný formulár
    zopakovať nedá. Pri dlhých formulároch na to používateľov upozornite,
  - verejná akcia (`authorize()` vráti `true`): chyba 403 s uvedeným hlásením.
- __Zmazanie cookie `PHPSESSID`__ má rovnaký účinok ako vypršanie session.

> __Poznámka:__ Ak je požiadavka väčšia ako limit PHP `post_max_size` (typicky pri nahrávaní veľkého súboru), PHP zahodí __celé__ telo
> požiadavky, teda aj CSRF token. Framework to rozpozná a namiesto zavádzajúcej chyby 403 vráti chybu __413__ s vysvetlením. Viac
> v kapitole [Nahrávanie súborov](21-Nahrávanie-súborov.md).

## Validácia

Atribúty HTML formulára, ako `required`, `maxlength` alebo `type="email"`, zlepšujú pohodlie používateľa, ale __nenahrádzajú__ kontrolu na
serveri. Stačí ich vo vývojárskych nástrojoch (F12) zmazať, alebo poslať požiadavku úplne bez prehliadača (napr. nástrojom `curl`). Server
nemá ako zistiť, či údaje prišli z vášho formulára. Platí preto: __všetko, čo prichádza od používateľa, je nedôveryhodné__ a kontrolér musí
všetky údaje skontrolovať sám.

### Trieda Validator

Na kontrolu slúži trieda `Framework\Support\Validator`. Dostane údaje formulára a (nepovinne) popisy polí, ktoré sa použijú v chybových
hláseniach:

```php
use Framework\Support\Validator;

$validator = new Validator($request->post(), ['title' => 'Nadpis', 'text' => 'Text']);
$validator->required('title')->maxLength('title', 100)
          ->required('text')->maxLength('text', 5000);

if ($validator->fails()) {
    $errors = $validator->errors();   // ['title' => ['Pole „Nadpis“ je povinné.']]
}
```

* Každé pravidlo je metóda, ktorej prvým parametrom je názov poľa. Metódy vracajú ten istý objekt, takže ich môžete reťaziť.
* Pravidlá jedného poľa sa kontrolujú v poradí, v akom ich voláte. Po prvej chybe sa ďalšie pravidlá toho poľa preskočia – používateľ uvidí
  pri každom poli jednu, najdôležitejšiu správu.
* Ak popis poľa neuvediete, použije sa v hlásení názov poľa (`Pole „title“ je povinné.`). Pre používateľa je lepší slovenský popis.
* `fails()` vráti `true`, ak niektoré pravidlo neprešlo, `passes()` naopak. `errors()` vráti chyby ako pole
  `názov poľa => zoznam hlásení`.
* Všetky pravidlá okrem `required()` a `check()` __prejdú pre prázdnu hodnotu__. Nepovinné pole teda môže zostať prázdne, ale ak je vyplnené,
  musí byť platné. Ak musí byť vyplnené, pridajte `required()`.
* Ak namiesto textu príde pole (útočník pošle `title[]=x`), je to chyba „Pole „Nadpis“ má neplatnú hodnotu.“
* Validátor hodnoty len kontroluje, nemení ich (neorezáva medzery, neprevádza čísla). Do modelu ich prevedie metóda `fill()`.

### Pravidlá

| Pravidlo | Kontrola | Predvolené hlásenie |
|---|---|---|
| `required('title')` | pole je vyplnené (nie chýbajúce, prázdne ani len z medzier) | Pole „Nadpis“ je povinné. |
| `minLength('title', 3)` | aspoň 3 znaky (správne počíta aj znaky s diakritikou) | Pole „Nadpis“ musí mať aspoň 3 znaky. |
| `maxLength('title', 100)` | najviac 100 znakov (dajte rovnaký limit ako v stĺpci databázy) | Pole „Nadpis“ môže mať najviac 100 znakov. |
| `integer('count', min: 1, max: 10)` | celé číslo, voliteľne v rozsahu | Pole „Počet“ musí byť celé číslo od 1 do 10. |
| `number('price', min: 0)` | číslo s desatinnou bodkou alebo čiarkou, voliteľne v rozsahu | Pole „Cena“ musí byť číslo aspoň 0. |
| `email('email')` | e-mailová adresa | Pole „E-mail“ musí byť platná e-mailová adresa. |
| `url('web')` | webová adresa začínajúca `http://` alebo `https://` (nie `javascript:`) | Pole „Web“ musí byť webová adresa začínajúca http:// alebo https://. |
| `date('date')` | dátum vo formáte `RRRR-MM-DD` (ako ho posiela `<input type="date">`), iný formát druhým parametrom, napr. `date('time', 'H:i')` | Pole „Dátum“ musí byť platný dátum. |
| `in('category', ['1', '2', '3'])` | hodnota je jedna z povolených (porovnáva sa ako text) | Pole „Kategória“ obsahuje nepovolenú hodnotu. |
| `pattern('login', '/^[a-z0-9_]+$/')` | hodnota zodpovedá regulárnemu výrazu | Pole „Login“ nemá správny formát. |
| `same('password2', 'password')` | hodnota sa zhoduje s iným poľom (potvrdenie hesla) | Pole „Heslo znova“ sa musí zhodovať s poľom „Heslo“. |
| `check('login', $podmienka, 'hlásenie')` | vlastné pravidlo: chyba, ak podmienka neplatí | vaše hlásenie |
| `addError('title', 'hlásenie')` | pridá chybu bez podmienky (napr. chyba zistená pri ukladaní) | vaše hlásenie |
| `addInvalid($post->fill(...))` | pridá chybu poliam, ktorých hodnotu `fill()` nenastavila (nezmestila sa do typu) | Pole „Zverejnený“ má neplatnú hodnotu. |

Každé pravidlo má ako posledný parameter nepovinné vlastné hlásenie. Znak `%s` v ňom sa nahradí popisom poľa:

```php
$validator->required('title', 'Zadajte nadpis príspevku.')
          ->minLength('title', 3, 'Pole „%s“ je príliš krátke.');
```


### Zobrazenie chýb pri poliach

Pole `errors` z validátora pošle akcia do pohľadu a pohľad pri každom poli:

1. pridá prvku triedu Bootstrapu `is-invalid` (červený rámik), ak má pole chybu,
2. hneď za prvok vypíše hlásenia v elemente s triedou `invalid-feedback`.

```php
<input type="text" id="title" name="title" value="<?= e($post->getTitle()) ?>"
       class="form-control <?= isset($errors['title']) ? 'is-invalid' : '' ?>">
<?php foreach ($errors['title'] ?? [] as $error) : ?>
    <div class="invalid-feedback"><?= e($error) ?></div>
<?php endforeach ?>
```

Bootstrap zobrazí `invalid-feedback` len vtedy, ak je __za__ prvkom s triedou `is-invalid` v tom istom rodičovi. Pri skupine zaškrtávacích polí
alebo prepínačov, kde to tak nie je, pridajte hláseniu triedu `d-block`. Akcie `add` a `edit` posielajú prázdne pole `'errors' => []`, aby
pohľad nemusel zisťovať, či premenná existuje.

### Zachovanie zadaných údajov

Ak validácia zlyhá, akcia __nepresmerúva__, ale vráti ten istý pohľad s modelom, do ktorého už metóda `fill()` vložila zadané hodnoty:

```php
$validator->addInvalid($post->fill($request->post(), ['title', 'text', 'published']));

if ($validator->fails()) {
    return $this->html(['post' => $post, 'errors' => $validator->errors()], 'form');
}
```

Pohľad vypisuje hodnoty z modelu, takže používateľ vidí formulár presne tak, ako ho odoslal, aj s chybami pri poliach. Model sa pritom neuloží
– `save()` sa volá až po úspešnej validácii. Hodnota poľa typu `file` sa zachovať nedá, súbor musí používateľ vybrať znova.

### Vlastné pravidlá a jedinečnosť

Pravidlo, ktoré trieda `Validator` nemá, napíšete metódou `check()`. Typickým príkladom je kontrola, či je hodnota v databáze jedinečná
(napr. registrácia s prihlasovacím menom, ktoré už niekto používa):

```php
$login = $request->postString('login');
$validator = new Validator($request->post(), ['login' => 'Prihlasovacie meno']);
$validator->required('login')->maxLength('login', 100)
          ->check('login', User::getCount('`login` = ?', [$login]) === 0, 'Toto meno už niekto používa.');
```

Podmienka sa vyhodnotí pred volaním `check()` (je to obyčajný parameter), takže dopyt do databázy prebehne vždy. Hlásenie sa však pridá,
len ak pole ešte nemá inú chybu. Unikátny index v databáze (`UNIQUE`) ponechajte ako poistku: ak by dvaja používatelia odoslali rovnaké meno
v tej istej chvíli, kontrolou by prešli obaja. Ako takú chybu databázy zachytiť, ukazuje kapitola
[Ošetrovanie chýb](23-Ošetrovanie-chýb.md#kedy-výnimku-zachytiť-sami).

Metódou `addError()` pridáte chybu, ktorú ste zistili inak, napr. pri kontrole nahraného súboru:

```php
$file = $request->file('image');
if ($file instanceof UploadedFile && $file->getError() !== UPLOAD_ERR_NO_FILE && $file->validate() !== null) {
    $validator->addError('image', 'Obrázok musí byť JPG, PNG, GIF alebo WEBP.');
}
```

## Nastavenie modelu metódou fill()

Metóda modelu `fill(array $data, ?array $fields = null): array` nastaví vlastnosti modelu z poľa hodnôt, typicky z `$request->post()`:

```php
$invalid = $post->fill($request->post(), ['title', 'text', 'published']);
```

* __Zoznam povolených polí je povinný.__ Nastavia sa len vlastnosti zo zoznamu, ostatné odoslané hodnoty (`_token`, `id`, ale aj podvrhnuté
  `userId` či `role`) sa ignorujú. Bez zoznamu by si používateľ mohol pridaním poľa do formulára zmeniť čokoľvek (útok _mass assignment_).
  Zoznam môžete namiesto parametra uviesť v modeli ako `protected static ?array $fillable = ['title', 'text', 'published'];`. Ak nie je ani
  jeden, metóda vyhodí výnimku „Model App\Models\Post has no list of allowed properties for fill(). ...“.
* __Primárny kľúč sa nikdy nenastaví__, ani keď je v zozname. Záznam, ktorý sa upravuje, určuje akcia (`getOneOrFail()`), nie formulár.
* __Hodnoty sa prevedú podľa typu vlastnosti.__ Do `?int` sa prázdne pole uloží ako `null` a číslo len ak je celé a platné (`"5"`, nie
  `"5abc"`), podobne `?float` a `?bool`. Hodnota typu `string` sa uloží tak, ako prišla. Zjednotený typ (napr. `int|float`) funguje
  tiež: ak obsahuje `string`, text sa uloží bez zmeny, inak sa skúsia typy v poradí `int`, `float`, `bool`. Vlastnosť s typom triedy
  (napr. `?DateTimeImmutable`) `fill()` nenastaví nikdy – vráti ju medzi neplatnými a hodnotu jej nastavte sami.
* __Nezaškrtnuté zaškrtávacie pole__ prehliadač vôbec neodošle. Povolená vlastnosť typu `bool`, ktorá v údajoch chýba, sa preto nastaví na
  `false`. Bez toho by sa zaškrtnutie nedalo nikdy zrušiť.
* __Návratová hodnota__ je zoznam vlastností, ktorých hodnota sa do typu nezmestila (napr. `abc` do `?int` alebo `published=abc` do `bool`)
  a ktoré sa preto nenastavili. __Nikdy ju neignorujte:__ model by si v takom poli ponechal pôvodnú hodnotu, uložil by sa a používateľ by
  videl hlásenie o úspechu, hoci jeho údaj sa neuložil. Metóda validátora `addInvalid()` pridá každému takému poľu chybu
  „Pole „…“ má neplatnú hodnotu.“ (ak už pole inú chybu nemá):

```php
$validator->addInvalid($post->fill($request->post(), ['title', 'text', 'published']));
```

Zaškrtávacie pole `published` validátor inak nekontroluje, takže jeho neplatnú hodnotu odhalí práve `fill()`.

Metóda `fill()` hodnoty nekontroluje (dĺžku, rozsah, povolené hodnoty) – na to je `Validator`. Model nevie nič o HTTP, preto ho môžete
nastaviť aj z iného poľa než z formulára. Volajte ju však len v akciách s `#[AllowedMethods('POST')]`, nikdy s údajmi z URL adresy
(`$request->get()`).

> __Poznámka:__ `Validator::number()` aj `fill()` prijmú desatinnú bodku aj čiarku (`12.5` aj `12,5`), do vlastnosti `?float` sa uloží číslo.

> __Poznámka:__ Staršia metóda `setFromRequest($request, [...])` ešte existuje, ale je zastaraná (_deprecated_). V novom kóde používajte `fill()`.

## Ďalšie prvky formulára

### Zaškrtávacie pole (checkbox)

```php
<input type="checkbox" id="published" name="published" value="1" class="form-check-input"
    <?= $post->isPublished() ? 'checked' : '' ?>>
```

Zaškrtnuté pole pošle `published=1`, nezaškrtnuté sa __neodošle vôbec__. Ak je vlastnosť modelu typu `?bool` a je v zozname povolených polí,
`fill()` ju v oboch prípadoch nastaví správne (`true`, resp. `false`). V databáze zodpovedá typu `TINYINT(1)`. Validovať ho netreba.

### Výber zo zoznamu (select)

Odošle sa hodnota atribútu `value` vybranej možnosti. Používateľ však môže poslať __akúkoľvek__ hodnotu, nielen tú z formulára, preto ju vždy
overte pravidlom `in()`:

```php
<?php $categories = ['news' => 'Novinky', 'tips' => 'Tipy', 'other' => 'Ostatné'] ?>
<select id="category" name="category" class="form-select <?= isset($errors['category']) ? 'is-invalid' : '' ?>">
    <option value="">-- vyberte --</option>
    <?php foreach ($categories as $value => $label) : ?>
        <option value="<?= e($value) ?>" <?= $post->getCategory() === $value ? 'selected' : '' ?>><?= e($label) ?></option>
    <?php endforeach ?>
</select>
```

```php
$validator->required('category')->in('category', ['news', 'tips', 'other']);
```

Ak sú možnosti v databáze (napr. tabuľka `categories`), povolené hodnoty sú identifikátory jej záznamov:
`->in('categoryId', array_map(fn($c) => $c->getId(), Category::getAll()))`. Pravidlo `in()` porovnáva hodnoty ako text, takže čísla
z databázy aj text z formulára sa porovnajú správne.

### Prepínače (radio)

Skupina prepínačov má rovnaký atribút `name` a pošle hodnotu vybraného prepínača. Ak nie je vybraný žiadny, neodošle nič – to zachytí
`required()`. Kontrola je rovnaká ako pri `<select>`:

```php
<?php foreach (['public' => 'Verejný', 'private' => 'Súkromný'] as $value => $label) : ?>
    <div class="form-check">
        <input type="radio" id="visibility-<?= e($value) ?>" name="visibility" value="<?= e($value) ?>"
               class="form-check-input" <?= $post->getVisibility() === $value ? 'checked' : '' ?>>
        <label for="visibility-<?= e($value) ?>" class="form-check-label"><?= e($label) ?></label>
    </div>
<?php endforeach ?>
<?php foreach ($errors['visibility'] ?? [] as $error) : ?>
    <div class="invalid-feedback d-block"><?= e($error) ?></div>
<?php endforeach ?>
```

```php
$validator->required('visibility')->in('visibility', ['public', 'private']);
```

### Dátum a čas

`<input type="date" name="eventDate">` pošle dátum vždy vo formáte `RRRR-MM-DD` (napr. `2026-12-24`), bez ohľadu na to, ako ho prehliadač
zobrazuje. Ten istý formát používa stĺpec `DATE` v databáze, takže vlastnosť modelu môže byť `?string`:

```php
$validator->required('eventDate')->date('eventDate');
```

Pole `<input type="time">` posiela `HH:MM` (`->date('startTime', 'H:i')`), pole `<input type="datetime-local">` formát `RRRR-MM-DDTHH:MM`
(`->date('startsAt', 'Y-m-d\TH:i')`).

### Číslo

`<input type="number" name="count" min="1" max="10">` obmedzí zadávanie len v prehliadači. Na serveri použite `integer()` alebo `number()`
a vlastnosť modelu typu `?int`, resp. `?float`:

```php
$validator->required('count')->integer('count', min: 1, max: 10);
```

### Viac hodnôt s rovnakým názvom

Ak názov prvku končí `[]` (napr. `<input type="checkbox" name="tags[]" value="3">`), PHP z hodnôt vytvorí pole. Takú hodnotu validátor
ani `fill()` nespracujú (pre ne je to neplatná hodnota), prečítajte ju a skontrolujte sami:

```php
$tagIds = $request->post()['tags'] ?? [];
$allowedIds = array_map(fn($tag) => (string)$tag->getId(), Tag::getAll());
$validator->check('tags', is_array($tagIds) && array_diff($tagIds, $allowedIds) === [], 'Vyberte len z ponúknutých značiek.');
```

### Súbory

Nahrávanie súborov je popísané v kapitole [Nahrávanie súborov](21-Nahrávanie-súborov.md).

## Zmazanie záznamu

Zmazanie mení dáta, preto ho nespúšťa odkaz, ale malý formulár s metódou POST, CSRF tokenom a identifikátorom v skrytom poli. Napríklad
v zozname príspevkov `App/Views/Post/index.view.php`:

```php
<?php if ($user->isLoggedIn() && $post->getUserId() === $user->getId()) : ?>
    <a href="<?= $link->url('post.edit', ['id' => $post->getId()]) ?>" class="btn btn-sm btn-primary">Upraviť</a>
    <form method="post" action="<?= $link->url('post.delete') ?>" class="d-inline"
          data-confirm="Naozaj chcete príspevok zmazať?">
        <?= $csrf->field() ?>
        <input type="hidden" name="id" value="<?= e($post->getId()) ?>">
        <button type="submit" class="btn btn-sm btn-danger">Zmazať</button>
    </form>
<?php endif ?>
```

Atribút `data-confirm` zobrazí pred odoslaním otázku a ak používateľ zvolí „Zrušiť“, formulár sa neodošle. Obsluha je už pripravená
v súbore `public/js/script.js`, ktorý rozloženie načítava – stačí formuláru atribút pridať. Atribút `onsubmit="return confirm(...)"`
nepoužívajte: JavaScript priamo v HTML zablokuje _Content Security Policy_ aplikácie (pozri [Bezpečnosť](27-Bezpečnosť.md)).

Tlačidlá _Upraviť_ a _Zmazať_ sa zobrazia len pri vlastných príspevkoch. Je to len pohodlie pre používateľa, nie ochrana: požiadavku môže
ktokoľvek poslať aj bez tlačidla. Skutočnou ochranou je `abortUnless()` v kontroléri.

## Časté chyby

- __Chýbajúci atribút `name`.__ Prvok bez `name` prehliadač neodošle (atribút `id` slúži len pre `<label>` a JavaScript). Ak
  `postString('title')` vracia prázdny reťazec, skontrolujte najskôr toto.
- __`#[AllowedMethods]` bez riadku `use`.__ Chyba 500 „...means the class App\Controllers\AllowedMethods, which does not exist“. Pridajte
  `use Framework\Http\AllowedMethods;`.
- __Akcia, ktorá mení dáta, bez `#[AllowedMethods('POST')]`.__ Spustí ju ktorýkoľvek odkaz, aj z cudzej stránky, a CSRF token ju nechráni.
- __Chýbajúci CSRF token.__ Formulár bez `<?= $csrf->field() ?>` skončí chybou 403 „Invalid or missing CSRF token“.
- __Kontrola len v HTML.__ Atribúty `required` či `maxlength` sa dajú obísť. Údaje vždy kontrolujte validátorom v akcii.
- __Zobrazenie stránky po uložení namiesto presmerovania.__ Po F5 sa záznam uloží znova.
- __Presmerovanie po neúspešnej validácii.__ Používateľ príde o zadané údaje. Zobrazte formulár znova s modelom a chybami.
- __`fill()` bez zoznamu povolených polí alebo s `userId` v ňom.__ Používateľ by si mohol nastaviť autora či rolu. Hodnoty, ktoré určuje
  aplikácia, nastavujte setterom.
- __Dôvera v skryté pole `id`.__ Skryté pole môže používateľ zmeniť ako ktorékoľvek iné. Vlastníka overte v každej akcii, ktorá so záznamom
  pracuje (aj v `edit`).
- __Výber bez kontroly `in()`.__ Používateľ môže poslať hodnotu, ktorá v `<select>` nie je.
- __Výpis hodnôt bez `e()`.__ Úvodzovky alebo znak `<` v texte pokazia formulár a umožnia útok XSS.

## Zhrnutie

- Formuláre, ktoré menia dáta, sa odosielajú metódou POST. Ich akcia má `#[AllowedMethods('POST')]` a súbor kontroléra riadok
  `use Framework\Http\AllowedMethods;` – bez neho je atribút chybou. GET sa nekontroluje CSRF tokenom, preto nesmie nič meniť.
- Každý formulár s `method="post"` obsahuje `<?= $csrf->field() ?>`. Token sa mení pri prihlásení a odhlásení, po vypršaní session
  sa stratí.
- Údaje kontrolujte triedou `Validator` a chyby zobrazte pri poliach (`is-invalid`, `invalid-feedback`). Jedinečnosť overte metódou `check()`.
- Model nastavte metódou `fill($request->post(), [povolené polia])`. Nezaškrtnutý checkbox nastaví na `false`.
- Pri chybe zobrazte formulár znova s modelom (zadané údaje sa zachovajú), po úspešnom uložení `flash()` a `redirect()` (Post/Redirect/Get).
- Hodnoty z `<select>` a prepínačov overte pravidlom `in()`, dátum pravidlom `date()`, čísla `integer()` alebo `number()`.

## Otázky a úlohy na precvičenie

1. Otvorte prihlasovaciu stránku, vývojárske nástroje (F12), záložku _Network_, a prihláste sa. Nájdite v požiadavke odoslané údaje
   (záložka _Payload_). Ktoré pole je CSRF token? Prečo sa heslo neposiela metódou GET?
2. Otvorte prihlasovaciu stránku v dvoch kartách. V prvej sa prihláste, potom sa v druhej pokúste prihlásiť znova. Akú chybu dostanete a prečo?
3. Spustite `docker compose -f docker/docker-compose.yml exec web php tools/routes.php` a pozrite si, ktoré akcie prijímajú ktoré metódy.
   Potom v `AuthController` dočasne zakomentujte riadok `use Framework\Http\AllowedMethods;`, spustite nástroj znova a otvorte
   prihlasovaciu stránku. Čo vypíše nástroj a čo uvidíte v prehliadači? Riadok vráťte späť.
4. Vytvorte správu príspevkov podľa kapitoly [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md). Zmažte vo vývojárskych
   nástrojoch z formulára atribút `maxlength` (ak ste ho pridali) a odošlite nadpis dlhší ako 100 znakov. Zachytí chybu server? Zostane text
   vo formulári?
5. Pridajte do formulára príspevku výber kategórie (`<select>` s pevným zoznamom hodnôt) a uložte ho do nového stĺpca. Zmeňte vo vývojárskych
   nástrojoch hodnotu jednej možnosti na nezmysel a formulár odošlite. Ktoré pravidlo to zachytí?
6. Zrušte pri existujúcom zverejnenom príspevku zaškrtnutie „Zverejnený“ a uložte ho. Pozrite sa v záložke _Network_, či sa pole `published`
   vôbec odoslalo. Prečo sa príspevok aj tak správne uloží ako nezverejnený?
7. Odstráňte z formulára riadok `<?= $csrf->field() ?>` a formulár odošlite. Akú chybu dostanete? Ako vyzerá skryté pole `_token` v správnom
   formulári a mení sa jeho hodnota pri obnovení stránky?
8. Prečo sa po neúspešnej validácii nepoužíva presmerovanie a po úspešnom uložení áno?
