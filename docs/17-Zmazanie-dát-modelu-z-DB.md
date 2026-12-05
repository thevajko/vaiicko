# Zmazanie dát modelu z DB

Poslednou zo štyroch základných operácií s dátami (tzv. __CRUD__ – _Create, Read, Update, Delete_) je mazanie. Samotné zmazanie záznamu je vo
frameworku Vaííčko otázkou jedného riadku kódu. Okolo neho však treba vyriešiť niekoľko otázok, ktoré sú dôležitejšie, než sa na prvý pohľad zdá:
Ako bezpečne odovzdať akcii, ktorý záznam sa má zmazať? Smie ho tento používateľ zmazať? A čo sa stane so záznamami, ktoré naň odkazujú?

V tejto kapitole sa dozviete:

- ako zmazať model z databázy metódou `delete()`,
- ako vyzerá tlačidlo na zmazanie a kompletná akcia na zmazanie záznamu,
- ako sa mazanie správa pri záznamoch prepojených cudzími kľúčmi,
- na aké chyby si dať pri mazaní pozor.

## Metóda delete()

Na zmazanie záznamu potrebujete inštanciu modelu načítanú z databázy, na ktorej zavoláte metódu `delete()`:

```php
$post = Post::getOneOrFail($request->postInt('id', min: 1));   // neexistuje → 404
$post->delete();
```

Framework zostaví a vykoná príkaz, ktorý zmaže práve jeden riadok podľa primárneho kľúča:

```sql
DELETE FROM `posts` WHERE `id`=?
```

Ak sa záznam v DB medzičasom zmazal (napr. ho zmazal iný používateľ alebo ste formulár odoslali dvakrát), `delete()` nezmaže žiadny riadok a
vyhodí výnimku `Framework\Core\ModelNotFoundException`. Framework z nej, rovnako ako pri `getOneOrFail()`, urobí chybovú stránku __404__.

Ak zavoláte `delete()` na modeli, ktorý ešte nemá nastavený primárny kľúč (napr. ste ho práve vytvorili príkazom `new Post()` a neuložili), metóda
neurobí nič – v databáze nie je čo mazať.

Po zmazaní obsahuje objekt modelu stále svoje dáta (napr. nadpis príspevku), takže ich môžete použiť napr. v potvrdzujúcej správe. Model však už
__nereprezentuje__ žiadny záznam v databáze; ak by ste naň znova zavolali `save()`, framework ho vloží ako nový záznam.

## Tlačidlo na zmazanie

Najjednoduchšie by sa zdalo vytvoriť pri každom príspevku odkaz `<a href="?c=post&a=delete&id=5">Zmazať</a>`. Odkaz sa však otvára metódou
_GET_, ktorú môže prehliadač poslať aj bez vedomia používateľa (napr. obrázok na cudzej stránke), a požiadavky _GET_ framework nechráni CSRF
tokenom. Akcie, ktoré menia dáta, preto prijímajú len metódu _POST_ (podrobné vysvetlenie je v kapitole
[Spracovanie formulárov](20-Spracovanie-formulárov.md)). Tlačidlo na zmazanie je preto malý formulár so skrytým poľom `id` a CSRF tokenom:

```php
<form method="post" action="<?= $link->url('post.delete') ?>" class="d-inline"
      data-confirm="Naozaj chcete príspevok zmazať?">
    <?= $csrf->field() ?>
    <input type="hidden" name="id" value="<?= e($post->getId()) ?>">
    <button type="submit" class="btn btn-sm btn-danger">Zmazať</button>
</form>
```

Atribút `data-confirm` zabezpečí, že sa prehliadač pred odoslaním opýta na potvrdenie. Nemusíte preň nič programovať: obsluha je už v súbore
`public/js/script.js` šablóny – pri odoslaní formulára s týmto atribútom zobrazí otázku a ak používateľ zvolí „Zrušiť“, formulár sa neodošle.
(Atribút `onclick="return confirm(...)"` by nefungoval, inline JavaScript zakazuje _Content-Security-Policy_ aplikácie, pozri
[Bezpečnosť](27-Bezpečnosť.md).)

