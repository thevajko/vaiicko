# Zmazanie dát modelu z DB

Poslednou zo štyroch základných operácií s dátami (tzv. __CRUD__ – _Create, Read, Update, Delete_) je mazanie. Samotné zmazanie záznamu je vo
frameworku Vaííčko otázkou jedného riadku kódu. Okolo neho však treba vyriešiť niekoľko otázok, ktoré sú dôležitejšie, než sa na prvý pohľad zdá:
Ako bezpečne odovzdať akcii, ktorý záznam sa má zmazať? Smie ho tento používateľ zmazať? A čo sa stane so záznamami, ktoré naň odkazujú?

V tejto kapitole sa dozviete:

- ako zmazať model z databázy metódou `delete()`,
- prečo sa mazanie nemá vykonávať obyčajným odkazom,
- ako vyzerá kompletná akcia na zmazanie záznamu,
- ako sa mazanie správa pri záznamoch prepojených cudzími kľúčmi,
- na aké chyby si dať pri mazaní pozor.

## Metóda delete()

Zmazanie modelu, resp. zodpovedajúceho záznamu z DB tabuľky, je veľmi jednoduché. Opäť potrebujete získať inštanciu príslušného modelu a potom zavolať
metódu `delete()`. Metóda použije SQL príkaz `DELETE`. Celý postup je znázornený na tomto príklade:

```php
$id = $request->postInt('id', min: 1);
$post = Post::getOne($id);
if (is_null($post)) {
    throw new HttpException(404); // Not found
}
$post->delete();
```

Framework zostaví a vykoná príkaz, ktorý zmaže práve jeden riadok podľa primárneho kľúča:

```sql
DELETE FROM `posts` WHERE `id`=?
```

Podobne ako pri zmene modelu v DB (príkaz `UPDATE`), je potrebné pred zmazaním skontrolovať, či taký záznam v DB existuje. Ak by metóda `getOne()`
vrátila `null`, volanie `$post->delete()` by skončilo chybou _Call to a member function delete() on null_.

> __Poznámka:__ Ak sa záznam v DB medzičasom zmazal (napr. iným používateľom), metóda `delete()` vyhodí výnimku. Framework totiž po vykonaní
> príkazu skontroluje počet zmazaných riadkov a ak je nulový, vyhodí výnimku so správou _Model not found!_.

Ak zavoláte `delete()` na modeli, ktorý ešte nemá nastavený primárny kľúč (napr. ste ho práve vytvorili príkazom `new Post()` a neuložili), metóda
neurobí nič – v databáze nie je čo mazať.

> __Pozor!__ Po zmazaní obsahuje objekt modelu stále svoje dáta (napr. text príspevku), takže ich môžete použiť napr. v potvrdzujúcej správe.
> Po zmazaní však model už __nereprezentuje__ žiadny záznam v databáze (framework vynuluje interný atribút `$_dbId`). Ak by ste naň znova
> zavolali `save()`, framework ho vloží ako nový záznam príkazom `INSERT` (s pôvodnou hodnotou primárneho kľúča). Takto napr. môžete
> implementovať funkciu „Vrátiť späť“, bežne to však nepotrebujete.

## Prečo nie obyčajným odkazom

Najjednoduchšie by sa zdalo vytvoriť pri každom príspevku odkaz `<a href="?c=post&a=delete&id=5">Zmazať</a>`. Takéto riešenie je však
nebezpečné. Odkaz sa otvára metódou _GET_ a žiadosť _GET_ môže prehliadač poslať aj bez vedomia používateľa:

- vyhľadávací robot alebo rozšírenie prehliadača, ktoré si stránky „vopred načítava“, môže prejsť všetky odkazy a pozmazávať dáta,
- cudzia stránka môže obsahovať obrázok `<img src="http://localhost/?c=post&a=delete&id=5">` a prehliadač prihláseného používateľa ho pri
  zobrazení stránky „načíta“ – a tým príspevok zmaže.

Podľa špecifikácie HTTP má byť metóda _GET_ __bezpečná__, teda nemá meniť stav aplikácie. Akcie, ktoré dáta menia, preto majú prijímať len metódu
_POST_. Tlačidlo na zmazanie sa vytvorí ako malý formulár so skrytým poľom `id` a CSRF tokenom:

```php
<form method="post" action="<?= $link->url('post.delete') ?>" class="d-inline"
      data-confirm="Naozaj chcete príspevok zmazať?">
    <?= $csrf->field() ?>
    <input type="hidden" name="id" value="<?= e($post->getId()) ?>">
    <button type="submit" class="btn btn-sm btn-danger">Zmazať</button>
</form>
```

