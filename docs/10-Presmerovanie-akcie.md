# Presmerovanie akcie

Doteraz každá akcia, ktorú ste vytvorili, skončila rovnako: kontrolér pripravil dáta, zavolal metódu `html()` a prehliadač dostal hotovú HTML stránku.
V reálnych aplikáciách však často nastane situácia, keď akcia nemá čo zobraziť, alebo by zobrazenie výsledku priamo z nej bolo nevhodné. Vtedy
akcia namiesto stránky povie prehliadaču: _„Tu nič nie je, choď si to vypýtať inde.“_ Tomuto mechanizmu sa hovorí __presmerovanie__ (angl. _redirect_).

V tejto kapitole sa dozviete:

- čo sa pri presmerovaní deje na úrovni protokolu HTTP,
- ako presmerovanie vytvoríte vo frameworku Vaííčko,
- prečo sa po spracovaní formulára takmer vždy presmerúva (vzor _Post/Redirect/Get_),
- kedy použiť metódy `redirectBack()`, `redirectLocal()` a `redirectToIntended()`,
- na aké chyby si dať pri presmerovaní pozor.

## Kedy presmerovanie potrebujete

Predstavte si niekoľko typických situácií z bežnej webovej aplikácie:

1. __Uloženie formulára.__ Používateľ vyplní formulár s novým príspevkom a odošle ho. Akcia príspevok uloží do databázy. Čo má používateľ vidieť
   potom? Najlepšie zoznam všetkých príspevkov, v ktorom už je aj ten nový. Zoznam však zobrazuje iná akcia (napr. `index`), a tak akcia, ktorá
   ukladala, používateľa na ňu presmeruje.
2. __Zmazanie záznamu.__ Po kliknutí na tlačidlo _Zmazať_ akcia záznam odstráni. Samotné zmazanie nemá vlastnú stránku, preto akcia používateľa
   vráti späť na zoznam.
3. __Prístup bez prihlásenia.__ Neprihlásený používateľ sa pokúša otvoriť nástenku. Framework ho namiesto chybovej hlášky presmeruje na
   prihlasovací formulár (pozri [Autentifikácia](25-Autentifikácia.md)).
4. __Prihlásenie a odhlásenie.__ Po úspešnom prihlásení chcete používateľa poslať na stránku, ktorú chcel pôvodne otvoriť (alebo na nástenku),
   po odhlásení na hlavnú stránku webu.

Vo všetkých prípadoch platí to isté: akcia vykoná nejakú __činnosť__, ale __zobrazenie__ výsledku prenechá inej akcii. Takéto rozdelenie
zodpovedností je prirodzené aj z pohľadu architektúry MVC – každá akcia robí jednu vec.

## Ako funguje presmerovanie v HTTP

Presmerovanie nie je špecialita frameworku, ale štandardná súčasť protokolu HTTP. Server na požiadavku neodpovie HTML stránkou, ale odpoveďou so
__stavovým kódom zo skupiny 3xx__ a hlavičkou `Location`, ktorá obsahuje novú adresu. Telo odpovede je zvyčajne prázdne. Odpoveď môže vyzerať
napríklad takto:

```http
HTTP/1.1 302 Found
Location: ?c=post
Content-Length: 0
```

Prehliadač túto odpoveď nezobrazí. Namiesto toho si prečíta hlavičku `Location` a __automaticky pošle novú požiadavku__ na uvedenú adresu.
Používateľ z toho vidí len to, že sa mu zmenila adresa v adresnom riadku a zobrazila sa iná stránka. Dôležité je uvedomiť si, že
__presmerovanie znamená dve samostatné HTTP požiadavky__ – prvú na pôvodnú akciu a druhú na akciu, kam sa presmerovalo. Každá z nich prejde
celým životným cyklom frameworku (pozri [Architektúra frameworku](04-Architektúra-frameworku.md)).

