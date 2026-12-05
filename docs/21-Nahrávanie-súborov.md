# Nahrávanie súborov

Aplikácia často potrebuje, aby používateľ mohol nahrať súbor, napr. obrázok k príspevku alebo profilovú fotku. Framework na to poskytuje triedu
`Framework\Http\UploadedFile`, ktorá súbor skontroluje a bezpečne uloží, a pripravený adresár `public/uploads` so súborom `.htaccess`, ktorý zakáže
spúšťanie nahraných súborov. Aplikácia má v triede `App\Configuration` konštanty `UPLOAD_DIR` a `UPLOAD_URL`. Príklad nadväzuje na kapitolu
[Spracovanie formulárov](20-Spracovanie-formulárov.md) a pridáva k príspevku obrázok.

Nahrávanie súborov vyzerá na prvý pohľad ako obyčajné pole formulára navyše. V skutočnosti však ide o jednu z najrizikovejších častí webovej
aplikácie: používateľ vám na server posiela ľubovoľné dáta, ktoré si aplikácia uloží na disk a často ich aj sprístupní ďalším návštevníkom. Ak
nahrávanie ošetríte zle, útočník môže na server nahrať napr. PHP skript a potom ho spustiť.

V tejto kapitole sa dozviete:

- ako prehliadač posiela súbory na server a čo s nimi urobí PHP,
- ako nahraný súbor skontrolovať a bezpečne uložiť pomocou metód `validate()` a `storeSafely()` triedy `UploadedFile`,
- ako používateľovi zobraziť zrozumiteľné slovenské hlásenie,
- prečo sa nahrané súbory nesmú dať na serveri spustiť a ako to zabezpečuje súbor `public/uploads/.htaccess`,
- ako nahraný súbor zobraziť na stránke,
- aké obmedzenia nahrávania platia a na aké chyby si dať pozor.

## Ako sa súbor dostane na server

Bežný formulár posiela údaje v tvare `názov=hodnota&názov2=hodnota2` (typ `application/x-www-form-urlencoded`). Takéto kódovanie je vhodné pre
krátke texty, nie však pre binárne dáta, ako je obrázok. Formulár so súbormi preto používa kódovanie __`multipart/form-data`__: telo požiadavky sa
rozdelí na samostatné časti oddelené náhodným reťazcom (_boundary_) a každá časť nesie jeden prvok formulára aj s vlastnými hlavičkami.
Zjednodušene:

```http
POST /?c=post&a=save HTTP/1.1
Content-Type: multipart/form-data; boundary=----WebKitFormBoundary7MA4YWxk

------WebKitFormBoundary7MA4YWxk
Content-Disposition: form-data; name="text"

Môj príspevok s obrázkom
------WebKitFormBoundary7MA4YWxk
Content-Disposition: form-data; name="image"; filename="dovolenka.jpg"
Content-Type: image/jpeg

(binárne dáta obrázka)
------WebKitFormBoundary7MA4YWxk--
```

Na strane servera PHP požiadavku spracuje ešte __pred__ spustením vašej aplikácie:

1. Textové časti uloží do poľa `$_POST`, takže ich prečítate ako obvykle (`$request->post()`, `postString()`...).
2. Každý súbor uloží do __dočasného súboru__ (napr. `/tmp/phpA1b2C3`) a informácie o ňom (pôvodný názov, typ, veľkosť, cestu k dočasnému súboru
   a kód chyby) zapíše do poľa `$_FILES`. Framework tieto informácie zabalí do objektu triedy `UploadedFile`.
3. Po skončení spracovania požiadavky PHP dočasný súbor __automaticky zmaže__. Ak si ho aplikácia nepresunie na trvalé miesto (metóda `storeSafely()`),
   súbor sa stratí.

Všimnite si, že pôvodný názov súboru (`filename`) aj jeho typ (`Content-Type`) uvádza v požiadavke prehliadač. Sú to teda údaje od používateľa a
nedá sa im veriť – presne tak, ako ostatným hodnotám z formulára.

