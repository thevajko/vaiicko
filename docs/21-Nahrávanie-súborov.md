# Nahrávanie súborov

Aplikácia často potrebuje, aby používateľ mohol nahrať súbor, napr. obrázok k príspevku alebo profilovú fotku. Framework na to poskytuje triedu
`Framework\Http\UploadedFile`, ktorá súbor skontroluje a bezpečne uloží, a pripravený adresár `public/uploads` so súborom `.htaccess`, ktorý zakáže
spúšťanie nahraných súborov. Aplikácia má v triede `App\Configuration` konštanty `UPLOAD_DIR` a `UPLOAD_URL`. Príklad nadväzuje na článok
[Spracovanie formulárov](20-Spracovanie-formulárov.md) a pridáva k príspevku obrázok.

Nahrávanie súborov vyzerá na prvý pohľad ako obyčajné pole formulára navyše. V skutočnosti však ide o jednu z najrizikovejších častí webovej
aplikácie: používateľ vám na server posiela ľubovoľné dáta, ktoré si aplikácia uloží na disk a často ich aj sprístupní ďalším návštevníkom. Ak
nahrávanie ošetríte zle, útočník môže na server nahrať napr. PHP skript a potom ho spustiť.

V tejto kapitole sa dozviete:

- ako prehliadač posiela súbory na server a čo s nimi urobí PHP,
- ako nahraný súbor skontrolovať a bezpečne uložiť pomocou metód `validate()` a `storeSafely()` triedy `UploadedFile`,
- čo tieto metódy robia vo vnútri a prečo,
- prečo sa nahrané súbory nesmú dať na serveri spustiť a ako to zabezpečuje súbor `public/uploads/.htaccess`,
- ako nahraný súbor zobraziť na stránke,
- aké obmedzenia nahrávania platia a na aké chyby si dať pozor.

## Ako sa súbor dostane na server

Bežný formulár posiela údaje v tvare `názov=hodnota&názov2=hodnota2` (typ `application/x-www-form-urlencoded`). Takéto kódovanie je vhodné pre
krátke texty, nie však pre binárne dáta, ako je obrázok. Formulár so súbormi preto používa kódovanie __`multipart/form-data`__: telo žiadosti sa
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

Na strane servera PHP žiadosť spracuje ešte __pred__ spustením vašej aplikácie:

1. Textové časti uloží do poľa `$_POST`, takže ich prečítate ako obvykle metódou `$request->post()`.
2. Každý súbor uloží do __dočasného súboru__ (napr. `/tmp/phpA1b2C3`) a informácie o ňom (pôvodný názov, typ, veľkosť, cestu k dočasnému súboru
   a kód chyby) zapíše do poľa `$_FILES`. Framework tieto informácie zabalí do objektu triedy `UploadedFile`.
3. Po skončení spracovania žiadosti PHP dočasný súbor __automaticky zmaže__. Ak si ho aplikácia nepresunie na trvalé miesto (metóda `storeSafely()`),
   súbor sa stratí.

Všimnite si, že pôvodný názov súboru (`filename`) aj jeho typ (`Content-Type`) uvádza v žiadosti prehliadač. Sú to teda údaje od používateľa a
nedá sa im veriť – presne tak, ako ostatným hodnotám z formulára.

## Príprava

1. Súbory sa ukladajú do adresára `public/uploads` (zodpovedá konštante `UPLOAD_DIR`). Adresár je súčasťou projektu, netreba ho vytvárať.
   Web server však musí mať právo do neho zapisovať. V OS Linux mu ho môžete nastaviť napr. príkazom `chmod 777 public/uploads`.
2. Do tabuľky `posts` pridajte stĺpec na uloženie názvu súboru, napr. `` `image` VARCHAR(255) NULL ``, a do modelu `Post` atribút
   `protected ?string $image = null;` s _get_ a _set_ metódami.

