# Parcely okresu Jičín

Webová aplikace, která na mapě zobrazí **všech 271 714 parcel okresu Jičín** (111 obcí, 240 katastrálních
území). Po kliknutí na parcelu ukáže její údaje z katastru. Mapa zůstává plynulá i při pohledu na celý okres.

![Celý okres](docs/screenshot-district.jpg)
![Detail parcely nad ortofotem](docs/screenshot-parcel.jpg)
![Filtr: orná půda od 2 ha bez další ochrany](docs/screenshot-filter.jpg)
![Filtr: orná půda v obci Hořice](docs/screenshot-area.jpg)
![Výběr tří parcel se součtem výměry (testovací výřez dat)](docs/screenshot-selection.jpg)

## Co aplikace umí

- Mapa celého okresu s hranicemi obcí a katastrálních území. Parcely jsou obarvené podle druhu pozemku a mají
  legendu. Při přiblížení přibývají detaily, od zoomu 17 se zobrazují i čísla parcel.
- **Klik na parcelu** otevře panel s údaji: číslo parcely (ve tvaru jako v KN, `st. 123/4`), katastrální území,
  obec, výměra zapsaná v katastru i výměra z hranic, druh pozemku, způsob využití, způsob ochrany (např. ZPF, památková zóna) a stavba na parcele
  (č. p./č. e., využití, počet podlaží). Je tu i odkaz na stejnou parcelu v Nahlížení do KN, kde jsou vlastníci a LV.
- **Hledání parcely** podle katastrálního území a čísla. Katastrální území se dá zadat bez diakritiky
  (`jicin` = `Jičín`) a číslo bez poddělení najde všechna poddělení (v k. ú. Nová Paka má číslo 3626 celkem 245 parcel).
- **Filtr parcel** podle obce nebo katastrálního území, druhu pozemku, minimální výměry a ochrany (v ZPF, mimo ZPF,
  bez další ochrany). Mapa ukáže jen vyhovující parcely, panel jejich počet a celkovou výměru. Obec i KÚ se dají napsat
  bez diakritiky a mapa se na ně přesune. Když se tak jmenuje obec i KÚ (`Jičín`), aplikace se zeptá, které myslíte.
- **Export do CSV** pro Excel: vyhovující parcely od největší, nejvýš 50 000. Když jich je víc, panel to napíše.
- **Export do GeoJSON** pro QGIS a jiné mapové programy: tytéž parcely i s hranicemi, nejvýš 10 000.
- **Výběr více parcel**: tlačítko „Vybírat parcely“ přepne klikání do mapy na vybírání, druhý klik parcelu odebere.
  Panel ukáže seznam, celkovou výměru a jestli parcely **tvoří jeden souvislý celek**. Výběr (nejvýš 100 parcel) jde
  stáhnout jako CSV i GeoJSON. Nalezenou parcelu přidá tlačítko v jejím detailu.
- **Přepínač podkladu**: OpenStreetMap, nebo ortofoto ČÚZK.
- **Sdílitelný odkaz**: pohled, otevřená parcela, filtr i výběr se ukládají do URL
  (`#map=17/50.33536/15.60571&parcel=1678206604`, `#map=11.3/50.4/15.42&druh=2&min_vymera=20000&ochrana=bez_dalsi`,
  `#druh=2&ku=659541`, `#vyber=1762034604,1762040604`).
- U mapy je uvedeno datum dat (např. „stav k 30. 11. 2026“).

## Předpoklady

- **Docker Desktop** (nebo Docker Engine s Compose v2). Nic dalšího se instalovat nemusí: PHP, PostgreSQL/PostGIS
  i GDAL běží v kontejnerech.
- Internet pro import (stahuje se asi 55 MB z ČÚZK) a pro mapové podklady (OSM, ortofoto, písma).
- Asi 0,5 GB místa: databáze 180 MB, cache dlaždic 45 MB, stažená data 55 MB, plus Docker image.
- Volné porty `8080` (aplikace) a `5433` (PostgreSQL pro ladění).

