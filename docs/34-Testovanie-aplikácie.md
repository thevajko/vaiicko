# Testovanie aplikácie

Aplikácia, ktorá „funguje, keď na ňu kliknem ja“, ešte nemusí fungovať pre iného používateľa, s inými dátami alebo pre niekoho, kto ju
skúša zneužiť. Testovanie je systematické overenie, že aplikácia robí, čo má, a __nerobí, čo nemá__. Pri semestrálnej práci to druhé
býva dôležitejšie: cvičiaci pri hodnotení skúša práve to, čo študent nevyskúšal – cudzie `id` v URL adrese, prázdny formulár či odhlásenie.

V tejto kapitole sa dozviete:

- čo ručne otestovať v semestrálnej práci (kontrolný zoznam),
- ako pomôžu vývojárske nástroje prehliadača a nástroj `curl`,
- ako sú otestované triedy frameworku (PHPUnit, GitHub Actions) a ako testy spustiť,
- ako napísať jednoduchý automatický test pre vlastný kód,
- čo sa automaticky testuje ťažko a prečo.

## Ručné testovanie: kontrolný zoznam

Najväčší prínos pri semestrálnej práci má premyslený ručný test. Prejdite ho pred každým odovzdaním – ideálne v inom prehliadači alebo
v anonymnom okne, aby ste neboli omylom prihlásení.

__Každá rola:__

- [ ] Prejdite aplikáciu ako __neprihlásený__ návštevník, ako __bežný používateľ__ a ako __administrátor__ (ak rolu máte). Každý vidí len
      to, čo má, a ostatné tlačidlá a položky menu sú skryté.
- [ ] Ako neprihlásený otvorte priamo adresu stránky pre prihlásených (napr. `?c=dashboard`) – musíte byť presmerovaní na prihlásenie
      a po prihlásení vrátení na túto stránku.
- [ ] Ako bežný používateľ otvorte priamo adresu administrácie – musíte dostať chybu _403_.

__Cudzie záznamy:__

- [ ] Prihláste sa ako používateľ A, vytvorte záznam a zapamätajte si jeho `id`. Prihláste sa ako používateľ B a skúste záznam upraviť
      (`?c=post&a=edit&id=...`) – chyba _403_.
- [ ] Ako používateľ B upravte vo vývojárskych nástrojoch (F12) skryté pole `id` vo formulári na úpravu alebo zmazanie vlastného záznamu
      na `id` cudzieho záznamu a formulár odošlite – chyba _403_, cudzí záznam sa nezmenil.
- [ ] Zadajte neexistujúce `id` (`id=99999`) – chyba _404_. Zadajte neplatné `id` (`id=abc`, `id=-1`) – chyba _400_, nie _500_.

__Formuláre:__

- [ ] Odošlite každý formulár prázdny, s príliš dlhým textom, so zlým formátom (e-mail, dátum, číslo) – pri poliach sa zobrazia chyby
      a vyplnené hodnoty zostanú vo formulári.
- [ ] Zadajte do textových polí `<b>tučné</b><script>alert(1)</script>` a apostrof `'` – text sa po uložení zobrazí presne tak, ako ste ho
      zadali (nie tučne), nič sa nespustí a nevznikne chyba SQL.
- [ ] Ak máte výber (`<select>`), zmeňte vo vývojárskych nástrojoch hodnotu možnosti na neplatnú – validácia ju odmietne.
- [ ] Po úspešnom odoslaní obnovte stránku (F5) – formulár sa neodošle znova (Post/Redirect/Get).
- [ ] Nahrajte súbor nepovoleného typu (napr. `.php` premenovaný na `.jpg`) a príliš veľký súbor – zobrazí sa chyba.

__CSRF a HTTP metódy:__

- [ ] Vo vývojárskych nástrojoch zmeňte hodnotu skrytého poľa `_token` a formulár odošlite – chyba _403_.
- [ ] Otvorte priamo v prehliadači adresu akcie, ktorá mení dáta (`?c=post&a=delete&id=...`) – chyba _405_, nič sa nezmaže.

__Odhlásenie a session:__

