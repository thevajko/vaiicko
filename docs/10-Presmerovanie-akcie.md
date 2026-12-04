# Presmerovanie akcie

Doteraz každá akcia, ktorú ste vytvorili, skončila rovnako: kontrolér pripravil dáta, zavolal metódu `html()` a prehliadač dostal hotovú HTML stránku.
V reálnych aplikáciách však často nastane situácia, keď akcia nemá čo zobraziť, alebo by zobrazenie výsledku priamo z nej bolo nevhodné. Vtedy
akcia namiesto stránky povie prehliadaču: _„Tu nič nie je, choď si to vypýtať inde.“_ Tomuto mechanizmu sa hovorí __presmerovanie__ (angl. _redirect_).

V tejto kapitole sa dozviete:

- čo sa pri presmerovaní deje na úrovni protokolu HTTP,
- ako presmerovanie vytvoríte vo frameworku Vaííčko,
- prečo sa po spracovaní formulára takmer vždy presmerúva (vzor _Post/Redirect/Get_),
- na aké chyby si dať pri presmerovaní pozor.

## Kedy presmerovanie potrebujete

Predstavte si niekoľko typických situácií z bežnej webovej aplikácie:

1. __Uloženie formulára.__ Používateľ vyplní formulár s novým príspevkom a odošle ho. Akcia príspevok uloží do databázy. Čo má používateľ vidieť
   potom? Najlepšie zoznam všetkých príspevkov, v ktorom už je aj ten nový. Zoznam však zobrazuje iná akcia (napr. `index`), a tak akcia, ktorá
   ukladala, používateľa na ňu presmeruje.
2. __Zmazanie záznamu.__ Po kliknutí na tlačidlo _Zmazať_ akcia záznam odstráni. Samotné zmazanie nemá vlastnú stránku, preto akcia používateľa
   vráti späť na zoznam.
3. __Prístup bez prihlásenia.__ Neprihlásený používateľ sa pokúša otvoriť administráciu. Framework ho namiesto chybovej hlášky presmeruje na
   prihlasovací formulár (pozri [Autentifikácia](25-Autentifikácia.md)).
4. __Prihlásenie a odhlásenie.__ Po úspešnom prihlásení chcete používateľa poslať na úvodnú stránku administrácie, po odhlásení na hlavnú stránku webu.

Vo všetkých prípadoch platí to isté: akcia vykoná nejakú __činnosť__, ale __zobrazenie__ výsledku prenechá inej akcii. Takéto rozdelenie
zodpovedností je prirodzené aj z pohľadu architektúry MVC – každá akcia robí jednu vec.

## Ako funguje presmerovanie v HTTP

Presmerovanie nie je špecialita frameworku, ale štandardná súčasť protokolu HTTP. Server na žiadosť neodpovie HTML stránkou, ale odpoveďou so
__stavovým kódom zo skupiny 3xx__ a hlavičkou `Location`, ktorá obsahuje novú adresu. Telo odpovede je zvyčajne prázdne. Odpoveď môže vyzerať
napríklad takto:

```http
HTTP/1.1 302 Found
Location: ?c=post&a=index
Content-Length: 0
```

Prehliadač túto odpoveď nezobrazí. Namiesto toho si prečíta hlavičku `Location` a __automaticky pošle novú žiadosť__ na uvedenú adresu.
Používateľ z toho vidí len to, že sa mu zmenila adresa v adresnom riadku a zobrazila sa iná stránka. Dôležité je uvedomiť si, že
__presmerovanie znamená dve samostatné HTTP žiadosti__ – prvú na pôvodnú akciu a druhú na akciu, kam sa presmerovalo. Každá z nich prejde
celým životným cyklom frameworku (smerovač, kontrolér, akcia, odpoveď), ktorý poznáte z kapitoly
[Architektúra frameworku](04-Architektúra-frameworku.md).

Najčastejšie stavové kódy presmerovania sú:

| Kód | Názov | Význam |
|-----|-------|--------|
| `301` | _Moved Permanently_ | Zdroj sa natrvalo presunul. Prehliadač si presmerovanie môže zapamätať (uložiť do vyrovnávacej pamäte). |
| `302` | _Found_ | Dočasné presmerovanie, prehliadač si ho nepamätá. Historicky najpoužívanejší kód, vo Vaííčku predvolený. |
| `303` | _See Other_ | Výsledok nájdeš na inej adrese, vypýtaj si ho metódou `GET`. Významovo presne zodpovedá presmerovaniu po odoslaní formulára. |
| `307` | _Temporary Redirect_ | Dočasné presmerovanie, pri ktorom prehliadač __zachová__ pôvodnú HTTP metódu (napr. `POST`). |