Testováno na Windows 11 s Docker Desktop 29 a daty RÚIAN k 30. 11. 2026.
Použité verze: PHP 8.3, PostgreSQL 16 + PostGIS 3.4, GDAL (ubuntu-small), MapLibre GL JS 5.24.

## Spuštění

```bash
# 1. Postavit a spustit aplikaci a databázi
docker compose up -d --build

# 2. PHP závislosti (jen autoload a PHPUnit)
docker compose run --rm app composer install

# 3. Stáhnout data RÚIAN pro celý okres a naimportovat je (asi 1 minuta)
docker compose --profile tools run --rm importer

# 4. Předgenerovat dlaždice pro celý okres (asi 1 minuta)
docker compose exec -u www-data app php bin/warm-tiles.php --clear
```

Pak otevřete **http://localhost:8080**.

Import i generování dlaždic se dají kdykoli spustit znovu. Stažené soubory se znovu nestahují, tabulky se
postaví od nuly a import na konci smaže cache dlaždic, aby se nezobrazovala stará data. Data k jinému datu: `VFR_DATE=20261031 docker compose --profile tools run --rm importer`
(vždy poslední den měsíce).

Krok 4 je jen optimalizace. Bez něj aplikace funguje taky, jen se každá dlaždice při prvním zobrazení
vygeneruje v PHP a uloží. `-u www-data` je potřeba, aby do cache mohl zapisovat i Apache.

Filtr a export nepotřebují nový import ani nové dlaždice. Kdo už má data naimportovaná z dřívější verze,
jen stáhne nový kód a obnoví stránku.

### Testy

```bash
docker compose exec app vendor/bin/phpunit
```

Unit testy (router, chyby, souřadnice dlaždic, čísla parcel, cache) běží vždy. Integrační testy (dlaždice, detail,
hledání, filtr, metadata) běží proti naimportované databázi. Když data chybí, přeskočí se.

V GitHub Actions (`.github/workflows/tests.yml`) běží obojí v tomtéž Docker Compose. Místo stahování z ČÚZK se použije
`tests/fixture/data.sql`: 160 skutečných parcel z Jičína a zjednodušené hranice všech obcí a KÚ. Výřez vytvořil
dotaz `tests/fixture/extract.sql`. Nahrává se do samostatné databáze `parcely_test`, protože `db/schema.sql` tabulky maže.

**Testy v prohlížeči** (Playwright, složka `e2e/`) projdou klik na parcelu, hledání, filtr, výběr parcel, exporty, sdílený odkaz a šířku
375 px. Jako jediné potřebují Node.js (22 nebo novější), aplikace sama ne. Běží nad stejným výřezem dat ve vlastním kontejneru
`app-e2e` (port 8081), takže se nedotknou naimportovaných dat ani jejich dlaždic:

```bash
docker compose exec -T db createdb -U parcely parcely_test
cat db/schema.sql tests/fixture/data.sql | docker compose exec -T db psql -qX -v ON_ERROR_STOP=1 -U parcely -d parcely_test
docker compose --profile e2e up -d --wait app-e2e
cd e2e && npm ci && npx playwright install chromium && npm test
```

První dva příkazy stačí jednou. Ve Windows je spusťte v Git Bash, PowerShell by při přesměrování pokazil diakritiku.
Místo `playwright install` jde použít nainstalovaný Edge: `E2E_CHANNEL=msedge npm test`.

## Jak to funguje

```mermaid
flowchart LR
    CUZK["ČÚZK<br/>RÚIAN VFR"] -->|"import, jednou"| IMP["importer<br/>curl + ogr2ogr<br/>+ transform.sql"]
    IMP --> DB[("PostGIS")]
    WEB["Prohlížeč<br/>MapLibre GL"] -->|dlaždice| AP["Apache<br/>cache public/tiles/"]
    AP -->|není v cache| PHP["PHP<br/>ST_AsMVT, JSON API"]
    WEB -->|"/api/…"| PHP
    PHP --> DB
```