Vaííčko štandardne posiela kód `302 Found` (dočasné presmerovanie, prehliadač si ho nepamätá). Ten vyhovuje takmer vždy, ďalšie kódy
3xx popisuje časť _Pre pokročilých_ na konci kapitoly.

> __Tip:__ Presmerovania si môžete pozrieť na vlastné oči. Otvorte vo webovom prehliadači vývojárske nástroje (klávesa `F12`), prejdite na
> záložku _Network_ (Sieť) a zapnite voľbu _Preserve log_ (Zachovať záznam). Po spustení akcie, ktorá presmerúva, uvidíte dve požiadavky: prvú so
> stavovým kódom 3xx a hlavičkou `Location` a hneď za ňou druhú, ktorá načíta cieľovú stránku.

## Presmerovanie vo frameworku Vaííčko

Akcia v kontroléri musí vždy vrátiť nejakú odpoveď – inštanciu potomka triedy `Response`. Doteraz ste používali metódu `html()`, ktorá vracia
inštanciu triedy `ViewResponse` (odpoveď vytvorená z pohľadu). Na presmerovanie použijete inú pomocnú metódu predka `BaseController`, a to
metódu `redirect()`. Tá vráti inštanciu triedy `RedirectResponse`, ktorá pri odoslaní nastaví stavový kód a hlavičku `Location`.

Najjednoduchší príklad – akcia `hi` v kontroléri `HomeController`, ktorá používateľa vždy presmeruje na akciu `hello` toho istého kontroléra
(z kapitoly [Posielanie dát do pohľadu](07-Posielanie-dát-do-pohľadu.md)):

```php
    public function hi(Request $request): Response
    {
        return $this->redirect($this->url('hello'));
    }
```

Ak do prehliadača zadáte adresu `http://localhost/?c=home&a=hi`, prehliadač skončí na adrese `http://localhost/?c=home&a=hello`.

Všimnite si, že metóde `redirect()` neodovzdávate názov akcie, ale __hotovú URL adresu__. Na jej zostavenie slúži pomocná metóda `$this->url()`,
ktorá funguje rovnako ako `$link->url()` v pohľade (pozri [Vytváranie URL adries](09-Vytváranie-URL-adries.md)):

- Ak parameter neobsahuje bodku (napr. `'hello'`), chápe sa ako názov akcie v __aktuálnom__ kontroléri.
- Ak parameter obsahuje bodku (napr. `'post.index'`), časť pred bodkou je názov kontroléra a časť za bodkou názov akcie.
- Druhým parametrom môžete pridať ďalšie GET parametre, napr. `$this->url('post.edit', ['id' => 5])` vytvorí `?c=post&a=edit&id=5`.

Ručne zapísanú adresu má zmysel použiť len pri presmerovaní mimo aplikácie, napr. `$this->redirect('https://www.uniza.sk')`.

### Presmerovanie s parametrom

Často potrebujete cieľovej akcii odovzdať nejakú informáciu, napríklad identifikátor záznamu, ktorý sa práve upravil. Parametre pridáte do URL
adresy a cieľová akcia si ich prečíta z objektu `Request`, rovnako ako pri akomkoľvek inom GET parametri (pozri
[Spracovanie URL GET parametrov](08-Spracovanie-URL-GET-parametrov.md)). Nasledujúce dve akcie sú z kontroléra `PostController`, ktorý
celý postupne vytvoríte v kapitole [Prvá aplikácia krok za krokom](31-Prvá-aplikácia-krok-za-krokom.md):

```php
use App\Models\Post;
use Framework\Http\AllowedMethods;

// ...

    #[AllowedMethods('POST')]
    public function save(Request $request): Response
    {
        $post = Post::getOneOrFail($request->postInt('id', min: 1));       // neexistuje → 404
        $this->abortUnless($post->getUserId() === $this->user->getId());  // cudzí príspevok → 403
        $invalid = $post->fill($request->post(), ['title', 'text']);
        $this->abortUnless($invalid === [], 400);                         // neplatná hodnota (napr. title[]=x) → 400
        $post->save();

        return $this->redirect($this->url('post.detail', ['id' => $post->getId()]));
    }

    public function detail(Request $request): Response
    {
        $post = Post::getOneOrFail($request->getInt('id', min: 1));
        return $this->html(['post' => $post]);
    }
```