> __Tip:__ Presmerovania si môžete pozrieť na vlastné oči. Otvorte vo webovom prehliadači vývojárske nástroje (klávesa `F12`), prejdite na
> záložku _Network_ (Sieť) a zapnite voľbu _Preserve log_ (Zachovať záznam). Po spustení akcie, ktorá presmerúva, uvidíte dve žiadosti: prvú so
> stavovým kódom 3xx a hlavičkou `Location` a hneď za ňou druhú, ktorá načíta cieľovú stránku.

## Presmerovanie vo frameworku Vaííčko

Akcia v kontroléri musí vždy vrátiť nejakú odpoveď – inštanciu potomka triedy `Response`. Doteraz ste používali metódu `html()`, ktorá vracia
inštanciu triedy `ViewResponse` (odpoveď vytvorená z pohľadu). Na presmerovanie použijete inú pomocnú metódu predka `BaseController`, a to
metódu `redirect()`. Tá vráti inštanciu triedy `RedirectResponse`, ktorá pri odoslaní nastaví stavový kód a hlavičku `Location`.

Najjednoduchší príklad – akcia `hi` v kontroléri `HomeController`, ktorá používateľa vždy presmeruje na akciu `hello` toho istého kontroléra:

```php
    public function hi(Request $request): Response
    {
        return $this->redirect($this->url('hello'));
    }
```

Ak do prehliadača zadáte adresu `http://localhost/?c=Home&a=hi`, prehliadač skončí na adrese `http://localhost/?c=home&a=hello` (metóda `url()` zapisuje názov kontroléra s malým začiatočným písmenom, framework si ho pri spracovaní žiadosti opäť zmení na veľké).

Všimnite si, že metóde `redirect()` neodovzdávate názov akcie, ale __hotovú URL adresu__. Na jej zostavenie slúži pomocná metóda `url()`:

- Ak parameter neobsahuje bodku (napr. `'hello'`), chápe sa ako názov akcie v __aktuálnom__ kontroléri.
- Ak parameter obsahuje bodku (napr. `'post.index'`), časť pred bodkou je názov kontroléra a časť za bodkou názov akcie.
- Druhým parametrom môžete pridať ďalšie GET parametre, napr. `$this->url('post.edit', ['id' => 5])`.

Podrobnosti o tvorbe adries nájdete v kapitole [Vytváranie URL adries](09-Vytváranie-URL-adries.md) a kompletný popis parametrov metódy `url()`
v __PHPDoc__ dokumentácii triedy `Framework\Support\LinkGenerator`.

> __Prečo nepísať adresu ručne?__ Zápis `$this->redirect('?c=post&a=index')` by fungoval tiež, no adresu by ste museli udržiavať na každom mieste
> zvlášť. Metóda `url()` adresu skladá jednotne, správne kóduje parametre a ak by sa v budúcnosti zmenil formát URL adries, stačí zmena na jednom
> mieste. Ručne zapísanú adresu má zmysel použiť len pri presmerovaní mimo aplikácie, napr. `$this->redirect('https://www.uniza.sk')`.

### Presmerovanie s parametrom

Často potrebujete cieľovej akcii odovzdať nejakú informáciu, napríklad identifikátor záznamu, ktorý sa práve upravil. Parametre pridáte do URL
adresy a cieľová akcia si ich prečíta z objektu `Request`, rovnako ako pri akomkoľvek inom GET parametri (pozri
[Spracovanie URL GET parametrov](08-Spracovanie-URL-GET-parametrov.md)):

```php
    public function update(Request $request): Response
    {
        $id = $request->postInt('id', min: 1);
        // ... uloženie zmien záznamu s identifikátorom $id ...

        return $this->redirect($this->url('post.detail', ['id' => $id]));
    }

    public function detail(Request $request): Response
    {
        $id = $request->getInt('id', min: 1);
        // ... načítanie a zobrazenie záznamu ...
    }
```

### Presmerovanie s konkrétnym stavovým kódom

Trieda `RedirectResponse` štandardne používa stavový kód `302 Found`, teda dočasné presmerovanie. Ten vyhovuje vo väčšine situácií. Ak chcete
použiť iný kód, napríklad významovo presnejší `303 See Other` pri presmerovaní po spracovaní formulára, nastavte ho metódou `setStatusCode()`.
Metóda vracia samotnú odpoveď, takže ju môžete zreťaziť priamo v príkaze `return`:

```php
        return $this->redirect($this->url('post.index'))->setStatusCode(303);
```