| Cesta | Co dělá |
|---|---|
| `GET /tiles/{z}/{x}/{y}.pbf` | vektorová dlaždice (vrstvy `parcels`, `cadastral_areas`, `cadastral_labels`, `municipalities`); prázdná → 204 |
| `GET /api/parcels/{id}` | detail parcely včetně geometrie pro zvýraznění |
| `GET /api/search?ku=…&cislo=…` | hledání parcely: `total` je počet nalezených, `parcels` jejich seznam (nejvýš 300) |
| `GET /api/areas` | seznam obcí a KÚ okresu s ohraničením, pro našeptávač hledání i filtr |
| `GET /api/filter?druh=2&min_vymera=20000&ochrana=bez_dalsi` | počet a výměra vyhovujících parcel; všechny parametry jsou nepovinné, výměra je v m², `ochrana` je `zpf`, `mimo_zpf` nebo `bez_dalsi`, `obec` a `ku` jsou kódy RÚIAN, `id` jsou čísla nejvýš 100 parcel oddělená čárkou (pak odpověď obsahuje i počet souvislých celků `blocks`) |
| `GET /api/filter.csv?…` | tytéž parcely jako CSV |
| `GET /api/filter.geojson?…` | tytéž parcely i s hranicemi jako GeoJSON |
| `GET /tiles/filtered/{z}/{x}/{y}.pbf?…` | dlaždice jen s vyhovujícími parcelami |
| `GET /api/meta` | datum dat a verze dlaždic (kvůli cache v prohlížeči) |

**Co se stane při výběru parcel:**

1. Klik do mapy předá číslo parcely modulu `selection.js`. Ten ho přidá do seznamu, nebo ho z něj odebere.
2. Prohlížeč pošle dva dotazy se stejným seznamem: `/api/filter?id=…` vrátí počet, výměru a počet celků,
   `/api/filter.geojson?id=…` údaje a hranice parcel.
3. Na serveru je `id` jen další podmínka filtru (`ParcelFilter` ji ověří, `FilterCondition` přeloží do SQL).
   Součet, CSV i GeoJSON proto fungují pro výběr i pro filtr stejným kódem.
4. Hranice se nakreslí do mapy, údaje do seznamu a čísla parcel do adresy (`vyber=…`).

### Struktura

```
public/index.php          front controller (bootstrap + router + převod chyb na JSON)
public/.htaccess          existující soubor (dlaždice z cache, statika) servíruje Apache, zbytek jde do PHP
public/assets/            frontend: app.js (mapa, panel), search.js, filter.js, selection.js (výběr parcel),
                          controls.js (legenda, podklad, URL)
src/App.php               composition root – jediné místo, kde se skládají routy a závislosti
src/Http/                 Request, Response, Router, HttpException, ErrorHandler, Csv, GeoJson
src/Controller/           Tile, Parcel, Search, Filter, Meta
src/Repository/           SQL: TileRepository (MVT), ParcelRepository, SearchRepository,
                          FilterRepository, FilterCondition (podmínka WHERE společná pro mapu, počet i exporty)
src/Domain/               TileCoordinate, ParcelNumber, ParcelFilter, Parcel, Building (hodnotové objekty bez závislostí)
src/Infrastructure/       Database (PDO z env), TileCache (atomický zápis)
bin/warm-tiles.php        předgenerování cache pro bbox okresu, vypíše statistiku
scripts/import.sh         stažení a import dat (běží v kontejneru importer)
db/schema.sql, transform.sql, check.sql   finální schéma, transformace ze staging, kontrola výsledku
tests/Unit, tests/Integration             PHPUnit (tests/fixture = data pro CI)
e2e/                      testy v prohlížeči (Playwright); jediné místo s npm
```

## Zápisník

### Rozhodnutí a proč

**Celý okres, ne jen povinné minimum.** Hlavní kritérium je plynulost. Na čtyřech katastrálních územích
(asi 20 tisíc parcel) by fungoval i obyčejný GeoJSON a nic by se tím neprokázalo. Na 271 tisících parcel už
je potřeba skutečná architektura.