> __Poznámka:__ Do databázy sa neukladá samotný súbor, ale len jeho názov. Súbor je uložený v adresári `public/uploads`.

> __Poznámka:__ Nahrané súbory nepatria do git repozitára. Súbor `.gitignore` v projekte preto obsah adresára `public/uploads` ignoruje, okrem
> súboru `public/uploads/.htaccess`, ktorý je súčasťou frameworku (pozri [Adresár uploads a súbor .htaccess](#adresár-uploads-a-súbor-htaccess)).
> Tento súbor nemažte.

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
        <input type="file" id="image" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
    </div>
    <button type="submit" class="btn btn-primary">Uložiť</button>
</form>
```

## Spracovanie v kontroléri

Nahraný súbor získate metódou `$request->file('image')`, ktorá vráti inštanciu triedy `UploadedFile` (alebo `null`, ak formulár taký prvok neobsahoval).
Ak prvok formulára umožňuje vybrať viac súborov, metóda vráti pole objektov `UploadedFile` (pozri [Viac súborov naraz](#viac-súborov-naraz)).
Trieda poskytuje tieto metódy:

| Metóda | Význam |
|---|---|
| `isOk()` | `true`, ak sa súbor nahral bez chyby. |
| `getError()` | Kód chyby (konštanty `UPLOAD_ERR_*`), napr. `UPLOAD_ERR_NO_FILE`, ak používateľ nevybral žiadny súbor. |
| `getErrorMessage()` | Popis chyby (v angličtine), alebo `null`, ak chyba nenastala. |
| `getName()` | Pôvodný názov súboru na počítači používateľa (nedá sa mu veriť). |
| `getType()` | MIME typ súboru, ktorý poslal prehliadač (nedá sa mu veriť). |
| `getMimeType()` | Skutočný MIME typ súboru zistený na serveri z jeho obsahu (napr. `image/png`), alebo `null`, ak sa ho nepodarilo zistiť. |
| `getSize()` | Veľkosť súboru v bajtoch. |
| `getFileTempPath()` | Cesta k dočasnému súboru na serveri. |
| `validate($typy, $maxVelkost)` | Skontroluje kód chyby, veľkosť (ak je zadaná) a skutočný typ súboru. Vráti popis chyby (v angličtine), alebo `null`, ak je súbor v poriadku. |
| `storeSafely($adresar, $typy, $maxVelkost)` | Súbor znova skontroluje (ako `validate()`) a uloží ho do adresára pod novým náhodným názvom. Vráti tento názov (ten uložte do databázy). Pri chybe vyhodí výnimku `RuntimeException`. |
| `store($cesta)` | Presunie súbor presne na zadané miesto __bez akejkoľvek kontroly__. Vráti `true`, ak sa to podarilo. Používajte radšej `storeSafely()`. |

Parameter `$typy` je pole povolených MIME typov a k nim prislúchajúcich prípon uloženého súboru. Predvolená hodnota je konštanta
`UploadedFile::IMAGE_TYPES`, ktorá povoľuje bežné obrázky:

```php
public const IMAGE_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/gif' => 'gif',
    'image/webp' => 'webp',
];
```

Ak potrebujete iné typy, zadajte vlastné pole, napr. `['application/pdf' => 'pdf']` pre dokumenty PDF. Parameter `$maxVelkost` je maximálna
veľkosť v bajtoch (predvolene `null`, teda bez obmedzenia okrem limitov PHP).

Úprava akcie `save` z článku o formulároch (pridané časti sú označené komentárom):

```php
    public function save(Request $request): Response
    {
        // ... načítanie príspevku a jeho údajov ako v článku Spracovanie formulárov ...
        $errors = $this->validate($post);

        // kontrola nahraného súboru (obrázok JPG, PNG, GIF alebo WEBP, najviac 2 MB)
        // instanceof: pri name="image[]" (útočník môže pole poslať aj sám) vráti file() pole objektov, nie jeden súbor
        $file = $request->file('image');
        $hasFile = $file instanceof UploadedFile && $file->getError() !== UPLOAD_ERR_NO_FILE;
        if ($hasFile && ($error = $file->validate(maxSize: 2 * 1024 * 1024)) !== null) {
            $errors[] = 'Obrázok sa nepodarilo nahrať: ' . $error;
        }

        if (count($errors) > 0) {
            return $this->html(['post' => $post, 'errors' => $errors], 'form');
        }

        // uloženie súboru pod náhodným názvom
        if ($hasFile) {
            try {
                $fileName = $file->storeSafely(Configuration::UPLOAD_DIR, maxSize: 2 * 1024 * 1024);
            } catch (\RuntimeException $e) {
                // typicky web server nemôže zapisovať do public/uploads (v Dockeri: chmod 777 public/uploads)
                $errors[] = 'Obrázok sa nepodarilo uložiť: ' . $e->getMessage();
                return $this->html(['post' => $post, 'errors' => $errors], 'form');
            }
            // zmazanie pôvodného obrázka pri úprave príspevku
            if ($post->getImage() !== null && is_file(Configuration::UPLOAD_DIR . $post->getImage())) {
                unlink(Configuration::UPLOAD_DIR . $post->getImage());
            }
            $post->setImage($fileName);
        }

        $post->save();
        return $this->redirect($this->url('post.index'));
    }
```

Na začiatok súboru kontroléra nezabudnite pridať `use App\Configuration;` a `use Framework\Http\UploadedFile;`.

Metóda `validate()` sa volá spolu s ostatnou validáciou formulára, aby sa chyba súboru zobrazila používateľovi rovnako ako ostatné chyby.
Metóda `storeSafely()` kontrolu vykoná ešte raz (pre istotu, ak by ste `validate()` zabudli zavolať). Ak by súbor kontrolou neprešiel, alebo by
sa ho nepodarilo uložiť (napr. pre chýbajúce právo na zápis), vyhodí výnimku `RuntimeException` – nikdy sa teda neuloží neskontrolovaný
súbor. Príklad ju zachytí a zobrazí ako chybu formulára, inak by používateľ videl chybovú stránku 500.

### Čo robí `storeSafely()` vo vnútri

Metódu `storeSafely()` môžete používať bez toho, aby ste poznali jej kód. Je však dôležité rozumieť, __prečo__ robí to, čo robí – tie isté
zásady platia v ktoromkoľvek inom jazyku či frameworku. Zjednodušene urobí toto:

```php
// 1. skutočný typ súboru zistený z jeho obsahu (to robí metóda getMimeType())
$finfo = new \finfo(FILEINFO_MIME_TYPE);
$type = $finfo->file($file->getFileTempPath());           // napr. "image/png"
if (!isset($allowedTypes[$type])) {
    throw new \RuntimeException('Nepovolený typ súboru.');
}
// 2. nový náhodný názov s príponou podľa zisteného typu (nie podľa pôvodného názvu)
$fileName = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$type];    // napr. "3f9c...e1.png"
// 3. presun dočasného súboru na trvalé miesto (to robí metóda store())
move_uploaded_file($file->getFileTempPath(), $directory . DIRECTORY_SEPARATOR . $fileName);
return $fileName;
```

Dôležité zásady, ktoré sú za tým:

* __Typ súboru sa zisťuje z jeho obsahu__ (trieda `finfo` číta prvé bajty súboru, tzv. _magic bytes_), nie z názvu súboru ani z metódy
  `getType()`. Obe hodnoty posiela prehliadač a používateľ ich môže ľubovoľne podvrhnúť.
* __Súbor sa uloží pod vlastným, náhodným názvom__ s príponou podľa zisteného typu. Pôvodný názov môže obsahovať nebezpečné znaky (`../` – zápis
  mimo adresára), príponu `.php`, a dvaja používatelia môžu nahrať súbory s rovnakým názvom. Názov z 32 náhodných znakov sa navyše nedá uhádnuť.
* __Zoznam povolených typov je „biely zoznam“__ (_whitelist_) – povolené je len to, čo je v ňom výslovne uvedené. Opačný prístup (zakázať
  `.php`) nefunguje, pretože nebezpečných typov je veľa a vždy na nejaký zabudnete.
* Ak adresár neexistuje, `storeSafely()` ho vytvorí.

Ďalej pamätajte:

* Pri zmazaní záznamu (akcia `delete`) zmažte aj súbor, napr. funkciou `unlink()`.
* Ak formulár obsahuje chyby a zobrazí sa znova, používateľ musí súbor vybrať znova (prehliadač hodnotu poľa typu `file` nezachová).

## Viac súborov naraz

Ak chcete používateľovi umožniť vybrať viac súborov naraz (napr. fotky do galérie), pridajte prvku atribút `multiple` a za názov prvku
hranaté zátvorky `[]`. Zátvorky povedia PHP, že má hodnoty uložiť do poľa (rovnako ako pri zaškrtávacích poliach, pozri
[Spracovanie formulárov](20-Spracovanie-formulárov.md)):

```html
<form method="post" action="<?= $link->url('gallery.upload') ?>" enctype="multipart/form-data">
    <?= $csrf->field() ?>
    <input type="file" name="photos[]" accept="image/jpeg,image/png,image/gif,image/webp" multiple>
    <button type="submit" class="btn btn-primary">Nahrať</button>