Celý pohľad so zoznamom príspevkov aj s krátkym JavaScriptom, ktorý sa pred odoslaním opýta na potvrdenie, nájdete v kapitole
[Spracovanie formulárov](20-Spracovanie-formulárov.md).

Volanie `<?= $csrf->field() ?>` vloží do formulára skryté pole s CSRF tokenom. Framework pri každej žiadosti _POST_ overí, že token je platný,
a ak chýba, žiadosť odmietne s chybou 403. Tým zabráni útoku, pri ktorom by cudzia stránka odoslala formulár _POST_ na zmazanie za prihláseného
používateľa (tzv. CSRF). Viac sa dozviete v kapitole [Bezpečnosť](27-Bezpečnosť.md).

## Kompletná akcia na zmazanie

Akcia `delete` v kontroléri `PostController` overí metódu žiadosti, načíta model, skontroluje oprávnenie, zmaže ho a presmeruje späť na zoznam:

```php
use App\Models\Post;
use Framework\Http\AllowedMethods;
use Framework\Http\HttpException;

// ...

    #[AllowedMethods('POST')] // pri inej metóde (napr. odkaz) vráti framework chybu 405
    public function delete(Request $request): Response
    {
        $post = Post::getOne($request->postInt('id', min: 1));
        if ($post === null) {
            throw new HttpException(404); // Not Found
        }

        if (!$this->user->isLoggedIn() || $post->getUserId() !== $this->user->getId()) {
            throw new HttpException(403); // Forbidden – cudzí príspevok
        }

        $post->delete();

        return $this->redirect($this->url('post.index'));
    }
```

Postupnosť krokov si zapamätajte, rovnaká sa opakuje vo väčšine akcií, ktoré menia dáta: __overiť metódu → načítať → overiť existenciu →
overiť oprávnenie → vykonať → presmerovať__. Kontrola vlastníka porovnáva cudzí kľúč `userId` príspevku s identifikátorom prihláseného
používateľa. Predpokladá teda, že tabuľka `posts` má stĺpec `userId` a identitou prihláseného používateľa je model `User` s metódou `getId()`
(pozri [Autentifikácia](25-Autentifikácia.md)). Porovnávame identifikátor, nie meno, lebo identifikátor je jedinečný a nemení sa. Rovnaký spôsob
kontroly vlastníka používajú aj kapitoly [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md) a [Autorizácia](26-Autorizácia.md). Presmerovanie na konci zodpovedá vzoru Post/Redirect/Get z kapitoly
[Presmerovanie akcie](10-Presmerovanie-akcie.md).

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant C as PostController
    participant D as Databáza
    P->>C: POST ?c=post&a=delete (id=5)
    C->>D: SELECT ... FROM posts WHERE id = 5
    D-->>C: príspevok
    alt príspevok neexistuje alebo patrí inému používateľovi
        C-->>P: 404 / 403
    else všetko v poriadku
        C->>D: DELETE FROM posts WHERE id = 5
        C-->>P: presmerovanie na ?c=post&a=index
    end