- [ ] Odhláste sa a stlačte v prehliadači tlačidlo _Späť_ – po obnovení stránky už nie ste prihlásení a akcie pre prihlásených nefungujú.
- [ ] Otvorte aplikáciu v dvoch záložkách, v jednej sa odhláste a v druhej odošlite formulár – presmerovanie na prihlásenie alebo
      chyba _403_, nie uloženie dát.

__Celkovo:__

- [ ] Konzola prehliadača (F12) nehlási chyby JavaScriptu ani porušenie CSP.
- [ ] `php tools/check-views.php` a `php tools/routes.php` nehlásia problémy (pozri [Bezpečnosť](27-Bezpečnosť.md)).

## Nástroje na ručné testovanie

__Vývojárske nástroje prehliadača (F12):__ karta _Network_ ukáže každú požiadavku s jej stavovým kódom a odpoveďou (hodí sa na overenie
kódov 403, 404, 405), karta _Elements_ dovolí meniť skryté polia a hodnoty formulárov, karta _Console_ ukáže chyby JavaScriptu a dovolí
posielať požiadavky funkciou `fetch()` (pozri [Tvorba Web API](28-Tvorba-Web-API.md)). Podrobnejšie v kapitole
[Ladenie aplikácie](24-Ladenie-aplikácie.md).

__Nástroj `curl`__ pošle požiadavku bez prehliadača – bez cookie session (ako neprihlásený používateľ) a bez CSRF tokenu. Prepínač `-i`
zobrazí stavový kód a hlavičky odpovede. Vo vzorovej aplikácii si môžete vyskúšať (vo Windows PowerShell píšte `curl.exe`):

```bash
curl -i "http://localhost/?c=dashboard"                  # 302, Location: ?c=auth&a=login (len pre prihlásených)
curl -i "http://localhost/?c=auth&a=logout"              # 405, akcia prijíma len POST
curl -i -X POST "http://localhost/?c=auth&a=logout"      # 403, chýba CSRF token
curl -i "http://localhost/?c=dashBoard"                  # 404, zlá veľkosť písmen (trieda je DashboardController)
```

## Testy frameworku (PHPUnit)

