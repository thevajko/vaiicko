# Ukladanie dát modelu do DB

Načítať a zobraziť dáta je len polovica práce. Webová aplikácia musí dáta aj __vytvárať__ a __meniť__ – používateľ napíše nový príspevok,
opraví v ňom preklep, zmení si profil. Vo frameworku Vaííčko na to slúži jediná metóda modelu: `save()`.

V tejto kapitole sa dozviete:

- ako uložiť nový model do databázy a ako uložiť zmeny existujúceho modelu,
- ako framework rozpozná, či má použiť SQL príkaz `INSERT` alebo `UPDATE`,
- ako naplniť model hodnotami z formulára a ako sa pritom chrániť pred hromadným priradením,
- ako ošetriť neexistujúci záznam a chyby databázy,
- ako uložiť viacero modelov naraz pomocou transakcie.

## Odkiaľ prichádzajú dáta

Hodnoty atribútov modelu, ktorý chcete do DB uložiť, je možné získať napr. z HTML formulára. Hodnoty odoslané z formulára sú dostupné pomocou
inštancie triedy `Request`, ktorú dostane akcia kontroléra ako parameter. Text z formulára odoslaného metódou _POST_ prečítate metódou
`$request->postString('text')`, celé číslo metódou `$request->postInt('id')`. Obe najskôr overia typ hodnoty a nesprávny typ odmietnu chybou
400 (pozri [Spracovanie URL GET parametrov](08-Spracovanie-URL-GET-parametrov.md#hodnoty-parametrov-sú-vždy-reťazce)). Surovú hodnotu vrátia
metódy `post()` a `value()` (tá hľadá v _POST_ aj _GET_ parametroch), potrebujete ich len výnimočne, napr. pri poli hodnôt. Prehľad všetkých
metód nájdete v kapitole [Prehľad tried Request a Response](30-Prehľad-tried-Request-a-Response.md).

> __Pamätajte:__ Všetko, čo prichádza z prehliadača, je __vstup od používateľa__ a môže byť čokoľvek – aj keď ste vo formulári použili
> `<input type="number" required>`. Kontroly v HTML sa dajú ľahko obísť, preto musí aplikácia dáta overiť na serveri.

## Pridanie nového modelu

Model je potrebné najskôr vytvoriť a potom do jeho atribútov priradiť hodnoty napr. z formulára. Keď máme vytvorený model a hodnoty jeho atribútov sú
naplnené, je možné model uložiť do DB. Na to slúži metóda `save()`. Metóda použije SQL príkaz `INSERT`. Celý postup je uvedený na nasledovnom príklade
(úryvok z akcie kontroléra `PostController`, ktorá má parameter `Request $request`):

```php
$post = new Post();
$post->setText($request->postString('text'));
$post->setUserId($this->user->getId()); // autor je prihlásený používateľ (stĺpec userId je NOT NULL)
$post->save();
```

Framework zostaví príkaz `INSERT` zo stĺpcov, ktorých atribúty majú v modeli nastavenú hodnotu (nie `null`), a hodnoty pošle ako pomenované
parametre pripraveného príkazu:

```sql
INSERT INTO `posts` (`text`) VALUES (:text)
```

Primárny kľúč `id` má v novom modeli hodnotu `null`, a preto sa do príkazu vôbec nedostane – databáza použije ďalšiu hodnotu z `AUTO_INCREMENT`.
Po uložení nového modelu framework do atribútu s primárnym kľúčom automaticky doplní hodnotu, ktorú vygeneroval DB server. Hneď po volaní
`save()` teda môžete použiť `$post->getId()`, napr. na presmerovanie na detail práve vytvoreného príspevku.

### Predvolené hodnoty stĺpcov (DEFAULT)

To, že sa stĺpce s hodnotou `null` do príkazu `INSERT` nezaradia, má praktický význam: databáza pre ne použije __predvolenú hodnotu__ stĺpca
(`DEFAULT`). Ak má napr. tabuľka `users` stĺpec `role VARCHAR(20) NOT NULL DEFAULT 'user'` a vy atribút `role` v modeli nenastavíte, nový
používateľ dostane rolu `user`. Podobne stĺpec `created_at DATETIME DEFAULT CURRENT_TIMESTAMP` dostane aktuálny dátum a čas.

Hodnoty, ktoré takto doplnila databáza, framework hneď po vložení __načíta späť__ do modelu. Po volaní `save()` preto `$user->getRole()` vráti
`'user'` a ďalšie volanie `save()` (už príkazom `UPDATE`) predvolenú hodnotu neprepíše na `NULL`.

> __Pozor!__ Pri vkladaní nového záznamu znamená `null` v atribúte „nechaj hodnotu na databázu“. Do stĺpca, ktorý má `DEFAULT`, preto pri
> `INSERT` nemôžete explicitne uložiť `NULL` – vždy sa použije predvolená hodnota. Ak stĺpec `DEFAULT` nemá a nepovoľuje `NULL`, databáza príkaz
> odmietne s chybou _Field '...' doesn't have a default value_ (kód 1364). Pri úprave existujúceho záznamu (`UPDATE`) sa naopak ukladajú všetky
> stĺpce, takže hodnotu `null` uložíte ako `NULL`.

## Naplnenie modelu z formulára metódou setFromRequest()

Ak sa názvy prvkov formulára zhodujú s názvami atribútov modelu, môžete namiesto volania jednotlivých _set_ metód použiť metódu `setFromRequest()`.
Tá naplní atribúty modelu hodnotami parametrov s rovnakým názvom z formulára odoslaného metódou _POST_. Pri inej žiadosti (napr. _GET_)
skončí chybou 405 – keby čítala aj parametre z URL adresy, mohol by dáta zmeniť aj obyčajný odkaz na cudzej stránke.

Používateľ však môže do žiadosti pridať aj parametre, ktoré vo formulári nie sú (napr. autora príspevku). Stačí mu na to vývojárske nástroje
prehliadača, kde do formulára pridá skryté pole `<input name="userId" value="1">`, a príspevok by sa uložil pod cudzím menom. Tento útok sa nazýva
__hromadné priradenie__ (angl. _mass assignment_). Preto musíte uviesť, ktoré atribúty je možné takto nastaviť. Zoznam môžete uviesť v modeli
v statickom atribúte `$fillable`:

```php
class Post extends Model
{
    protected static ?array $fillable = ['text']; // atribúty, ktoré môže nastaviť setFromRequest()

    protected ?int $id = null;
    protected ?string $text = null;
    protected ?int $userId = null;  // autora nastavuje kontrolér, nie formulár
}
```

```php
$post = new Post();
$post->setFromRequest($request);           // nastaví len text, nikdy userId
$post->setUserId($this->user->getId());
$post->save();
```

Alebo zoznam pošlete priamo pri volaní (má prednosť pred `$fillable`):

```php
$post->setFromRequest($request, ['text']);
```

Metóda `setFromRequest()` dodržiava tieto pravidlá:

* Ak nie je uvedený zoznam povolených atribútov, vyhodí výnimku. Toto správanie určuje nastavenie `modelRequireFillable` v metóde
  `Configuration::framework()` (štandardne `true`). Ak ho nastavíte na `false`, bez zoznamu sa nastavia všetky atribúty, čo neodporúčame.
* Nikdy nenastaví primárny kľúč. Pri úprave záznamu preto model najskôr načítajte metódou `getOne()` a až potom zavolajte `setFromRequest()`.
* Nenastaví statické atribúty.
* Parametre, ktoré v žiadosti nie sú (napr. nezaškrtnuté zaškrtávacie pole), nezmení.
* Hodnoty prevedie podľa typu atribútu: prázdne pole uloží do `?int` alebo `?float` ako `null`, číslo prijme len v platnom tvare (`"5"`,
  nie `"5abc"`). Hodnotu, ktorá k typu nesedí (aj pole, napr. `title[]=...`), __nenastaví__ a jej názov vráti v poli:
  `$invalid = $post->setFromRequest($request);`. Formulár potom môže zobraziť chybu pri danom poli.
* Obsah hodnôt (dĺžku textu, rozsah čísla) nekontroluje. Po volaní `setFromRequest()` preto vždy vykonajte validáciu.

> __Pozor!__ Framework hodnoty pred uložením nijako nekontroluje. Kontrolu (validáciu) údajov od používateľa musíte vykonať sami ešte pred volaním
> `save()`. Ako na to, sa dozviete v článku [Spracovanie formulárov](20-Spracovanie-formulárov.md).

## Ukladanie zmien v modeli

Ak potrebujete zmeniť hodnoty modelu v DB tabuľke, musíte použiť mierne odlišný postup. Model, ktorý chcete zmeniť, najskôr načítate z DB, aby ste
naplnili jeho atribúty hodnotami z DB. Potom zmeníte atribúty, ktoré potrebujete, a celý model uložíte rovnakou metódou `save()` ako pri vkladaní
nového modelu. Teraz však metóda použije SQL príkaz `UPDATE`. Tu je ukážka kódu:

```php
$id = $request->postInt('id', min: 1); // celé číslo od 1, iný vstup (napr. "5abc") skončí chybou 400
$post = Post::getOne($id);
$post->setText($request->postString('text'));
$post->save();
```

Framework vytvorí príkaz, ktorý prepíše __všetky__ stĺpce záznamu aktuálnymi hodnotami z modelu (nielen tie, ktoré ste zmenili):

```sql
UPDATE `posts` SET `id`=:id,`text`=:text WHERE `id`=:__pk
```

> __Poznámka:__ Ako framework vie, či má ukladať nový záznam, alebo zmeniť existujúci, keď volá rovnakú metódu `save()`? Na tento účel používa
> privátny atribút `$_dbId` v triede `Framework\Core\Model`, ktorý sa nastaví pri načítaní modelu z DB a tiež po vložení nového modelu metódou
> `save()` – bez ohľadu na to, či primárny kľúč vygenerovala databáza, alebo ste ho nastavili ručne. Podmienka v príkaze `UPDATE` používa práve
> túto zapamätanú hodnotu. Po zmazaní modelu metódou `delete()` sa `$_dbId` vynuluje (pozri [Zmazanie dát modelu z DB](17-Zmazanie-dát-modelu-z-DB.md)).

```mermaid
sequenceDiagram
    participant K as Kontrolér
    participant M as Model
    participant D as Databáza
    K->>M: save()
    alt model nebol načítaný z DB (_dbId je null)
        M->>D: INSERT INTO posts (stĺpce bez null) VALUES (...)
        D-->>M: nové id (AUTO_INCREMENT)
        M->>D: SELECT stĺpcov s DEFAULT (ak nejaké chýbali)
        D-->>M: hodnoty doplnené databázou
    else model bol načítaný z DB
        M->>D: UPDATE posts SET ... WHERE id = _dbId
    end
```

Dôsledok je dôležitý: ak vytvoríte nový objekt príkazom `new Post()` a ručne mu nastavíte `id` existujúceho záznamu, `save()` sa aj tak pokúsi
o `INSERT` (a skončí chybou duplicitného primárneho kľúča). Záznam, ktorý chcete meniť, preto vždy najskôr načítajte metódou `getOne()`.

### Kontrola, či záznam v DB existuje

Keďže parameter `id` prichádza od používateľa, ktorý s ním môže manipulovať, aplikácia by sa mala vysporiadať so situáciou, že záznam, ktorý sa
používateľ pokúša zmeniť, neexistuje. Na korektnú detekciu stačí zistiť, či metóda `getOne()` vrátila inštanciu modelu, alebo hodnotu `null`. Obsluha
chyby je potom jednoduchá (kontrolu je potrebné vykonať ešte pred prácou s modelom):

```php
use Framework\Http\HttpException;

// ...

$post = Post::getOne($id);
if (is_null($post)) {
    throw new HttpException(404); // Not found
}
```

> __Pozor!__ Názov triedy `HttpException` píšte presne takto. PHP síce pri názvoch tried nerozlišuje veľké a malé písmená, ale súbor s triedou sa
> v OS Linux (aj v _Docker_ kontajneri) pri inom zápise (napr. `HTTPException`) nenájde.

Viac o spôsobe ošetrovania chýb vo frameworku sa dozviete v článku [Ošetrovanie chýb](23-Ošetrovanie-chýb.md).

> __Existencia nestačí.__ To, že záznam existuje, ešte neznamená, že ho smie používateľ meniť. Ak príspevky patria konkrétnym používateľom,
> skontrolujte aj vlastníka: `$this->user->isLoggedIn() && $post->getUserId() === $this->user->getId()`. Inak by stačilo zmeniť v URL adrese
> číslo `id` a upraviť cudzí príspevok. Vlastníka porovnávame podľa cudzieho kľúča `userId` a identifikátora prihláseného používateľa (identitou
> je model `User` z kapitoly [Autentifikácia](25-Autentifikácia.md)), nie podľa mena – identifikátor je jedinečný a nemení sa, kým meno si používateľ
> môže zmeniť alebo ho môžu mať dvaja používatelia rovnaké. Viac v kapitolách [Autorizácia](26-Autorizácia.md) a [Bezpečnosť](27-Bezpečnosť.md).

## Príklad: akcia na pridanie aj úpravu

Často sa na pridanie aj úpravu používa jeden formulár a jedna akcia. Či ide o nový záznam, rozhodne skryté pole `id` vo formulári: pri novom
príspevku je prázdne, pri úprave obsahuje identifikátor. Formulár sa odosiela metódou POST, preto musí obsahovať aj CSRF token
(`<?= $csrf->field() ?>`), inak framework žiadosť odmietne s chybou 403:

```php
<form method="post" action="<?= $link->url('post.save') ?>">
    <?= $csrf->field() ?>
    <input type="hidden" name="id" value="<?= e($post->getId()) ?>">
    <textarea name="text"><?= e($post->getText()) ?></textarea>
    <button type="submit">Uložiť</button>
</form>
```

Zjednodušená akcia (kompletnú verziu aj s validáciou a pohľadom nájdete v kapitole
[Spracovanie formulárov](20-Spracovanie-formulárov.md)):

```php
    #[AllowedMethods('POST')]                   // len formulár, nie odkaz (inak chyba 405)
    public function save(Request $request): Response
    {
        $id = $request->postInt('id', min: 1);  // prázdne pole id (nový príspevok) → null
        if ($id !== null) {
            $post = Post::getOne($id);          // úprava existujúceho príspevku
            if ($post === null) {
                throw new HttpException(404);
            }
            if ($post->getUserId() !== $this->user->getId()) {
                throw new HttpException(403);   // cudzí príspevok
            }
        } else {
            $post = new Post();                 // nový príspevok
            $post->setUserId($this->user->getId());
        }

        $post->setText(trim($request->postString('text')));
        // ... validácia ...
        $post->save();                          // INSERT alebo UPDATE

        return $this->redirect($this->url('post.index'));
    }
```

Po uložení akcia presmeruje na zoznam príspevkov, aby obnovenie stránky neodoslalo formulár znovu (vzor Post/Redirect/Get, pozri
[Presmerovanie akcie](10-Presmerovanie-akcie.md)).

## Chyby pri ukladaní

Ak databázový server odmietne príkaz vykonať (napr. hodnota porušuje obmedzenie `UNIQUE` alebo cudzí kľúč), metóda `save()` vyhodí výnimku. Pôvodná
výnimka `PDOException` s kódom chyby databázy je dostupná metódou `getPrevious()`. Ak chcete takúto situáciu oznámiť používateľovi, výnimku zachyťte:

```php
try {
    $user->save();
} catch (\Exception $e) {
    $pdoException = $e->getPrevious();
    if ($pdoException instanceof \PDOException && $pdoException->errorInfo[1] == 1062) { // 1062 = duplicitná hodnota
        $errors[] = 'Používateľ s týmto loginom už existuje.';
    } else {
        throw $e;
    }
}
```

Lepšie je však takýmto chybám predchádzať kontrolou pred uložením, napr. `` User::getCount('`login` = ?', [$login]) > 0 ``. Obmedzenie `UNIQUE`
v databáze si však ponechajte – je to poistka pre prípad, že by dvaja používatelia odoslali formulár s rovnakým loginom v tom istom okamihu.

Najčastejšie kódy chýb MariaDB pri ukladaní:

| Kód | Význam |
|---|---|
| `1048` | Stĺpec s obmedzením `NOT NULL` dostal hodnotu `NULL`. |
| `1062` | Duplicitná hodnota v stĺpci s obmedzením `UNIQUE` alebo v primárnom kľúči. |
| `1406` | Hodnota je pre stĺpec príliš dlhá (napr. 300 znakov do `VARCHAR(255)`). |
| `1452` | Cudzí kľúč odkazuje na neexistujúci záznam. |

## Transakcie

Ak potrebujete uložiť viacero modelov naraz a chcete, aby sa uložili buď všetky, alebo žiadny, použite __transakciu__. Typický príklad je
objednávka v e-shope: uloží sa hlavička objednávky a potom jednotlivé položky. Ak by uloženie tretej položky zlyhalo, v databáze by zostala
neúplná objednávka. Transakcia zaručí, že sa zmeny buď potvrdia všetky naraz (_commit_), alebo sa všetky zrušia (_rollback_).

Spojenie na databázu získate metódou `Connection::getInstance()` (trieda `Framework\DB\Connection`), ktorá sprístupňuje metódy triedy `PDO`:

```php
use Framework\DB\Connection;

// ...

$db = Connection::getInstance();
$db->beginTransaction();
try {
    $order->save();
    foreach ($items as $item) {
        $item->setOrderId($order->getId());
        $item->save();
    }
    $db->commit();
} catch (\Exception $e) {
    $db->rollBack();
    throw $e;
}
```

Všimnite si, že `$order->getId()` už vo vnútri transakcie vracia vygenerovaný primárny kľúč objednávky, takže ho môžete hneď použiť ako cudzí
kľúč v položkách.

> __Poznámka:__ Transakcie fungujú len s tabuľkami, ktoré ich podporujú. V MariaDB je to predvolený úložný systém InnoDB, takže pri bežne
> vytvorených tabuľkách sa o to nemusíte starať.

## Časté chyby

- __Volanie `save()` na `null`.__ Ak `getOne()` záznam nenájde a vy to neskontrolujete, `$post->save()` skončí chybou
  _Call to a member function save() on null_.
- __Nový objekt namiesto načítaného.__ Pri úprave záznamu vytvorenie `new Post()` s nastaveným `id` nevedie k príkazu `UPDATE`, ale k pokusu
  o `INSERT`.
- __Povinný stĺpec bez hodnoty.__ Atribút, ktorý pri vkladaní nenastavíte, sa do príkazu `INSERT` nezaradí. Ak stĺpec nemá `DEFAULT` a je
  `NOT NULL`, databáza ohlási chybu 1364 _Field '...' doesn't have a default value_. Hodnotu nastavte v kontroléri, alebo stĺpcu doplňte `DEFAULT`.
- __Očakávanie `NULL` namiesto `DEFAULT`.__ Pri vkladaní nového záznamu sa do stĺpca s `DEFAULT` nedá uložiť `NULL` – atribút s hodnotou `null`
  znamená „použi predvolenú hodnotu“.
- __Prázdny reťazec v číselnom atribúte.__ Prázdne pole formulára pošle `''` a priame priradenie do atribútu `?int` skončí chybou. Číslo
  prečítajte metódou `postInt()` (prázdne pole vráti `null`), alebo použite `setFromRequest()`, ktorá prázdne pole uloží ako `null`.
  Pretypovanie `(int)` nepoužívajte – z prázdneho poľa urobí `0` a z `"5abc"` číslo `5`.
- __Ukladanie bez validácie.__ Framework uloží čokoľvek, čo databáza prijme. Za to, či sú dáta zmysluplné (napr. neprázdny text, platný e-mail),
  zodpovedá vaša aplikácia.
- __Zmena dát metódou _GET_.__ Akcie, ktoré ukladajú, majú prijímať len _POST_ žiadosti (pozri [Bezpečnosť](27-Bezpečnosť.md)).

## Zhrnutie

- Metóda `save()` uloží nový model príkazom `INSERT` a model načítaný z databázy (alebo už raz uložený) príkazom `UPDATE`; rozhoduje o tom interný
  atribút `$_dbId`.
- Pri vkladaní sa atribúty s hodnotou `null` vynechajú, takže sa uplatnia predvolené hodnoty stĺpcov (`DEFAULT`) a framework ich načíta späť do modelu.
- Po vložení nového modelu framework doplní do atribútu primárneho kľúča hodnotu vygenerovanú databázou.
- `setFromRequest()` naplní model z formulára, ale len atribúty uvedené v `$fillable` alebo v zozname pri volaní – ochrana pred hromadným priradením.
- Pred úpravou vždy over existenciu záznamu (a oprávnenie používateľa), pred uložením vždy validuj dáta.
- Viac súvisiacich zmien ulož v transakcii.

## Otázky a úlohy na precvičenie

1. Vytvorte akcie `add` a `save` pre model `Post` a overte, že po uložení nového príspevku vráti `$post->getId()` vygenerované číslo.
2. Pridajte do tabuľky `posts` stĺpec `createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP` a atribút `createdAt` do modelu. Overte, že po
   uložení nového príspevku vráti `getCreatedAt()` čas doplnený databázou. Zmení sa dátum vytvorenia pri úprave príspevku?
3. Vyskúšajte útok hromadným priradením: vo vývojárskych nástrojoch pridajte do formulára pole `userId` a odošlite ho. Čo sa stane, ak model
   nemá `$fillable`, a čo, ak ho má?
4. Prečo framework pri úprave záznamu nepoužije hodnotu `id` z formulára priamo, ale vyžaduje načítanie modelu metódou `getOne()`?
5. Navrhnite situáciu vo vašej semestrálnej práci, v ktorej je potrebné použiť transakciu, a implementujte ju.