Pre túto kapitolu je dôležitý len riadok s `redirect()`: akcia `save` presmeruje na adresu `?c=post&a=detail&id=5` a akcia `detail` si
identifikátor prečíta metódou `getInt()`. Ostatné riadky sú v skutočnej aplikácii nevyhnutné, preto ich nevynechávame:

- `#[AllowedMethods('POST')]` (spolu s riadkom `use Framework\Http\AllowedMethods;`) povolí akciu, ktorá mení dáta, len pre metódu POST
  (pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md)),
- `getOneOrFail()` načíta príspevok a pri neexistujúcom skončí chybou 404, `fill()` ho naplní údajmi z formulára a vráti polia, ktorých
  hodnotu nenastavila; ak nejaké sú, akcia skončí chybou 400 namiesto uloženia so starou hodnotou (pozri
  [Načítanie dát do modelu](15-Načítanie-dát-do-modelu.md) a [Ukladanie modelu do DB](16-Ukladanie-modelu-do-DB.md); v úplnej aplikácii
  ich validátor zobrazí ako chyby formulára, pozri [Spracovanie formulárov](20-Spracovanie-formulárov.md)),
- `abortUnless()` skončí chybou 403, ak príspevok nepatrí prihlásenému používateľovi (pozri [Autorizácia](26-Autorizácia.md)).

### Presmerovanie späť, na adresu od používateľa a po prihlásení

Niekedy je cieľ presmerovania premenlivý. Na tieto prípady má `BaseController` tri metódy. Každá dostane ako posledný parameter
__predvolenú adresu__, ktorú použije, ak vhodný cieľ nepozná:

| Metóda | Kam presmeruje | Kedy ju použiť |
|--------|----------------|----------------|
| `redirectBack($default)` | na predchádzajúcu stránku aplikácie (hlavička `Referer`) | po akcii, ktorú možno spustiť z viacerých stránok, napr. zmazanie zo zoznamu aj z detailu |
| `redirectLocal($url, $default)` | na adresu od používateľa, napr. zo skrytého poľa formulára `back`, ale len ak vedie do tejto aplikácie | keď si cieľ určuje odkaz alebo formulár |
| `redirectToIntended($default)` | na stránku, ktorú chcel používateľ otvoriť pred presmerovaním na prihlásenie | len po úspešnom prihlásení |

```php
        // späť na predchádzajúcu stránku aplikácie, inak na zoznam
        return $this->redirectBack($this->url('post.index'));

        // na adresu zo skrytého poľa formulára, ale len ak vedie do tejto aplikácie
        return $this->redirectLocal($request->postString('back'), $this->url('post.index'));

        // po prihlásení (takto to robí AuthController::login())
        return $this->redirectToIntended($this->url('dashboard.index'));
```

Hlavičku `Referer` prehliadač niekedy neposiela a zapamätaná stránka nemusí existovať, preto je predvolená adresa povinná.

> __Pozor!__ Nikdy nepresmerujte priamo na adresu od používateľa: `$this->redirect($request->getString('back'))`. Útočník by mohol rozposlať
> odkaz `https://vasa-aplikacia.sk/?c=post&a=delete&back=https://utocnik.sk/prihlasenie`. Odkaz vedie na vašu aplikáciu, takže mu obeť
> dôveruje, no skončí na útočníkovej kópii vašej stránky, ktorá od nej napr. „znova“ vypýta heslo. Táto zraniteľnosť sa nazýva
> _open redirect_ (otvorené presmerovanie). Použite `redirectLocal()`.

