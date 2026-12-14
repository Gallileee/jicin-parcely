# Mapa parcel okresu Jičín – plán implementace

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Webová aplikace, která plynule zobrazí všechny parcely okresu Jičín a po kliknutí ukáže údaje o parcele.

**Architecture:** Data RÚIAN (VFR) se jednorázově naimportují přes GDAL do PostGIS. Čisté PHP 8.3 (front controller, router, controllery, repozitáře) generuje vektorové dlaždice `ST_AsMVT` s diskovou cache, kterou Apache servíruje staticky, a JSON API pro detail a hledání. Frontend je jedna stránka s MapLibre GL JS bez build kroku.

**Tech Stack:** PHP 8.3 + Apache (`php:8.3-apache`), PostgreSQL 16 + PostGIS 3, GDAL (`ghcr.io/osgeo/gdal`), Composer (jen autoload + PHPUnit 11), MapLibre GL JS 5 (vendorováno), Docker Compose.

**Spec:** `docs/superpowers/specs/2026-12-14-jicin-parcely-design.md`

## Global Constraints

- Okres Jičín: `OKRES_KOD = 3604`; očekává se 111 obcí, 240 KÚ (k 2026-12). KÚ Jičín = `659541`, obec Jičín = `572659`.
- VFR URL: `https://vdp.cuzk.gov.cz/vymenny_format/soucasna/<VFR_DATE>_OB_<kód obce>_UKSH.xml.zip`; `VFR_DATE` výchozí = poslední den předchozího měsíce (`YYYYMMDD`), přepsatelné proměnnou prostředí.
- Číselníky: `https://services.cuzk.gov.cz/sestavy/cis/{UI_OBEC,UI_KATASTRALNI_UZEMI,SC_D_POZEMKU,SC_ZP_VYUZITI_POZ,SC_ZP_OCHRANY_NEM}.zip`, CSV oddělené `;`, kódování **cp1250**, platné záznamy mají prázdné `PLATI_DO`/`PLATNOST_DO`.
- Odkaz do KN: `https://nahlizenidokn.cuzk.cz/ZobrazObjekt.aspx?typ=parcela&id=<id>`.
- PHP: `declare(strict_types=1)` v každém souboru, namespace `Parcely\`, PSR-4 `src/`, bez frameworku. Kód, identifikátory a commity anglicky; README česky.
- DB připojení z env: `DB_HOST=db`, `DB_PORT=5432`, `DB_NAME=parcely`, `DB_USER=parcely`, `DB_PASSWORD=parcely`.
- Aplikace na `http://localhost:8080`.
- Dlaždice: extent 4096, buffer 64, `Content-Type: application/vnd.mapbox-vector-tile`, prázdná dlaždice → `204`.
- Vrstvy: `parcels` od z10 (z10–12 z předpočítané generalizace, z13–14 filtr plochy + zjednodušení za běhu, z≥15 plný detail), `cadastral_areas` a `municipalities` na všech zoomech.
- Cache: `public/tiles/{z}/{x}/{y}.pbf` (gitignore), zápis přes dočasný soubor + `rename`. Předgenerování z8–14 v bboxu okresu.
- `.gitattributes`: `* text=auto eol=lf`.
- Data (`data/`) a cache se necommitují. Commit po každém tasku, zprávy končí `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Parcely s dírami a víceprvkové polygony** (VFR má `gml:interior`) – musí se vykreslit i zvýraznit správně, ne jako vyplněný obrys → test v Tasku 4 a 5 (parcela s vnitřním kruhem).
2. **Neplatné souřadnice dlaždice** (`z>22`, `x>=2^z`, záporné, nečíselné, mimo okres) → `400`/`204`, nikdy `500` → testy v Tasku 3 a 4.
3. **Neexistující nebo nečíselné id parcely** → `404`/`400` jako JSON → test v Tasku 5.
4. **Nedostupná DB** → `503` JSON `{"error":"database_unavailable"}`, ne PHP warning v těle → test v Tasku 1 (ErrorHandler).
5. **Hledání bez diakritiky a s formátem čísla** (`jicin` = `Jičín`; `st. 123`, `123/4`) → test v Tasku 7.

---

### Task 1: Kostra projektu, Docker a HTTP vrstva

**Files:**
- Create: `docker-compose.yml`, `docker/app/Dockerfile`, `docker/app/apache.conf`, `composer.json`, `phpunit.xml`, `.gitattributes`, `.gitignore`, `.env.example`
- Create: `public/index.php`, `public/.htaccess`
- Create: `src/Http/Request.php`, `src/Http/Response.php`, `src/Http/Router.php`, `src/Http/HttpException.php`, `src/Http/ErrorHandler.php`, `src/Infrastructure/Database.php`, `src/App.php`
- Test: `tests/Unit/Http/RouterTest.php`, `tests/Unit/Http/ErrorHandlerTest.php`

**Interfaces:**
- Produces:
  - `Request::fromGlobals(): Request`; `Request::__construct(string $method, string $path, array $query)`; `query(string $key): ?string`
  - `Response::json(mixed $data, int $status = 200): Response`; `Response::binary(string $body, string $contentType, int $status = 200, array $headers = []): Response`; `Response::empty(int $status): Response`; `send(): void`
  - `Router::get(string $pattern, callable $handler): void` – pattern s `{name}` segmenty, např. `/tiles/{z}/{x}/{y}.pbf`; `dispatch(Request $r): Response`; handler dostane `(Request $r, array<string,string> $params)`; nenalezená routa → `HttpException(404)`
  - `HttpException(int $status, string $code)` – `ErrorHandler::toResponse(\Throwable $e): Response` mapuje: `HttpException` → jeho status + `{"error": code}`, `\PDOException` → `503 {"error":"database_unavailable"}`, ostatní → `500 {"error":"internal_error"}` (bez detailů)
  - `Database::fromEnv(): \PDO` (líné připojení, `ERRMODE_EXCEPTION`, `FETCH_ASSOC`)
  - `App::build(): Router` – jediné místo, kde se registrují routy a skládají závislosti

- [ ] **Step 1:** Compose: služby `db` (`postgis/postgis:16-3.4`, volume `pgdata`, healthcheck `pg_isready`), `app` (build `docker/app`, port `8080:80`, bind mount `./:/var/www/app`, DocumentRoot `/var/www/app/public`, `depends_on db: service_healthy`). Dockerfile: `php:8.3-apache`, `pdo_pgsql`, `a2enmod rewrite deflate headers`, Composer z `composer:2`. Gzip pro `application/vnd.mapbox-vector-tile` a `application/json`. Pokud `postgis/postgis` nemá arm64 build, přidat k `db` `platform: linux/amd64` a zmínit v README.
- [ ] **Step 2:** `.htaccess`: existující soubor servírovat přímo (`RewriteCond %{REQUEST_FILENAME} !-f`), jinak `index.php`. Pro `tiles/*.pbf` nastavit `Content-Type: application/vnd.mapbox-vector-tile` a `Cache-Control: public, max-age=86400`.
- [ ] **Step 3: Failing testy** – `RouterTest`:
  - `testMatchesPlaceholders`: `/tiles/{z}/{x}/{y}.pbf` + `GET /tiles/14/8872/5530.pbf` → params `['z'=>'14','x'=>'8872','y'=>'5530']`
  - `testUnknownPathThrows404`: `HttpException` se statusem 404
  - `testWrongMethodThrows404` (POST na GET routu)
  - `ErrorHandlerTest::testPdoExceptionBecomes503`: status 503, tělo `{"error":"database_unavailable"}`
  - `testGenericExceptionHidesMessage`: status 500, tělo neobsahuje text výjimky
- [ ] **Step 4:** `docker compose run --rm app vendor/bin/phpunit` → FAIL (třídy neexistují). (Předtím `docker compose run --rm app composer install`.)
- [ ] **Step 5:** Implementovat třídy; `public/index.php` = `App::build()->dispatch(Request::fromGlobals())` obalené `ErrorHandler`, `display_errors=0`.
- [ ] **Step 6:** Testy PASS; `docker compose up -d` a `curl -i localhost:8080/nic` → `404` JSON.
- [ ] **Step 7:** Commit `Scaffold Docker stack and HTTP layer`.

### Task 2: Import dat RÚIAN do PostGIS

**Files:**
- Create: `docker/importer/Dockerfile`, `scripts/import.sh`, `scripts/lib/codelists.sh`, `db/schema.sql`, `db/transform.sql`, `db/check.sql`
- Modify: `docker-compose.yml` (služba `importer`, profil `tools`, mount `./data:/data`, `./db:/db`, `./scripts:/scripts`)

**Interfaces:**
- Produces (schéma `public`, vše v EPSG:3857, GIST indexy na `geom`):
  - `parcels(id bigint pk, ku_kod int, kmenove_cislo int, pododdeleni int null, druh_cislovani smallint, vymera int, druh_pozemku_kod smallint, zpusob_vyuziti_kod smallint null, ochrana_kody smallint[], area double precision, geom geometry(MultiPolygon,3857), label_point geometry(Point,3857))`
  - `parcels_generalized(zoom smallint, id bigint, druh_pozemku_kod smallint, geom geometry(MultiPolygon,3857))` pro `zoom IN (10,11,12)`; jen parcely s `area >= 16 * pixel_area(zoom)`, geometrie `ST_SimplifyPreserveTopology(geom, pixel_size(zoom)/2)`, kde `pixel_size(z) = 156543.03 / 2^z` (m v 3857)
  - `cadastral_areas(kod int pk, nazev text, obec_kod int, geom, geom_simple)`; `municipalities(kod int pk, nazev text, geom, geom_simple)`; `geom_simple` = `ST_SimplifyPreserveTopology(geom, 50)`
  - `buildings(id bigint pk, parcel_id bigint, cislo_domovni int null, typ_kod smallint null)` – jen pokud VFR vrstva staveb má identifikační parcelu; jinak tabulku vynechat a zapsat do README
  - `land_types(kod smallint pk, nazev text)`, `land_uses(kod smallint pk, nazev text)`, `protections(kod smallint pk, nazev text)`
  - `import_meta(vfr_date text, imported_at timestamptz)`
  - Funkce `unaccent` (extension) pro hledání; sloupec `cadastral_areas.nazev_search = lower(unaccent(nazev))`

- [ ] **Step 1:** Importer image `ghcr.io/osgeo/gdal:ubuntu-small-latest` + `postgresql-client`, `curl`, `unzip`, `iconv`.
- [ ] **Step 2:** `codelists.sh`: stáhnout číselníky do `/data/cis`, převést `iconv -f cp1250 -t utf-8`, vypsat kódy platných obcí s `OKRES_KOD=3604`. Ověřit: `docker compose run --rm importer bash -c '. /scripts/lib/codelists.sh; district_municipalities | wc -l'` → `111`.
- [ ] **Step 3:** `import.sh`: stáhnout VFR soubory obcí (přeskočit existující, `curl -fL --retry 3`), každý načíst `ogr2ogr -f PostgreSQL PG:... /data/vfr/<soubor> -lco SCHEMA=staging -append`. Před psaním `transform.sql` spustit `ogrinfo -so` na Jičíně a skutečné názvy vrstev/sloupců (Parcely, KatastralniUzemi, Obce, StavebniObjekty; geometrie hranice vs. definiční bod) zapsat jako komentář do hlavičky `transform.sql`.
- [ ] **Step 4:** `schema.sql` + `transform.sql` (idempotentní: `DROP … IF EXISTS` / `TRUNCATE`, vše v jedné transakci; `ST_Transform(…, 3857)`, `ST_Multi(ST_MakeValid(…))`), načtení číselníků přes `\copy`. Na konci `VACUUM ANALYZE` a zápis `import_meta`.
- [ ] **Step 5:** `check.sql` – selže (`\set ON_ERROR_STOP` + `DO $$ … RAISE EXCEPTION`), pokud: `count(*) FROM municipalities <> 111`, `count(*) FROM cadastral_areas <> 240`, `count(*) FROM parcels < 200000`, parcely s `NOT ST_IsValid(geom)` > 0, KÚ 659541 má < 15000 parcel, `parcels_generalized` pro zoom 10 je prázdná. Volat na konci `import.sh`.
- [ ] **Step 6:** `docker compose run --rm importer` → doběhne, `check.sql` projde; zapsat dobu běhu a počty (do poznámek pro README).
- [ ] **Step 7:** Commit `Add RÚIAN VFR importer for Jičín district`.

### Task 3: Doménové hodnoty – souřadnice dlaždice a číslo parcely

**Files:**
- Create: `src/Domain/TileCoordinate.php`, `src/Domain/ParcelNumber.php`
- Test: `tests/Unit/Domain/TileCoordinateTest.php`, `tests/Unit/Domain/ParcelNumberTest.php`

**Interfaces:**
- Produces:
  - `TileCoordinate::fromStrings(string $z, string $x, string $y): TileCoordinate` – vyhodí `HttpException(400,'invalid_tile')`; veřejné `readonly int $z, $x, $y`; `pixelSize(): float` (= `156543.03392804097 / 2**z`)
  - `ParcelNumber::__construct(int $kmen, ?int $pododdeleni, bool $stavebni)`; `__toString()`; `ParcelNumber::parse(string $input): ?ParcelNumber`

- [ ] **Step 1: Failing testy**
  - `TileCoordinate`: `('14','8872','5530')` OK; výjimka pro `('23','0','0')`, `('3','8','0')` (x ≥ 2^z), `('-1','0','0')`, `('a','0','0')`, `('14','1.5','0')`; `pixelSize()` pro z=0 ≈ `156543.03`
  - `ParcelNumber`: `(2371,null,false)` → `"2371"`; `(1854,42,false)` → `"1854/42"`; `(123,4,true)` → `"st. 123/4"`; `parse("st. 123/4")`, `parse("st.123/4")`, `parse(" 1854/42 ")` → odpovídající hodnoty; `parse("abc")` → `null`
- [ ] **Step 2:** `phpunit tests/Unit/Domain` → FAIL.
- [ ] **Step 3:** Implementovat (validace přes `ctype_digit`, max zoom 22). `druh_cislovani = 1` znamená stavební parcelu – zapsat jako konstantu `ParcelNumber::BUILDING_NUMBERING = 1` (ověřit proti číselníku `SC_DRUH_CISLOVANI_PAR`, pokud existuje; jinak proti datům: stavební parcely mají `druh_pozemku_kod = 13`).
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** Commit `Add tile coordinate and parcel number value objects`.

### Task 4: Vektorové dlaždice s cache

**Files:**
- Create: `src/Repository/TileRepository.php`, `src/Infrastructure/TileCache.php`, `src/Controller/TileController.php`, `bin/warm-tiles.php`
- Modify: `src/App.php` (routa `/tiles/{z}/{x}/{y}.pbf`)
- Test: `tests/Integration/TileControllerTest.php`, `tests/Unit/Infrastructure/TileCacheTest.php`, `tests/Integration/IntegrationTestCase.php`

**Interfaces:**
- Consumes: `TileCoordinate`, `Database::fromEnv()`, `Response::binary/empty`
- Produces:
  - `TileRepository::__construct(\PDO $pdo)`; `render(TileCoordinate $t): string` (prázdný řetězec = nic v dlaždici)
  - `TileCache::__construct(string $rootDir)`; `store(TileCoordinate $t, string $pbf): void` (temp + `rename`, vytvoří adresáře); `clear(): void`
  - `TileController::__invoke(Request, array $params): Response` – po vyrenderování uloží do cache (i prázdné jako 0bajtový soubor? **ne**: prázdné neukládat, `.htaccess` by vrátil 200 s prázdným tělem; vrátit 204)
  - `bin/warm-tiles.php [--clear] [--min=8] [--max=14]` – bbox okresu z `ST_Extent(municipalities.geom)`, projde všechny dlaždice a zavolá repository + cache; vypíše počet a čas
  - `IntegrationTestCase` – připojení přes `Database::fromEnv()`, `markTestSkipped`, když DB nemá data

- [ ] **Step 1: Failing testy**
  - `TileCacheTest::testStoreWritesFileAtomically` (tmp adresář, soubor `14/8872/5530.pbf` má obsah, žádný `*.tmp` nezůstane); `testClearRemovesTiles`
  - Integrační (přímé volání controlleru, ne HTTP): dlaždice obsahující střed Jičína na z15 (spočítat z lon/lat `15.3510, 50.4370`) → 200, `Content-Type` MVT, tělo > 1 kB; stejná na z10 → 200; dlaždice z15 v Praze (`14.42, 50.08`) → 204; `z=23` → 400; parcela s vnitřním kruhem (`SELECT id FROM parcels WHERE ST_NumInteriorRings(ST_GeometryN(geom,1)) > 0 LIMIT 1`) – její dlaždice z16 → 200 (geometrie s dírou se nezahodí)
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** `TileRepository::render` – jeden dotaz: CTE `bounds AS (SELECT ST_TileEnvelope(:z,:x,:y) AS env)`, tři vrstvy spojené `||` z `ST_AsMVT(…, 'parcels'|'cadastral_areas'|'municipalities', 4096, 'geom')`. Pro `parcels` vlastnosti `id`, `druh` (= `druh_pozemku_kod`), od z15 i `label` (číslo parcely jako text). Výběr zdroje podle zoomu: z<10 žádné parcely; z10–12 `parcels_generalized WHERE zoom = :z`; z13–14 `parcels WHERE area >= 16 * pixel_size^2` + `ST_SimplifyPreserveTopology(geom, pixel_size/2)`; z≥15 `parcels` plně. KÚ a obce z `geom_simple` pro z<13, jinak `geom`. Vlastnosti KÚ: `kod`, `nazev`.
- [ ] **Step 4:** PASS. Pak `docker compose exec app php bin/warm-tiles.php --clear` a změřit: počet dlaždic, celkový čas, největší dlaždice (cíl < 500 kB), nejpomalejší (cíl < 300 ms). Když cíl neplní, upravit násobek `16` nebo toleranci a zapsat čísla do poznámek pro README.
- [ ] **Step 5:** `curl -sI localhost:8080/tiles/<z15 Jičín>.pbf` dvakrát → druhá odpověď ze souboru (bez hlavičky `X-Powered-By`, kterou přidává PHP).
- [ ] **Step 6:** Commit `Serve cached vector tiles from PostGIS`.

### Task 5: API detailu parcely

**Files:**
- Create: `src/Repository/ParcelRepository.php`, `src/Domain/Parcel.php`, `src/Controller/ParcelController.php`
- Modify: `src/App.php` (routa `/api/parcels/{id}`)
- Test: `tests/Integration/ParcelControllerTest.php`

**Interfaces:**
- Consumes: `ParcelNumber`, `Response::json`, `HttpException`
- Produces:
  - `ParcelRepository::find(int $id): ?Parcel`
  - `Parcel` (readonly) → `toArray()` s klíči: `id`, `number` (string z `ParcelNumber`), `cadastralArea {kod, nazev}`, `municipality {kod, nazev}`, `area_m2`, `landType {kod, nazev}`, `landUse {kod, nazev}|null`, `protections [{kod, nazev}]`, `buildings [{cislo_domovni, typ}]` (prázdné, když tabulka není), `cadastreUrl`, `geometry` (GeoJSON v EPSG:4326, `ST_AsGeoJSON(ST_Transform(geom,4326), 7)`), `center [lon, lat]`

- [ ] **Step 1: Failing testy:** existující parcela v KÚ 659541 → 200 a všechna pole výše, `cadastreUrl` končí `id=<id>`, `geometry.type` je `MultiPolygon`; parcela s dírou → geometrie má u prvního polygonu ≥ 2 kruhy; `/api/parcels/999999999999` → 404 `{"error":"parcel_not_found"}`; `/api/parcels/abc` → 400 `{"error":"invalid_id"}`.
- [ ] **Step 2:** FAIL. **Step 3:** Implementace (jeden SELECT s JOINy na číselníky, ochrany přes `unnest`/`array_agg`). **Step 4:** PASS.
- [ ] **Step 5:** Commit `Add parcel detail API`.

### Task 6: Frontend – mapa, klik a panel

**Files:**
- Create: `public/index.html`, `public/assets/app.js`, `public/assets/app.css`, `public/vendor/maplibre-gl/{maplibre-gl.js,maplibre-gl.css,LICENSE.txt}`
- Modify: `src/App.php` není potřeba (statické soubory servíruje Apache)

**Interfaces:**
- Consumes: `/tiles/{z}/{x}/{y}.pbf` (vrstvy `parcels{id,druh,label}`, `cadastral_areas{kod,nazev}`, `municipalities`), `/api/parcels/{id}`
- Produces: v `app.js` funkce `openParcel(id: number): Promise<void>` a `closePanel(): void` (použije Task 7 a 8)

- [ ] **Step 1:** Stáhnout MapLibre GL JS 5.x (`unpkg.com/maplibre-gl@5/dist/`) do `vendor/`.
- [ ] **Step 2:** Styl: OSM raster podklad (`https://tile.openstreetmap.org/{z}/{x}/{y}.png`, atribuce), vektorový zdroj `parcely` (`minzoom 8`, `maxzoom 16` – nad 16 overzoom), vrstvy: výplň parcel (zatím jedna barva, průhlednost 0.35), obrys parcel od z13, popisky čísel od z17, hranice KÚ (silnější čára) a názvy KÚ z10–14, hranice okresu. Výchozí pohled = bbox okresu (`fitBounds`).
- [ ] **Step 3:** Klik na `parcels` → `openParcel(id)`: fetch detailu, zvýraznění z `geometry` (GeoJSON zdroj, obrys 3 px), boční panel se všemi poli z Tasku 5 + odkaz „Otevřít v Nahlížení do KN“ (nový tab). Esc a × zavírají. Chyba API → hláška v panelu, ne prázdno. Kurzor `pointer` nad parcelou.
- [ ] **Step 4: Ověření v prohlížeči** (`preview_start` na `http://localhost:8080`): celý okres se vykreslí; přiblížit na Jičín, klik → panel s číslem a výměrou; parcela s dírou se zvýrazní správně; konzole bez chyb; v Performance/síti dlaždice ze cache. Screenshot.
- [ ] **Step 5:** Commit `Add map frontend with parcel detail panel`.

### Task 7: Hledání parcely

**Files:**
- Create: `src/Repository/SearchRepository.php`, `src/Controller/SearchController.php`
- Modify: `src/App.php` (routy `/api/cadastral-areas`, `/api/search`), `public/index.html`, `public/assets/app.js`
- Test: `tests/Integration/SearchControllerTest.php`

**Interfaces:**
- Consumes: `ParcelNumber::parse`, `openParcel(id)`
- Produces: `GET /api/cadastral-areas` → `[{kod, nazev, obec}]` seřazené podle `nazev` (collation `cs-CZ-x-icu`); `GET /api/search?ku=<kód nebo text>&cislo=<text>` → `[{id, number, cadastralArea}]`, max 20

- [ ] **Step 1: Failing testy:** `ku=jicin&cislo=2371` a `ku=Jičín&cislo=2371` vrátí stejný výsledek s KÚ 659541; `ku=659541&cislo=st. 1` vrátí jen stavební parcelu; chybějící `cislo` nebo nečitelné číslo → 400 `invalid_query`; nic nenalezeno → 200 `[]`.
- [ ] **Step 2:** FAIL. **Step 3:** Implementace (`ku` číselné → kód, jinak `nazev_search = lower(unaccent(:ku))`). **Step 4:** PASS.
- [ ] **Step 5:** UI: vyhledávací pole (KÚ s `<datalist>` z `/api/cadastral-areas` + číslo), výsledek → `fitBounds` na parcelu a `openParcel`; víc výsledků → seznam. Ověřit v prohlížeči.
- [ ] **Step 6:** Commit `Add parcel search`.

### Task 8: Barvy podle druhu pozemku, ortofoto a stav v URL

**Files:**
- Modify: `public/index.html`, `public/assets/app.js`, `public/assets/app.css`

**Interfaces:**
- Consumes: vlastnost `druh` ve vrstvě `parcels`, `openParcel`

- [ ] **Step 1:** Výplň parcel přes `match` na `druh` (kódy z `SC_D_POZEMKU`): 2 orná půda, 3/4/5/6 zahrady a sady, 7/8 travní porost, 10 lesní pozemek, 11 vodní plocha, 13 zastavěná plocha, 14 ostatní plocha; barvy volí builder (srozumitelné: les zelený, voda modrá, orná žlutohnědá). Legenda v rohu.
- [ ] **Step 2:** Přepínač podkladu OSM / ortofoto ČÚZK (`https://ags.cuzk.gov.cz/arcgis1/rest/services/ORTOFOTO_WM/MapServer/tile/{z}/{y}/{x}`, atribuce ČÚZK).
- [ ] **Step 3:** URL hash `#map=<z>/<lat>/<lon>&parcel=<id>`: aktualizace při `moveend` a otevření/zavření panelu (`history.replaceState`), při načtení obnovit pohled a otevřít parcelu.
- [ ] **Step 4:** Ověřit v prohlížeči: legenda odpovídá barvám, ortofoto se načte, zkopírovaný odkaz v nové záložce otevře stejnou parcelu.
- [ ] **Step 5:** Commit `Color parcels by land type, add orthophoto and shareable URL`.

### Task 9: README a zápisník

**Files:**
- Create: `README.md`
- Modify: `.env.example` (pokud je potřeba)

- [ ] **Step 1:** README česky: co aplikace umí (screenshot do `docs/screenshot.png`), předpoklady (Docker Desktop, ~X GB místa, internet pro import a podklad), spuštění krok po kroku (`docker compose up -d --build`, `docker compose run --rm app composer install`, `docker compose run --rm importer`, `docker compose exec app php bin/warm-tiles.php --clear`, otevřít `localhost:8080`), testy (`docker compose run --rm app vendor/bin/phpunit`), struktura projektu, datum dat VFR, se kterým bylo testováno.
- [ ] **Step 2:** Zápisník: rozhodnutí a proč (VFR vs. INSPIRE vs. živé WFS; MVT z PostGIS vs. PMTiles vs. GeoJSON; generalizace po zoomech; cache servírovaná Apachem; bez frameworku), naměřená čísla z Tasků 2 a 4, co překvapilo (např. INSPIRE bez druhu pozemku, cp1250 v číselnících, 302 na `.gov.cz`), co s víc časem (vlastníci přes placený WSDP, aktualizace dat měsíčními změnovými soubory, filtry podle výměry/druhu, výběr více parcel a export, hostování), čas strávený.
- [ ] **Step 3:** Projít README na čistém checkoutu: `git clone` do scratchpadu, postupovat přesně podle README (s už staženými daty zkopírovanými do `data/`), aplikace naběhne.
- [ ] **Step 4:** Commit `Add README with setup and decision log`.
