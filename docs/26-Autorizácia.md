# Autorizácia

V kapitole [Autentifikácia](25-Autentifikácia.md) ste sa naučili zistiť, __kto__ je používateľ. To však väčšinou nestačí. Pri niektorých aplikáciách
je nutné riešiť prístup komplikovanejším spôsobom, len informácia, či je používateľ prihlásený, alebo nie, nestačí. Napr. ak by mali jednotliví
používatelia v aplikácii definované role, tak môžete chcieť, aby používateľ _admin_ mal dostupné iné akcie ako „bežný“ používateľ. Alebo príspevok
smie upravovať len jeho autor. Rozhodovanie o tom, __čo smie__ konkrétny používateľ urobiť, sa nazýva __autorizácia__ (angl. _authorization_).
Framework na tento účel používa metódu `authorize()`, ktorá bola uvedená aj v článku [Autentifikácia](25-Autentifikácia.md).

V tejto kapitole sa dozviete:

- kedy a ako framework volá metódu `authorize()` a čo sa stane, ak vráti `false`,
- ako povoliť akcie podľa prihlásenia, roly používateľa a vlastníctva záznamu,
- prečo treba prístup kontrolovať na serveri, aj keď sú tlačidlá v pohľade skryté,
- akých chýb sa pri autorizácii najčastejšie dopúšťajú začínajúci vývojári.

## Základné princípy autorizácie

Skôr než sa pustíte do kódu, osvojte si tri zásady, ktoré platia v každom frameworku a programovacom jazyku:

1. __Kontrola na serveri.__ Používateľ má plnú kontrolu nad svojím prehliadačom. Môže zadať ľubovoľnú URL adresu, upraviť HTML formulár vo
   vývojárskych nástrojoch alebo poslať žiadosť úplne bez prehliadača (napr. nástrojom `curl`). O prístupe preto musí vždy rozhodnúť server.
