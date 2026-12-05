# Ukladanie dát modelu do DB

Načítať a zobraziť dáta je len polovica práce. Webová aplikácia musí dáta aj __vytvárať__ a __meniť__ – používateľ napíše nový príspevok,
opraví v ňom preklep, zmení si profil. Vo frameworku Vaííčko na to slúži jediná metóda modelu: `save()`.

V tejto kapitole sa dozviete:

- ako uložiť nový model do databázy a ako uložiť zmeny existujúceho modelu,
- ako framework rozpozná, či má použiť SQL príkaz `INSERT` alebo `UPDATE`,
- ako naplniť model hodnotami z formulára metódou `fill()` a ako sa pritom chrániť pred hromadným priradením,
- ako ošetriť neexistujúci záznam, cudzí záznam a chyby databázy.

Hodnoty z formulára čítate z objektu `Request`, ktorý dostane akcia ako parameter (napr. `$request->postString('title')`,
`$request->postInt('id', min: 1)`). Prehľad všetkých metód nájdete v kapitole [Prehľad API frameworku](30-Prehľad-tried-Request-a-Response.md).
Pamätajte, že všetko, čo prichádza z prehliadača, je __vstup od používateľa__ a môže byť čokoľvek – kontroly v HTML (`required`,
`maxlength`) sa dajú ľahko obísť, preto musí aplikácia dáta overiť na serveri.

## Pridanie nového modelu

Nový model vytvoríte príkazom `new`, nastavíte mu hodnoty a zavoláte metódu `save()`. Metóda použije SQL príkaz `INSERT`:

```php
$post = new Post();
$post->setTitle('Prvý príspevok');
$post->setText('Ahoj, svet!');
$post->setUserId($this->user->getId()); // autor je prihlásený používateľ
$post->save();
```

(`$this->user` je v kontroléri prihlásený používateľ a `getId()` vráti jeho identifikátor, pozri [Autentifikácia](25-Autentifikácia.md).)

Framework zostaví príkaz `INSERT` len zo stĺpcov, ktorých vlastnosti majú v modeli nastavenú hodnotu (nie `null`), a hodnoty odovzdá ako
parametre pripraveného príkazu:

```sql
INSERT INTO `posts` (`userId`,`title`,`text`) VALUES (:userId,:title,:text)
```

Primárny kľúč `id` má v novom modeli hodnotu `null`, a preto sa do príkazu vôbec nedostane – databáza použije ďalšiu hodnotu z `AUTO_INCREMENT`.
Po uložení framework do vlastnosti s primárnym kľúčom automaticky doplní hodnotu, ktorú vygeneroval DB server. Hneď po volaní `save()` teda
môžete použiť `$post->getId()`, napr. na presmerovanie na detail práve vytvoreného príspevku.

### Predvolené hodnoty stĺpcov (DEFAULT)

To, že sa stĺpce s hodnotou `null` do príkazu `INSERT` nezaradia, má praktický význam: databáza pre ne použije __predvolenú hodnotu__ stĺpca
(`DEFAULT`). V tabuľke `posts` dostane stĺpec `published` hodnotu `0` a stĺpec `createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`
aktuálny dátum a čas. Podobne v tabuľke `users` dostane nový používateľ rolu `user` (`DEFAULT 'user'`).

Hodnoty, ktoré takto doplnila databáza, framework hneď po vložení __načíta späť__ do modelu. Po volaní `save()` preto `$post->getCreatedAt()`
vráti čas vytvorenia a ďalšie volanie `save()` (už príkazom `UPDATE`) predvolenú hodnotu neprepíše na `NULL`.

> __Pozor!__ Pri vkladaní nového záznamu znamená `null` vo vlastnosti „nechaj hodnotu na databázu“. Do stĺpca, ktorý má `DEFAULT`, preto pri
> `INSERT` nemôžete explicitne uložiť `NULL` – vždy sa použije predvolená hodnota. Ak stĺpec `DEFAULT` nemá a nepovoľuje `NULL`, databáza príkaz
> odmietne s chybou _Field '...' doesn't have a default value_ (kód 1364). Pri úprave existujúceho záznamu (`UPDATE`) sa naopak ukladajú všetky
> stĺpce, takže hodnotu `null` uložíte ako `NULL`.

## Naplnenie modelu z formulára: fill()

Ak sa názvy polí formulára zhodujú s názvami vlastností modelu, nemusíte volať _set_ metódu pre každé pole. Metóda `fill()` nastaví vlastnosti
modelu z poľa hodnôt, typicky z celého odoslaného formulára `$request->post()`:

```php
$post->fill($request->post(), ['title', 'text', 'published']);
```

Druhý parameter je __zoznam povolených vlastností__. Prečo je potrebný? Používateľ môže do formulára pridať aj polia, ktoré v ňom nie sú – stačia
mu na to vývojárske nástroje prehliadača, kde do formulára pridá `<input name="userId" value="1">`. Bez zoznamu by sa príspevok uložil pod cudzím
menom. Tento útok sa nazýva __hromadné priradenie__ (angl. _mass assignment_). Metóda `fill()` preto nastaví len vlastnosti zo zoznamu a ostatné
polia ignoruje.

Zoznam môžete namiesto toho uviesť aj v modeli, v statickej vlastnosti `$fillable` (zoznam pri volaní má prednosť):

```php
class Post extends Model
{
    protected static ?array $fillable = ['title', 'text', 'published'];   // userId nastavuje kontrolér, nie formulár
    // ...
}
```

```php
$post->fill($request->post());   // použije Post::$fillable
```

Metóda `fill()` dodržiava tieto pravidlá:

* Ak nie je uvedený zoznam povolených vlastností (ani `$fillable`), vyhodí výnimku. Toto správanie určuje nastavenie `modelRequireFillable`
  v metóde `Configuration::framework()` (štandardne `true`); vypnúť ho neodporúčame.
* Nikdy nenastaví primárny kľúč ani statické vlastnosti. Pri úprave záznamu preto model najskôr načítajte z databázy a až potom zavolajte `fill()`.
* Hodnoty prevedie podľa typu vlastnosti: prázdne pole uloží do `?int` alebo `?float` ako `null`, číslo prijme len v platnom tvare (`"5"`,
  nie `"5abc"`), do `bool` prijme napr. `"1"`, `"0"`, `"on"`.
* __Zaškrtávacie pole:__ prehliadač nezaškrtnuté pole vôbec neodošle. Povolenú vlastnosť typu `bool`, ktorá v dátach chýba, preto `fill()`
  nastaví na `false` – inak by sa zaškrtnuté pole nedalo nikdy odškrtnúť.
* Hodnotu, ktorá k typu nesedí (aj pole hodnôt, napr. `title[]=...`), __nenastaví__ a názov vlastnosti vráti v poli:
  `$invalid = $post->fill(...)`. Tento zoznam neignorujte, inak sa záznam uloží s pôvodnou hodnotou a používateľ uvidí hlásenie o úspechu.
  Metódou validátora `$validator->addInvalid($post->fill(...))` sa z neho stanú chyby formulára (príklad nižšie).
* Obsah hodnôt (dĺžku textu, rozsah čísla, povinnosť) nekontroluje. Na to slúži trieda `Validator`
  (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md)).

> __Pozor!__ `fill()` volajte len v akciách, ktoré prijímajú výhradne _POST_ (`#[AllowedMethods('POST')]`), a len s dátami formulára
> (`$request->post()`), nikdy s parametrami z URL adresy. Prečo, vysvetľuje kapitola [Spracovanie formulárov](20-Spracovanie-formulárov.md).

> __Poznámka:__ Aplikácie z verzie 3 používali metódu `setFromRequest($request, [...])`. Stále existuje, ale je zastaraná (_deprecated_) –
> volá `fill($request->post(), [...])` a pri inej požiadavke ako _POST_ skončí chybou 405. V novom kóde používajte `fill()`.

## Ukladanie zmien v modeli

Ak chcete zmeniť existujúci záznam, model najskôr načítajte z DB, zmeňte vlastnosti, ktoré potrebujete, a uložte ho rovnakou metódou `save()`.
Teraz však metóda použije SQL príkaz `UPDATE`:

```php
$post = Post::getOneOrFail($request->postInt('id', min: 1));   // neexistuje → 404
$post->setTitle($request->postString('title'));
$post->save();
```