**Data předem staženého výměnného formátu RÚIAN (VFR), ne živé WFS.** Zvažoval jsem tři zdroje:
- *INSPIRE WFS / GML ke stažení (téma Parcely)*: obsahuje jen geometrii, číslo a výměru. **Chybí druh pozemku
  a způsob využití**, a pro firmu, která vykupuje pozemky, je právě tohle nejdůležitější.
- *Živé WFS za běhu*: pomalé, stránkované, s limity. Plynulost by závisela na službě, kterou nemám pod kontrolou.
  Data se navíc mění jednou měsíčně.
- *VFR „úplná data obce“* (`vdp.cuzk.gov.cz/vymenny_format/soucasna/<datum>_OB_<obec>_UKSH.xml.zip`):
  obsahuje druh pozemku, využití, ochranu, výměru, hranice i definiční bod a navíc stavby s vazbou na parcelu.
  Pro celý okres je to 55 MB a celý import trvá asi 42 s. **Tuhle variantu jsem zvolil.**

Seznam obcí okresu se bere z číselníku `UI_OBEC` (okres 3604), ne z ručně vypsaného seznamu.
Kontrola `db/check.sql` po importu ověří, že sedí 111 obcí, 240 KÚ, přes 200 tisíc parcel a že jsou
geometrie validní. Když něco nesedí, import selže.

**Vektorové dlaždice z PostGIS (`ST_AsMVT`) v PHP.** Alternativy:
- *Jeden GeoJSON*: 271 tisíc polygonů jsou stovky MB a do prohlížeče se nevejdou.
- *Předpočítané PMTiles (tippecanoe)*: byly by nejrychlejší, ale PHP by pak skoro nic nedělalo a tippecanoe
  se na Windows špatně instaluje.
- *Vlastní generování dlaždic v čistém PHP nad SQLite*: hodně práce a pomalé.

PostGIS dlaždici ořízne, zjednoduší a zakóduje jedním dotazem. PHP řeší routing, validaci, úroveň detailu
podle zoomu, cache a API.

**Úroveň detailu podle zoomu** (`TileRepository`):
- z < 10: jen hranice obcí a KÚ.
- z 10–12: parcely předem zjednodušené při importu (`parcels_generalized`), jen ty větší než 4 px².
  Při pohledu na celý okres tak mapa ukazuje lesy, louky a velká pole (2 514 parcel), ne 271 tisíc polygonů.
- z 13–14: totéž, ale generované za běhu.
- z ≥ 15: všechny parcely v plném detailu včetně čísel. Hlubší zoomy už používají dlaždice ze z15
  (overzoom), takže se při prohlížení PHP vůbec nevolá.

**Cache servírovaná přímo Apachem.** Hotová dlaždice se uloží do `public/tiles/z/x/y.pbf` a `.htaccess` existující
soubor pošle bez spuštění PHP. Zápis jde přes dočasný soubor a `rename`, takže souběžný požadavek nikdy
nedostane rozepsanou dlaždici. Když se do cache zapsat nedá, uživatel dlaždici dostane stejně, jen se to zaloguje.
Do adresy dlaždic se přidává verze importu (`?v=`), takže po novém importu prohlížeč nepoužije staré dlaždice.

**Filtr na serveru, ne v prohlížeči.** MapLibre umí filtrovat i samo, ale dlaždice by musely nést výměru a ochranu
a po aktualizaci by se musela přegenerovat celá cache. Takhle dlaždice, počet i CSV používají jednu podmínku
(`FilterCondition`), takže si nemůžou odporovat. Filtrované dlaždice se na disk neukládají, protože kombinací
filtrů je neomezeně; drží je jen cache prohlížeče.

**Obec a KÚ ve filtru: v adrese kód, ve formuláři název.** Kód je jednoznačný, název ne: 82 z 111 obcí má katastrální
území stejného jména a 38 z nich má i další KÚ. Název na kód převádí prohlížeč ze seznamu `/api/areas`, který už má kvůli
našeptávači hledání. Popisek v seznamu proto říká i typ: „Jičín (obec)“, „Jičín (k. ú., obec Jičín)“. Podmínka pro obec
i KÚ je ve stejné `FilterCondition` jako ostatní a používá sloupce, které v databázi už byly.