2. __Predvolene zakázať__ (angl. _deny by default_). Je bezpečnejšie vymenovať, čo je povolené, a všetko ostatné zakázať, ako naopak. Ak na
   niečo zabudnete, aplikácia bude „príliš prísna“ (čo hneď spozorujete), a nie „príliš benevolentná“ (čo spozoruje až útočník). Podľa tejto
   zásady sa správa aj samotný framework – pozri [Predvolene len pre prihlásených](#predvolene-len-pre-prihlásených).
3. __Najmenšie oprávnenia__ (angl. _least privilege_). Každý používateľ má mať prístup len k tomu, čo nevyhnutne potrebuje.

## Ako framework volá metódu authorize()

Metóda `authorize()` sa volá __pred každou akciou__ kontroléra. Framework najskôr podľa URL adresy zistí kontrolér a akciu, potom zavolá
`authorize()` s objektom žiadosti a názvom akcie a až keď metóda vráti `true`, spustí samotnú akciu. Ak vráti `false`, akcia sa nevykoná
a výsledok závisí od toho, kto žiadosť poslal:

- __neprihlásený používateľ__ je presmerovaný na prihlasovaciu stránku (adresa z parametra `loginUrl` v `Configuration::framework()`). Framework si
  pritom zapamätá, kam chcel ísť, a po prihlásení ho tam vráti (pozri
  [Návrat na pôvodnú stránku po prihlásení](25-Autentifikácia.md#návrat-na-pôvodnú-stránku-po-prihlásení)). Ak `loginUrl` nie je nastavená
  (`null`), dostane chybu _403 - Forbidden_,
- __neprihlásený používateľ pri požiadavke z JavaScriptu__ (`fetch()`, AJAX, požiadavka na JSON) dostane chybu _401 - Unauthorized_, pretože
  presmerovanie by JavaScript potichu nasledoval a namiesto dát by dostal HTML prihlasovacej stránky so stavom 200,
- __prihlásený používateľ__ dostane chybu _403 - Forbidden_.

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant A as App
    participant C as Kontrolér
    P->>A: GET ?c=post&a=edit&id=5
    A->>C: authorize(request, "edit")
    alt vráti true
        A->>C: edit(request)
        C-->>A: Response
        A-->>P: 200 OK (formulár na úpravu)
    else vráti false a používateľ nie je prihlásený
        A-->>P: presmerovanie na loginUrl (fetch/AJAX: 401 Unauthorized)
    else vráti false a používateľ je prihlásený
        A-->>P: 403 Forbidden
    end
```

> __Prečo rôzne výsledky?__ Neprihlásenému používateľovi framework nevie povedať, či by akciu smel vykonať – nevie totiž, kto to je. Preto ho
> pošle prihlásiť sa. Prihlásený používateľ je už známy a ak akciu vykonať nesmie, prihlásenie mu nepomôže, a tak dostane chybu 403.
> V terminológii HTTP to zodpovedá rozdielu medzi kódmi _401 Unauthorized_ (neviem, kto si) a _403 Forbidden_ (viem, kto si, ale nesmieš).
> Prehliadaču framework namiesto kódu 401 posiela rovno presmerovanie na prihlásenie, lebo človek s chybovou stránkou nič neurobí. JavaScript
> však kód 401 dostane, aby naň mohol reagovať sám (pozri [JavaScript a AJAX](29-JavaScript-a-AJAX.md)).

## Predvolene len pre prihlásených

Predvolená implementácia v triede `Framework\Core\BaseController` vracia `$this->user->isLoggedIn()`, teda __každý kontrolér je bez ďalšej
úpravy prístupný len prihláseným používateľom__. Tomuto prístupu sa hovorí _secure by default_ (predvolene bezpečné).

Prečo to tak je? Predstavte si opačný prístup, keď by bol každý kontrolér predvolene verejný. Stačí, aby ste pri novom kontroléri (napr.
`UserController` na správu používateľov) zabudli doplniť metódu `authorize()`, a jeho akcie by mohol spustiť ktokoľvek z internetu. Takú chybu
na prvý pohľad nevidno – aplikácia funguje, len je otvorená všetkým. Pri predvolenom zákaze je zabudnutie neškodné a hneď viditeľné: stránka
vás presmeruje na prihlásenie a vy si uvedomíte, že ste prístup nedoriešili.

Verejný kontrolér alebo verejné akcie preto musíte povoliť __explicitne__ prekrytím metódy `authorize()`:

```php
// celý kontrolér je verejný (takto to robia vzorové HomeController a AuthController)
public function authorize(Request $request, string $action): bool
{
    return true;
}
```

```php
// akciu index vidí každý, ostatné len prihlásený používateľ
public function authorize(Request $request, string $action): bool
{
    return $action === 'index' || $this->user->isLoggedIn();
}
```

Ak má byť kontrolér prístupný všetkým prihláseným používateľom (napr. vzorový `DashboardController`), metódu `authorize()` prekrývať nemusíte.

> __Pozor!__ Prihlásenie nie je oprávnenie. Prihlásenie hovorí, __kto__ používateľ je, oprávnenie, __čo__ smie robiť. Ak vytvoríte
> administráciu (napr. `AdminController`), predvolená `authorize()` do nej pustí každého prihláseného používateľa. Rolu musíte overiť sami,
> a to pri každej požiadavke:
>
> ```php
> public function authorize(Request $request, string $action): bool
> {
>     return $this->user->isLoggedIn() && $this->user->isAdmin();
> }
> ```

> __Pozor!__ Ak vytvoríte nový kontrolér, ktorý má byť verejný (napr. stránka s kontaktmi alebo zoznam produktov), a zabudnete v ňom prekryť
> metódu `authorize()`, neprihlásený návštevník bude presmerovaný na prihlasovaciu stránku. Nie je to chyba frameworku – stačí prístup povoliť.

## Autorizácia podľa vlastníka záznamu

V tejto metóde je možné implementovať autorizačnú logiku pre všetky akcie príslušného kontroléra. V zadaní aplikácie môže byť napr. podmienka, že príspevok
môže editovať a zmazať len používateľ, ktorý ho vytvoril, ale pridávať príspevok môžu všetci prihlásení používatelia a zoznam príspevkov môže vidieť
ktokoľvek.

Aby aplikácia vedela, kto príspevok vytvoril, musí si to pri ňom pamätať. Tabuľka `posts` preto obsahuje __cudzí kľúč__ `userId`, ktorý odkazuje
na identifikátor (`id`) používateľa v tabuľke `users`, a model `Post` má zodpovedajúci atribút `$userId` s metódami `getUserId()` a `setUserId()`
(pozri [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md)). Identitou prihláseného používateľa je model `User` z kapitoly
[Autentifikácia](25-Autentifikácia.md), takže jeho identifikátor získate volaním `$this->user->getId()`.

> __Prečo identifikátor, a nie meno?__ Vlastníka by bolo možné ukladať aj ako login autora a porovnávať ho s `$this->user->getName()`. Identifikátor
> je však lepšia voľba: je __jedinečný__ a __nemenný__. Meno si používateľ môže zmeniť (a jeho príspevky by mu „zmizli“), prípadne sa po zmazaní
> účtu môže rovnaké meno zaregistrovať znova (a nový používateľ by zdedil cudzie príspevky). Cudzí kľúč navyše umožní databáze kontrolovať
> referenčnú integritu a príspevky ľahko spojiť s údajmi o používateľovi.

Kontrolér v článku [Spracovanie formulárov](20-Spracovanie-formulárov.md) to rieši tak, že `authorize()` overí len prihlásenie a vlastníka
kontroluje každá akcia pomocnou metódou `requireOwner()` (chyba 403). Celú autorizáciu je však možné sústrediť aj do metódy `authorize()`:

```php
public function authorize(Request $request, string $action): bool
{
    switch ($action) {
        case 'index':
            return true;
        case 'add':
            return $this->user->isLoggedIn();
        case 'edit':
        case 'save':
        case 'delete':
            if (!$this->user->isLoggedIn()) {
                return false;
            }
            // edit dostane id v odkaze (GET), save a delete z formulára (POST); prázdne id → null, neplatné → chyba 400
            $id = $action === 'edit' ? $request->getInt('id', min: 1) : $request->postInt('id', min: 1);
            if ($id === null) {
                return $action === 'save'; // ukladanie nového príspevku
            }
            $post = Post::getOne($id);
            // neexistujúci príspevok povolíme, akcia sama vráti chybu 404
            return $post === null || $post->getUserId() === $this->user->getId();
        default:
            return false;
    }
}
```

Prejdite si logiku krok za krokom:

- Zoznam príspevkov (`index`) je verejný, preto vždy `true`.
- Formulár na nový príspevok (`add`) smie otvoriť každý prihlásený.
- Pri úprave, uložení a zmazaní sa najskôr vyžaduje prihlásenie. Ak žiadosť neobsahuje `id` (hodnota `null`), ide o ukladanie nového príspevku, čo
  smie len akcia `save`. Inak sa príspevok načíta z databázy a identifikátor jeho autora (`userId`) sa porovná s identifikátorom prihláseného
  používateľa.
- Všetky ostatné akcie sú zakázané (`default`).

Práve kontrola vlastníka záznamu je to, na čo sa najčastejšie zabúda. Ak by kontrolér overoval len prihlásenie, prihlásený používateľ by mohol
v URL adrese zmeniť `id=5` na `id=6` a upraviť cudzí príspevok. Tejto zraniteľnosti sa hovorí _IDOR_ (_Insecure Direct Object Reference_) a patrí
medzi najčastejšie chyby webových aplikácií (pozri aj [Bezpečnosť](27-Bezpečnosť.md)).

> __Poznámka:__ Je dobrou praxou na koniec autorizácie pridať prípad `default`, ktorý zakáže všetky ostatné metódy (aj keď zatiaľ neexistujú). Ak budete 
> pridávať novú akciu, tak ju nebude možné spustiť, kým nepridáte spôsob jej autorizácie.  

> __Poznámka:__ V tomto príklade sa príspevok načíta z DB dvakrát, raz v metóde `authorize()` a raz v akcii. Pri jednoduchých aplikáciách to nevadí.
> Ak tomu chcete predísť, môžete načítaný model uložiť do privátneho atribútu kontroléra a v akcii ho znova použiť.

> __Pozor!__ Ak používateľ nie je prihlásený, metódy `$this->user->getId()` a `$this->user->getName()` vrátia `null`. Ak by ste však volali
> inú metódu identity (napr. `$this->user->getRole()`), framework vyhodí výnimku a nepresmeruje používateľa na prihlasovaciu stránku,
> pretože takto vytvorený kód je chybný. Preto vždy najskôr overte, či je používateľ prihlásený.

> __Tip:__ Autora nového príspevku nastavte v akcii `save` z prihláseného používateľa (`$post->setUserId($this->user->getId())`), nikdy nie
> z hodnoty poslanej z formulára. Inak by si používateľ mohol „podvrhnúť“ ľubovoľného autora a potom upravovať príspevky v jeho mene. Atribút
> `userId` preto nesmie byť v zozname `$fillable` modelu.

## Roly používateľov

Ak majú používatelia priradené roly (napr. stĺpec `role` v tabuľke `users`, pozri model `User` v článku [Autentifikácia](25-Autentifikácia.md)), rolu
prihláseného používateľa získate volaním `$this->user->getRole()`. Volanie sa prepošle objektu identity (modelu `User`), ktorý framework načítal
pri tejto žiadosti, takže zmena roly v databáze platí okamžite. Napríklad
kontrolér, v ktorom môžu zoznam a detail vidieť všetci prihlásení používatelia, ale ostatné akcie len administrátor:

```php
public function authorize(Request $request, string $action): bool
{
    if (!$this->user->isLoggedIn()) {
        return false;
    }
    return match ($action) {
        'index', 'detail' => true,
        'add', 'edit', 'save', 'delete' => $this->user->getRole() === 'admin',
        default => false,
    };
}
```

Výraz `match` (dostupný od PHP 8.0) je stručnejšou alternatívou príkazu `switch`. Porovnáva striktne (ako `===`) a ak hodnota nezodpovedá žiadnej
vetve ani vetve `default`, vyhodí výnimku – aj to pomáha neprehliadnuť zabudnutú akciu.

Ak kombinujete roly s vlastníctvom (napr. administrátor smie upraviť akýkoľvek príspevok, bežný používateľ len svoj), podmienky jednoducho spojte:

```php
return $post === null
    || $this->user->getRole() === 'admin'
    || $post->getUserId() === $this->user->getId();
```

> __Poznámka:__ Ak namiesto `DbAuthenticator` používate `DummyAuthenticator` (aplikácia bez databázy), identita (trieda `DummyUser`) metódu
> `getRole()` nemá, takže jej volanie skončí výnimkou _„Method getRole does not exist on current identity.“_

## Autorizácia v pohľadoch

Používateľovi je vhodné nezobrazovať odkazy a tlačidlá na akcie, ktoré nemôže vykonať. V pohľade na to použite premennú `$user`:

```php
<?php if ($user->isLoggedIn() && $user->getRole() === 'admin') : ?>
    <a href="<?= $link->url('post.add') ?>" class="btn btn-success">Nový príspevok</a>
<?php endif ?>

<?php if ($user->isLoggedIn() && $post->getUserId() === $user->getId()) : ?>
    <a href="<?= $link->url('post.edit', ['id' => $post->getId()]) ?>">Upraviť</a>
<?php endif ?>
```

> __Pozor!__ Skrytie odkazu v pohľade __nie je__ zabezpečenie. Používateľ môže URL adresu akcie zadať do prehliadača priamo. Každú akciu preto musí
> chrániť metóda `authorize()` v kontroléri, skrývanie v pohľade slúži len na pohodlie používateľa.

Ak sa rovnaká podmienka opakuje v kontroléri aj vo viacerých pohľadoch, oplatí sa ju presunúť do modelu, napr. metódu
`canEdit(?int $userId, ?string $role): bool` v triede `Post`. Pravidlo potom zapíšete len raz a kontrolér aj pohľad ho len zavolajú.

## Časté chyby

- __Chýbajúca metóda `authorize()` vo verejnom kontroléri.__ Kontrolér bez nej je prístupný len prihláseným, takže neprihlásený návštevník
  je presmerovaný na prihlásenie. Ak má byť kontrolér (alebo jeho časť) verejný, prístup povoľte explicitne. Pri každom novom kontroléri sa
  zamyslite, kto smie jeho akcie spúšťať – samotné prihlásenie často nestačí (roly, vlastník záznamu).
- __Kontrola len prihlásenia, nie vlastníka.__ Prihlásený používateľ zmení `id` v URL adrese a upraví alebo zmaže cudzí záznam.
- __Zabudnutá akcia `save` alebo `delete`.__ Autorizuje sa len akcia `edit` (formulár), ale akcia `save`, na ktorú formulár odosiela dáta, nie.
  Útočník formulár vôbec nepotrebuje – žiadosť na `save` pošle priamo.
- __Chýbajúci prípad `default`.__ Nová akcia pridaná neskôr je automaticky prístupná všetkým.
- __Rola alebo autor z formulára.__ Hodnoty, podľa ktorých sa rozhoduje o prístupe, musia pochádzať zo session (prihlásený používateľ) alebo
  z databázy, nikdy zo žiadosti.
- __Volanie `getRole()` (alebo inej metódy identity) pred overením prihlásenia__ spôsobí výnimku namiesto presmerovania na prihlásenie.
  Metódy `getId()` a `getName()` vrátia bez prihlásenia `null`, takže porovnanie `$post->getUserId() === $this->user->getId()` je pre
  neprihláseného jednoducho `false`.

## Zhrnutie

- Autorizácia rozhoduje, čo smie prihlásený (alebo anonymný) používateľ urobiť.
- Framework volá `authorize($request, $action)` pred každou akciou. Pri `false` neprihláseného presmeruje na prihlásenie (požiadavke z JavaScriptu
  vráti 401), prihlásenému vráti 403.
- Predvolene `BaseController` povoľuje akcie len prihláseným (_secure by default_) – verejné kontroléry a akcie musíte povoliť explicitne
  a v prekrytej metóde ostatné akcie zakázať prípadom `default`.
- Pri úprave a mazaní kontrolujte aj vlastníka záznamu, nielen prihlásenie.
- Skrývanie tlačidiel v pohľade je len pre pohodlie, ochranu zabezpečuje kontrolér.

## Otázky a úlohy na precvičenie

1. Aký je rozdiel medzi chybou _401_ a _403_? Kedy framework používateľa presmeruje, kedy vráti chybu 401 a kedy 403?
2. Pridajte do kontroléra `PostController` metódu `authorize()` podľa príkladu s vlastníkom záznamu. Prihláste sa ako dvaja rôzni používatelia
   a overte, že druhý nemôže upraviť príspevok prvého ani po ručnej zmene `id` v URL adrese.
3. Rozšírte autorizáciu tak, aby administrátor smel upravovať a mazať všetky príspevky.
4. Presuňte pravidlo „kto smie upraviť príspevok“ do metódy modelu `Post` a použite ju v kontroléri aj v pohľade.
5. Čo sa stane, ak do kontroléra pridáte novú akciu `export` a metóda `authorize()` neobsahuje prípad `default`? A čo ak ho obsahuje?
6. Vytvorte nový kontrolér `ProductController` bez metódy `authorize()` a otvorte ho bez prihlásenia. Čo sa stane a prečo? Upravte ho tak, aby
   zoznam produktov videl každý.
