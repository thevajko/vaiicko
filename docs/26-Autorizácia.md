# Autorizácia

V kapitole [Autentifikácia](25-Autentifikácia.md) ste sa naučili zistiť, __kto__ je používateľ. To však väčšinou nestačí: administráciu smie
otvoriť len administrátor a príspevok smie upravovať len jeho autor. Rozhodovanie o tom, __čo smie__ konkrétny používateľ urobiť, sa nazýva
__autorizácia__ (angl. _authorization_).

V tejto kapitole sa dozviete:

- kedy framework volá metódu `authorize()` a čo sa stane, ak vráti `false`,
- prečo je každý kontrolér predvolene prístupný len prihláseným a ako povoliť verejné akcie,
- ako obmedziť akcie podľa roly používateľa (metóda `authorize()`),
- ako overiť vlastníka záznamu (metóda `abortUnless()` v akcii),
- prečo treba prístup kontrolovať na serveri, aj keď sú tlačidlá v pohľade skryté.

Vo Vaííčku sa autorizácia robí na dvoch miestach, každé na niečo iné:

| Otázka | Príklad | Kde | Ako |
|---|---|---|---|
| Smie používateľ spustiť túto __akciu__? | „Administráciu otvorí len admin.“ | metóda `authorize()` kontroléra | `return $this->user->isLoggedIn() && $this->user->isAdmin();` |
| Smie používateľ pracovať s týmto __záznamom__? | „Príspevok upraví len jeho autor.“ | akcia, hneď po načítaní záznamu | `$this->abortUnless($post->getUserId() === $this->user->getId());` |

Metóda `authorize()` sa volá skôr, ako akcia načíta záznam z databázy, preto o vlastníkovi rozhodnúť nevie – to urobí až akcia.

## Základné princípy autorizácie

Skôr než sa pustíte do kódu, osvojte si tri zásady, ktoré platia v každom frameworku a programovacom jazyku:

1. __Kontrola na serveri.__ Používateľ má plnú kontrolu nad svojím prehliadačom. Môže zadať ľubovoľnú URL adresu, upraviť HTML formulár vo
   vývojárskych nástrojoch alebo poslať požiadavku úplne bez prehliadača (napr. nástrojom `curl`). O prístupe preto musí vždy rozhodnúť server.
2. __Predvolene zakázať__ (angl. _deny by default_). Je bezpečnejšie vymenovať, čo je povolené, a všetko ostatné zakázať, ako naopak. Ak na
   niečo zabudnete, aplikácia bude „príliš prísna“ (čo hneď spozorujete), a nie „príliš benevolentná“ (čo spozoruje až útočník). Podľa tejto
   zásady sa správa aj samotný framework.
3. __Najmenšie oprávnenia__ (angl. _least privilege_). Každý používateľ má mať prístup len k tomu, čo nevyhnutne potrebuje.

## Ako framework volá metódu authorize()

Metóda `authorize()` sa volá __pred každou akciou__ kontroléra. Framework najskôr podľa URL adresy zistí kontrolér a akciu, potom zavolá
`authorize()` s objektom požiadavky a názvom akcie a až keď metóda vráti `true`, skontroluje HTTP metódu a CSRF token a spustí akciu
(celý životný cyklus požiadavky opisuje kapitola [Architektúra frameworku](04-Architektúra-frameworku.md)). Ak vráti `false`, akcia sa
nevykoná a výsledok závisí od toho, kto požiadavku poslal:

- __neprihlásený používateľ__ je presmerovaný na prihlasovaciu stránku (adresa z parametra `loginUrl` v `Configuration::framework()`). Framework si
  pritom zapamätá, kam chcel ísť, a po prihlásení ho tam vráti (pozri
  [Návrat na pôvodnú stránku po prihlásení](25-Autentifikácia.md#návrat-na-pôvodnú-stránku-po-prihlásení)). Ak `loginUrl` nie je nastavená
  (`null`), dostane chybu _403 Forbidden_,
- __neprihlásený používateľ pri požiadavke z JavaScriptu__ (`fetch()`, AJAX, požiadavka na JSON) dostane chybu _401 Unauthorized_, pretože
  presmerovanie by JavaScript potichu nasledoval a namiesto dát by dostal HTML prihlasovacej stránky so stavom 200,
- __prihlásený používateľ__ dostane chybu _403 Forbidden_.

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant A as App
    participant C as Kontrolér
    P->>A: GET ?c=admin
    A->>C: authorize(request, "index")
    alt vráti true
        A->>C: index(request)
        C-->>A: Response
        A-->>P: 200 OK
    else vráti false a používateľ nie je prihlásený
        A-->>P: presmerovanie na loginUrl (fetch/AJAX: 401 Unauthorized)
    else vráti false a používateľ je prihlásený
        A-->>P: 403 Forbidden
    end
```

> __Prečo rôzne výsledky?__ Neprihlásenému používateľovi framework nevie povedať, či by akciu smel vykonať – nevie totiž, kto to je. Preto ho
> pošle prihlásiť sa. Prihlásený používateľ je už známy a ak akciu vykonať nesmie, prihlásenie mu nepomôže, a tak dostane chybu 403.
> V terminológii HTTP to zodpovedá rozdielu medzi kódmi _401 Unauthorized_ (neviem, kto si) a _403 Forbidden_ (viem, kto si, ale nesmieš).

## Predvolene len pre prihlásených

Predvolená implementácia v triede `Framework\Core\BaseController` vracia `$this->user->isLoggedIn()`, teda __každý kontrolér je bez ďalšej
úpravy prístupný len prihláseným používateľom__. Tomuto prístupu sa hovorí _secure by default_ (predvolene bezpečné).

Predstavte si opačný prístup, keď by bol každý kontrolér predvolene verejný. Stačí, aby ste pri novom kontroléri (napr. `UserController` na
správu používateľov) zabudli doplniť metódu `authorize()`, a jeho akcie by mohol spustiť ktokoľvek z internetu. Takú chybu na prvý pohľad
nevidno – aplikácia funguje, len je otvorená všetkým. Pri predvolenom zákaze je zabudnutie neškodné a hneď viditeľné: stránka vás presmeruje
na prihlásenie a vy si uvedomíte, že ste prístup nedoriešili.

> __Pozor!__ Nový kontrolér, ktorý má byť verejný (napr. zoznam produktov), bez metódy `authorize()` neprihláseného návštevníka presmeruje na
> prihlasovaciu stránku. Nie je to chyba frameworku – verejné akcie musíte povoliť __explicitne__.

Verejné akcie povolíte prekrytím metódy `authorize()`:

```php
// celý kontrolér je verejný (takto to robia vzorové HomeController a AuthController)
public function authorize(Request $request, string $action): bool
{
    return true;
}
```

```php
// akciu index vidí každý, ostatné akcie len prihlásený používateľ
public function authorize(Request $request, string $action): bool
{
    return $action === 'index' || $this->user->isLoggedIn();
}
```

Ak má byť kontrolér prístupný všetkým prihláseným používateľom (napr. vzorový `DashboardController`), metódu `authorize()` prekrývať nemusíte.

## Roly používateľov

> __Pozor!__ Prihlásenie nie je oprávnenie. Prihlásenie hovorí, __kto__ používateľ je, oprávnenie, __čo__ smie robiť. Ak vytvoríte
> administráciu a necháte predvolenú `authorize()`, pustí do nej __každého__ prihláseného používateľa – aj čerstvo zaregistrovaného.

Vzorová tabuľka `users` má stĺpec `role` (`'user'` alebo `'admin'`) a model `User` metódu `isAdmin()`. Kontrolér, ktorý smie používať len
administrátor, overí rolu v metóde `authorize()`:

```php
<?php

namespace App\Controllers;

use App\Models\User;
use Framework\Core\BaseController;
use Framework\Http\Request;
use Framework\Http\Responses\Response;

class AdminController extends BaseController
{
    // všetky akcie len pre administrátora
    public function authorize(Request $request, string $action): bool
    {
        return $this->user->isLoggedIn() && $this->user->isAdmin();
    }

    public function index(Request $request): Response
    {
        return $this->html(['users' => User::getAll(orderBy: '`login`')]);
    }
}
```

Volanie `$this->user->isAdmin()` sa prepošle modelu `User` prihláseného používateľa, ktorý framework pri tejto požiadavke načítal z databázy,
takže zmena roly v databáze platí okamžite. Poradie podmienok je dôležité: pre neprihláseného používateľa by `isAdmin()` skončilo výnimkou,
operátor `&&` ho však pri `false` z `isLoggedIn()` vôbec nezavolá.

Ak má kontrolér verejné aj administrátorské akcie, rozlíšte ich podľa názvu akcie:

```php
// zoznam a detail vidí každý, ostatné akcie len administrátor
public function authorize(Request $request, string $action): bool
{
    if (in_array($action, ['index', 'detail'], true)) {
        return true;
    }
    return $this->user->isLoggedIn() && $this->user->isAdmin();
}
```

Všimnite si, že metóda vymenúva __povolené__ verejné akcie a všetko ostatné (aj akcie, ktoré pridáte neskôr) smie len administrátor. Keby ste
naopak vymenovali zakázané akcie (`if ($action === 'delete') ...`), nová akcia by bola automaticky verejná.

> __Poznámka:__ Ak namiesto `DbAuthenticator` používate `DummyAuthenticator` (aplikácia bez databázy), identita (trieda `DummyUser`) metódu
> `isAdmin()` nemá, takže jej volanie skončí výnimkou _„Method isAdmin does not exist on current identity.“_

## Autorizácia podľa vlastníka záznamu

Typické zadanie: zoznam príspevkov vidí každý, pridávať príspevky smie každý prihlásený používateľ, ale upraviť a zmazať príspevok smie len
jeho autor.

Aby aplikácia vedela, kto príspevok vytvoril, tabuľka `posts` obsahuje __cudzí kľúč__ `userId`, ktorý odkazuje na `id` používateľa v tabuľke
`users`, a model `Post` má metódy `getUserId()` a `setUserId()` (vzorová tabuľka a model sú v kapitole
[Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md)). Identifikátor prihláseného používateľa vráti `$this->user->getId()`.

Metóda `authorize()` vlastníka overiť nevie – záznam ešte nie je načítaný. Rozhodne len o tom, kto smie akciu spustiť, a vlastníka
skontroluje __každá akcia, ktorá pracuje s existujúcim záznamom__, hneď po jeho načítaní:

```php
// zoznam vidí každý, ostatné akcie len prihlásený používateľ (vlastníka kontrolujú akcie)
public function authorize(Request $request, string $action): bool
{
    return $action === 'index' || $this->user->isLoggedIn();
}

public function edit(Request $request): Response
{
    $post = Post::getOneOrFail($request->getInt('id', min: 1));           // neexistuje → 404
    $this->abortUnless($post->getUserId() === $this->user->getId());     // cudzí → 403
    return $this->html(['post' => $post, 'errors' => []], 'form');
}
```

Metóda `getOneOrFail()` načíta príspevok, a ak neexistuje, framework vráti chybu _404 Not Found_. Metóda `abortUnless()` z triedy
`BaseController` ukončí akciu chybou _403 Forbidden_, ak podmienka neplatí. Rovnaké dva riadky patria do akcií `save` (pri úprave
existujúceho príspevku) a `delete` – celý kontrolér `PostController` je v kapitole
[Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md). Signatúra metódy je
`abortUnless(bool $condition, int $statusCode = 403, ?string $message = null)`, iný stavový kód alebo text chyby teda môžete zadať, ak treba.

Práve kontrola vlastníka záznamu je to, na čo sa najčastejšie zabúda. Ak by kontrolér overoval len prihlásenie, prihlásený používateľ by mohol
v URL adrese zmeniť `id=5` na `id=6` a upraviť cudzí príspevok. Tejto zraniteľnosti sa hovorí _IDOR_ (_Insecure Direct Object Reference_)
a patrí medzi najčastejšie chyby webových aplikácií (pozri aj [Bezpečnosť](27-Bezpečnosť.md)).

> __Pozor!__ Vlastníka kontrolujte vo __všetkých__ akciách, ktoré so záznamom pracujú, nielen v akcii, ktorá zobrazí formulár. Útočník
> formulár nepotrebuje – požiadavku na `save` alebo `delete` s cudzím `id` pošle priamo.

> __Prečo identifikátor, a nie meno?__ Vlastníka by bolo možné ukladať aj ako login autora a porovnávať ho s `$this->user->getName()`.
> Identifikátor je však lepšia voľba: je __jedinečný__ a __nemenný__. Meno si používateľ môže zmeniť (a jeho príspevky by mu „zmizli“),
> prípadne sa po zmazaní účtu môže rovnaké meno zaregistrovať znova (a nový používateľ by zdedil cudzie príspevky).

Autora __nového__ príspevku nastavte v akcii z prihláseného používateľa, nikdy nie z hodnoty poslanej z formulára:

```php
$post = new Post();
$post->setUserId($this->user->getId());   // autor je prihlásený používateľ, nikdy hodnota z formulára
```

Vlastnosť `userId` preto nesmie byť v zozname povolených polí metódy `fill()` (pozri [Bezpečnosť](27-Bezpečnosť.md)).

### Rola a vlastník spolu

Ak smie administrátor upraviť akýkoľvek príspevok a bežný používateľ len svoj, podmienky v akcii spojte operátorom `||`:

```php
$this->abortUnless($post->getUserId() === $this->user->getId() || $this->user->isAdmin());
```

Používateľ je tu určite prihlásený (zabezpečila to metóda `authorize()`), takže volanie `isAdmin()` je bezpečné.

## Autorizácia v pohľadoch

Používateľovi je vhodné nezobrazovať odkazy a tlačidlá na akcie, ktoré nemôže vykonať. V pohľade na to použite premennú `$user` a rovnakú
podmienku ako v kontroléri. Zoznam príspevkov, v ktorom vidí tlačidlá _Upraviť_ a _Zmazať_ len autor príspevku:

```php
<?php

/** @var \App\Models\Post[] $posts */
/** @var \Framework\Auth\AppUser $user */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Http\Csrf $csrf */
/** @var \Framework\Support\View $view */

$view->setTitle('Príspevky');
?>

<?php if ($user->isLoggedIn()) : ?>
    <a href="<?= $link->url('post.add') ?>" class="btn btn-success mb-3">Nový príspevok</a>
<?php endif ?>

<?php foreach ($posts as $post) : ?>
    <div class="card card-body mb-2">
        <h2 class="h5"><?= e($post->getTitle()) ?></h2>
        <p><?= e($post->getText()) ?></p>

        <?php if ($user->isLoggedIn() && $post->getUserId() === $user->getId()) : ?>
            <div>
                <a href="<?= $link->url('post.edit', ['id' => $post->getId()]) ?>" class="btn btn-sm btn-primary">Upraviť</a>
                <form method="post" action="<?= $link->url('post.delete') ?>" class="d-inline"
                      data-confirm="Naozaj zmazať tento príspevok?">
                    <?= $csrf->field() ?>
                    <input type="hidden" name="id" value="<?= e($post->getId()) ?>">
                    <button type="submit" class="btn btn-sm btn-danger">Zmazať</button>
                </form>
            </div>
        <?php endif ?>
    </div>
<?php endforeach ?>
```

Atribút `data-confirm` formulára zobrazí pred zmazaním potvrdzovacie okno – obsluhu má už súbor `public/js/script.js` zo šablóny.

> __Pozor!__ Skrytie tlačidla v pohľade __nie je__ zabezpečenie. Používateľ môže URL adresu akcie zadať do prehliadača priamo alebo formulár
> poslať bez vašej stránky. Každú akciu preto musí chrániť kontrolér (`authorize()` a `abortUnless()`), skrývanie v pohľade slúži len na
> pohodlie používateľa.

## Časté chyby

- __Chýbajúca metóda `authorize()` vo verejnom kontroléri.__ Kontrolér bez nej je prístupný len prihláseným, takže neprihlásený návštevník
  je presmerovaný na prihlásenie. Verejné akcie povoľte explicitne.
- __Administrácia bez kontroly roly.__ Predvolená `authorize()` pustí každého prihláseného. Doplňte `&& $this->user->isAdmin()`.
- __Kontrola len prihlásenia, nie vlastníka.__ Prihlásený používateľ zmení `id` v URL adrese a upraví alebo zmaže cudzí záznam.
- __Vlastník skontrolovaný len v akcii `edit`.__ Akcie `save` a `delete` musia vlastníka skontrolovať tiež.
- __Vymenované zakázané akcie namiesto povolených.__ Podmienka `return $action !== 'delete' || ...` povolí každú novú akciu. Vymenujte
  verejné akcie a pre všetky ostatné vyžadujte prihlásenie či rolu.
- __Rola alebo autor z formulára.__ Hodnoty, podľa ktorých sa rozhoduje o prístupe, musia pochádzať od prihláseného používateľa
  (`$this->user`) alebo z databázy, nikdy z požiadavky.
- __Volanie `isAdmin()` (alebo inej metódy modelu `User`) pred overením prihlásenia__ spôsobí výnimku namiesto presmerovania na prihlásenie.
  Metódy `getId()` a `getName()` vrátia bez prihlásenia `null`, takže porovnanie `$post->getUserId() === $user->getId()` je pre
  neprihláseného jednoducho `false`.

## Zhrnutie

- Autorizácia rozhoduje, čo smie prihlásený (alebo anonymný) používateľ urobiť.
- Framework volá `authorize($request, $action)` pred každou akciou. Pri `false` neprihláseného presmeruje na prihlásenie (požiadavke
  z JavaScriptu vráti 401), prihlásenému vráti 403.
- Predvolene `BaseController` povoľuje akcie len prihláseným (_secure by default_). Verejné akcie vymenujte v `authorize()`, všetko ostatné
  nechajte zakázané.
- Rolu overte v `authorize()`: `return $this->user->isLoggedIn() && $this->user->isAdmin();`
- Vlastníka záznamu overte v akcii po jeho načítaní: `Post::getOneOrFail(...)` a
  `$this->abortUnless($post->getUserId() === $this->user->getId());`
- Skrývanie tlačidiel v pohľade je len pre pohodlie, ochranu zabezpečuje kontrolér.

## Otázky a úlohy na precvičenie

1. Aký je rozdiel medzi chybou _401_ a _403_? Kedy framework používateľa presmeruje, kedy vráti chybu 401 a kedy 403?
2. Vytvorte kontrolér `AdminController` so zoznamom používateľov podľa tejto kapitoly. Overte, že ho otvorí len _admin_, iný prihlásený
   používateľ (napr. zaregistrovaný podľa kapitoly [Autentifikácia](25-Autentifikácia.md)) dostane _403_ a neprihlásený je presmerovaný na
   prihlásenie.
3. Pridajte do menu v rozložení odkaz na administráciu, ktorý vidí len administrátor.
4. V aplikácii s príspevkami z kapitoly [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md) sa prihláste ako dvaja rôzni
   používatelia a overte, že druhý nemôže upraviť príspevok prvého ani po ručnej zmene `id` v URL adrese. Aký stavový kód dostane?
5. Rozšírte kontrolu vlastníka tak, aby administrátor smel upravovať a mazať všetky príspevky. Upravte aj podmienku v pohľade.
6. Vytvorte nový kontrolér `ProductController` bez metódy `authorize()` a otvorte ho bez prihlásenia. Čo sa stane a prečo? Upravte ho tak, aby
   zoznam produktov videl každý.

## Pre pokročilých

### Pravidlo v modeli

Ak sa rovnaká podmienka opakuje v kontroléri aj vo viacerých pohľadoch (napr. „autor alebo administrátor“), môžete ju presunúť do modelu
a zapísať ju len raz:

```php
// v triede Post
public function canEdit(AppUser $user): bool
{
    return $user->isLoggedIn() && ($this->userId === $user->getId() || $user->isAdmin());
}
```

V akcii potom napíšete `$this->abortUnless($post->canEdit($this->user));` a v pohľade `<?php if ($post->canEdit($user)) : ?>`. Model tým
však začne závisieť od triedy frameworku `Framework\Auth\AppUser` (riadok `use` na začiatku triedy).

### Rozhodovanie podľa akcie v jednej metóde

Pri kontroléri s mnohými akciami a rôznymi pravidlami môže byť prehľadnejší výraz `match` (porovnáva striktne a pri neznámej hodnote použije
vetvu `default`):

```php
public function authorize(Request $request, string $action): bool
{
    return match ($action) {
        'index', 'detail' => true,
        'add', 'edit', 'save', 'delete' => $this->user->isLoggedIn(),
        'stats' => $this->user->isLoggedIn() && $this->user->isAdmin(),
        default => false,   // nová akcia je zakázaná, kým pre ňu nedoplníte pravidlo
    };
}
```

Vetva `default => false` dôsledne uplatňuje zásadu _deny by default_ aj vnútri kontroléra. Kontrolu vlastníka záznamu do `authorize()`
nepresúvajte – záznam by ste museli načítať dvakrát (v `authorize()` aj v akcii) a v `authorize()` sa ľahko zabudne na niektorú z akcií.
