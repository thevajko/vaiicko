# Spracovanie formulárov

Formuláre sú hlavným spôsobom, ako používateľ do aplikácie zadáva dáta. V tejto kapitole si ukážeme celý postup od zobrazenia formulára, cez kontrolu
zadaných údajov, až po ich uloženie do databázy. Príklad nadväzuje na model `Post` z článku [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md) a vytvára
kompletnú správu príspevkov (zoznam, pridanie, úprava a zmazanie). Takejto sade operácií sa hovorí __CRUD__ (_Create, Read, Update, Delete_) a
s veľkou pravdepodobnosťou ju budete potrebovať aj vo svojej semestrálnej práci – pre príspevky, produkty, udalosti, recenzie a pod.

V tejto kapitole sa dozviete:

- ako prehliadač odosiela údaje z formulára a ako ich v akcii prečítate,
- ako navrhnúť akcie kontroléra pre pridanie, úpravu a zmazanie záznamu,
- prečo musíte údaje vždy kontrolovať na serveri, aj keď ich kontroluje už HTML formulár,
- ako zobraziť chyby tak, aby používateľ neprišiel o zadané údaje,
- prečo musí každý formulár odosielaný metódou POST obsahovať CSRF token,
- na aké chyby si pri práci s formulármi dať pozor.

## Ako prehliadač odosiela formulár

Skôr ako sa pustíme do kódu, pripomeňme si, čo sa deje pri odoslaní formulára. Prehliadač zoberie všetky prvky formulára, ktoré majú
__atribút `name`__, a z ich názvov a hodnôt zostaví dvojice `názov=hodnota`. Kam a ako ich pošle, určujú atribúty značky `<form>`:

- `action` – URL adresa, na ktorú sa údaje pošlú (v našom prípade adresa akcie kontroléra),
- `method` – HTTP metóda, `get` alebo `post`.

Pri metóde __GET__ sa dvojice pridajú do URL adresy (napr. `?c=post&a=search&q=vaiicko`). Je to vhodné pre vyhľadávanie alebo filtrovanie, keď
chcete, aby si používateľ mohol výsledok uložiť ako záložku. Pri metóde __POST__ sa údaje pošlú v __tele__ HTTP žiadosti a v URL adrese nie sú
vidieť. Žiadosť po odoslaní nášho formulára s príspevkom vyzerá zjednodušene takto:

```http
POST /?c=post&a=save HTTP/1.1
Host: localhost
Content-Type: application/x-www-form-urlencoded

_token=3f9c...e1&id=&text=M%C3%B4j+prv%C3%BD+pr%C3%ADspevok
```