> __Poznámka:__ Kód `301` hovorí prehliadaču, že presun je _trvalý_, a prehliadač si ho preto môže zapamätať a pri ďalšej návšteve pôvodnej
> adresy už server vôbec neosloviť. Ak by akcia pri ďalšom volaní presmerovať nemala (napr. sa správa inak pre prihláseného a neprihláseného
> používateľa), zapamätané presmerovanie by spôsobilo nečakané správanie. Kód `301` preto použite len vtedy, keď sa stránka naozaj natrvalo
> presunula na inú adresu. Pre presmerovania, ktoré sú výsledkom nejakej činnosti, sú správne kódy `302` alebo `303`.

### Presmerovanie späť a na adresu od používateľa

Niekedy je cieľ presmerovania premenlivý: po zmazaní príspevku sa chcete vrátiť na stránku, z ktorej používateľ mazal (zoznam alebo detail),
alebo formulár obsahuje skryté pole `back` s adresou, kam sa vrátiť. Na to slúžia dve metódy:

```php
        // späť na predchádzajúcu stránku aplikácie (hlavička Referer), inak na zoznam
        return $this->redirectBack($this->url('post.index'));

        // na adresu zo skrytého poľa formulára, ale len ak vedie do tejto aplikácie
        return $this->redirectLocal($request->post('back'), $this->url('post.index'));
```

Obe metódy presmerujú na zadanú adresu len vtedy, ak vedie do tejto aplikácie. Inak použijú predvolenú adresu z posledného parametra.
Predvolená adresa je potrebná aj preto, že hlavičku `Referer` prehliadač niekedy neposiela.

> __Pozor!__ Nikdy nepresmerujte priamo na adresu od používateľa: `$this->redirect($request->get('back'))`. Útočník by mohol rozposlať odkaz
> `https://vasa-aplikacia.sk/?c=auth&a=login&back=https://utocnik.sk/prihlasenie`. Odkaz vedie na vašu aplikáciu, takže mu obeť dôveruje,
> no po prihlásení skončí na útočníkovej kópii vašej stránky, ktorá od nej napr. „znova“ vypýta heslo. Táto zraniteľnosť sa nazýva
> _open redirect_ (otvorené presmerovanie).

## Vzor Post/Redirect/Get

Najdôležitejšie použitie presmerovania súvisí so spracovaním formulárov. Pozrite sa najskôr, čo sa stane __bez__ presmerovania:

1. Používateľ odošle formulár metódou `POST`.
2. Akcia uloží príspevok do databázy a hneď zobrazí zoznam príspevkov metódou `html()`.
3. Používateľ stlačí v prehliadači `F5` (obnoviť stránku).

Obnovenie stránky znamená zopakovanie __poslednej žiadosti__ – a tou bol `POST` s dátami formulára. Prehliadač sa síce opýta _„Naozaj chcete
znovu odoslať údaje formulára?“_, no väčšina používateľov klikne na _Áno_ a príspevok sa uloží __druhýkrát__. Rovnaký problém nastane pri
návrate na stránku tlačidlom _Späť_. V e-shope by takto mohla vzniknúť duplicitná objednávka.

Riešením je vzor __Post/Redirect/Get__ (PRG): akcia, ktorá spracúva `POST`, nikdy nezobrazuje stránku priamo, ale po úspešnom spracovaní
používateľa presmeruje. Prehliadač potom stránku načíta novou žiadosťou `GET` a práve tá sa stane „poslednou žiadosťou“. Obnovenie stránky už
iba znovu načíta zoznam a nič neuloží.

```mermaid
sequenceDiagram
    participant P as Prehliadač
    participant S as Aplikácia (Vaííčko)
    participant D as Databáza
    P->>S: POST ?c=post&a=save (dáta formulára)
    S->>D: INSERT nového príspevku
    D-->>S: OK
    S-->>P: 303 See Other, Location: ?c=post&a=index
    P->>S: GET ?c=post&a=index
    S-->>P: 200 OK (HTML so zoznamom príspevkov)
    P->>S: F5 = znovu GET ?c=post&a=index (nič sa neuloží)
    S-->>P: 200 OK (rovnaký zoznam)
```

V kóde to vyzerá takto (zjednodušene, kompletný príklad aj s overením vstupov nájdete v kapitole
[Spracovanie formulárov](20-Spracovanie-formulárov.md)):

```php
    #[AllowedMethods('POST')]
    public function save(Request $request): Response
    {
        $post = new Post();
        $post->setText($request->postString('text'));
        $post->setUserId($this->user->getId());
        $post->save();

        return $this->redirect($this->url('post.index'))->setStatusCode(303);
    }
```

Volanie `setStatusCode(303)` je tu nepovinné. Vzor PRG funguje aj s predvoleným kódom `302`, pretože prehliadače po ňom cieľovú adresu
tiež načítajú metódou `GET`. Kód `303` to však hovorí výslovne, preto je významovo presnejší.