Triedy frameworku sú pokryté automatickými testmi v nástroji [PHPUnit](https://phpunit.de). Automatický test je kód, ktorý zavolá testovaný
kód s pripravenými vstupmi a overí výsledok. Ak niekto neskôr kód zmení a niečo pokazí, test to okamžite ukáže.

- Testy sú v adresári `tests/Framework` (napr. `ValidatorTest.php`, `RequestTest.php`, `RouterTest.php`, `CsrfTest.php`,
  `ModelDatabaseTest.php`), pomocné triedy v `tests/Framework/Fixtures` a `tests/Support`.
- Konfigurácia je v súbore `phpunit.xml` v koreni projektu: testovacia sada `Framework` (adresár `tests/Framework`), súbor
  `tests/bootstrap.php`, ktorý pripraví načítavanie tried a premenné z `.env`, a prísny režim (`failOnWarning`, `failOnRisky`) – aj
  varovanie PHP je chyba testu.
- Testy modelu s databázou (`ModelDatabaseTest.php`) použijú databázu z `.env`, ale pracujú len s __dočasnou tabuľkou__ (`CREATE TEMPORARY
  TABLE`), ktorá zanikne po skončení testov – vaše dáta nezmenia. Ak databáza nie je dostupná, tieto testy sa preskočia (_skipped_).

### Spustenie testov

Testy vyžadujú PHPUnit 11. Najjednoduchšie je stiahnuť si ho ako jeden súbor (_phar_) zo stránky [phpunit.de](https://phpunit.de) do koreňa
projektu a spustiť ho v Docker kontajneri, kde je PHP aj databáza:

```bash
curl -L -o phpunit.phar https://phar.phpunit.de/phpunit-11.phar
docker compose -f docker/docker-compose.yml exec web php phpunit.phar
```

Výsledok vyzerá približne takto (bodka = úspešný test, `F` = zlyhaný, `E` = chyba, `S` = preskočený; počty testov sa líšia podľa verzie):

```text
PHPUnit 11.5.x by Sebastian Bergmann and contributors.

...............................................................  63 / ...
...

OK (... tests, ... assertions)
```

Ďalšie užitočné spôsoby spustenia:

```bash
docker compose -f docker/docker-compose.yml exec web php phpunit.phar tests/Framework/ValidatorTest.php   # jeden súbor
docker compose -f docker/docker-compose.yml exec web php phpunit.phar --filter testErrorsPerFieldWithLabels   # jeden test
```

Súbor `phpunit.phar` necommitujte – doplňte ho do súboru `.gitignore`.

### GitHub Actions

Testy sa spúšťajú aj automaticky na GitHube (_GitHub Actions_) pri každom `push` do ľubovoľnej vetvy a pri každom _pull request_ do vetvy
`master`. Postup je v súbore `.github/workflows/tests.yml`: na PHP 8.3 (najstaršia testovaná), PHP 8.5 (verzia v Docker obraze)
a PHP 8.6 (najnovšia) s databázou MariaDB 11 sa postupne

1. skontroluje syntax všetkých súborov PHP (`php -l`),
2. spustia testy PHPUnit – na GitHube musia prebehnúť __všetky__, aj databázové: premenná `TESTS_REQUIRE_DB` zmení ich preskočenie
   pri nedostupnej databáze na chybu,
3. skontrolujú pohľady nástrojom `php tools/check-views.php` (zlyhá pri neošetrenom výpise),
4. vypíšu akcie aplikácie nástrojom `php tools/routes.php` (zlyhá pri chybe v atribúte `#[AllowedMethods]`).

Testy aj oba nástroje zlyhajú aj pri hlásení PHP typu _Deprecated_ alebo _Notice_ (napr. `strlen(null)`). Takéto hlásenie dnes aplikáciu
nezastaví, ale v novšej verzii PHP sa z neho môže stať chyba. Lokálne sa databázové testy bez databázy len preskočia (`S` vo výpise).

Ak máte projekt v repozitári na GitHube, súbor `tests.yml` sa vďaka tomu uplatní aj na vašu aplikáciu – výsledok nájdete na karte _Actions_
repozitára. Červený krížik pri commite znamená, že niektorý krok zlyhal; kliknutím naň zobrazíte výpis.

## Vlastný automatický test

Automatické testy nie sú pri semestrálnej práci povinné (podľa pokynov cvičiaceho), no oplatia sa pri kóde s logikou, ktorý by sa ťažko
skúšal ručne: výpočty, validácia, metódy modelu. Najjednoduchšie sa testuje kód, ktorý __nezávisí od požiadavky ani od databázy__.

### Príprava

1. Vytvorte adresár `tests/App` na testy vašej aplikácie.
2. Doplňte do `phpunit.xml` ďalšiu testovaciu sadu (vnútri `<testsuites>`):

   ```xml
   <testsuite name="App">
       <directory>tests/App</directory>
   </testsuite>
   ```

Súbor `tests/bootstrap.php` načítava triedy aplikácie (`App\...`) aj testov (`Tests\...` z adresára `tests`), nič ďalšie netreba.

### Test validácie

Aby sa validácia formulára dala otestovať, presuňte pravidlá z akcie do statickej metódy modelu. Napríklad v modeli `Post` (kapitola
[Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md)):

```php
use Framework\Support\Validator;

// v triede App\Models\Post
public static function validate(array $data): array
{
    $validator = new Validator($data, ['title' => 'Nadpis', 'text' => 'Text']);
    $validator->required('title')->maxLength('title', 100)
              ->required('text')->maxLength('text', 5000);
    return $validator->errors();
}
```

Akcia `save` potom namiesto vytvárania validátora zavolá `$errors = Post::validate($request->post());` a pri neprázdnom poli zobrazí
formulár s chybami. Test v súbore `tests/App/PostTest.php`:

```php
<?php

namespace Tests\App;

use App\Models\Post;
use PHPUnit\Framework\TestCase;

class PostTest extends TestCase
{
    public function testValidPostHasNoErrors(): void
    {
        $this->assertSame([], Post::validate(['title' => 'Ahoj', 'text' => 'Prvý príspevok']));
    }

    public function testTitleIsRequired(): void
    {
        $errors = Post::validate(['title' => '   ', 'text' => 'Text']);
        $this->assertSame(['Pole „Nadpis“ je povinné.'], $errors['title']);
    }

    public function testTitleCanHave100Characters(): void
    {
        $this->assertArrayNotHasKey('title', Post::validate(['title' => str_repeat('á', 100), 'text' => 'x']));
        $this->assertArrayHasKey('title', Post::validate(['title' => str_repeat('á', 101), 'text' => 'x']));
    }

    public function testUncheckedCheckboxIsFalse(): void
    {
        $post = new Post();
        $post->fill(['title' => 'Ahoj', 'text' => 'Text'], ['title', 'text', 'published']);   // published chýba
        $this->assertFalse($post->isPublished());
        $this->assertSame('Ahoj', $post->getTitle());
    }
}
```

Každý test je verejná metóda začínajúca `test`. Metódy `assertSame()`, `assertArrayHasKey()`, `assertFalse()` a ďalšie overia výsledok; ak
neplatí, test zlyhá a PHPUnit vypíše, čo očakával a čo dostal. Všimnite si, že testy skúšajú aj __hranice__ (100 a 101 znakov, s diakritikou)
– práve na nich sa chyby objavujú najčastejšie. Posledný test ukazuje, že model sa dá vytvoriť a naplniť aj bez databázy.

Spustenie len vašich testov:

```bash
docker compose -f docker/docker-compose.yml exec web php phpunit.phar --testsuite App
```

### Test metódy modelu s databázou

Metódy modelu, ktoré čítajú z databázy, otestujete rovnako ako framework v súbore `tests/Framework/ModelDatabaseTest.php`: test vytvorí
__dočasnú tabuľku__ s rovnakými stĺpcami a pomocnú triedu, ktorá dedí z vášho modelu a používa túto tabuľku. Skutočné dáta sa tak nezmenia.
Napríklad pre metódu modelu `Post`, ktorá vráti zverejnené príspevky:

```php
// v triede App\Models\Post
public static function getPublished(): array
{
    return static::getAll('`published` = ?', [1], orderBy: '`createdAt` DESC');
}
```

Test v súbore `tests/App/PostDatabaseTest.php`:

```php
<?php

namespace Tests\App;

use App\Models\Post;
use Framework\DB\Connection;
use PHPUnit\Framework\TestCase;

// model Post nad dočasnou tabuľkou test_posts
class TestPost extends Post
{
    protected static ?string $tableName = 'test_posts';
}

class PostDatabaseTest extends TestCase
{
    protected function setUp(): void
    {
        try {
            $db = Connection::getInstance();
        } catch (\Throwable $e) {
            $this->markTestSkipped('Database is not available: ' . $e->getMessage());
        }
        // dočasná tabuľka zanikne po skončení testov, skutočná tabuľka posts sa nezmení
        $db->exec('DROP TEMPORARY TABLE IF EXISTS `test_posts`');
        $db->exec('CREATE TEMPORARY TABLE `test_posts` (`id` INT AUTO_INCREMENT PRIMARY KEY, `userId` INT NOT NULL, '
            . '`title` VARCHAR(100) NOT NULL, `text` TEXT NOT NULL, `published` TINYINT(1) NOT NULL DEFAULT 0, '
            . '`createdAt` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP)');
        foreach ([['Verejný', true], ['Koncept', false]] as [$title, $published]) {
            $post = new TestPost();
            $post->setUserId(1);
            $post->setTitle($title);
            $post->setText('Text');
            $post->setPublished($published);
            $post->save();
        }
    }

    public function testGetPublishedReturnsOnlyPublishedPosts(): void
    {
        $posts = TestPost::getPublished();
        $this->assertCount(1, $posts);
        $this->assertSame('Verejný', $posts[0]->getTitle());
    }
}
```

Metóda `getPublished()` musí volať `static::getAll()` (nie `Post::getAll()` ani `self::getAll()`), aby pomocná trieda `TestPost` použila
svoju tabuľku. Test predpokladá, že model `Post` má metódu `setPublished(?bool $published)`.

## Čo sa testuje ťažko

Úprimne: nie všetko sa vo Vaííčku dá jednoducho otestovať automaticky.

- __Kontroléry.__ Akcia potrebuje objekt aplikácie (`$this->app`), ktorý pri vytvorení číta superglobálne polia (`$_GET`, `$_POST`,
  `$_SERVER`), spúšťa session a posiela hlavičky. Modely sa volajú staticky (`Post::getAll()`), takže ich v teste nemožno nahradiť
  náhradným objektom. Kontroléry preto testujte ručne podľa kontrolného zoznamu vyššie, prípadne požiadavkami z `curl` alebo z konzoly
  prehliadača.
- __Pohľady a JavaScript.__ Výsledné HTML a správanie stránky overíte najlepšie v prehliadači. (Existujú nástroje na automatické ovládanie
  prehliadača, napr. Playwright alebo Selenium, ich nastavenie však presahuje rozsah tohto predmetu.)
- __Celý tok s prihlásením.__ Prihlásenie, session a CSRF token sa najľahšie overia ručne.

Preto sa oplatí logiku presúvať z kontrolérov do modelov a pomocných tried (validácia, výpočty, pravidlá): kontrolér zostane krátky
a dôležitý kód sa dá otestovať.

## Časté chyby

- __Testovanie len „šťastnej cesty“.__ Vyskúšate, že správne vyplnený formulár funguje, ale nie prázdny formulár, cudzie `id` či odhlásenie.
- __Testovanie len ako administrátor.__ Administrátor vidí všetko, chyby v oprávneniach sa ukážu až bežnému používateľovi.
- __Test, ktorý mení skutočné dáta.__ Testy s databázou robte nad dočasnou tabuľkou, nie nad tabuľkou s dátami aplikácie.
- __Test závislý od poradia alebo od iného testu.__ Každý test si pripraví vlastné dáta (metóda `setUp()` sa volá pred každým testom).
- __Zabudnutá testovacia sada v `phpunit.xml`.__ PHPUnit testy v `tests/App` nenájde a vypíše _„No tests executed!“_.

## Zhrnutie

- V semestrálnej práci je najdôležitejší ručný test podľa kontrolného zoznamu: každá rola, cudzie `id`, neplatné formuláre, CSRF, odhlásenie.
- Vývojárske nástroje prehliadača a `curl` ukážu stavové kódy a dovolia poslať upravené požiadavky.
- Framework má testy PHPUnit v `tests/Framework` (konfigurácia `phpunit.xml`), spustíte ich príkazom
  `docker compose -f docker/docker-compose.yml exec web php phpunit.phar`. GitHub Actions ich spúšťajú pri každom `push`.
- Vlastné testy píšte pre kód bez závislosti od požiadavky (validácia, metódy modelu), testy s databázou nad dočasnou tabuľkou.
- Kontroléry, pohľady a prihlásenie testujte ručne.

## Otázky a úlohy na precvičenie

1. Stiahnite si PHPUnit a spustite testy frameworku. Koľko testov prebehlo a koľko bolo preskočených? Vypnite databázový kontajner
   (`docker compose -f docker/docker-compose.yml stop db`), spustite testy znova a porovnajte výsledok. Kontajner potom znova spustite.
2. Vyskúšajte príkazy `curl` z tejto kapitoly a vysvetlite každý stavový kód.
3. Vytvorte testovaciu sadu `App` a test `PostTest` podľa tejto kapitoly. Úmyselne zmeňte v metóde `validate()` limit 100 na 10 a pozrite sa,
   ako PHPUnit zlyhanie vypíše.
4. Napíšte test pre vlastnú metódu svojho modelu (napr. výpočet ceny, skrátený text príspevku, formátovanie dátumu).
5. Prejdite kontrolný zoznam ručného testovania na svojej semestrálnej práci. Pri každej položke, ktorá neprešla, nájdite príčinu v kóde.