**Mapa a počet na malém přiblížení.** Pod z15 mapa vynechává parcely menší než 4 px². Počet platí pro celý okres,
proto API vrací i to, kolik vyhovujících parcel se na daném zoomu kreslí, a panel to napíše (např. „vyhovuje 4 818,
mapa kreslí 1 459“ při pohledu na okres).

**Bez nového indexu.** Vyzkoušel jsem index `(druh_pozemku_kod, vymera)`: dotaz na ornou půdu od 2 ha zrychlil z 33 ms
na 5 ms. Celá odpověď trvá kolem 150–250 ms i bez něj, takže nestál za zásah do už naimportované databáze.

**Názvy až pro vybrané parcely.** Export nejdřív vybere nejvýš 50 000 (u GeoJSON 10 000) největších parcel a teprve k nim hledá
názvy. Způsoby ochrany připojuje přes `LEFT JOIN LATERAL`: kombinací kódů je v okrese jen 565, takže si je PostgreSQL pamatuje
(uzel `Memoize`) a neskládá text pro každou parcelu znovu. Dotaz na 50 000 parcel to zrychlilo zhruba třikrát, řádky jsou stejné.

**CSV pro český Excel.** Středník, UTF-8 s BOM, konce řádků CRLF. Kmenové číslo a poddělení jsou dva sloupce, jinak by
Excel z parcely `12/5` udělal datum. Text začínající `=`, `+`, `-` nebo `@` dostane apostrof, aby se nespustil jako
vzorec. PHP řádky posílá rovnou do výstupu; dotaz doběhne ještě před prvním řádkem, takže chyba databáze skončí
normální chybovou odpovědí, ne useknutým souborem.

**GeoJSON po jedné parcele.** PHP zapisuje parcelu za parcelou a celý text nikdy neskládá dohromady; v paměti je jen
výsledek dotazu v ovladači databáze. Hranice převede do JSON rovnou PostGIS (`ST_AsGeoJSON`) a PHP je jen vloží. Podle normy
(RFC 7946) jsou souřadnice ve WGS84 a vnější hranice jde proti směru hodinových ručiček. Limit je nižší než u CSV,
protože parcela s hranicemi zabere zhruba 1 kB.

**Souvislý celek podle délky společné hranice.** Pro výkup je důležité, jestli pozemky leží u sebe. Dvě parcely jsou
sousedé, když aspoň 0,5 jednotky (asi 32 cm) hranice jedné vede nejvýš 0,02 jednotky (asi 1 cm) od druhé. Tolerance je
potřeba, protože když sousedé nemají na společné hranici stejné body, vznikne mezi nimi převodem souřadnic mezera kolem
milimetru. Minimální délka vyřadí parcely, které se dotýkají jen rohem: přes roh se z jedné na druhou nedostanete. Dvojice
sousedů najde PostGIS a PHP z nich složí celky: na začátku je každá parcela sama a každá dvojice spojí dva celky do jednoho.
Na testovacím výřezu mají všechny dvojice sousedů společné aspoň 0,9 jednotky, dotyky rohem nejvýš 0,16. První verze parcely zvětšila,
sloučila a zmenšila; ostrý úhel mezi parcelami ale brala jako spojení. Porovnává se každá parcela s každou, proto se celky
počítají jen pro výběr, ne pro celý filtr. Pozemky oddělené cestou nebo potokem jsou dva celky.

**Dvě výměry.** Zapsaná výměra je úřední údaj, plocha uvnitř hranic se počítá z mapy. U 24 010 parcel (9 %), vesměs do 3 000 m²,
se liší o víc než 5 % (a víc než 5 m²): parcela 111/14 v k. ú. Nové Smrkovice má zapsáno 1 141 m², její hranice ohraničují 1 452 m².
Detail proto ukazuje obě a větší rozdíl pojmenuje, výběr totéž pro součet a exporty mají sloupec navíc. U 58 parcel vyjde z hranic méně
než 0,5 m²: aplikace píše „< 1 m²“ místo nuly, API a exporty dávají dvě desetinná místa, aby seděl i součet. Plocha se počítá v S-JTSK,
souřadnicích katastru; Web Mercator, ve kterém jsou hranice uložené, ji tady zvětšuje asi 2,5krát. Převod se dělá až při dotazu, takže
není potřeba nový import. Export 50 000 parcel to prodloužilo z 0,3 s na 1,3 s. Přepočet uložené plochy podle zeměpisné šířky by byl asi 10krát
rychlejší, ale takový vzorec se hůř kontroluje než `ST_Area(ST_Transform(…))`.

