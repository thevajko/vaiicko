# Prvá aplikácia krok za krokom

V tejto kapitole postavíte na frameworku celú malú aplikáciu – __príspevky__. Každý návštevník uvidí zoznam príspevkov, prihlásený používateľ
môže pridať nový príspevok a svoje príspevky (a len svoje) upraviť alebo zmazať. Formulár overí zadané údaje a chyby zobrazí pri jednotlivých
poliach, po uložení sa zobrazí správa o úspechu.

Takúto aplikáciu (zoznam, pridanie, úprava, zmazanie – angl. _CRUD: Create, Read, Update, Delete_) obsahuje takmer každá semestrálna práca.
Postup z tejto kapitoly preto môžete zopakovať pre každú „agendu“ svojej aplikácie.

Kapitola je __návod__, nie príručka: ukazuje jeden odporúčaný spôsob bez alternatív. Každý krok má rovnakú štruktúru – čo urobiť, kód, ako
výsledok overiť v prehliadači a odkaz na kapitolu, ktorá tému vysvetľuje podrobne. Kód zatiaľ nemusíte do detailov chápať, vysvetlenia si
prečítajte, keď aplikácia bude fungovať.

Postupne vytvoríte tieto súbory:

| Súbor | Čo obsahuje |
|---|---|
| `migrations/2026-12-05-01-create-posts.sql` | tabuľku `posts` v databáze |
| `App/Models/Post.php` | model príspevku |
| `App/Controllers/PostController.php` | kontrolér s akciami `index`, `add`, `edit`, `save`, `delete` |
| `App/Views/Post/index.view.php` | zoznam príspevkov |
| `App/Views/Post/form.view.php` | formulár na pridanie aj úpravu |
| `App/Views/Layouts/root.layout.view.php` | (úprava) položka _Príspevky_ v menu |

## Predpoklady

- Prečítali ste kapitoly 00 až 06 a máte vytvorenú vlastnú stránku (kapitola [Vytvorenie vlastnej stránky](06-Vytvorenie-vlastnej-stránky.md)).
- Kontajnery bežia (`docker compose up -d` v adresári `docker`) a úvodná stránka sa zobrazí na adrese [http://localhost/](http://localhost/).
- V súbore `.env` máte `APP_DEBUG=true`, aby ste pri chybe videli jej podrobnosti.
- Viete sa prihlásiť ako _admin_ s heslom _admin_ (položka _Prihlásiť sa_ v menu).

## Krok 1: Tabuľka v databáze

__Čo urobiť:__ Príspevky budú uložené v tabuľke `posts`. Databáza už existuje (vytvorili ju skripty v `docker/sql` pri prvom spustení), novú
tabuľku preto pridáte __migráciou__ – SQL súborom v adresári `migrations`, ktorého názov začína dátumom. Vytvorte súbor
`migrations/2026-12-05-01-create-posts.sql` (dátum môže byť dnešný):

```sql
CREATE TABLE `posts` (
    `id`        INT AUTO_INCREMENT PRIMARY KEY,
    `userId`    INT NOT NULL,
    `title`     VARCHAR(100) NOT NULL,
    `text`      TEXT NOT NULL,
    `published` TINYINT(1) NOT NULL DEFAULT 0,
    `createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`userId`) REFERENCES `users` (`id`) ON DELETE CASCADE
) DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
```

Názvy nie sú náhodné: tabuľka sa volá `posts` (anglické množné číslo), lebo model sa bude volať `Post`. Stĺpec `userId` je autor príspevku –
odkaz na tabuľku `users`. Stĺpec `createdAt` vyplní databáza sama (aktuálny čas pri vložení).

Migráciu vykonajte (v koreňovom adresári projektu):

```bash
docker compose -f docker/docker-compose.yml exec web php tools/migrate.php
```

__Ako overiť:__ Nástroj vypíše `Applying 2026-12-05-01-create-posts.sql ... OK`. V _Admineri_ ([http://localhost:8080/](http://localhost:8080/),
údaje v kapitole [Práca s Dockerom a databázou](02-Práca-s-Dockerom-a-databázou.md#adminer)) uvidíte tabuľku `posts` a tabuľku `migrations`,
v ktorej si nástroj pamätá vykonané migrácie.

> __Pozor!__ Vykonanú migráciu už nikdy neupravujte – nástroj ju druhýkrát nespustí. Ak potrebujete tabuľku zmeniť, pridajte novú migráciu.

__Podrobnosti:__ [Zmeny databázovej schémy](32-Zmeny-databázovej-schémy.md), [Pripojenie k databáze](13-Pripojenie-k-databáze.md).

## Krok 2: Model `Post`

__Čo urobiť:__ Model je trieda, ktorá predstavuje jeden riadok tabuľky. Framework ho podľa konvencií prepojí s tabuľkou `posts`: každá
vlastnosť modelu zodpovedá stĺpcu s rovnakým názvom. Vytvorte súbor `App/Models/Post.php`:

```php
<?php