> __Pozor!__ Presmerúva sa len po __úspešnom__ spracovaní. Ak dáta z formulára nie sú platné (napr. chýba povinná položka), akcia
> zvyčajne presmerovanie nepoužije, ale znovu zobrazí formulár metódou `html()` aj s chybovými hláškami a už vyplnenými hodnotami. Inak by
> používateľ prišiel o všetko, čo do formulára napísal.

## Časté chyby

- __Zabudnutý `return`.__ Zápis `$this->redirect(...);` bez `return` síce vytvorí objekt odpovede, ale akcia ho nevráti a presmerovanie sa
  nevykoná. PHP navyše ohlási chybu, pretože akcia s návratovým typom `Response` nič nevrátila.
- __Použitie funkcie `header()`.__ Presmerovanie nerobte priamo PHP funkciou `header('Location: ...')`. Obchádzate tým framework a jeho
  odpoveď. Vždy vráťte objekt z metódy `redirect()`.
- __Výpis pred presmerovaním.__ Ak kontrolér pred vrátením odpovede niečo vypíše (napr. `echo` alebo `var_dump`), framework odpoveď neodošle a
  zobrazí chybu _„It is not allowed to send any output (e.g. echo) from the controller.“_ Ako ladiť bez výpisov, sa dozviete v kapitole
  [Ladenie aplikácie](24-Ladenie-aplikácie.md).
- __Nekonečný cyklus presmerovaní.__ Ak akcia `a` presmeruje na akciu `b` a tá späť na `a`, prehliadač po niekoľkých pokusoch skončí chybou
  _ERR_TOO_MANY_REDIRECTS_. Typicky sa to stane pri chybne nastavenej autorizácii, keď ani prihlasovacia stránka nie je dostupná
  neprihlásenému používateľovi.
- __Presmerovanie na adresu od používateľa.__ `$this->redirect($request->get('back'))` je zraniteľnosť _open redirect_. Použite
  `redirectLocal()` alebo `redirectBack()`.
- __Strata dát po presmerovaní.__ Premenné z prvej žiadosti v druhej žiadosti neexistujú – sú to dve úplne nezávislé spustenia PHP skriptu.
  Ak potrebujete niečo odovzdať, použite GET parameter v URL adrese, alebo údaj uložte do session (pozri [Session a cookies](22-Session-a-cookies.md)).

> __Poznámka:__ Ak máte v konfigurácii zapnuté ladenie SQL dopytov (`showSqlQuery: true` v `Configuration::framework()`), framework
> presmerovanie nevykoná automaticky. Namiesto toho zobrazí odkaz _follow redirect_, na ktorý musíte kliknúť. Inak by ste výpis SQL dopytov
> z prvej žiadosti nikdy nevideli, pretože prehliadač by hneď prešiel na novú stránku. Viac v kapitole [Ladenie SQL dopytov](19-Ladenie-SQL-dopytov.md).

## Zhrnutie

- Presmerovanie je odpoveď so stavovým kódom 3xx a hlavičkou `Location`, na základe ktorej prehliadač automaticky pošle __novú__ žiadosť.
- Vo Vaííčku presmerujete akciu príkazom `return $this->redirect($this->url('kontroler.akcia'));`.
- Framework štandardne posiela kód `302` (dočasné presmerovanie). Iný kód nastavíte metódou `setStatusCode()`, po spracovaní formulára je
  významovo najpresnejší kód `303`.
- Po úspešnom spracovaní dát z formulára vždy presmerujte (vzor Post/Redirect/Get), aby obnovenie stránky neodoslalo dáta znovu.
- Na predchádzajúcu stránku sa vrátite metódou `redirectBack()`, na adresu od používateľa presmerujte len metódou `redirectLocal()`.

## Otázky a úlohy na precvičenie

1. Koľko HTTP žiadostí pošle prehliadač, ak akcia `a` presmeruje na akciu `b` a akcia `b` vráti HTML stránku? Overte si odpoveď v záložke
   _Network_ vývojárskych nástrojov.
2. Vytvorte v kontroléri `HomeController` akciu `old`, ktorá presmeruje na akciu `contact`. Potom ju upravte tak, aby presmerovala na
   stránku fakulty `https://www.fri.uniza.sk`.
3. Vysvetlite vlastnými slovami, prečo sa pri presmerovaní po odoslaní formulára nepoužíva kód `301`, ale `302` alebo `303`. Čím sa líšia
   kódy `302` a `303`?
4. Vytvorte akciu, ktorá prijme GET parameter `id` a presmeruje na akciu `detail` tak, aby sa hodnota parametra zachovala.
5. Čo sa stane, ak používateľ po odoslaní formulára stlačí `F5` v aplikácii, ktorá vzor Post/Redirect/Get nepoužíva? Skúste si to.