**Naměřená čísla** (notebook, Docker Desktop na Windows):

| | |
|---|---|
| import celého okresu (stažení + načtení + transformace) | ~42 s |
| předgenerování z8–z15 | 2 251 dlaždic za 65 s |
| nejpomalejší dlaždice při generování | 108 ms (z13) |
| největší dlaždice | 145 kB (z11, nekomprimovaně) |
| dlaždice z cache | ~20 ms |
| detail parcely / hledání | ~70 ms / ~45 ms |
| filtrovaná dlaždice (z10–z13, tři různé filtry) | medián 2–20 ms, nejvýš 99 ms v PHP a DB |
| export 4 818 parcel / 50 000 parcel (10 MB) | ~0,2 s / ~1,3 s |
| hledání s nejdelším výsledkem (245 parcel) | ~0,03 s |

**Čisté PHP bez frameworku.** Zadání ho preferuje a pro devět endpointů by framework přidal víc kódu, než ušetří.
Aby kód zůstal čitelný: `declare(strict_types=1)`, malé třídy s jednou odpovědností, žádný globální stav,
jediný composition root (`App`), prepared statements, chyby jako JSON se stabilním kódem (`invalid_tile`,
`parcel_not_found`…). Když nejede databáze, API vrátí 503 (jen při chybě spojení; ostatní chyby DB jsou 500) a nevypíše interní detaily. Spojení s DB se
otevírá líně (`Lazy`), takže dlaždice z cache a 404 databázi vůbec nepotřebují.

**Frontend bez build kroku.** MapLibre GL JS je uložený přímo v repu (`public/vendor`) a zbytek tvoří pět malých
ES modulů. Pro jednu stránku by bundler jen přidal krok navíc ke spuštění.

**Testy mapy bez porovnávání pixelů.** Mapa se kreslí na canvas, takže v HTML žádné parcely nejsou. Test si proto v prohlížeči
naimportuje stejný modul `app.js` jako stránka, dostane tutéž mapu a zeptá se jí, které parcely právě kreslí
(`queryRenderedFeatures`). Kliká skutečnou myší na místo, které mapa spočítá ze souřadnic parcely. Podkladová mapa
a písma dostanou v testu prázdnou odpověď, takže testy nezávisí na internetu.

### Co mě překvapilo

- **„Orná půda nad 2 ha mimo ZPF“ v datech neexistuje.** Všech 65 662 parcel orné půdy má ochranu „zemědělský půdní
  fond“ (kód 27), stejně jako všechny zahrady, sady, vinice a travní porosty. Filtr proto vrátí nulu a panel vysvětlí proč.
  Užitečnější je volba „bez další ochrany“: jen ZPF, les nebo nic, tedy bez památkové ochrany, ochrany přírody, vodních
  zdrojů, ložisek i geodetických bodů. Orné půdy od 2 ha je takové 3 924 parcel z 4 818.
- Třetina parcel (92 578) nemá žádný způsob ochrany. Jestli ochrana opravdu není, nebo údaj chybí, se z dat nepozná;
  filtr je bere jako parcely bez ochrany.
- **INSPIRE data o parcelách neobsahují druh pozemku.** Na první pohled je to ten nejpřímější zdroj, ale pro
  tenhle účel je nepoužitelný.
- GDAL image `ubuntu-small` nemá ovladač VFR, ale obecný ovladač GML načte VFR soubory přímo ze zipu
  (`/vsizip/`), i se třemi geometriemi na prvek (definiční bod, hranice, hranice OMPV).