## Vzor Post/Redirect/Get

Najdôležitejšie použitie presmerovania súvisí so spracovaním formulárov. Pozrite sa najskôr, čo sa stane __bez__ presmerovania:

1. Používateľ odošle formulár metódou `POST`.
2. Akcia uloží príspevok do databázy a hneď zobrazí zoznam príspevkov metódou `html()`.
3. Používateľ stlačí v prehliadači `F5` (obnoviť stránku).

Obnovenie stránky znamená zopakovanie __poslednej požiadavky__ – a tou bol `POST` s dátami formulára. Prehliadač sa síce opýta _„Naozaj chcete
znovu odoslať údaje formulára?“_, no väčšina používateľov klikne na _Áno_ a príspevok sa uloží __druhýkrát__. V e-shope by takto mohla vzniknúť
duplicitná objednávka.

Riešením je vzor __Post/Redirect/Get__ (PRG): akcia, ktorá spracúva `POST`, po úspešnom spracovaní nezobrazuje stránku priamo, ale
používateľa presmeruje. Prehliadač potom stránku načíta novou požiadavkou `GET` a práve tá sa stane „poslednou požiadavkou“. Obnovenie stránky už
iba znovu načíta zoznam a nič neuloží.

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant S as Aplikácia (Vaííčko)
    participant D as Databáza
    P->>S: POST ?c=post&a=save (dáta formulára)
    S->>D: INSERT nového príspevku
    D-->>S: OK
    S-->>P: 302 Found, Location: ?c=post
    P->>S: GET ?c=post
    S-->>P: 200 OK (HTML so zoznamom príspevkov)
    P->>S: F5 = znovu GET ?c=post (nič sa neuloží)
    S-->>P: 200 OK (rovnaký zoznam)
```

V kóde je to posledný riadok akcie, ktorá spracúva formulár, často spolu s jednorazovou správou pre používateľa:

```php
        $post->save();
        $this->flash('success', 'Príspevok bol uložený.');
        return $this->redirect($this->url('post.index'));