Všimnite si, že hodnoty sú zakódované (medzera je `+`, znaky s diakritikou sú zapísané ako `%C3%B4` a pod.). Dekódovanie za vás urobí PHP – do
akcie sa už dostanú hotové reťazce. Zároveň si všimnite, že parametre `c` a `a` sú stále v URL adrese, aj keď sa formulár odosiela metódou POST.
Smerovač frameworku ich preto nájde rovnako ako pri obyčajnom odkaze. Parameter `_token` je CSRF token, ktorý do formulára vkladá framework
(pozri [CSRF token vo formulári](#csrf-token-vo-formulári)).

Metódu POST používajte vždy, keď odoslanie formulára __mení dáta__ (uloženie, úprava, zmazanie, prihlásenie). Dôvody sú tri: údaje (napr. heslo)
sa nezobrazia v adresnom riadku ani v histórii prehliadača, žiadosť POST prehliadač nezopakuje bez upozornenia a podľa špecifikácie HTTP má byť
metóda GET „bezpečná“, teda nemá nič meniť.

### Čítanie údajov v akcii

Údaje z formulára získate z objektu `Request`, ktorý dostane každá akcia ako parameter:

| Metóda | Význam |
|---|---|
| `$request->postString('text')` | Text z tela žiadosti POST, ak pole neprišlo, tak `''`. Ak to nie je text (napr. pole), chyba 400. |
| `$request->postInt('id', min: 1)` | Celé číslo z tela žiadosti POST, ak pole chýba alebo je prázdne, tak `null`. Iná hodnota alebo číslo mimo rozsahu: chyba 400. |
| `$request->getString('q')`, `getInt('id')` | To isté pre parametre z URL adresy (GET). |
| `$request->post('text')` | Hodnota z tela žiadosti POST, alebo `null`, ak taký parameter neprišiel. |
| `$request->get('q')` | Hodnota z URL adresy (GET parameter), alebo `null`. |
| `$request->value('id')` | Hodnota z POST, a ak tam nie je, tak z GET. Hodí sa, ak môže parameter prísť oboma spôsobmi. |
| `$request->hasValue('id')` | Zistí, či parameter prišiel (v POST alebo GET). |
| `$request->post()` | Bez parametra vráti pole všetkých POST parametrov. |
| `$request->isPost()` | Zistí, či žiadosť prišla metódou POST. |

Prehľad všetkých metód nájdete v článku [Prehľad tried Request a Response](30-Prehľad-tried-Request-a-Response.md).

> __Pozor!__ Všetky hodnoty z formulára sú __reťazce__ (alebo polia, pozri nižšie), aj keď do poľa používateľ písal číslo. Postup je vždy
> rovnaký: najskôr overte __typ__ (je to text? celé číslo?), potom __formát a rozsah__ (dĺžka textu, povolené hodnoty). Typ overia metódy
> `postString()` a `postInt()` – žiadosť s nesprávnym typom ukončia chybou 400, lebo bežný formulár ju poslať nemôže. Formát a rozsah
> kontroluje validácia v akcii a chyby zobrazí vo formulári (pozri nižšie). Pretypovanie `(int)` na overenie nestačí: `"5abc"` zmení na `5`
> a pole na `1`. Prázdne textové pole pošle prázdny reťazec `''`, nie `null`.

## Postup spracovania formulára

1. Používateľ otvorí stránku s formulárom (akcia `add` alebo `edit`), kontrolér zobrazí prázdny, resp. predvyplnený formulár.
2. Používateľ formulár vyplní a odošle metódou _POST_ na akciu `save`.
3. Akcia `save` načíta údaje z formulára a skontroluje ich (validácia).
4. Ak údaje nie sú v poriadku, akcia znova zobrazí formulár s chybovými hláseniami a s údajmi, ktoré používateľ zadal (aby ich nemusel písať znova).
5. Ak sú údaje v poriadku, akcia ich uloží do databázy a __presmeruje__ používateľa na inú stránku (napr. zoznam príspevkov).

Posledný krok je dôležitý. Ak by akcia `save` po uložení priamo zobrazila pohľad, používateľ by obnovením stránky (F5) formulár odoslal znova a záznam
by sa uložil dvakrát. Tento postup sa nazýva _Post/Redirect/Get_ a podrobne je vysvetlený v článku [Presmerovanie akcie](10-Presmerovanie-akcie.md).
Metóda `redirect()` posiela stavový kód `302 Found`, po ktorom prehliadač načíta cieľovú stránku metódou _GET_. Ak chcete byť významovo presnejší,
môžete použiť kód `303 See Other`: `return $this->redirect($this->url('post.index'))->setStatusCode(303);`.

Celý tok žiadostí pri úspešnom aj neúspešnom odoslaní formulára zobrazuje nasledujúci diagram:

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant S as PostController
    participant D as Databáza
    P->>S: GET ?c=post&a=add
    S-->>P: 200 OK (prázdny formulár)
    P->>S: POST ?c=post&a=save (text je prázdny)
    S-->>P: 200 OK (validácia zlyhala: formulár s chybou)
    P->>S: POST ?c=post&a=save (text je vyplnený)
    S->>D: validácia OK, INSERT príspevku
    S-->>P: 302 Found, Location: ?c=post&a=index
    P->>S: GET ?c=post&a=index
    S-->>P: 200 OK (zoznam príspevkov)
```

## Kontrolér

Príspevky patria používateľom: tabuľka `posts` má cudzí kľúč `userId` a model `Post` atribút `$userId` (pozri
[Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md) a [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md)). Kontrolér preto už
od prvej verzie overuje nielen to, či príspevok existuje, ale aj to, či patrí prihlásenému používateľovi. Pri záznamoch, ktoré niekomu patria,
je kontrola vlastníka súčasťou základného postupu, nie doplnok na neskôr – bez nej by stačilo zmeniť v URL adrese `id` a upraviť cudzí
príspevok. Prihlasovanie funguje v šablóne aplikácie hneď (používateľ _admin_/_admin_), podrobnosti sú v kapitole
[Autentifikácia](25-Autentifikácia.md).

> __Poznámka:__ Nasledujúci kontrolér je zjednodušená verzia kontroléra `PostController` zo vzorového príkladu
> [crud-example](https://github.com/thevajko/crud-example) (bez obrázkov, stránkovania a roly administrátora; chyby sa tu zobrazujú
> spoločne nad formulárom, v príklade pri jednotlivých poliach). Porovnajte ich – úplná verzia ukazuje, čo všetko reálna aplikácia ešte
> potrebuje.

```php
<?php

namespace App\Controllers;

use App\Models\Post;
use Framework\Core\BaseController;
use Framework\Http\AllowedMethods;
use Framework\Http\HttpException;
use Framework\Http\Request;
use Framework\Http\Responses\Response;

class PostController extends BaseController
{
    // zoznam vidí každý, ostatné akcie len prihlásený používateľ (vlastníka kontrolujú samotné akcie)
    public function authorize(Request $request, string $action): bool
    {
        return $action === 'index' || $this->user->isLoggedIn();
    }

    public function index(Request $request): Response
    {
        return $this->html(['posts' => Post::getAll(orderBy: '`id` desc')]);
    }

    public function add(Request $request): Response
    {
        return $this->html(['post' => new Post(), 'errors' => []], 'form');
    }

    public function edit(Request $request): Response
    {
        $post = $this->getPostOr404($request->getInt('id', min: 1));
        $this->requireOwner($post);
        return $this->html(['post' => $post, 'errors' => []], 'form');
    }

    #[AllowedMethods('POST')]
    public function save(Request $request): Response
    {
        // nový príspevok (pole id je prázdne), alebo úprava existujúceho?
        $id = $request->postInt('id', min: 1);
        if ($id !== null) {
            $post = $this->getPostOr404($id);
            $this->requireOwner($post);                 // cudzí príspevok → 403
        } else {
            $post = new Post();
            $post->setUserId($this->user->getId());     // autor je prihlásený používateľ, nikdy hodnota z formulára
        }
        $post->setText(trim($request->postString('text')));

        $errors = $this->validate($post);
        if (count($errors) > 0) {
            // znova zobrazíme formulár s chybami a zadanými údajmi
            return $this->html(['post' => $post, 'errors' => $errors], 'form');
        }

        $post->save();
        return $this->redirect($this->url('post.index'));
    }

    #[AllowedMethods('POST')]
    public function delete(Request $request): Response
    {
        $post = $this->getPostOr404($request->postInt('id', min: 1));
        $this->requireOwner($post);
        $post->delete();
        return $this->redirect($this->url('post.index'));
    }

    private function requireOwner(Post $post): void
    {
        // porovnávame identifikátory (cudzí kľúč userId a id prihláseného používateľa), nie mená
        if ($post->getUserId() !== $this->user->getId()) {
            throw new HttpException(403);
        }
    }

    private function getPostOr404(?int $id): Post
    {
        $post = $id === null ? null : Post::getOne($id);
        if ($post === null) {
            throw new HttpException(404);
        }
        return $post;
    }

    private function validate(Post $post): array
    {
        $errors = [];
        if ($post->getText() === '') {
            $errors[] = 'Text príspevku nesmie byť prázdny.';
        } elseif (mb_strlen($post->getText()) > 1000) {
            $errors[] = 'Text príspevku môže mať najviac 1000 znakov.';
        }
        return $errors;
    }
}
```

Všimnite si niekoľko vecí:

* Akcie `add`, `edit` a `save` používajú __jeden spoločný pohľad__ `form.view.php` (druhý parameter metódy `html()`). Či ide o nový alebo existujúci
  príspevok, sa rozlišuje podľa skrytého poľa `id`.
* Každá akcia, ktorá pracuje s existujúcim príspevkom (`edit`, `save`, `delete`), ho najskôr načíta a overí, že existuje
  (`getPostOr404()`, inak 404), a potom, že patrí prihlásenému používateľovi (`requireOwner()`, inak 403). Kontrola musí byť aj v akcii `edit`,
  nielen v `save` – inak by si ktokoľvek mohol cudzí príspevok aspoň prečítať vo formulári.
* Autora nového príspevku nastavuje akcia `save` z prihláseného používateľa (`$this->user->getId()`). Formulár pole `userId` nemá a ani
  nesmie mať – hodnotu z formulára by si používateľ mohol zmeniť.
* Metóda `authorize()` pustí k zoznamu každého a k ostatným akciám len prihláseného používateľa. Neprihláseného framework presmeruje na
  prihlásenie. Vlastníka v nej nekontrolujeme, lebo na to treba načítať príspevok – robí to akcia (iný spôsob ukazuje kapitola
  [Autorizácia](26-Autorizácia.md)).
* Pomocné metódy `getPostOr404()`, `requireOwner()` a `validate()` sú `private`, aby ich nebolo možné zavolať ako akciu.
* Akcie `save` a `delete` menia dáta, preto ich je možné vykonať len metódou _POST_ (atribút `#[AllowedMethods('POST')]`, pozri nižšie).

### Obmedzenie HTTP metódy akcie

Zápis `#[AllowedMethods('POST')]` nad metódou je _atribút_ (angl. _attribute_). Atribúty pridalo PHP vo verzii 8.0 a slúžia na doplnenie
informácií o triede alebo metóde, ktoré si potom prečíta niekto iný – v tomto prípade framework. Pred spustením akcie framework zistí, či má
atribút `AllowedMethods`, a ak áno, porovná ho s metódou žiadosti. Ak sa nezhoduje, akciu nespustí a vráti chybu
__405 Method Not Allowed__ (s hlavičkou `Allow`, ktorá uvádza povolené metódy).

```php
#[AllowedMethods('POST')]            // len POST
#[AllowedMethods('GET', 'POST')]     // GET aj POST (GET automaticky povoľuje aj HEAD)
```

Prečo je to dôležité? Akciu, ktorá prijíma _GET_, spustí aj obyčajný odkaz `<a href="http://localhost/?c=post&a=delete&id=5">` na cudzej
stránke, na ktorý prihlásený používateľ klikne, alebo presmerovanie, ktoré cudzia stránka vykoná sama. Prehliadač pri takom prechode
pošle aj cookie session, takže akcia sa vykoná v mene prihláseného používateľa. CSRF token sa pri _GET_ nekontroluje (pozri nižšie), takže
jedinou ochranou je, že akcia _GET_ vôbec neprijme. Akcia bez atribútu prijme ľubovoľnú metódu, preto ho uvádzajte pri každej akcii, ktorá
mení dáta (uloženie, zmazanie, odhlásenie a pod.).

> __Poznámka:__ Rovnaký výsledok dosiahnete aj ručnou kontrolou na začiatku akcie
> (`if (!$request->isPost()) { throw new HttpException(405); }`). Atribút je však kratší a hneď pri pohľade na metódu je jasné,
> ako sa dá zavolať.

> __Tip:__ Úplný a funkčný príklad správy príspevkov (vrátane kontroly vlastníka, nahrávania obrázka, flash správ a formulára s Bootstrapom)
> nájdete v repozitári [crud-example](https://github.com/thevajko/crud-example) (pozri [Ako používať framework](05-Ako-používať-framework.md#vzorový-príklad-príspevky)).

## Pohľad s formulárom

Pohľad `App/Views/Post/form.view.php`:

```php
<?php

/** @var \App\Models\Post $post */
/** @var string[] $errors */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Http\Csrf $csrf */
?>

<h1><?= $post->getId() ? 'Úprava príspevku' : 'Nový príspevok' ?></h1>

<?php if (count($errors) > 0) : ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $error) : ?>
            <div><?= e($error) ?></div>
        <?php endforeach ?>
    </div>
<?php endif ?>

<form method="post" action="<?= $link->url('post.save') ?>">
    <?= $csrf->field() ?>
    <input type="hidden" name="id" value="<?= e($post->getId()) ?>">
    <div class="mb-3">
        <label for="text" class="form-label">Text</label>
        <textarea id="text" name="text" class="form-control" required
                  maxlength="1000"><?= e($post->getText()) ?></textarea>
    </div>
    <button type="submit" class="btn btn-primary">Uložiť</button>
    <a href="<?= $link->url('post.index') ?>" class="btn btn-secondary">Späť</a>
</form>
```

> __Pozor!__ Hodnoty vo formulári (atribút `value` a obsah `<textarea>`) vždy vypisujte cez funkciu `e()`. Inak by napr. úvodzovky v texte
> pokazili HTML kód formulára a otvorili cestu pre XSS útok.

### CSRF token vo formulári

Riadok `<?= $csrf->field() ?>` vloží do formulára skryté pole `<input type="hidden" name="_token" value="...">` s náhodným __CSRF tokenom__.
Framework pri každej žiadosti _POST_ (aj _PUT_, _PATCH_ a _DELETE_) skontroluje, či token prišiel a či sa zhoduje s tokenom uloženým v session
používateľa. Chráni to pred útokom _CSRF_ (_Cross-Site Request Forgery_): cudzia stránka môže prehliadač prihláseného používateľa prinútiť odoslať
formulár do vašej aplikácie (napr. zmazať príspevok), ale nepozná jeho token. Podrobne je útok aj ochrana vysvetlená v článku
[Bezpečnosť](27-Bezpečnosť.md#zmena-dát-metódou-get-a-csrf).

Pre vás z toho vyplývajú dve pravidlá:

- __Každý formulár s `method="post"` musí obsahovať `<?= $csrf->field() ?>`.__ Premenná `$csrf` je dostupná vo všetkých pohľadoch aj layoutoch,
  podobne ako `$link`. Ak token chýba alebo je neplatný, framework akciu vôbec nezavolá a vráti chybu __403 Forbidden__ s hlásením
  „Invalid or missing CSRF token…“. Rovnakú chybu dostanete, ak bola stránka s formulárom otvorená príliš dlho a session medzitým vypršala –
  stačí stránku obnoviť a formulár odoslať znova.
- __Žiadosti _GET_ sa nekontrolujú.__ Akcia, ktorá mení dáta, preto musí prijímať len _POST_ (atribút `#[AllowedMethods('POST')]`), inak ju
  ochrana nepokryje.

Ak posielate údaje z JavaScriptu funkciou `fetch()`, token sa posiela v hlavičke `X-CSRF-Token` (pozri [JavaScript a AJAX](29-JavaScript-a-AJAX.md#csrf-token)).

> __Poznámka:__ Ak je odosielaná žiadosť väčšia ako limit PHP `post_max_size` (typicky pri nahrávaní veľkého súboru), PHP zahodí __celé__ telo
> žiadosti, teda aj CSRF token. Framework v takom prípade namiesto zavádzajúcej chyby 403 vráti chybu __413 Payload Too Large__ s vysvetlením.
> Viac v článku [Nahrávanie súborov](21-Nahrávanie-súborov.md).

## Zmazanie záznamu

Zmazanie je tiež zmena dát, preto by sa nemalo vykonávať obyčajným odkazom (metóda _GET_), ale malým formulárom. Odkazy totiž môže prehliadač alebo iný
program otvoriť aj bez vedomia používateľa a žiadosti _GET_ framework nechráni CSRF tokenom. Aj tento malý formulár musí obsahovať
`<?= $csrf->field() ?>`. Pohľad `App/Views/Post/index.view.php`:

```php
<?php

/** @var \App\Models\Post[] $posts */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Http\Csrf $csrf */
/** @var \Framework\Auth\AppUser $user */
?>

<?php if ($user->isLoggedIn()) : ?>
    <a href="<?= $link->url('post.add') ?>" class="btn btn-success mb-3">Nový príspevok</a>
<?php endif ?>

<?php foreach ($posts as $post) : ?>
    <div class="card mb-2">
        <div class="card-body">
            <p><?= e($post->getText()) ?></p>
            <?php if ($user->isLoggedIn() && $post->getUserId() === $user->getId()) : ?>
                <a href="<?= $link->url('post.edit', ['id' => $post->getId()]) ?>" class="btn btn-sm btn-primary">Upraviť</a>
                <form method="post" action="<?= $link->url('post.delete') ?>" class="d-inline"
                      data-confirm="Naozaj chcete príspevok zmazať?">
                    <?= $csrf->field() ?>
                    <input type="hidden" name="id" value="<?= e($post->getId()) ?>">
                    <button type="submit" class="btn btn-sm btn-danger">Zmazať</button>
                </form>
            <?php endif ?>
        </div>
    </div>
<?php endforeach ?>
```

Tlačidlá _Upraviť_ a _Zmazať_ sa zobrazia len pri vlastných príspevkoch. Je to však len pohodlie pre používateľa, nie ochrana: žiadosť na
`?c=post&a=edit&id=5` môže ktokoľvek napísať aj ručne. Skutočnou ochranou je kontrola `requireOwner()` v kontroléri.

Potvrdenie pred zmazaním zabezpečí krátky JavaScript, ktorý môžete pridať do súboru `public/js/script.js`. Pri odoslaní formulára s atribútom
`data-confirm` zobrazí otázku a ak používateľ odpovie „Zrušiť“, formulár sa neodošle:

```javascript
document.addEventListener('submit', (event) => {
    const message = event.target.dataset.confirm;
    if (message && !confirm(message)) {
        event.preventDefault();
    }
});
```

> __Pozor!__ JavaScript priamo v HTML kóde (napr. atribút `onsubmit="..."` alebo `onclick="..."`) prestane fungovať, ak v aplikácii zapnete
> ochranu _Content Security Policy_ (pozri [Bezpečnosť](27-Bezpečnosť.md)). JavaScript preto vždy píšte do samostatných súborov.

## Validácia

Atribúty HTML formulára, ako `required`, `maxlength` alebo `type="email"`, zlepšujú pohodlie používateľa, ale __nenahrádzajú__ kontrolu na serveri.
Používateľ ich môže v prehliadači jednoducho obísť a poslať ľubovoľné dáta. Stačí vo vývojárskych nástrojoch (F12) zmazať atribút `required`,
alebo žiadosť poslať úplne bez prehliadača, napr. nástrojom `curl` či _Postman_. Server nemá ako zistiť, či údaje prišli z vášho formulára.
Platí preto zásada: __všetko, čo prichádza od používateľa, je nedôveryhodné__. Kontrola v prehliadači slúži na pohodlie (okamžitá spätná väzba),
kontrola na serveri na bezpečnosť a správnosť dát.

Kontrolér musí vždy skontrolovať všetky údaje sám. V našom príklade to robí pomocná metóda `validate()`, ktorá vráti pole chybových hlásení.
Prázdne pole znamená, že je všetko v poriadku. Užitočné PHP funkcie:

| Kontrola | Príklad |
|---|---|
| Povinná hodnota | `trim($value) === ''` |
| Dĺžka textu (s diakritikou) | `mb_strlen($value) > 100` |
| Celé číslo | `filter_var($value, FILTER_VALIDATE_INT) === false` |
| E-mail | `filter_var($value, FILTER_VALIDATE_EMAIL) === false` |
| Hodnota z povoleného zoznamu | `!in_array($value, ['user', 'admin'], true)` |
| Formát (regulárny výraz) | `!preg_match('/^[0-9]{3} ?[0-9]{2}$/', $psc)` |
| Existencia odkazovaného záznamu | `Category::getOne($categoryId) === null` |

## Ďalšie prvky formulára

* __Zaškrtávacie pole__ (`<input type="checkbox" name="active" value="1">`) – ak nie je zaškrtnuté, prehliadač ho vôbec neodošle. Stav zistíte
  napr. takto: `$active = $request->post('active') !== null;`
* __Výber z viacerých možností__ (`<select name="category">`) – odošle sa hodnota atribútu `value` vybranej možnosti. Vždy skontrolujte, či je
  hodnota povolená.
* __Viacero hodnôt s rovnakým názvom__ – ak názov prvku končí `[]` (napr. `<input type="checkbox" name="tags[]" value="3">`), metóda `post('tags')`
  vráti pole všetkých zaškrtnutých hodnôt (alebo `null`, ak nie je zaškrtnutá žiadna).
* __Súbory__ – nahrávanie súborov je popísané v článku [Nahrávanie súborov](21-Nahrávanie-súborov.md).

## Oznámenie o úspešnom uložení

Po presmerovaní sa často zobrazuje krátka správa, napr. „Príspevok bol uložený“. Keďže presmerovanie je nová žiadosť, správu je potrebné preniesť cez
_session_. Framework na to má metódu `flash()`, ktorú zavoláte pred presmerovaním. Rozloženie stránky správu zobrazí a odstráni:

```php
        $post->save();
        $this->flash('success', 'Príspevok bol uložený.');
        return $this->redirect($this->url('post.index'));
```

Podrobnosti sú v článku [Session a cookies](22-Session-a-cookies.md#oznámenia-po-presmerovaní-flash-správy).

## Časté chyby

- __Chýbajúci atribút `name`.__ Prvok formulára bez atribútu `name` prehliadač neodošle. Atribút `id` slúži len na prepojenie s `<label>` a na
  prácu s JavaScriptom, na server sa neposiela. Ak `$request->postString('text')` vracia prázdny reťazec (a `post('text')` hodnotu `null`), skontrolujte najskôr práve toto.
- __Kontrola len v HTML.__ Atribúty `required` či `maxlength` sa dajú obísť. Bez kontroly v kontroléri sa do databázy dostanú aj neplatné údaje.
- __Výpis hodnôt bez funkcie `e()`.__ Text s úvodzovkami alebo znakom `<` pokazí formulár a umožní útok XSS (pozri [Bezpečnosť](27-Bezpečnosť.md)).
- __Zobrazenie stránky priamo po uložení.__ Bez presmerovania sa po stlačení F5 záznam uloží znova. Po úspešnom uložení vždy presmerujte.
- __Presmerovanie pri chybe.__ Naopak, ak validácia zlyhá, nepresmerúvajte, ale zobrazte formulár znova aj so zadanými údajmi. Inak používateľ
  príde o všetko, čo napísal.
- __Zmazanie odkazom.__ Akcia, ktorá maže alebo ukladá, musí mať atribút `#[AllowedMethods('POST')]`. Inak ju môže spustiť ktorýkoľvek odkaz,
  aj z cudzej stránky.
- __Dôvera v skryté pole `id`.__ Skryté pole aj `id` v URL adrese môže používateľ zmeniť rovnako ako ktorékoľvek iné. Pri úprave a mazaní
  preto vždy overte, či záznam existuje (`getPostOr404()`), aj to, či patrí prihlásenému používateľovi (`requireOwner()`). Kontrolu vlastníka
  dajte do každej akcie, ktorá so záznamom pracuje (aj do `edit`), nie len do `save`.
- __Skrytie tlačidiel namiesto kontroly.__ To, že sa tlačidlo _Zmazať_ pri cudzom príspevku nezobrazí, nič nechráni. Žiadosť sa dá poslať aj
  bez neho, kontrola musí byť v kontroléri.
- __Pretypovanie namiesto overenia.__ Útočník môže namiesto `text=...` poslať `text[]=...` a `$request->post('text')` potom vráti pole.
  Pretypovanie poľa na reťazec `(string)` vyvolá varovanie PHP, ktoré framework premení na chybu 500, a `(int)` z neho urobí číslo `1`.
  Čítajte preto hodnoty metódami `postString()` a `postInt()`, ktoré nesprávny typ odmietnu chybou 400.
- __Chýbajúci CSRF token.__ Formulár bez `<?= $csrf->field() ?>` skončí po odoslaní chybou 403 („Invalid or missing CSRF token“) a akcia sa
  vôbec nezavolá. Token potrebuje každý formulár s `method="post"`, aj malý formulár s jediným tlačidlom (zmazanie, odhlásenie).
- __Chyba 413 pri odoslaní formulára.__ Odoslané údaje (najčastejšie nahrávaný súbor) sú väčšie ako limit `post_max_size` v nastaveniach PHP.
  PHP vtedy zahodí všetky údaje formulára. Zmenšite súbor, alebo zvýšte limit (pozri [Nahrávanie súborov](21-Nahrávanie-súborov.md)).

## Zhrnutie

- Prehliadač odošle len prvky formulára s atribútom `name`. V akcii ich prečítate metódami `$request->postString()` a `postInt()`, ktoré
  overia typ (surové hodnoty vrátia `post()`, `get()` a `value()`).
- Formuláre, ktoré menia dáta, odosielajte metódou POST a akciu označte atribútom `#[AllowedMethods('POST')]` (inak chyba 405).
- Každý formulár odosielaný metódou POST musí obsahovať CSRF token `<?= $csrf->field() ?>`, inak framework vráti chybu 403.
- Údaje vždy kontrolujte na serveri. Ak nie sú v poriadku, zobrazte formulár znova s chybami a so zadanými hodnotami.
- Po úspešnom uložení presmerujte používateľa (vzor Post/Redirect/Get).
- Pridanie aj úpravu záznamu môže obsluhovať jeden pohľad a jedna akcia `save`, ktorá ich rozlíši podľa skrytého poľa `id`.
- Ak záznamy patria používateľom, každá akcia s existujúcim záznamom overí, že existuje (404) a že patrí prihlásenému používateľovi (403).
  Autora nového záznamu nastavte z prihláseného používateľa, nie z formulára.
- Hodnoty vypisované do formulára vždy ošetrite funkciou `e()`.

## Otázky a úlohy na precvičenie

1. Otvorte vývojárske nástroje prehliadača (F12), záložku _Network_, a odošlite formulár s príspevkom. Nájdite v žiadosti odoslané údaje
   (záložka _Payload_ alebo _Request_). Ako sa zmení žiadosť, ak v pohľade zmeníte `method="post"` na `method="get"`?
2. Zmažte vo vývojárskych nástrojoch z prvku `<textarea>` atribút `required` a odošlite prázdny formulár. Zachytí chybu server?
3. Pridajte do modelu `Post` a do formulára položku `title` (nadpis), ktorá je povinná a môže mať najviac 100 znakov. Doplňte validáciu.
4. Doplňte do formulára zaškrtávacie pole „Zverejniť“ a ukladajte jeho stav do stĺpca `published` (hodnota 0 alebo 1).
5. Vysvetlite, prečo akcia `delete` nemôže byť zavolaná obyčajným odkazom `<a href="...">`. Čo všetko by mohlo takýto odkaz „omylom“ otvoriť?
6. Prečo sa po neúspešnej validácii nepoužíva presmerovanie? Čo by sa stalo s údajmi, ktoré používateľ do formulára napísal?
7. Prihláste sa ako jeden používateľ, vytvorte príspevok a zapamätajte si jeho `id`. Prihláste sa ako iný používateľ (vytvorte si ho
   v _Admineri_) a otvorte ručne `?c=post&a=edit&id=...`. Akú chybu dostanete? Dočasne zakomentujte volanie `requireOwner()` v akcii `edit`
   a vyskúšajte to znova – čo všetko teraz cudzí používateľ uvidí a čo by mohol urobiť?
8. Odstráňte z formulára riadok `<?= $csrf->field() ?>` a formulár odošlite. Akú chybu dostanete? Pozrite si vo vývojárskych nástrojoch (F12),
   ako vyzerá skryté pole `_token` v správnom formulári a či sa jeho hodnota mení pri obnovení stránky.