- Číselníky ČÚZK jsou v **cp1250** a `services.cuzk.cz` přesměrovává na `services.cuzk.gov.cz`.
- Popisky katastrálních území nad polygony se v MVT opakovaly v každé dlaždici. Pomohla samostatná bodová vrstva
  `cadastral_labels` (`ST_PointOnSurface`), díky které je každý název na mapě jen jednou.
- **`setTiles()` v MapLibre nezahodí dlaždice, které se právě načítají.** Po rychlé změně filtru nebo po otevření odkazu
  s filtrem tak na mapě mohly zůstat parcely, které filtru neodpovídají, i když počet už byl správný. Filtr proto vymění
  celý zdroj dlaždic přes `setStyle()`.
- **Hledání potichu vynechávalo parcely.** Seznam končil po 20, a to se na výřezu 160 parcel přehlédlo. V celém okrese má víc než
  20 parcel 1 699 čísel. Seznam teď obsahuje všechny, napíše jejich počet a u každé druh pozemku a výměru.
- Prahová hodnota „parcela větší než 16 px²“ dávala při pohledu na okres jen 354 parcel a mapa působila
  prázdně. Se 4 px² je jich 2 514 a dlaždice jsou pořád malé.
- Dlaždice předgenerované pod rootem měly adresáře, do kterých pak Apache (www-data) nemohl zapsat.
  Proto se `warm-tiles` spouští jako `www-data` a chyba zápisu do cache už nikdy neshodí požadavek.
- **Apache posílal JavaScript nekomprimovaný**, i když komprese byla zapnutá: Debian dává souborům `.js` typ
  `text/javascript`, ne `application/javascript`. První otevření stránky teď stáhne 306 kB místo 1,1 MB (bez dlaždic a podkladové mapy).
  Komprimovaným souborům navíc Apache přidává k ETagu `-gzip` a sám ho pak nepozná, takže místo 304 posílal
  celé soubory. Řeší to `DeflateAlterETag NoChange`.
- **Každá geometrie v dlaždici se počítala dvakrát.** Podmínka `WHERE t.geom IS NOT NULL` kolem `ST_AsMVTGeom` vypadá neškodně, ale
  PostgreSQL poddotaz rozbalí a výraz spočítá jednou pro podmínku a podruhé pro výsledek. `ST_AsMVT` přitom řádky bez geometrie
  vynechává sám. Bez podmínky vznikají stejné dlaždice asi za 60 % času.
- **Klik na parcelu brzdily soubory, ne databáze.** Dotaz trvá asi 1 ms, ale PHP při každém požadavku ověřovalo na disku Windows
  připojeném do kontejneru 27 souborů po 1–2 ms. `optimize-autoloader` v `composer.json` 10 z nich ušetří; kdo už má `vendor/`
  z dřívějška, spustí znovu `composer install`.

### Co bych s víc časem řešil jinak nebo navíc

- **Vlastníci a LV** přes placenou službu ČÚZK WSDP. Pro výkup pozemků je to klíčová informace, ale zdarma
  ani strojově dostupná není. Teď vede na vlastníky odkaz do Nahlížení do KN.
- **Průběžná aktualizace**: místo úplného importu stahovat denní změnové soubory VFR a cache invalidovat
  jen pro dotčené dlaždice.
- **Filtr podle více obcí** najednou a výběr parcel tažením přes mapu.
- **BPEJ a bonitace** (jsou ve VFR jako bonitované díly) pro odhad ceny zemědělské půdy.
- Generalizace s topologií (`ST_CoverageSimplify` z PostGIS 3.6), aby mezi zjednodušenými sousedními
  parcelami na malých zoomech nevznikaly mezery.
- Hostování (např. jeden VPS s Docker Compose) a pravidelný import v CI (testy tam už běží).

### Čas

Implementace s pomocí AI asistenta (Claude Code): cca 2 h práce včetně návrhu, revize a oprav.
Rozhodnutí (zdroj dat, architektura dlaždic, úroveň detailu po zoomech) jsem dělal a kontroloval já;
jsou popsaná v zápisníku výše.