Metóda `getOneOrFail()` vráti model, alebo (ak záznam neexistuje) ukončí spracovanie chybou 404 (pozri
[Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md#načítanie-jedného-záznamu-getone-a-getoneorfail)).

Framework vytvorí príkaz, ktorý prepíše __všetky__ stĺpce záznamu aktuálnymi hodnotami z modelu (nielen tie, ktoré ste zmenili):

```sql
UPDATE `posts` SET `id`=:id,`userId`=:userId,`title`=:title,`text`=:text,`published`=:published,`createdAt`=:createdAt WHERE `id`=:__pk
```

```mermaid
sequenceDiagram
    participant K as Kontrolér
    participant M as Model
    participant D as Databáza
    K->>M: save()
    alt model nebol načítaný z DB (nový)
        M->>D: INSERT INTO posts (stĺpce bez null) VALUES (...)
        D-->>M: nové id (AUTO_INCREMENT)
        M->>D: SELECT stĺpcov s DEFAULT (ak nejaké chýbali)
        D-->>M: hodnoty doplnené databázou
    else model bol načítaný z DB (alebo už uložený)
        M->>D: UPDATE posts SET ... WHERE id = pôvodné id
    end
```

Ako framework vie, či má záznam vložiť, alebo zmeniť? Model si pri načítaní z DB (a po vložení novým `save()`) zapamätá svoj primárny kľúč
v internej vlastnosti. Model vytvorený príkazom `new` ju nemá. Dôsledok je dôležitý: ak vytvoríte nový objekt príkazom `new Post()`, `save()`
vždy vykoná `INSERT`. Záznam, ktorý chcete meniť, preto vždy najskôr načítajte (`getOne()`, `getOneOrFail()`).

### Smie používateľ záznam meniť?

To, že záznam existuje, ešte neznamená, že ho smie používateľ meniť. Identifikátor `id` prichádza od používateľa – stačí ho zmeniť vo
formulári alebo v URL adrese a bez kontroly by upravil cudzí príspevok. Pred zmenou preto overte vlastníka metódou kontroléra `abortUnless()`:

```php
$post = Post::getOneOrFail($request->postInt('id', min: 1));       // neexistuje → 404
$this->abortUnless($post->getUserId() === $this->user->getId());  // cudzí → 403
```

`abortUnless($podmienka)` ukončí spracovanie chybou 403 (_Forbidden_), ak podmienka neplatí. Vlastníka porovnávame podľa cudzieho kľúča
`userId` a identifikátora prihláseného používateľa, nie podľa mena – identifikátor je jedinečný a nemení sa. Viac v kapitole
[Autorizácia](26-Autorizácia.md).

## Príklad: akcia na pridanie aj úpravu

Často sa na pridanie aj úpravu používa jeden formulár a jedna akcia. Či ide o nový záznam, rozhodne skryté pole `id` vo formulári: pri novom
príspevku je prázdne, pri úprave obsahuje identifikátor. Akcia `save` kontroléra `PostController` (celý kontrolér aj s formulárom nájdete
v kapitole [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md), validáciu vysvetľuje kapitola
[Spracovanie formulárov](20-Spracovanie-formulárov.md)):

```php
use App\Models\Post;
use Framework\Http\AllowedMethods;
use Framework\Http\Request;
use Framework\Http\Responses\Response;
use Framework\Support\Validator;

// ...

    #[AllowedMethods('POST')]
    public function save(Request $request): Response
    {
        $id = $request->postInt('id', min: 1);       // prázdne pole id (nový príspevok) → null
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
        $post->save();                                // INSERT alebo UPDATE
        $this->flash('success', 'Príspevok bol uložený.');
        return $this->redirect($this->url('post.index'));
    }
```

Po uložení akcia presmeruje na zoznam príspevkov, aby obnovenie stránky neodoslalo formulár znovu (vzor Post/Redirect/Get, pozri
[Presmerovanie akcie](10-Presmerovanie-akcie.md)). Metóda `flash()` uloží oznámenie, ktoré sa zobrazí na nasledujúcej stránke.

## Chyby pri ukladaní

Ak databázový server odmietne príkaz vykonať (napr. hodnota porušuje obmedzenie `UNIQUE` alebo cudzí kľúč), metóda `save()` vyhodí výnimku
so správou _Query failed: ..._. Pôvodná výnimka `PDOException` je dostupná metódou `getPrevious()`.

Takýmto chybám predchádzajte kontrolou __pred__ uložením. Napr. jedinečnosť loginu overíte pravidlom `check()` triedy `Validator`:

```php
$validator->check('login', User::getCount('`login` = ?', [$login]) === 0, 'Toto meno už niekto používa.');
```

Obmedzenie `UNIQUE` v databáze si však ponechajte – je to poistka pre prípad, že by dvaja používatelia odoslali formulár s rovnakým loginom
v tom istom okamihu. Ak chcete aj túto zriedkavú situáciu oznámiť pri poli formulára, výnimku zachyťte a podľa kódu chyby MariaDB
(`errorInfo[1]`, kód 1062 = duplicitná hodnota) rozhodnite, či ide o duplicitu. Inú chybu pošlite ďalej:

```php
try {
    $user->save();
} catch (\Exception $e) {
    $pdoException = $e->getPrevious();
    if (!$pdoException instanceof \PDOException || ($pdoException->errorInfo[1] ?? null) !== 1062) {
        throw $e;                                    // iná chyba → chybová stránka
    }
    $validator->addError('login', 'Toto meno už niekto používa.');
}
```

> __Pozor!__ Nerozhodujte podľa `SQLSTATE` `23000` (`$e->getCode()`). Ten istý kód má aj porušenie `NOT NULL` alebo cudzieho kľúča, takže
> by ste napr. chýbajúceho autora oznámili ako „meno už niekto používa“.

Prehľad ďalších kódov chýb MariaDB a ukladanie viacerých modelov naraz v transakcii nájdete v kapitole
[Zložitejšie SQL dopyty](18-Zložitejšie-SQL-dopyty.md).

## Časté chyby

- __Nový objekt namiesto načítaného.__ Pri úprave záznamu `new Post()` nevedie k príkazu `UPDATE`, ale k `INSERT` – vznikne nový záznam.
- __Chýbajúca kontrola vlastníka.__ Bez `abortUnless()` stačí zmeniť skryté pole `id` a používateľ upraví cudzí záznam.
- __Autor z formulára.__ `userId` (alebo rolu) nikdy nedávajte do zoznamu pre `fill()`, nastavte ho v kontroléri z `$this->user->getId()`.
- __`fill()` bez zoznamu povolených vlastností.__ Skončí výnimkou _Model ... has no list of allowed properties for fill()_. Uveďte zoznam
  alebo `$fillable`.
- __Povinný stĺpec bez hodnoty.__ Vlastnosť, ktorú pri vkladaní nenastavíte, sa do príkazu `INSERT` nezaradí. Ak stĺpec nemá `DEFAULT` a je
  `NOT NULL`, databáza ohlási chybu 1364 _Field '...' doesn't have a default value_.
- __Prázdny reťazec v číselnej vlastnosti.__ Priame priradenie `''` do `?int` skončí chybou. Číslo prečítajte metódou `postInt()` (prázdne pole
  vráti `null`), alebo použite `fill()`. Pretypovanie `(int)` nepoužívajte – z prázdneho poľa urobí `0` a z `"5abc"` číslo `5`.
- __Ukladanie bez validácie.__ Framework uloží čokoľvek, čo databáza prijme. Za to, či sú dáta zmysluplné, zodpovedá vaša aplikácia.

## Zhrnutie

- Metóda `save()` uloží nový model príkazom `INSERT` a model načítaný z databázy (alebo už raz uložený) príkazom `UPDATE`.
- Pri vkladaní sa vlastnosti s hodnotou `null` vynechajú, takže sa uplatnia predvolené hodnoty stĺpcov (`DEFAULT`); framework ich aj
  vygenerovaný primárny kľúč načíta späť do modelu.
- `fill($request->post(), [...])` naplní model z formulára, ale len vlastnosti zo zoznamu povolených; nezaškrtnuté pole typu `bool` nastaví
  na `false` a vráti názvy polí s nesprávnym typom.
- Pred úpravou načítajte záznam metódou `getOneOrFail()` a overte vlastníka metódou `abortUnless()`; autora nastavte z `$this->user->getId()`.
- Pred uložením validujte dáta; duplicitu zistite vopred, zachytenie chyby 1062 je len poistka.

## Otázky a úlohy na precvičenie

1. Vytvorte akcie `add` a `save` pre model `Post` (podľa kapitoly [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md)) a
   overte, že po uložení nového príspevku vráti `$post->getId()` vygenerované číslo a `getCreatedAt()` čas doplnený databázou. Zmení sa dátum
   vytvorenia pri úprave príspevku?
2. Vyskúšajte útok hromadným priradením: vo vývojárskych nástrojoch pridajte do formulára pole `userId` s identifikátorom iného používateľa
   a odošlite ho. Komu bude príspevok patriť a prečo?
3. Zaškrtnite vo formulári pole „Zverejnený“, uložte, potom ho odškrtnite a uložte znova. Overte v _Admineri_ hodnotu stĺpca `published`.
   Čo by sa stalo, keby `fill()` chýbajúce pole ignorovala?
4. Prečo framework pri úprave záznamu nepoužije hodnotu `id` z formulára priamo, ale vyžaduje načítanie modelu?
5. Prihláste sa ako iný používateľ a skúste upraviť príspevok používateľa _admin_ zmenou skrytého poľa `id`. Akú chybu dostanete?