</form>
```

Metóda `$request->file('photos')` potom vráti __pole__ objektov `UploadedFile` – jeden pre každý vybraný súbor. Každý súbor skontrolujete a uložíte
rovnako ako jeden súbor, len v cykle:

```php
    public function upload(Request $request): Response
    {
        $errors = [];
        $stored = [];

        foreach ($request->file('photos') ?? [] as $file) {
            if ($file->getError() === UPLOAD_ERR_NO_FILE) {
                continue; // používateľ nevybral žiadny súbor
            }
            $error = $file->validate(maxSize: 5 * 1024 * 1024);
            if ($error !== null) {
                $errors[] = $file->getName() . ': ' . $error;
                continue;
            }
            $stored[] = $file->storeSafely(Configuration::UPLOAD_DIR); // napr. uložte ako nový záznam modelu Photo
        }
        // ... zobrazenie chýb alebo presmerovanie ...
    }
```

> __Poznámka:__ Ak používateľ nevyberie žiadny súbor, pole obsahuje jeden objekt s chybou `UPLOAD_ERR_NO_FILE`. Preto ho v cykle preskakujeme.
> Pôvodný názov súboru (`getName()`) tu používame len v chybovom hlásení. Keďže ho zadal používateľ, pri výpise do HTML ho ošetrite funkciou `e()`.

> __Pozor!__ Limit `post_max_size` platí pre __celú__ žiadosť, teda pre súčet veľkostí všetkých súborov. PHP navyše obmedzuje aj počet súborov
> v jednej žiadosti (nastavenie `max_file_uploads`, štandardne 20).

## Zobrazenie nahraného súboru

URL adresu nahraného súboru vytvoríte metódou `asset()`:

```php
<?php if ($post->getImage() !== null) : ?>
    <img src="<?= $link->asset('uploads/' . $post->getImage()) ?>" alt="Obrázok príspevku" class="img-fluid">