```

## Mazanie a cudzie kľúče

Ak na mazaný záznam odkazujú iné záznamy cez cudzí kľúč (napr. príspevok má komentáre s `postId`), výsledok závisí od toho, ako je cudzí kľúč
definovaný v databáze:

| Definícia cudzieho kľúča | Čo sa stane pri zmazaní príspevku |
|---|---|
| `FOREIGN KEY (postId) REFERENCES posts (id)` | Databáza zmazanie __odmietne__ chybou 1451 _Cannot delete or update a parent row: a foreign key constraint fails_ a `delete()` vyhodí výnimku. |
| `... ON DELETE CASCADE` | Databáza spolu s príspevkom automaticky zmaže aj všetky jeho komentáre. |
| `... ON DELETE SET NULL` | Komentáre zostanú, ich `postId` sa nastaví na `NULL` (stĺpec musí `NULL` povoľovať). |
| cudzí kľúč nie je definovaný | Príspevok sa zmaže a komentáre zostanú „visieť“ s odkazom na neexistujúci záznam. |

Ktorú možnosť zvoliť, je rozhodnutie pri návrhu databázy. Ak súvisiace záznamy mažete v aplikácii ručne, robte to v transakcii, aby sa nestalo,
že sa zmaže len časť (pozri [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md)):

```php
$db = Connection::getInstance();
$db->beginTransaction();
try {
    foreach ($post->getAllRelated(Comment::class) as $comment) {
        $comment->delete();
    }
    $post->delete();
    $db->commit();
} catch (\Exception $e) {
    $db->rollBack();
    throw $e;
}
```

> __Tip:__ Ak k záznamu patrí aj súbor na disku (napr. obrázok príspevku), zmažte po úspešnom zmazaní záznamu aj súbor. Inak sa vám na serveri
> budú hromadiť nepoužívané súbory. Pozri [Nahrávanie súborov](21-Nahrávanie-súborov.md).

### Mäkké mazanie

V niektorých aplikáciách sa záznamy fyzicky nemažú vôbec. Tabuľka má namiesto toho stĺpec, napr. `deletedAt DATETIME NULL`, a „zmazanie“ znamená len
nastavenie aktuálneho času a uloženie modelu metódou `save()`. Pri čítaní potom načítavate len nezmazané záznamy:
`` Post::getAll('`deletedAt` IS NULL') ``. Tento prístup (angl. _soft delete_) umožňuje záznamy obnoviť a zachováva históriu, za cenu toho,
že na podmienku nesmiete nikde zabudnúť. Framework ho nijako špeciálne nepodporuje, ale s uvedenými metódami ho jednoducho implementujete sami.

## Časté chyby

- __Mazanie odkazom (metódou _GET_).__ Akcia na zmazanie musí mať atribút `#[AllowedMethods('POST')]` (pozri
  [Spracovanie formulárov](20-Spracovanie-formulárov.md#obmedzenie-http-metódy-akcie)). CSRF token sa pri _GET_ nekontroluje, takže akcia
  dostupná metódou _GET_ by ochranu proti CSRF obišla.
- __Formulár bez CSRF tokenu.__ Ak vo formulári chýba `<?= $csrf->field() ?>`, odoslanie skončí chybou 403 _Invalid or missing CSRF token_.
- __Chýbajúca kontrola existencie.__ Volanie `delete()` na výsledku `getOne()` bez kontroly na `null` skončí chybou.
- __Chýbajúca kontrola oprávnenia.__ Stačí zmeniť hodnotu skrytého poľa `id` vo vývojárskych nástrojoch a používateľ by zmazal cudzí záznam.
- __Neošetrené cudzie kľúče.__ Pri zmazaní záznamu, na ktorý odkazujú iné, databáza vráti chybu 1451. Rozhodnite sa pri návrhu, či použijete
  `ON DELETE CASCADE`, alebo súvisiace záznamy zmažete sami.
- __Zobrazenie stránky namiesto presmerovania.__ Po zmazaní presmerujte, inak obnovenie stránky odošle formulár znovu (a skončí chybou 404, lebo
  záznam už neexistuje).

## Zhrnutie

- Model zmažete metódou `delete()`, ktorá vykoná `DELETE ... WHERE id = ?`; model predtým načítajte metódou `getOne()` a overte, že nie je `null`.
- Ak sa nezmazal žiadny riadok, `delete()` vyhodí výnimku _Model not found!_.
- Mazanie vykonávajte len metódou _POST_ cez formulár s CSRF tokenom (`<?= $csrf->field() ?>`) a vždy overte oprávnenie používateľa.
- Správanie pri súvisiacich záznamoch určujú cudzie kľúče v databáze (`ON DELETE CASCADE`, `SET NULL`), ručné mazanie viacerých záznamov robte
  v transakcii.

## Otázky a úlohy na precvičenie

1. Pridajte do zoznamu príspevkov tlačidlo na zmazanie a akciu `delete` podľa tejto kapitoly. Overte, že otvorenie adresy
   `?c=post&a=delete&id=1` v prehliadači skončí chybou 405.
2. Vytvorte tabuľku `comments` s cudzím kľúčom na `posts` bez `ON DELETE`. Pokúste sa zmazať príspevok s komentárom a ošetrite chybu tak, aby
   používateľ dostal zrozumiteľnú správu.
3. Upravte cudzí kľúč na `ON DELETE CASCADE` a overte v aplikácii _Adminer_, čo sa stane s komentármi.
4. Vysvetlite, prečo by akcia na zmazanie nemala byť dostupná metódou _GET_, aj keď je prístupná len prihláseným používateľom.
5. Implementujte mäkké mazanie príspevkov so stĺpcom `deletedAt` a stránku „Kôš“, z ktorej je možné príspevok obnoviť.