```

Ak dáta z formulára nie sú platné, akcia nepresmerúva, ale znovu zobrazí formulár metódou `html()` aj s chybovými hláškami a vyplnenými
hodnotami, inak by používateľ prišiel o všetko, čo napísal. Celý postup spracovania formulára (overenie údajov, flash správy, ochrana CSRF)
vysvetľuje kapitola [Spracovanie formulárov](20-Spracovanie-formulárov.md).

## Časté chyby

- __Zabudnutý `return`.__ Zápis `$this->redirect(...);` bez `return` síce vytvorí objekt odpovede, ale akcia ho nevráti. PHP skončí chybou,
  pretože akcia s návratovým typom `Response` nič nevrátila.
- __Použitie funkcie `header()`.__ Presmerovanie nerobte priamo PHP funkciou `header('Location: ...')`. Obchádzate tým framework a jeho
  odpoveď. Vždy vráťte objekt z metódy `redirect()`.
- __Výpis pred presmerovaním.__ Ak kontrolér pred vrátením odpovede niečo vypíše (napr. `echo` alebo `var_dump`), framework odpoveď neodošle a
  zobrazí chybu _„It is not allowed to send any output (e.g. echo) from the controller.“_ Ako ladiť bez výpisov, sa dozviete v kapitole
  [Ladenie aplikácie](24-Ladenie-aplikácie.md).
- __Nekonečný cyklus presmerovaní.__ Ak akcia `a` presmeruje na akciu `b` a tá späť na `a`, prehliadač po niekoľkých pokusoch skončí chybou
  _ERR_TOO_MANY_REDIRECTS_. Typicky sa to stane pri chybne nastavenej autorizácii, keď ani prihlasovacia stránka nie je dostupná
  neprihlásenému používateľovi.
- __Presmerovanie na adresu od používateľa.__ `$this->redirect($request->getString('back'))` je zraniteľnosť _open redirect_. Použite
  `redirectLocal()` alebo `redirectBack()`.
- __Strata dát po presmerovaní.__ Premenné z prvej požiadavky v druhej neexistujú – sú to dve úplne nezávislé spustenia PHP skriptu.
  Ak potrebujete niečo odovzdať, použite GET parameter v URL adrese, flash správu, alebo údaj uložte do session (pozri
  [Session a cookies](22-Session-a-cookies.md)).

> __Poznámka:__ Ak máte v konfigurácii zapnuté ladenie SQL dopytov (`showSqlQuery: true` v `App/Configuration.php`), framework
> presmerovanie nevykoná automaticky. Namiesto toho zobrazí odkaz _follow redirect_, na ktorý musíte kliknúť. Inak by ste výpis SQL dopytov
> z prvej požiadavky nikdy nevideli. Viac v kapitole [Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md).

## Zhrnutie

- Presmerovanie je odpoveď so stavovým kódom 3xx a hlavičkou `Location`, na základe ktorej prehliadač automaticky pošle __novú__ požiadavku.
- Vo Vaííčku presmerujete akciu príkazom `return $this->redirect($this->url('kontroler.akcia'));`. Framework posiela kód `302`.
- Po úspešnom spracovaní dát z formulára vždy presmerujte (vzor Post/Redirect/Get), aby obnovenie stránky neodoslalo dáta znovu.
- Na predchádzajúcu stránku sa vrátite metódou `redirectBack()`, na adresu od používateľa presmerujte len metódou `redirectLocal()`, po
  prihlásení použite `redirectToIntended()`.

## Otázky a úlohy na precvičenie

1. Koľko HTTP požiadaviek pošle prehliadač, ak akcia `a` presmeruje na akciu `b` a akcia `b` vráti HTML stránku? Overte si odpoveď v záložke
   _Network_ vývojárskych nástrojov.
2. Vytvorte v kontroléri `HomeController` akciu `old`, ktorá presmeruje na akciu `contact`. Potom ju upravte tak, aby presmerovala na
   stránku fakulty `https://www.fri.uniza.sk`.
3. Vytvorte akciu, ktorá prijme GET parameter `name` a presmeruje na akciu `greeting` z kapitoly
   [Spracovanie URL GET parametrov](08-Spracovanie-URL-GET-parametrov.md) tak, aby sa hodnota parametra zachovala.
4. Odhláste sa a otvorte adresu `?c=dashboard`. Kam vás framework presmeruje? Kam sa dostanete po prihlásení a ktorá metóda to zariadila
   (pozrite si `App/Controllers/AuthController.php`)?
5. Čo sa stane, ak používateľ po odoslaní formulára stlačí `F5` v aplikácii, ktorá vzor Post/Redirect/Get nepoužíva?

## Pre pokročilých: stavové kódy presmerovania

| Kód | Názov | Význam |
|-----|-------|--------|
| `301` | _Moved Permanently_ | Zdroj sa natrvalo presunul. Prehliadač si presmerovanie zapamätá a pôvodnú adresu už nemusí vôbec požadovať. |
| `302` | _Found_ | Dočasné presmerovanie, vo Vaííčku predvolené. Po POST prehliadač cieľ načíta metódou GET. |
| `303` | _See Other_ | Výsledok si vypýtaj na inej adrese metódou GET. Významovo presne zodpovedá presmerovaniu po odoslaní formulára. |

Iný kód nastavíte metódou `setStatusCode()`, ktorá vracia samotnú odpoveď: `return $this->redirect($this->url('post.index'))->setStatusCode(303);`.
Pre vzor PRG fungujú `302` aj `303` rovnako. Kód `301` použite len vtedy, keď sa stránka naozaj natrvalo presunula: zapamätané presmerovanie
by inak spôsobilo nečakané správanie, napr. pri akcii, ktorá presmerúva len neprihláseného používateľa.