namespace App\Models;

use Framework\Core\Model;

class Post extends Model
{
    protected ?int $id = null;
    protected ?int $userId = null;
    protected ?string $title = null;
    protected ?string $text = null;
    protected ?bool $published = null;
    protected ?string $createdAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserId(): ?int
    {
        return $this->userId;
    }

    public function setUserId(int $userId): void
    {
        $this->userId = $userId;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(string $title): void
    {
        $this->title = $title;
    }

    public function getText(): ?string
    {
        return $this->text;
    }

    public function setText(string $text): void
    {
        $this->text = $text;
    }

    public function isPublished(): bool
    {
        return $this->published === true;
    }

    public function setPublished(bool $published): void
    {
        $this->published = $published;
    }

    public function getCreatedAt(): ?string
    {
        return $this->createdAt;
    }
}
```

Vlastnosti sú `protected` (nie `private`) a majú predvolenú hodnotu `null` – nový príspevok ešte nemá ID ani dátum vytvorenia. Metódy
`getAll()`, `getOneOrFail()`, `save()` a `delete()` model zdedí od triedy `Framework\Core\Model`.

__Ako overiť:__ Model zatiaľ nikto nepoužíva, overíte ho v kroku 4.

__Podrobnosti:__ [Tvorba vlastných modelov](14-Tvorba-vlastných-modelov.md).

## Krok 3: Kontrolér `PostController`

__Čo urobiť:__ Vytvorte súbor `App/Controllers/PostController.php`. Obsahuje všetky akcie aplikácie:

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

Čo jednotlivé časti robia:

| Kód | Význam | Podrobne v kapitole |
|---|---|---|
| `authorize()` | Akcia `index` je verejná, ostatné len pre prihlásených. Neprihláseného používateľa framework presmeruje na prihlásenie. | [Autorizácia](26-Autorizácia.md) |
| `Post::getAll(orderBy: ...)` | Načíta všetky príspevky, najnovšie prvé. | [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md) |
| `$this->html([...], 'form')` | Zobrazí pohľad `form` a odovzdá mu dáta. Akcie `add` aj `edit` používajú ten istý formulár. | [Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md) |
| `$request->getInt('id', min: 1)` | Prečíta ID z URL adresy ako celé číslo (iná hodnota → chyba 400). | [Spracovanie URL GET parametrov](08-Spracovanie-URL-GET-parametrov.md) |
| `Post::getOneOrFail(...)` | Načíta príspevok podľa ID, ak neexistuje, výsledkom je chyba 404. | [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md) |
| `$this->abortUnless(...)` | Ak príspevok nepatrí prihlásenému používateľovi, výsledkom je chyba 403. | [Autorizácia](26-Autorizácia.md) |
| `#[AllowedMethods('POST')]` | Akcie, ktoré menia dáta, prijmú len odoslaný formulár (metódu POST), nie odkaz. Vyžaduje riadok `use Framework\Http\AllowedMethods;`. | [Spracovanie formulárov](20-Spracovanie-formulárov.md) |
| `Validator` | Overí údaje z formulára a vráti chyby pre jednotlivé polia. | [Spracovanie formulárov](20-Spracovanie-formulárov.md) |
| `$post->fill(...)` | Nastaví vlastnosti modelu z formulára – len tie tri vymenované. Nezaškrtnuté políčko `published` nastaví na `false`. Vráti polia, ktorých hodnota sa nezmestí do typu vlastnosti (napr. `published=abc`), `addInvalid()` z nich urobí chyby formulára. | [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md) |
| `$post->save()`, `$post->delete()` | Vloží alebo aktualizuje, resp. zmaže riadok v tabuľke. | [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md), [Zmazanie dát modelu z DB](17-Zmazanie-dát-modelu-z-DB.md) |
| `flash()` + `redirect()` | Po úspešnom uložení presmeruje na zoznam a zobrazí jednorazovú správu (vzor Post/Redirect/Get). | [Presmerovanie akcie](10-Presmerovanie-akcie.md) |

> __Pozor!__ Autora príspevku (`userId`) nastavuje kontrolér z prihláseného používateľa, nikdy z formulára. Preto `userId` nie je v zozname
> polí pre `fill()` – inak by si ho útočník mohol vo formulári podvrhnúť.

__Ako overiť:__ Spustite nástroj, ktorý vypíše akcie aplikácie:

```bash
docker compose -f docker/docker-compose.yml exec web php tools/routes.php
```

V zozname musia byť akcie `PostController::index()`, `add()` a `edit()` s metódami `any` (bez obmedzenia) a `save()`, `delete()`
s metódou `POST`, každá s URL adresou (napr. `?c=post&a=save`). Ak chýba riadok `use Framework\Http\AllowedMethods;`, nástroj to vypíše
v časti _ERRORS_. Ak chýba atribút `#[AllowedMethods('POST')]`, riadok akcie `save` alebo `delete` bude označený výkričníkom.

## Krok 4: Zoznam príspevkov

__Čo urobiť:__ Vytvorte pohľad `App/Views/Post/index.view.php`. Akcia `index` mu odovzdala pole `$posts`. Tlačidlá _Upraviť_ a _Zmazať_ uvidí
len autor príspevku. Zmazanie mení dáta, preto to nie je odkaz, ale malý formulár s metódou POST a CSRF tokenom. Atribút `data-confirm` zabezpečí,
že sa prehliadač pred zmazaním opýta na potvrdenie – obsluhu má už pripravenú súbor `public/js/script.js` (vložený do rozloženia), nemusíte
písať žiadny JavaScript.

```php
<?php

/** @var \App\Models\Post[] $posts */
/** @var \Framework\Auth\AppUser $user */
/** @var \Framework\Support\LinkGenerator $link */
/** @var \Framework\Http\Csrf $csrf */
/** @var \Framework\Support\View $view */

$view->setTitle('Príspevky');
?>

<h1>Príspevky</h1>

<?php if ($user->isLoggedIn()) : ?>
    <p><a href="<?= $link->url('post.add') ?>" class="btn btn-primary">Pridať príspevok</a></p>
<?php endif ?>

<?php if ($posts === []) : ?>
    <p>Zatiaľ tu nie sú žiadne príspevky.</p>
<?php endif ?>

<?php foreach ($posts as $post) : ?>
    <div class="card mb-3">
        <div class="card-body">
            <h2 class="card-title h5">
                <?= e($post->getTitle()) ?>
                <?php if (!$post->isPublished()) : ?>
                    <span class="badge bg-secondary">nezverejnený</span>
                <?php endif ?>
            </h2>
            <p class="text-muted small"><?= e(date('j. n. Y', strtotime($post->getCreatedAt()))) ?></p>
            <p class="card-text"><?= nl2br(e($post->getText())) ?></p>

            <?php if ($post->getUserId() === $user->getId()) : ?>
                <a href="<?= $link->url('post.edit', ['id' => $post->getId()]) ?>"
                   class="btn btn-sm btn-outline-primary">Upraviť</a>
                <form method="post" action="<?= $link->url('post.delete') ?>" class="d-inline"
                      data-confirm="Naozaj chcete príspevok zmazať?">
                    <?= $csrf->field() ?>
                    <input type="hidden" name="id" value="<?= e($post->getId()) ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger">Zmazať</button>
                </form>
            <?php endif ?>
        </div>
    </div>
<?php endforeach ?>
```

Všimnite si:

- Každá vypisovaná hodnota prechádza funkciou `e()` – ochrana proti útoku XSS. Funkcia `nl2br()` až potom zmení konce riadkov na `<br>`.
- Podmienka `$post->getUserId() === $user->getId()` skrýva tlačidlá cudzím príspevkom. Pre neprihláseného používateľa vráti `$user->getId()`
  hodnotu `null`, takže tlačidlá neuvidí. Skrytie tlačidla je však len pohodlie pre používateľa – skutočnú ochranu zabezpečuje kontrola
  `abortUnless()` v kontroléri.
- `$view->setTitle('Príspevky')` nastaví titulok stránky na karte prehliadača.

__Ako overiť:__ Otvorte [http://localhost/?c=post](http://localhost/?c=post). Zobrazí sa nadpis _Príspevky_ a text _Zatiaľ tu nie sú žiadne
príspevky._ Stránka je dostupná aj bez prihlásenia. Ak sa namiesto nej zobrazí chyba, prečítajte si jej podrobnosti – typicky je to preklep
v názve súboru alebo adresára (`App/Views/Post`, nie `App/Views/post`) alebo chýbajúca tabuľka.

__Podrobnosti:__ [Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md), [Tvorba zložitejších pohľadov](11-Tvorba-zložitejších-pohľadov.md),
[Vytváranie URL adries](09-Vytváranie-URL-adries.md).

## Krok 5: Položka v menu

__Čo urobiť:__ Otvorte rozloženie `App/Views/Layouts/root.layout.view.php` a do zoznamu `<ul class="navbar-nav me-auto">` pridajte pred položku
_Kontakt_ novú položku:

```php
<li class="nav-item">
    <a class="nav-link <?= $link->isCurrent('post.*') ? 'active' : '' ?>"
       href="<?= $link->url('post.index') ?>">Príspevky</a>
</li>
```

Metóda `$link->isCurrent('post.*')` vráti `true` na každej stránke kontroléra `PostController` (hviezdička znamená ľubovoľnú akciu), položka
sa vtedy zvýrazní triedou `active`.

__Ako overiť:__ V menu je položka _Príspevky_. Na zozname príspevkov je zvýraznená, na stránke _Kontakt_ nie.

__Podrobnosti:__ [Rozloženie celej stránky](12-Rozloženie-celej-stránky.md).

## Krok 6: Formulár na pridanie a úpravu

__Čo urobiť:__ Vytvorte pohľad `App/Views/Post/form.view.php`. Ten istý formulár slúži na pridanie (prázdny model, skryté pole `id` je prázdne)
aj na úpravu (model z databázy, pole `id` obsahuje jeho ID):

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

> __Pozor!__ Zaškrtávacie pole _Zverejnený_ zatiaľ len ukladá príznak `published` do databázy a zoznam podľa neho zobrazí štítok
> _nezverejnený_. __Viditeľnosť príspevku neobmedzuje:__ zoznam (akcia `index`) zobrazuje všetky príspevky vrátane nezverejnených každému,
> aj neprihlásenému návštevníkovi. Skrytie nezverejnených príspevkov doplníte v úlohe 1 na konci kapitoly. Kým to neurobíte, nepovažujte
> nezverejnený príspevok za súkromný.

Formulár odosiela údaje metódou POST na akciu `save`. Riadok `<?= $csrf->field() ?>` vloží skryté pole s CSRF tokenom – bez neho framework
odoslaný formulár odmietne chybou 403. Triedy Bootstrapu `is-invalid` a `invalid-feedback` zobrazia chybu červeno priamo pod poľom.

__Ako overiť:__

1. __Odhláste sa__ a otvorte priamo adresu [http://localhost/?c=post&a=add](http://localhost/?c=post&a=add). Framework vás presmeruje na
   prihlásenie (`authorize()` vrátila `false`). Prihláste sa ako _admin_ – po prihlásení vás vráti späť na formulár.
2. Formulár odošlite __prázdny__. Zobrazí sa znova a pod oboma poľami bude chyba, napr. _Pole „Nadpis“ je povinné._
3. Vyplňte nadpis, text zostane prázdny a formulár odošlite. Nadpis zostane vyplnený, chyba sa zobrazí len pri texte.
4. Vyplňte obe polia, zaškrtnite _Zverejnený_ a uložte. Zobrazíte sa na zozname so zelenou správou _Príspevok bol uložený._ a novým
   príspevkom. Obnovte stránku (F5): správa zmizne a príspevok sa neuloží druhýkrát – to je výhoda presmerovania po uložení.
5. Kliknite na _Upraviť_, zmeňte nadpis, zrušte zaškrtnutie _Zverejnený_ a uložte. Zmena sa prejaví v zozname (príspevok je označený
   _nezverejnený_), nevznikol nový príspevok.

__Podrobnosti:__ [Spracovanie formulárov](20-Spracovanie-formulárov.md), [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md),
[Autentifikácia](25-Autentifikácia.md).

## Krok 7: Zmazanie a kontrola vlastníka

__Čo urobiť:__ Kód je už hotový (akcia `delete` a formulár v zozname). Zostáva overiť, že aplikácia je bezpečná. Na to potrebujete druhého
používateľa. Pre vývoj ho vytvorte v _Admineri_ cez _SQL príkaz_ – nasledujúci príkaz vytvorí používateľa _test_ s heslom _admin_ (hash je
rovnaký ako v `docker/sql/02-data.sql`):

```sql
INSERT INTO `users` (`login`, `password`)
VALUES ('test', '$2y$10$GRA8D27bvZZw8b85CAwRee9NH5nj4CQA6PDFMc90pN9Wi4VAWq3yq');
```

Sú to len testovacie dáta na vašom počítači, preto ich nepíšte do migrácie (migrácie sa vykonajú aj na serveri).

__Ako overiť:__

1. Prihlásený ako _admin_ kliknite pri svojom príspevku na _Zmazať_. Prehliadač sa opýta _Naozaj chcete príspevok zmazať?_. Po potvrdení
   sa zobrazí správa _Príspevok bol zmazaný._ Ak zvolíte _Zrušiť_, nič sa nestane.
2. Vytvorte ako _admin_ nový príspevok a zapamätajte si jeho ID (je v adrese tlačidla _Upraviť_, napr. `?c=post&a=edit&id=3`).
3. Odhláste sa a prihláste sa ako _test_. Pri príspevku používateľa _admin_ nevidíte tlačidlá _Upraviť_ ani _Zmazať_.
4. Zadajte adresu úpravy cudzieho príspevku ručne, napr. `http://localhost/?c=post&a=edit&id=3`. Výsledkom je chyba _403 - Forbidden_ –
   kontrola `abortUnless()` v kontroléri.
5. Zadajte adresu neexistujúceho príspevku, napr. `?c=post&a=edit&id=9999`. Výsledkom je chyba _404 - Not Found_ (`getOneOrFail()`).
6. Zadajte adresu `?c=post&a=delete&id=3`. Výsledkom je chyba _405 - Method Not Allowed_ – akcia `delete` neprijme odkaz, len odoslaný formulár.
   Príspevok zostal v databáze.

__Podrobnosti:__ [Zmazanie dát modelu z DB](17-Zmazanie-dát-modelu-z-DB.md), [Autorizácia](26-Autorizácia.md), [Bezpečnosť](27-Bezpečnosť.md).

## Kontrolný zoznam

Aplikácia je hotová, ak platí:

- [ ] Tabuľka `posts` vznikla migráciou v adresári `migrations` (nie ručne v _Admineri_) a migrácia je v gite.
- [ ] Zoznam príspevkov vidí aj neprihlásený návštevník, tlačidlo _Pridať príspevok_ len prihlásený.
- [ ] Neprihlásený používateľ je pri pokuse o pridanie, úpravu alebo zmazanie presmerovaný na prihlásenie.
- [ ] Tlačidlá _Upraviť_ a _Zmazať_ vidí len autor príspevku, cudzí príspevok nejde upraviť ani zmazať ani ručne zadanou adresou (403).
- [ ] Neexistujúci príspevok vedie k chybe 404, nie 500.
- [ ] Akcie `save` a `delete` majú `#[AllowedMethods('POST')]` a kontrolér obsahuje `use Framework\Http\AllowedMethods;`.
- [ ] Každý formulár s `method="post"` obsahuje `<?= $csrf->field() ?>`.
- [ ] Každá vypisovaná hodnota je ošetrená funkciou `e()`.
- [ ] Prázdny alebo príliš dlhý nadpis či text formulár odmietne a chybu zobrazí pri poli, zadané údaje sa nestratia.
- [ ] Po uložení a zmazaní sa zobrazí správa a obnovenie stránky (F5) akciu nezopakuje.
- [ ] Položka _Príspevky_ v menu je na stránkach príspevkov zvýraznená a stránky majú vlastný titulok.

## Čo ďalej

Rovnakým postupom vytvorte ďalšie časti svojej semestrálnej práce. Užitočné rozšírenia tejto aplikácie a kapitoly, ktoré ich vysvetľujú:

- obrázok k príspevku – [Nahrávanie súborov](21-Nahrávanie-súborov.md),
- stránkovanie zoznamu (trieda `Paginator`) – [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md),
- meno autora pri príspevku a kategórie príspevkov – [Zložitejšie SQL dopyty](18-Zložitejšie-SQL-dopyty.md),
- úpravy a mazanie pre administrátora – [Autorizácia](26-Autorizácia.md),
- nasadenie hotovej aplikácie – [Nasadenie na server](33-Nasadenie-na-server.md),
- automatické testy – [Testovanie aplikácie](34-Testovanie-aplikácie.md).

Ak niečo nefunguje, pozrite si kapitolu [Časté chyby a ich riešenie](35-Časté-chyby-a-ich-riešenie.md).

## Úlohy na precvičenie

1. Upravte akciu `index` tak, aby neprihlásený návštevník videl len zverejnené príspevky (podmienka `` `published` = 1 `` v metóde `getAll()`,
   pozri [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md)).
2. Pridajte do validátora pravidlo, že nadpis musí mať aspoň 3 znaky (`minLength`). Overte chybové hlásenie.
3. Pridajte akciu `detail`, ktorá zobrazí jeden príspevok (`?c=post&a=detail&id=3`) a nastaví titulok stránky na nadpis príspevku. Na
   neexistujúci príspevok musí vrátiť chybu 404.
4. Vytvorte rovnakým postupom vlastnú agendu svojej semestrálnej práce (migrácia, model, kontrolér, dva pohľady, položka menu) a prejdite
   s ňou kontrolný zoznam.
