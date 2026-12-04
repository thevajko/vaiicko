# Nahrávanie súborov

Aplikácia často potrebuje, aby používateľ mohol nahrať súbor, napr. obrázok k príspevku alebo profilovú fotku. Framework na to poskytuje triedu
`Framework\Http\UploadedFile` a konfiguračné konštanty `UPLOAD_DIR` a `UPLOAD_URL`. Príklad nadväzuje na článok [Spracovanie formulárov](20-Spracovanie-formulárov.md)
a pridáva k príspevku obrázok.

Nahrávanie súborov vyzerá na prvý pohľad ako obyčajné pole formulára navyše. V skutočnosti však ide o jednu z najrizikovejších častí webovej
aplikácie: používateľ vám na server posiela ľubovoľné dáta, ktoré si aplikácia uloží na disk a často ich aj sprístupní ďalším návštevníkom. Ak
nahrávanie ošetríte zle, útočník môže na server nahrať napr. PHP skript a potom ho spustiť.

V tejto kapitole sa dozviete:

- ako prehliadač posiela súbory na server a čo s nimi urobí PHP,
- ako nahraný súbor skontrolovať a bezpečne uložiť pomocou triedy `UploadedFile`,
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
3. Po skončení spracovania žiadosti PHP dočasný súbor __automaticky zmaže__. Ak si ho aplikácia nepresunie na trvalé miesto (metóda `store()`),
   súbor sa stratí.

Všimnite si, že pôvodný názov súboru (`filename`) aj jeho typ (`Content-Type`) uvádza v žiadosti prehliadač. Sú to teda údaje od používateľa a
nedá sa im veriť – presne tak, ako ostatným hodnotám z formulára.

## Príprava

1. Vytvorte adresár `public/uploads`, do ktorého sa budú súbory ukladať (zodpovedá konštante `UPLOAD_DIR`). Web server musí mať právo do neho zapisovať.
   V OS Linux mu ho môžete nastaviť napr. príkazom `chmod 777 public/uploads`.
2. Do tabuľky `posts` pridajte stĺpec na uloženie názvu súboru, napr. `` `image` VARCHAR(255) NULL ``, a do modelu `Post` atribút
   `protected ?string $image = null;` s _get_ a _set_ metódami.

> __Poznámka:__ Do databázy sa neukladá samotný súbor, ale len jeho názov. Súbor je uložený v adresári `public/uploads`.

> __Tip:__ Nahrané súbory zvyčajne nepatria do git repozitára. Môžete do súboru `.gitignore` pridať riadok `public/uploads/*`.

## Formulár

Formulár, ktorý odosiela súbory, musí mať metódu _POST_ a atribút `enctype="multipart/form-data"`. Bez neho prehliadač súbor neodošle:

```php
<form method="post" action="<?= $link->url('post.save') ?>" enctype="multipart/form-data">
    <input type="hidden" name="id" value="<?= $post->getId() ?>">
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
| `getName()` | Pôvodný názov súboru na počítači používateľa. |
| `getType()` | MIME typ súboru, ktorý poslal prehliadač (nedá sa mu veriť). |
| `getSize()` | Veľkosť súboru v bajtoch. |
| `getFileTempPath()` | Cesta k dočasnému súboru na serveri. |
| `store($cesta)` | Presunie súbor na zadané miesto. Vráti `true`, ak sa to podarilo. |

Úprava akcie `save` z článku o formulároch (pridané časti sú označené komentárom):

```php
    public function save(Request $request): Response
    {
        // ... načítanie príspevku a jeho údajov ako v článku Spracovanie formulárov ...
        $errors = $this->validate($post);

        // kontrola nahraného súboru
        $allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $file = $request->file('image');
        $hasFile = $file !== null && $file->getError() !== UPLOAD_ERR_NO_FILE;
        if ($hasFile) {
            if (!$file->isOk()) {
                $errors[] = 'Súbor sa nepodarilo nahrať: ' . $file->getErrorMessage();
            } elseif (!isset($allowedTypes[mime_content_type($file->getFileTempPath())])) {
                $errors[] = 'Povolené sú len obrázky JPG, PNG a WEBP.';
            } elseif ($file->getSize() > 2 * 1024 * 1024) {
                $errors[] = 'Obrázok môže mať najviac 2 MB.';
            }
        }

        if (count($errors) > 0) {
            return $this->html(['post' => $post, 'errors' => $errors], 'form');
        }

        // uloženie súboru s unikátnym názvom
        if ($hasFile) {
            $extension = $allowedTypes[mime_content_type($file->getFileTempPath())];
            $fileName = bin2hex(random_bytes(16)) . '.' . $extension;
            if (!$file->store(Configuration::UPLOAD_DIR . $fileName)) {
                throw new \Exception('Súbor sa nepodarilo uložiť.');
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

Na začiatok súboru kontroléra nezabudnite pridať `use App\Configuration;`.

Dôležité zásady:

* __Typ súboru zisťujte z jeho obsahu__ (funkcia `mime_content_type()`), nie z názvu súboru ani z metódy `getType()`. Obe hodnoty posiela prehliadač
  a používateľ ich môže podvrhnúť.
* __Súbor uložte pod vlastným, náhodným názvom__ s príponou podľa zisteného typu. Pôvodný názov môže obsahovať nebezpečné znaky alebo príponu `.php`,
  a dvaja používatelia môžu nahrať súbory s rovnakým názvom.
* Pri zmazaní záznamu (akcia `delete`) zmažte aj súbor, napr. funkciou `unlink()`.
* Ak formulár obsahuje chyby a zobrazí sa znova, používateľ musí súbor vybrať znova (prehliadač hodnotu poľa typu `file` nezachová).

## Viac súborov naraz

Ak chcete používateľovi umožniť vybrať viac súborov naraz (napr. fotky do galérie), pridajte prvku atribút `multiple` a za názov prvku
hranaté zátvorky `[]`. Zátvorky povedia PHP, že má hodnoty uložiť do poľa (rovnako ako pri zaškrtávacích poliach, pozri
[Spracovanie formulárov](20-Spracovanie-formulárov.md)):

```html
<form method="post" action="<?= $link->url('gallery.upload') ?>" enctype="multipart/form-data">
    <input type="file" name="photos[]" accept="image/*" multiple>
    <button type="submit" class="btn btn-primary">Nahrať</button>
</form>
```

Metóda `$request->file('photos')` potom vráti __pole__ objektov `UploadedFile` – jeden pre každý vybraný súbor. Každý súbor skontrolujete a uložíte
rovnako ako jeden súbor, len v cykle:

```php
    public function upload(Request $request): Response
    {
        $allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $errors = [];
        $stored = [];

        foreach ($request->file('photos') ?? [] as $file) {
            if ($file->getError() === UPLOAD_ERR_NO_FILE) {
                continue; // používateľ nevybral žiadny súbor
            }
            if (!$file->isOk()) {
                $errors[] = $file->getName() . ': ' . $file->getErrorMessage();
                continue;
            }
            $type = mime_content_type($file->getFileTempPath());
            if (!isset($allowedTypes[$type])) {
                $errors[] = $file->getName() . ': povolené sú len obrázky JPG, PNG a WEBP.';
                continue;
            }
            $fileName = bin2hex(random_bytes(16)) . '.' . $allowedTypes[$type];
            if ($file->store(Configuration::UPLOAD_DIR . $fileName)) {
                $stored[] = $fileName; // napr. uložte ako nový záznam modelu Photo
            }
        }
        // ... zobrazenie chýb alebo presmerovanie ...
    }
```

> __Poznámka:__ Ak používateľ nevyberie žiadny súbor, pole obsahuje jeden objekt s chybou `UPLOAD_ERR_NO_FILE`. Preto ho v cykle preskakujeme.
> Podpora viacerých súborov v jednom prvku formulára je vo frameworku od verzie 3.1.0.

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

## Obmedzenia

* PHP štandardne obmedzuje veľkosť nahrávaného súboru (nastavenie `upload_max_filesize`, zvyčajne 2 MB) a celej žiadosti (`post_max_size`, zvyčajne 8 MB).
  Ak je súbor väčší ako `upload_max_filesize`, metóda `isOk()` vráti `false`. Ak je väčšia celá žiadosť, PHP zahodí __všetky__ údaje z formulára a
  metóda `$request->post()` vráti prázdne pole.
* Počet súborov v jednej žiadosti obmedzuje nastavenie `max_file_uploads` (štandardne 20). Súbory nad tento limit PHP potichu zahodí.

## Časté chyby

- __Chýbajúci `enctype`.__ Bez atribútu `enctype="multipart/form-data"` prehliadač pošle len názov súboru ako text a `$request->file('image')` vráti
  `null`. Je to najčastejšia príčina toho, že „nahrávanie nefunguje“.
- __Kontrola typu podľa prípony alebo `getType()`.__ Súbor `skript.php` premenovaný na `obrazok.jpg` prejde kontrolou prípony aj typu od
  prehliadača. Typ vždy zisťujte z obsahu súboru funkciou `mime_content_type()`.
- __Uloženie pod pôvodným názvom.__ Pôvodný názov môže obsahovať znaky ako `../` (zápis mimo adresára), príponu `.php` alebo jednoducho prepísať
  súbor iného používateľa s rovnakým názvom.
- __Chýbajúce právo na zápis.__ Ak metóda `store()` vráti `false`, web server zvyčajne nemá právo zapisovať do adresára `public/uploads`, alebo
  adresár neexistuje.
- __Príliš veľký súbor a „stratené“ údaje.__ Ak celá žiadosť prekročí `post_max_size`, PHP zahodí všetky údaje formulára vrátane skrytého poľa
  `id`. Akcia `save` z nášho príkladu by si potom myslela, že ide o nový príspevok, a validácia by hlásila prázdny text. Ak sa vám to stane,
  skontrolujte veľkosť súboru a nastavenia PHP.
- __Zabudnuté staré súbory.__ Pri zmene obrázka alebo zmazaní záznamu zmažte aj starý súbor. Inak sa bude adresár `uploads` postupne zapĺňať
  súbormi, na ktoré už nič neodkazuje.

> __Poznámka:__ Príkaz `chmod 777` dáva právo zápisu do adresára úplne všetkým. Na lokálny vývoj v _Docker_ kontajneri to stačí, na skutočnom
> serveri by sa však právo malo nastaviť len pre používateľa, pod ktorým beží web server.

## Zhrnutie

- Formulár so súbormi musí mať metódu POST a `enctype="multipart/form-data"`.
- PHP uloží nahraný súbor do dočasného súboru, ktorý po skončení žiadosti zmaže. Aplikácia ho musí presunúť metódou `store()`.
- Nahraný súbor získate metódou `$request->file('názov')`, ktorá vráti objekt `UploadedFile`; pri prvku `name="photos[]" multiple` vráti pole
  týchto objektov.
- Overte kód chyby, veľkosť a skutočný typ súboru (`mime_content_type()`). Pôvodnému názvu a typu od prehliadača neverte.
- Súbor uložte pod náhodným názvom do `public/uploads`, do databázy uložte len jeho názov a zobrazte ho pomocou `$link->asset()`.

## Otázky a úlohy na precvičenie

1. Odošlite formulár s obrázkom a v záložke _Network_ vývojárskych nástrojov si pozrite hlavičku `Content-Type` žiadosti. Akú hodnotu má
   _boundary_? Ako sa žiadosť zmení, ak z formulára odstránite atribút `enctype`?
2. Premenujte textový súbor na `test.jpg` a skúste ho nahrať. Ktorá kontrola v akcii `save` ho zachytí?
3. Upravte akciu `delete` tak, aby pri zmazaní príspevku zmazala aj jeho obrázok.
4. Pridajte do formulára zaškrtávacie pole „Odstrániť obrázok“, ktoré pri úprave príspevku zmaže existujúci obrázok bez nahrania nového.
5. Vysvetlite, prečo sa názov súboru generuje funkciou `random_bytes()` a nie napr. podľa aktuálneho času alebo identifikátora príspevku.