## Kompletná akcia na zmazanie

Akcia `delete` v kontroléri `PostController` prijíma len _POST_, načíta model, skontroluje vlastníka, zmaže ho a presmeruje späť na zoznam:

```php
use App\Models\Post;
use Framework\Http\AllowedMethods;
use Framework\Http\Request;
use Framework\Http\Responses\Response;

// ...

    #[AllowedMethods('POST')]   // iná metóda (napr. odkaz) → chyba 405
    public function delete(Request $request): Response
    {
        $post = Post::getOneOrFail($request->postInt('id', min: 1));       // neexistuje → 404
        $this->abortUnless($post->getUserId() === $this->user->getId());  // cudzí → 403
        $post->delete();
        $this->flash('success', 'Príspevok bol zmazaný.');
        return $this->redirect($this->url('post.index'));
    }
```

> __Pozor!__ Riadok `use Framework\Http\AllowedMethods;` je povinný. Bez neho PHP hľadá triedu `App\Controllers\AllowedMethods`, ktorá neexistuje,
> a framework akciu odmietne vykonať s chybou 500 (_... Add the line "use Framework\Http\AllowedMethods;"_).

Postupnosť krokov si zapamätajte, rovnaká sa opakuje vo väčšine akcií, ktoré menia dáta: __len POST → načítať (inak 404) → overiť vlastníka
(inak 403) → vykonať → oznámenie a presmerovanie__. Kontrolu vlastníka metódou `abortUnless()` vysvetľuje kapitola
[Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md#smie-používateľ-záznam-meniť). Presmerovanie na konci zodpovedá vzoru
Post/Redirect/Get z kapitoly [Presmerovanie akcie](10-Presmerovanie-akcie.md).

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant C as PostController
    participant D as Databáza
    P->>C: POST ?c=post&a=delete (id=5, CSRF token)
    C->>D: SELECT ... FROM posts WHERE id = 5
    D-->>C: príspevok
    alt príspevok neexistuje / patrí inému používateľovi
        C-->>P: 404 / 403
    else všetko v poriadku
        C->>D: DELETE FROM posts WHERE id = 5
        C-->>P: presmerovanie na ?c=post
    end
```

## Mazanie a cudzie kľúče

Ak na mazaný záznam odkazujú iné záznamy cez cudzí kľúč (napr. príspevok má komentáre so stĺpcom `postId`), výsledok závisí od toho, ako je
cudzí kľúč definovaný v databáze:

| Definícia cudzieho kľúča | Čo sa stane pri zmazaní príspevku |
|---|---|
| ``FOREIGN KEY (`postId`) REFERENCES `posts` (`id`)`` | Databáza zmazanie __odmietne__ chybou 1451 _Cannot delete or update a parent row: a foreign key constraint fails_ a `delete()` vyhodí výnimku. |
| `... ON DELETE CASCADE` | Databáza spolu s príspevkom automaticky zmaže aj všetky jeho komentáre. |
| `... ON DELETE SET NULL` | Komentáre zostanú, ich `postId` sa nastaví na `NULL` (stĺpec musí `NULL` povoľovať). |
| cudzí kľúč nie je definovaný | Príspevok sa zmaže a komentáre zostanú „visieť“ s odkazom na neexistujúci záznam. |

Najjednoduchšie je `ON DELETE CASCADE` – vzorová tabuľka `posts` ho má pri stĺpci `userId`, takže zmazanie používateľa zmaže aj jeho príspevky.
Databáza to urobí sama a vždy celé. Ak súvisiace záznamy namiesto toho mažete v aplikácii (napr. preto, že pri každom treba zmazať aj súbor),
robte to v __transakcii__, aby sa pri chybe nezmazala len časť (pozri [Zložitejšie SQL dopyty](18-Zložitejšie-SQL-dopyty.md#transakcie)).

> __Tip:__ Ak k záznamu patrí aj súbor na disku (napr. obrázok príspevku), zmažte po úspešnom zmazaní záznamu aj súbor. Inak sa vám na serveri
> budú hromadiť nepoužívané súbory. Pozri [Nahrávanie súborov](21-Nahrávanie-súborov.md).

### Mäkké mazanie

V niektorých aplikáciách sa záznamy fyzicky nemažú vôbec. Tabuľka má namiesto toho stĺpec, napr. `deletedAt DATETIME NULL`, a „zmazanie“ znamená len
nastavenie aktuálneho času a uloženie modelu metódou `save()`. Pri čítaní potom načítavate len nezmazané záznamy:
`` Post::getAll('`deletedAt` IS NULL') ``. Tento prístup (angl. _soft delete_) umožňuje záznamy obnoviť a zachováva históriu, za cenu toho,
že na podmienku nesmiete nikde zabudnúť. Framework ho nijako špeciálne nepodporuje, ale s uvedenými metódami ho jednoducho implementujete sami.

## Časté chyby

- __Mazanie odkazom (metódou _GET_).__ Akcia na zmazanie musí mať atribút `#[AllowedMethods('POST')]` aj s riadkom
  `use Framework\Http\AllowedMethods;`.
- __Formulár bez CSRF tokenu.__ Ak vo formulári chýba `<?= $csrf->field() ?>`, odoslanie skončí chybou 403.
- __Chýbajúca kontrola vlastníka.__ Stačí zmeniť hodnotu skrytého poľa `id` vo vývojárskych nástrojoch a používateľ by zmazal cudzí záznam.
- __`getOne()` bez kontroly.__ `Post::getOne($id)->delete()` skončí pri neexistujúcom zázname chybou _Call to a member function delete() on null_.
  Používajte `getOneOrFail()`.
- __Neošetrené cudzie kľúče.__ Pri zmazaní záznamu, na ktorý odkazujú iné, databáza vráti chybu 1451. Rozhodnite sa pri návrhu, či použijete
  `ON DELETE CASCADE`, alebo súvisiace záznamy zmažete sami (v transakcii).
- __Vlastný potvrdzovací JavaScript v `onclick`.__ Zablokuje ho _Content-Security-Policy_; použite atribút `data-confirm`.

## Zhrnutie

- Model zmažete metódou `delete()`, ktorá vykoná `DELETE ... WHERE id = ?`; model predtým načítajte metódou `getOneOrFail()`.
- Ak sa nezmazal žiadny riadok, `delete()` vyhodí `ModelNotFoundException` a používateľ dostane chybu 404.
- Mazanie vykonávajte len metódou _POST_ cez formulár s CSRF tokenom, overte vlastníka (`abortUnless()`) a nakoniec presmerujte.
- Potvrdenie pred zmazaním zabezpečí atribút `data-confirm` (obsluha je v `public/js/script.js`).
- Správanie pri súvisiacich záznamoch určujú cudzie kľúče v databáze (`ON DELETE CASCADE`, `SET NULL`); ručné mazanie viacerých záznamov
  robte v transakcii.

## Otázky a úlohy na precvičenie

1. Pridajte do zoznamu príspevkov tlačidlo na zmazanie a akciu `delete` podľa tejto kapitoly. Overte, že otvorenie adresy
   `?c=post&a=delete&id=1` v prehliadači skončí chybou 405.
2. Zmažte príspevok, v druhej karte prehliadača s ešte starým zoznamom ho skúste zmazať znova. Akú chybu dostanete a prečo?
3. Vytvorte migráciou tabuľku `comments` s cudzím kľúčom na `posts` bez `ON DELETE`. Pokúste sa zmazať príspevok s komentárom. Akú chybu
   uvidíte?
4. Ďalšou migráciou zmeňte cudzí kľúč na `ON DELETE CASCADE` (pozri [Zmeny databázovej schémy](32-Zmeny-databázovej-schémy.md)) a overte
   v aplikácii _Adminer_, čo sa pri zmazaní príspevku stane s komentármi.
5. Implementujte mäkké mazanie príspevkov so stĺpcom `deletedAt` a stránku „Kôš“, z ktorej je možné príspevok obnoviť.