## Príprava

1. Súbory sa ukladajú do adresára `public/uploads` (zodpovedá konštante `UPLOAD_DIR`). Adresár je súčasťou projektu, netreba ho vytvárať.
   Web server však musí mať právo do neho zapisovať. V OS Linux mu ho môžete nastaviť napr. príkazom `chmod 777 public/uploads`.
2. Do tabuľky `posts` pridajte stĺpec na uloženie názvu súboru, `` `image` VARCHAR(255) NULL `` (napr. migráciou, pozri
   [Zmeny databázovej schémy](32-Zmeny-databázovej-schémy.md)), a do modelu `Post` vlastnosť `protected ?string $image = null;` s metódami
   `getImage()` a `setImage()`.

Do databázy sa neukladá samotný súbor, ale len jeho názov. Súbor je uložený v adresári `public/uploads`. Nahrané súbory nepatria do git
repozitára, súbor `.gitignore` preto obsah adresára `public/uploads` ignoruje, okrem súboru `public/uploads/.htaccess`, ktorý je súčasťou
frameworku (pozri [Adresár uploads a súbor .htaccess](#adresár-uploads-a-súbor-htaccess)). Tento súbor nemažte.

## Formulár

Formulár, ktorý odosiela súbory, musí mať metódu _POST_ a atribút `enctype="multipart/form-data"`. Bez neho prehliadač súbor neodošle. Ako každý
formulár odosielaný metódou _POST_, musí obsahovať aj CSRF token (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md#csrf-token-vo-formulári)):

```php
<form method="post" action="<?= $link->url('post.save') ?>" enctype="multipart/form-data">
    <?= $csrf->field() ?>
    <input type="hidden" name="id" value="<?= e($post->getId()) ?>">
    <!-- ... ostatné prvky formulára ... -->
    <div class="mb-3">
        <label for="image" class="form-label">Obrázok</label>
        <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/gif,image/webp"
               class="form-control <?= isset($errors['image']) ? 'is-invalid' : '' ?>">
        <?php foreach ($errors['image'] ?? [] as $error) : ?>
            <div class="invalid-feedback"><?= e($error) ?></div>
        <?php endforeach ?>
    </div>
    <button type="submit" class="btn btn-primary">Uložiť</button>
</form>
```

Atribút `accept` len uľahčí výber v dialógu prehliadača, nič nekontroluje.

## Spracovanie v kontroléri

Nahraný súbor získate metódou `$request->file('image')`, ktorá vráti inštanciu triedy `UploadedFile` (alebo `null`, ak formulár taký prvok neobsahoval).
Ak prvok formulára umožňuje vybrať viac súborov, metóda vráti pole objektov `UploadedFile` (pozri [Viac súborov naraz](#viac-súborov-naraz)).
Trieda poskytuje tieto metódy:

| Metóda | Význam |
|---|---|
| `isOk()` | `true`, ak sa súbor nahral bez chyby. |
| `getError()` | Kód chyby (konštanty `UPLOAD_ERR_*`), napr. `UPLOAD_ERR_NO_FILE`, ak používateľ nevybral žiadny súbor. |
| `getErrorMessage()` | Popis chyby v angličtine, alebo `null`, ak chyba nenastala. |
| `getName()` | Pôvodný názov súboru na počítači používateľa (nedá sa mu veriť). |
| `getType()` | MIME typ súboru, ktorý poslal prehliadač (nedá sa mu veriť). |
| `getMimeType()` | Skutočný MIME typ súboru zistený na serveri z jeho obsahu (napr. `image/png`), alebo `null`, ak sa ho nepodarilo zistiť. |
| `getSize()` | Veľkosť súboru v bajtoch. |
| `getFileTempPath()` | Cesta k dočasnému súboru na serveri. |
| `validate(array $allowedTypes = IMAGE_TYPES, ?int $maxSize = null)` | Skontroluje kód chyby, veľkosť (ak je zadaná) a skutočný typ súboru. Vráti popis chyby v angličtine, alebo `null`, ak je súbor v poriadku. |
| `storeSafely(string $directory, array $allowedTypes = IMAGE_TYPES, ?int $maxSize = null)` | Súbor znova skontroluje (ako `validate()`) a uloží ho do adresára pod novým náhodným názvom. Vráti tento názov (ten uložte do databázy). Pri chybe vyhodí výnimku `RuntimeException`. |
| `store(string $fileName)` | Presunie súbor presne na zadané miesto __bez akejkoľvek kontroly__. Vráti `true`, ak sa to podarilo. Používajte radšej `storeSafely()`. |

Parameter `$allowedTypes` je pole povolených MIME typov a k nim prislúchajúcich prípon uloženého súboru. Predvolená hodnota je konštanta
`UploadedFile::IMAGE_TYPES`, ktorá povoľuje bežné obrázky:

```php
public const IMAGE_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/gif' => 'gif',
    'image/webp' => 'webp',
];
```

Ak potrebujete iné typy, zadajte vlastné pole, napr. `['application/pdf' => 'pdf']` pre dokumenty PDF. Parameter `$maxSize` je maximálna
veľkosť v bajtoch (predvolene `null`, teda bez obmedzenia okrem limitov PHP).

Úprava akcie `save` z kapitoly [Spracovanie formulárov](20-Spracovanie-formulárov.md#kontrolér) (pridané časti sú označené komentárom `NOVÉ`):

```php
<?php

namespace App\Controllers;

use App\Configuration;                     // NOVÉ
use App\Models\Post;
use Framework\Core\BaseController;
use Framework\Http\AllowedMethods;
use Framework\Http\Request;
use Framework\Http\Responses\Response;
use Framework\Http\UploadedFile;          // NOVÉ
use Framework\Support\Validator;

class PostController extends BaseController
{
    // ... authorize(), index(), add(), edit() a delete() ako v kapitole Prvá aplikácia krok za krokom ...

    #[AllowedMethods('POST')]
    public function save(Request $request): Response
    {
        $id = $request->postInt('id', min: 1);
        if ($id !== null) {
            $post = Post::getOneOrFail($id);
            $this->abortUnless($post->getUserId() === $this->user->getId());
        } else {
            $post = new Post();
            $post->setUserId($this->user->getId());
        }

        $validator = new Validator($request->post(),
            ['title' => 'Nadpis', 'text' => 'Text', 'published' => 'Zverejnený']);
        $validator->required('title')->maxLength('title', 100)
                  ->required('text')->maxLength('text', 5000);
        // fill() vráti polia, ktorých hodnota sa nezmestí do typu (napr. published=abc): aj to sú chyby formulára
        $validator->addInvalid($post->fill($request->post(), ['title', 'text', 'published']));

        // NOVÉ: kontrola nahraného súboru (obrázok JPG, PNG, GIF alebo WEBP, najviac 2 MB)
        // instanceof: pri name="image[]" (útočník môže pole poslať aj sám) vráti file() pole objektov, nie jeden súbor
        $file = $request->file('image');
        $hasFile = $file instanceof UploadedFile && $file->getError() !== UPLOAD_ERR_NO_FILE;
        if ($hasFile && $file->validate(maxSize: 2 * 1024 * 1024) !== null) {
            $validator->addError('image', 'Obrázok musí byť vo formáte JPG, PNG, GIF alebo WEBP a mať najviac 2 MB.');
        }

        if ($validator->fails()) {
            return $this->html(['post' => $post, 'errors' => $validator->errors()], 'form');
        }

        // NOVÉ: uloženie súboru pod náhodným názvom
        $oldImage = $post->getImage();
        if ($hasFile) {
            try {
                $post->setImage($file->storeSafely(Configuration::UPLOAD_DIR, maxSize: 2 * 1024 * 1024));
            } catch (\RuntimeException $e) {
                // typicky web server nemôže zapisovať do public/uploads, anglický popis zapíšeme do logu
                error_log('Upload failed: ' . $e->getMessage());
                $validator->addError('image', 'Obrázok sa nepodarilo uložiť, skúste to znova.');
                return $this->html(['post' => $post, 'errors' => $validator->errors()], 'form');
            }
        }

        $post->save();

        // NOVÉ: starý obrázok zmažeme až po úspešnom uložení príspevku (ak by save() zlyhal, príspevok by naň stále odkazoval)
        if ($hasFile && $oldImage !== null && is_file(Configuration::UPLOAD_DIR . $oldImage)) {
            unlink(Configuration::UPLOAD_DIR . $oldImage);
        }

        $this->flash('success', 'Príspevok bol uložený.');
        return $this->redirect($this->url('post.index'));
    }
}
```

Metóda `validate()` sa volá spolu s ostatnou validáciou formulára, aby sa chyba súboru zobrazila pri poli rovnako ako ostatné chyby.
Metóda `storeSafely()` kontrolu vykoná ešte raz (pre istotu, ak by ste `validate()` zabudli zavolať). Ak by súbor kontrolou neprešiel, alebo by
sa ho nepodarilo uložiť (napr. pre chýbajúce právo na zápis), vyhodí výnimku `RuntimeException` – nikdy sa teda neuloží neskontrolovaný
súbor. Príklad ju zachytí a zobrazí ako chybu formulára, inak by používateľ videl chybovú stránku 500.

### Hlásenia sú v angličtine

Hlásenia, ktoré vracajú metódy `getErrorMessage()` a `validate()` a ktoré nesie výnimka zo `storeSafely()`, sú __v angličtine__, napr.
„The uploaded file exceeds the upload_max_filesize directive in php.ini.“ alebo „File type text/plain is not allowed. Allowed types: jpg,
png, gif, webp.“ Sú určené vývojárovi a niektoré obsahujú aj interné údaje (cestu k adresáru). Používateľovi preto zobrazte vlastné
slovenské hlásenie, ako v príklade vyššie. Ak chcete hlásenie podľa druhu chyby, rozlíšte ju podľa kódu chyby a veľkosti:

```php
$maxSize = 2 * 1024 * 1024;
if ($hasFile && $file->validate(maxSize: $maxSize) !== null) {
    $message = match (true) {
        in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true),
        $file->isOk() && $file->getSize() > $maxSize => 'Obrázok môže mať najviac 2 MB.',
        $file->isOk() => 'Obrázok musí byť vo formáte JPG, PNG, GIF alebo WEBP.',
        default => 'Obrázok sa nepodarilo nahrať, skúste to znova.',
    };
    $validator->addError('image', $message);
}
```

Pôvodné anglické hlásenie si pri ladení zapíšte do logu, napr. `error_log($file->validate(maxSize: $maxSize));` (pozri
[Ladenie aplikácie](24-Ladenie-aplikácie.md)).

Ďalej pamätajte:

* Pri zmazaní záznamu (akcia `delete`) zmažte aj súbor funkciou `unlink()`, opäť až po úspešnom `$post->delete()`.
* Ak formulár obsahuje chyby a zobrazí sa znova, používateľ musí súbor vybrať znova (prehliadač hodnotu poľa typu `file` nezachová).
* Ako `storeSafely()` funguje vo vnútri a prečo, sa dozviete v časti [Pre pokročilých](#pre-pokročilých).

## Viac súborov naraz

Ak chcete používateľovi umožniť vybrať viac súborov naraz (napr. fotky do galérie), pridajte prvku atribút `multiple` a za názov prvku
hranaté zátvorky `[]`. Zátvorky povedia PHP, že má hodnoty uložiť do poľa (rovnako ako pri zaškrtávacích poliach, pozri
[Spracovanie formulárov](20-Spracovanie-formulárov.md#viac-hodnôt-s-rovnakým-názvom)):

```php
<form method="post" action="<?= $link->url('gallery.upload') ?>" enctype="multipart/form-data">
    <?= $csrf->field() ?>
    <input type="file" name="photos[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple>
    <button type="submit" class="btn btn-primary">Nahrať</button>
</form>
```

Metóda `$request->file('photos')` potom vráti __pole__ objektov `UploadedFile` – jeden pre každý vybraný súbor. Každý súbor skontrolujete a uložíte
rovnako ako jeden súbor, len v cykle (kontrolér potrebuje riadky `use App\Configuration;`, `use Framework\Http\AllowedMethods;`
a `use Framework\Http\UploadedFile;`):

```php
    #[AllowedMethods('POST')]
    public function upload(Request $request): Response
    {
        $files = $request->file('photos');
        if (!is_array($files)) {
            $files = [$files];   // pole "photos" bez [] (napr. podvrhnuté), alebo null
        }

        $stored = 0;
        $failed = 0;
        foreach ($files as $file) {
            // file() môže vrátiť aj null, alebo pri photos[0][]=... vnorené pole – také položky preskočíme
            if (!$file instanceof UploadedFile || $file->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if ($file->validate(maxSize: 5 * 1024 * 1024) !== null) {
                $failed++;
                continue;
            }
            $fileName = $file->storeSafely(Configuration::UPLOAD_DIR, maxSize: 5 * 1024 * 1024);
            // ... napr. uložte $fileName ako nový záznam modelu Photo ...
            $stored++;
        }

        $this->flash('success', "Nahraných súborov: $stored.");
        if ($failed > 0) {
            $this->flash('warning', "Súbory, ktoré nie sú obrázky JPG, PNG, GIF alebo WEBP do 5 MB, sa nenahrali: $failed.");
        }
        return $this->redirect($this->url('gallery.index'));
    }
```

Ak používateľ nevyberie žiadny súbor, pole obsahuje jeden objekt s chybou `UPLOAD_ERR_NO_FILE`, preto ho v cykle preskakujeme. Ak by ste
v hlásení uvádzali pôvodný názov súboru (`getName()`), pri výpise do HTML ho ošetrite funkciou `e()` – zadal ho používateľ.

> __Pozor!__ Limit `post_max_size` platí pre __celú__ požiadavku, teda pre súčet veľkostí všetkých súborov. PHP navyše obmedzuje aj počet súborov
> v jednej požiadavke (nastavenie `max_file_uploads`, štandardne 20).

## Zobrazenie nahraného súboru

URL adresu nahraného súboru vytvoríte metódou `asset()`:

```php
<?php if ($post->getImage() !== null) : ?>
    <img src="<?= $link->asset('uploads/' . $post->getImage()) ?>" alt="Obrázok príspevku" class="img-fluid">
<?php endif ?>
```

> __Poznámka:__ Konštanta `UPLOAD_URL` (`uploads/`) je cesta k nahraným súborom vzhľadom na adresár `public/`. Adresu súboru vytvorte vždy cez
> `$link->asset(App\Configuration::UPLOAD_URL . $post->getImage())` – funguje aj vtedy, ak aplikácia beží v podadresári servera.

## Adresár uploads a súbor .htaccess

Nahrané súbory sa ukladajú do adresára `public/uploads`, teda do verejnej časti aplikácie – inak by ich prehliadač nemohol zobraziť. To však
znamená, že __každý nahraný súbor má svoju URL adresu__. Ak by sa útočníkovi podarilo nahrať súbor `shell.php` a web server by ho pri otvorení
adresy `/uploads/shell.php` spustil ako PHP skript, útočník by mohol na serveri vykonať ľubovoľný kód: čítať heslá k databáze zo súboru `.env`,
meniť či mazať dáta, alebo server zneužiť na ďalšie útoky. Preto platí zásada: __súbory v adresári pre nahrávanie sa nikdy nesmú spúšťať__,
smú sa len posielať prehliadaču ako dáta.

Kontrola typu v metóde `storeSafely()` je prvá ochrana. Framework k nej pridáva druhú, nezávislú ochranu – súbor `public/uploads/.htaccess`
s nastaveniami pre web server _Apache_. Ten v adresári `uploads`:

* __vypne PHP__ (`php_flag engine off`) a nedovolí odovzdať žiadny súbor PHP alebo inému interpretu (`SetHandler none`). Aj keby sa do
  adresára nejakou chybou dostal súbor `.php`, server ho nespustí,
* __zakáže prístup__ (chyba 403) k súborom s príponami, ktoré môžu obsahovať spustiteľný kód: `.php`, `.phtml`, `.phar`, ale aj `.html`, `.svg`,
  `.js` či `.xml`,
* pošle hlavičku `X-Content-Type-Options: nosniff`, aby prehliadač „nehádal“ typ súboru z jeho obsahu (napr. aby obrázok, ktorý v skutočnosti
  obsahuje HTML kód, nezobrazil ako stránku), a prísnu hlavičku _Content-Security-Policy_. Tieto hlavičky
  nastavuje modul Apache `mod_headers`, ktorý má Docker obraz frameworku zapnutý (staršiu verziu obrazu aktualizujete príkazom
  `docker compose pull`). Na inom serveri overte, či ho hosting podporuje, inak sa hlavičky potichu nepošlú.

Prečo sú zakázané aj súbory HTML a SVG, ktoré sa na serveri nespúšťajú? Spúšťajú sa totiž __v prehliadači__. Súbor HTML aj obrázok SVG môžu
obsahovať JavaScript. Keďže sa načítajú z adresy vašej aplikácie, prehliadač ich považuje za súčasť aplikácie: skript v nich by mal prístup
k stránke prihláseného používateľa a mohol by konať v jeho mene. Išlo by o útok _XSS_ (pozri [Bezpečnosť](27-Bezpečnosť.md)). Preto ani
konštanta `UploadedFile::IMAGE_TYPES` typ `image/svg+xml` neobsahuje.

> __Pozor!__ Súbor `.htaccess` funguje len na web serveri _Apache_ (ten je aj v _Docker_ konfigurácii projektu) a len ak server čítanie týchto
> súborov povoľuje. Iné servery (napr. _nginx_) ho ignorujú a rovnaké pravidlá treba nastaviť v ich konfigurácii. Preto sa nikdy nespoliehajte
> len na `.htaccess` a súbory vždy ukladajte metódou `storeSafely()`.

## Obmedzenia

* PHP štandardne obmedzuje veľkosť nahrávaného súboru (nastavenie `upload_max_filesize`, zvyčajne 2 MB) a celej požiadavky (`post_max_size`, zvyčajne 8 MB).
  Ak je súbor väčší ako `upload_max_filesize`, metóda `isOk()` vráti `false` (kód `UPLOAD_ERR_INI_SIZE`) a `validate()` vráti popis chyby.
* Ak je väčšia celá požiadavka, PHP zahodí __všetky__ údaje z formulára, vrátane CSRF tokenu. Framework to rozpozná a namiesto chyby 403
  (chýbajúci token) vráti chybu __413__ s hlásením „The request is larger than the PHP limit post_max_size (8M), so all submitted data was
  discarded.“ Vaša akcia sa v takom prípade vôbec nezavolá.
* Počet súborov v jednej požiadavke obmedzuje nastavenie `max_file_uploads` (štandardne 20). Súbory nad tento limit PHP potichu zahodí.

## Časté chyby

- __Chýbajúci `enctype`.__ Bez atribútu `enctype="multipart/form-data"` prehliadač pošle len názov súboru ako text a `$request->file('image')` vráti
  `null`. Je to najčastejšia príčina toho, že „nahrávanie nefunguje“.
- __Kontrola typu podľa prípony alebo `getType()`.__ Súbor `skript.php` premenovaný na `obrazok.jpg` prejde kontrolou prípony aj typu od
  prehliadača. Typ vždy zisťujte z obsahu súboru – robí to metóda `getMimeType()`, a teda aj `validate()` a `storeSafely()`.
- __Uloženie pod pôvodným názvom metódou `store()`.__ Pôvodný názov môže obsahovať znaky ako `../` (zápis mimo adresára), príponu `.php` alebo
  jednoducho prepísať súbor iného používateľa s rovnakým názvom. Používajte `storeSafely()`, ktorá názov vygeneruje.
- __Povolenie typu SVG alebo HTML.__ Tieto súbory môžu obsahovať JavaScript a ich zobrazenie z adresy vašej aplikácie umožní útok XSS.
- __Zmazanie súboru `public/uploads/.htaccess`.__ Súbor nemažte ani ho nepremenúvajte, je to druhá vrstva ochrany pred spustením nahraného skriptu.
- __Chýbajúce právo na zápis.__ Ak metóda `storeSafely()` vyhodí výnimku „The uploaded file cannot be stored in directory ...“, web server nemá
  právo zapisovať do adresára `public/uploads`.
- __Chyba 413 pri odoslaní formulára.__ Celá požiadavka prekročila `post_max_size`. Veľkosť súboru obmedzte aj v aplikácii (parameter `$maxSize`),
  aby používateľ pri menšom prekročení dostal zrozumiteľné hlásenie vo formulári.
- __Zmazanie starého súboru pred uložením záznamu.__ Ak by uloženie zlyhalo, záznam by odkazoval na súbor, ktorý už neexistuje. Starý súbor
  mažte až po úspešnom `save()`, resp. `delete()`. Naopak, ak naň zabudnete úplne, adresár `uploads` sa postupne zaplní súbormi, na ktoré už nič
  neodkazuje.
- __Anglické hlásenie pre používateľa.__ Hlásenia z `validate()` a `storeSafely()` sú pre vývojára, používateľovi zobrazte vlastné.

> __Poznámka:__ Príkaz `chmod 777` dáva právo zápisu do adresára úplne všetkým. Na lokálny vývoj v _Docker_ kontajneri to stačí, na skutočnom
> serveri by sa však právo malo nastaviť len pre používateľa, pod ktorým beží web server.

## Zhrnutie

- Formulár so súbormi musí mať metódu POST, `enctype="multipart/form-data"` a CSRF token `<?= $csrf->field() ?>`. Akcia, ktorá ho spracúva,
  má `#[AllowedMethods('POST')]`.
- PHP uloží nahraný súbor do dočasného súboru, ktorý po skončení požiadavky zmaže. Aplikácia ho musí presunúť na trvalé miesto.
- Nahraný súbor získate metódou `$request->file('názov')`, ktorá vráti objekt `UploadedFile`; pri prvku `name="photos[]" multiple` vráti pole
  týchto objektov. Pred použitím overte `instanceof UploadedFile`.
- Súbor skontrolujte metódou `validate()` (kód chyby, veľkosť, skutočný typ podľa obsahu) a používateľovi zobrazte vlastné slovenské hlásenie.
- Súbor uložte metódou `storeSafely()` – uloží ho pod náhodným názvom do `public/uploads` a vráti tento názov. Do databázy uložte len názov
  a súbor zobrazte pomocou `$link->asset()`. Starý súbor zmažte až po úspešnom uložení záznamu.
- Povoľujte len typy zo zoznamu (predvolene `UploadedFile::IMAGE_TYPES`), nikdy nie SVG či HTML.
- Súbor `public/uploads/.htaccess` zabraňuje spusteniu nahraných súborov na serveri – nemažte ho.

## Pre pokročilých

### Čo robí `storeSafely()` vo vnútri

Metódu `storeSafely()` môžete používať bez toho, aby ste poznali jej kód. Je však užitočné rozumieť, __prečo__ robí to, čo robí – tie isté
zásady platia v ktoromkoľvek inom jazyku či frameworku. Zjednodušene urobí toto:

```php
// 1. skutočný typ súboru zistený z jeho obsahu (to robí metóda getMimeType())
$finfo = new \finfo(FILEINFO_MIME_TYPE);
$type = $finfo->file($file->getFileTempPath());           // napr. "image/png"
if (!isset($allowedTypes[$type])) {
    throw new \RuntimeException('File type ... is not allowed.');
}
// 2. nový náhodný názov s príponou podľa zisteného typu (nie podľa pôvodného názvu)
$fileName = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$type];    // napr. "3f9c...e1.png"
// 3. presun dočasného súboru na trvalé miesto (to robí metóda store())
move_uploaded_file($file->getFileTempPath(), $directory . DIRECTORY_SEPARATOR . $fileName);
return $fileName;
```

Zásady, ktoré sú za tým:

* __Typ súboru sa zisťuje z jeho obsahu__ (trieda `finfo` číta prvé bajty súboru, tzv. _magic bytes_), nie z názvu súboru ani z metódy
  `getType()`. Obe hodnoty posiela prehliadač a používateľ ich môže ľubovoľne podvrhnúť.
* __Súbor sa uloží pod vlastným, náhodným názvom__ s príponou podľa zisteného typu. Pôvodný názov môže obsahovať nebezpečné znaky (`../` – zápis
  mimo adresára), príponu `.php`, a dvaja používatelia môžu nahrať súbory s rovnakým názvom. Názov z 32 náhodných znakov sa navyše nedá uhádnuť.
* __Zoznam povolených typov je „biely zoznam“__ (_whitelist_) – povolené je len to, čo je v ňom výslovne uvedené. Opačný prístup (zakázať
  `.php`) nefunguje, pretože nebezpečných typov je veľa a vždy na nejaký zabudnete.
* Ak adresár neexistuje, `storeSafely()` ho vytvorí.

## Otázky a úlohy na precvičenie

Úlohy 3 až 6 predpokladajú správu príspevkov z kapitoly [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md) rozšírenú
o obrázok podľa tejto kapitoly.

1. Odošlite formulár s obrázkom a v záložke _Network_ vývojárskych nástrojov si pozrite hlavičku `Content-Type` požiadavky. Akú hodnotu má
   _boundary_? Ako sa požiadavka zmení, ak z formulára odstránite atribút `enctype`?
2. Premenujte textový súbor na `test.jpg` a skúste ho nahrať. Ktorá kontrola ho zachytí? Zapíšte si do logu hodnoty `getType()`
   a `getMimeType()` a porovnajte ich.
3. Upravte akciu `delete` tak, aby po zmazaní príspevku zmazala aj jeho obrázok.
4. Pridajte do formulára zaškrtávacie pole „Odstrániť obrázok“, ktoré pri úprave príspevku zmaže existujúci obrázok bez nahrania nového.
5. Doplňte rozlíšenie hlásení podľa druhu chyby (príliš veľký súbor, nepovolený typ) z časti [Hlásenia sú v angličtine](#hlásenia-sú-v-angličtine)
   a vyskúšajte obe situácie.
6. Upravte formulár a akciu tak, aby k príspevku bolo možné namiesto obrázka priložiť dokument PDF (najviac 5 MB). Aké pole povolených typov
   odovzdáte metódam `validate()` a `storeSafely()`?
7. Vytvorte v adresári `public/uploads` súbor `test.php` s obsahom `<?php echo 'spustené';` a otvorte jeho adresu v prehliadači. Čo sa stane?
   Ktoré pravidlo súboru `.htaccess` to spôsobilo? Súbor potom zmažte.
8. Vysvetlite, prečo `storeSafely()` generuje názov súboru funkciou `random_bytes()` a nie napr. podľa aktuálneho času alebo identifikátora
   príspevku, a prečo konštanta `UploadedFile::IMAGE_TYPES` neobsahuje typ `image/svg+xml`.