<?php endif ?>
```

> __Poznámka:__ Konfiguračná konštanta `UPLOAD_URL` (`/uploads/`) obsahuje URL adresu adresára s nahranými súbormi. Funguje však len vtedy, ak aplikácia
> beží v koreňovom adresári web servera (napr. v _Docker_ konfigurácii). Metóda `asset()` funguje vždy.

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
  obsahuje HTML kód, nezobrazil ako stránku), a prísnu hlavičku _Content-Security-Policy_ (ak má server zapnutý modul `mod_headers`).

Prečo sú zakázané aj súbory HTML a SVG, ktoré sa na serveri nespúšťajú? Spúšťajú sa totiž __v prehliadači__. Súbor HTML aj obrázok SVG môžu
obsahovať JavaScript. Keďže sa načítajú z adresy vašej aplikácie, prehliadač ich považuje za súčasť aplikácie: skript v nich by mal prístup
k stránke prihláseného používateľa a mohol by konať v jeho mene. Išlo by o útok _XSS_ (pozri [Bezpečnosť](27-Bezpečnosť.md)). Preto ani
konštanta `UploadedFile::IMAGE_TYPES` typ `image/svg+xml` neobsahuje.

> __Pozor!__ Súbor `.htaccess` funguje len na web serveri _Apache_ (ten je aj v _Docker_ konfigurácii projektu) a len ak server čítanie týchto
> súborov povoľuje. Iné servery (napr. _nginx_) ho ignorujú a rovnaké pravidlá treba nastaviť v ich konfigurácii. Preto sa nikdy nespoliehajte
> len na `.htaccess` a súbory vždy ukladajte metódou `storeSafely()`.

## Obmedzenia

* PHP štandardne obmedzuje veľkosť nahrávaného súboru (nastavenie `upload_max_filesize`, zvyčajne 2 MB) a celej žiadosti (`post_max_size`, zvyčajne 8 MB).
  Ak je súbor väčší ako `upload_max_filesize`, metóda `isOk()` vráti `false` a `validate()` vráti popis chyby. Ak je väčšia celá žiadosť, PHP zahodí
  __všetky__ údaje z formulára, vrátane CSRF tokenu. Framework to rozpozná a namiesto chyby 403 (chýbajúci token) vráti chybu
  __413 Payload Too Large__ s vysvetlením. Vaša akcia sa v takom prípade vôbec nezavolá. (Ak by ste ochranu CSRF vypli, akcia by sa zavolala
  s prázdnym `$request->post()` a napr. akcia `save` by si pre chýbajúce pole `id` myslela, že ide o nový príspevok.)
* Počet súborov v jednej žiadosti obmedzuje nastavenie `max_file_uploads` (štandardne 20). Súbory nad tento limit PHP potichu zahodí.

## Časté chyby

- __Chýbajúci `enctype`.__ Bez atribútu `enctype="multipart/form-data"` prehliadač pošle len názov súboru ako text a `$request->file('image')` vráti
  `null`. Je to najčastejšia príčina toho, že „nahrávanie nefunguje“.
- __Chýbajúci CSRF token.__ Formulár bez `<?= $csrf->field() ?>` skončí po odoslaní chybou 403.
- __Kontrola typu podľa prípony alebo `getType()`.__ Súbor `skript.php` premenovaný na `obrazok.jpg` prejde kontrolou prípony aj typu od
  prehliadača. Typ vždy zisťujte z obsahu súboru – robí to metóda `getMimeType()`, a teda aj `validate()` a `storeSafely()`.
- __Uloženie pod pôvodným názvom metódou `store()`.__ Pôvodný názov môže obsahovať znaky ako `../` (zápis mimo adresára), príponu `.php` alebo
  jednoducho prepísať súbor iného používateľa s rovnakým názvom. Používajte `storeSafely()`, ktorá názov vygeneruje.
- __Povolenie typu SVG alebo HTML.__ Tieto súbory môžu obsahovať JavaScript a ich zobrazenie z adresy vašej aplikácie umožní útok XSS.
- __Zmazanie súboru `public/uploads/.htaccess`.__ Súbor nemažte ani ho nepremenúvajte, je to druhá vrstva ochrany pred spustením nahraného skriptu.
- __Chýbajúce právo na zápis.__ Ak metóda `storeSafely()` vyhodí výnimku „The uploaded file cannot be stored…“, web server zvyčajne nemá právo
  zapisovať do adresára `public/uploads`.
- __Chyba 413 pri odoslaní formulára.__ Celá žiadosť prekročila `post_max_size` a PHP zahodilo všetky údaje formulára. Skontrolujte veľkosť
  súboru a nastavenia PHP. Veľkosť súboru obmedzte aj v aplikácii (parameter `maxSize`), aby používateľ dostal zrozumiteľné hlásenie.
- __Zabudnuté staré súbory.__ Pri zmene obrázka alebo zmazaní záznamu zmažte aj starý súbor. Inak sa bude adresár `uploads` postupne zapĺňať
  súbormi, na ktoré už nič neodkazuje.

> __Poznámka:__ Príkaz `chmod 777` dáva právo zápisu do adresára úplne všetkým. Na lokálny vývoj v _Docker_ kontajneri to stačí, na skutočnom
> serveri by sa však právo malo nastaviť len pre používateľa, pod ktorým beží web server.

## Zhrnutie

- Formulár so súbormi musí mať metódu POST a `enctype="multipart/form-data"`.
- Formulár musí obsahovať aj CSRF token `<?= $csrf->field() ?>`.
- PHP uloží nahraný súbor do dočasného súboru, ktorý po skončení žiadosti zmaže. Aplikácia ho musí presunúť na trvalé miesto.
- Nahraný súbor získate metódou `$request->file('názov')`, ktorá vráti objekt `UploadedFile`; pri prvku `name="photos[]" multiple` vráti pole
  týchto objektov.
- Súbor skontrolujte metódou `validate()` (kód chyby, veľkosť, skutočný typ podľa obsahu). Pôvodnému názvu a typu od prehliadača neverte.
- Súbor uložte metódou `storeSafely()` – uloží ho pod náhodným názvom do `public/uploads` a vráti tento názov. Do databázy uložte len názov
  a súbor zobrazte pomocou `$link->asset()`.
- Povoľujte len typy zo zoznamu (predvolene `UploadedFile::IMAGE_TYPES`), nikdy nie SVG či HTML.
- Súbor `public/uploads/.htaccess` zabraňuje spusteniu nahraných súborov na serveri – nemažte ho.

## Otázky a úlohy na precvičenie

1. Odošlite formulár s obrázkom a v záložke _Network_ vývojárskych nástrojov si pozrite hlavičku `Content-Type` žiadosti. Akú hodnotu má
   _boundary_? Ako sa žiadosť zmení, ak z formulára odstránite atribút `enctype`?
2. Premenujte textový súbor na `test.jpg` a skúste ho nahrať. Ktorá kontrola ho zachytí a akú hodnotu vráti preň metóda `getType()`
   a akú `getMimeType()`?
3. Upravte akciu `delete` tak, aby pri zmazaní príspevku zmazala aj jeho obrázok.
4. Pridajte do formulára zaškrtávacie pole „Odstrániť obrázok“, ktoré pri úprave príspevku zmaže existujúci obrázok bez nahrania nového.
5. Vysvetlite, prečo `storeSafely()` generuje názov súboru funkciou `random_bytes()` a nie napr. podľa aktuálneho času alebo identifikátora
   príspevku.
6. Upravte formulár a akciu tak, aby k príspevku bolo možné namiesto obrázka priložiť dokument PDF (najviac 5 MB). Aké pole povolených typov
   odovzdáte metódam `validate()` a `storeSafely()`?
7. Vytvorte v adresári `public/uploads` súbor `test.php` s obsahom `<?php echo 'spustené';` a otvorte jeho adresu v prehliadači. Čo sa stane?
   Ktoré pravidlo súboru `.htaccess` to spôsobilo? Súbor potom zmažte.
8. Prečo nestačí zakázať len príponu `.php` a prečo konštanta `UploadedFile::IMAGE_TYPES` neobsahuje typ `image/svg+xml`?
