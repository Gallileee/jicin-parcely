# Mapa parcel okresu Jičín – návrh

Datum: 2026-12-14

## Záměr

Interview úloha pro Viagem a.s. (výkup pozemků). Webová aplikace zobrazí všechny parcely okresu Jičín
na mapě, po kliknutí na parcelu ukáže její údaje. Hodnotí se hlavně **plynulost při zobrazení celého
okresu**, kvalita PHP kódu, zdůvodněná rozhodnutí a vlastní iniciativa. Na pohovoru se aplikace spustí
společně, takže spuštění musí být jednoduché a spolehlivé.

## Cíle

- Celý okres Jičín (okres kód 3604, NUTS CZ0522): 111 obcí, 240 katastrálních území, odhadem ~250 tis. parcel.
- Plynulé posouvání a zoomování od pohledu na celý okres až po jednotlivé parcely.
- Klik na parcelu → panel s údaji.
- Backend v čistém PHP (bez frameworku), čitelný a strukturovaný.
- Spuštění `docker compose up` + jeden importní příkaz; README se zápisníkem rozhodnutí.

## Ne-cíle

- Vlastníci a listy vlastnictví (ČÚZK je zdarma strojově nedává; jen odkaz do Nahlížení do KN).
- Živá synchronizace s katastrem, editace dat, přihlašování, hostování.

## Anti-cíle (selhání, i kdyby to „fungovalo“)

- Sekání nebo prázdná mapa při pohledu na celý okres.
- Spuštění na pohovoru vyžaduje ruční kroky mimo README nebo stahování gigabajtů dat.
- PHP jako tenká slupka, ve které se nedá vyznat, nebo naopak přeinženýrovaný mini-framework.

## Omezení

- Backend PHP (zadání). Zvoleno PHP 8.3, bez frameworku; Composer jen pro autoload (PSR-4) a PHPUnit.
- Moderní Chrome/Firefox, běh lokálně.
- Na stroji autora není PHP ani Postgres; vše běží v Dockeru.

## Zvažované přístupy

1. **PostGIS + PHP generuje vektorové dlaždice (MVT přes `ST_AsMVT`)** – *zvoleno.* Standardní
   a obhajitelné řešení, PHP dělá skutečnou práci (routing, dotazy, cache, API), snadno se rozšíří
   o hledání a filtry. Cena: Postgres/PostGIS, řešeno Dockerem.
2. Předpočítané PMTiles (tippecanoe), PHP jen pro detail – nejrychlejší mapa, ale PHP by skoro nic
   nedělalo a tippecanoe se na Windows špatně instaluje.
3. SQLite + vlastní generování dlaždic v PHP – bez DB serveru, ale ořez a kódování MVT ručně = hodně
   práce a pomalé.

Spuštění: Docker Compose (zvoleno) místo nativní instalace PHP + Postgres na Windows – hodnotitel
spustí jedním příkazem.

## Data

**Zdroj: výměnný formát RÚIAN (VFR), soubor „úplná data obce“ (`UKSH`)** pro každou ze 111 obcí okresu:
`https://vdp.cuzk.gov.cz/vymenny_format/soucasna/<RRRRMMDD>_OB_<kód obce>_UKSH.xml.zip`
(datum = poslední den předchozího měsíce; Jičín ~3,8 MB zip, ~17 tis. parcel).

Obsahuje u parcely: `Id`, `KmenoveCislo`, `PododdeleniCisla`, `DruhCislovaniKod` (stavební/pozemková),
`VymeraParcely`, `DruhPozemkuKod`, `ZpusobyVyuzitiPozemku`, `ZpusobyOchranyPozemku`, KÚ, definiční bod
a hranici (EPSG:5514). Dále stavební objekty (s identifikační parcelou), KÚ a obce s hranicemi.

Proč ne INSPIRE CP GML (`services.cuzk.cz/gml/inspire/cp/...`): jen geometrie, výměra a číslo,
chybí druh pozemku a využití. Proč ne živé WFS: pomalé, stránkované, limity; data se mění jednou za měsíc.

Seznam obcí okresu se zjistí z číselníků ČÚZK (`services.cuzk.cz/sestavy/cis/UI_OBEC.zip`, sloupec
`OKRES_KOD = 3604`, platné = prázdné `PLATI_DO`; CSV v cp1250). Číselníky druhů pozemků, způsobů využití
a ochrany se stáhnou také z `sestavy/cis` (přesné názvy souborů dohledá builder).

**Import** (compose služba `importer` na image GDAL + `psql`):
1. stáhne číselníky a VFR soubory obcí (do `data/`, ignorováno gitem, idempotentně – co už je, nestahuje),
2. `ogr2ogr` s ovladačem VFR je načte do schématu `staging`,
3. SQL skript (`db/transform.sql`) postaví finální tabulky ve schématu `public`:
   - `parcels` (id, ku_kod, kmenove_cislo, pododdeleni, druh_cislovani, vymera, druh_pozemku_kod,
     zpusob_vyuziti_kod, ochrana_kody[], geom v EPSG:3857, GIST index, area pro filtrování),
   - `cadastral_areas`, `municipalities` (geom + zjednodušená varianta pro malé zoomy),
   - `buildings_on_parcel` (pokud z VFR jednoduše vyplývá),
   - číselníkové tabulky s názvy,
4. `VACUUM ANALYZE`, předgenerování dlaždic pro malé zoomy (viz níže).

Data se do repa necommitují; import trvá jednotky minut a je popsaný v README.

## Mapa a výkon

- **Vektorové dlaždice** `GET /tiles/{z}/{x}/{y}.pbf` z PHP: jeden SQL dotaz s `ST_TileEnvelope`,
  `ST_AsMVTGeom`, `ST_AsMVT`. Vrstvy:
  - `parcels` od zoomu 10 (pohled na celý okres); na zoomech 10–14 jen parcely s plochou nad prahem
    úměrným velikosti pixelu a geometrie zjednodušená (`ST_SimplifyPreserveTopology` s tolerancí podle
    zoomu, pro zoomy 10–12 předpočítaná ve vlastním sloupci/tabulce při importu), od 15 vše v plném detailu,
  - `cadastral_areas` (hranice + popisek) na všech zoomech, zjednodušené na malých,
  - `municipalities` / hranice okresu pro pohled na celý okres.
- *(rozhodnutí autora návrhu)* Při pohledu na celý okres (zoom ~10) jsou vidět hranice KÚ a velké parcely
  (pole, lesy) obarvené podle druhu pozemku, ne 250 tis. polygonů. Mapa tak působí jako mapa parcel už
  od prvního pohledu.
  Přesné prahy doladí builder měřením (cíl: dlaždice do ~500 kB, generování < 300 ms).
- **Cache na disku**: vygenerovaná dlaždice se uloží do `cache/tiles/z/x/y.pbf`. Apache přes
  `RewriteCond %{REQUEST_FILENAME} -f` servíruje existující soubor staticky, PHP se volá jen pro chybějící.
  Import předgeneruje zoomy 8–14 pro bbox okresu, takže první pohled na okres je okamžitý.
  Cache se maže při novém importu.
- HTTP hlavičky: `Content-Type: application/vnd.mapbox-vector-tile`, `Cache-Control` s dlouhou platností,
  gzip. Prázdná dlaždice → 204.

## API

- `GET /api/parcels/{id}` → JSON: KÚ (kód, název), obec, číslo parcely ve tvaru, jak ho zobrazuje KN
  (`st. 123/4` pro stavební), výměra m², druh pozemku, způsob využití, způsoby ochrany, stavba na parcele
  (je-li), definiční bod, odkaz do Nahlížení do KN
  (`https://nahlizenidokn.cuzk.cz/ZobrazObjekt.aspx?typ=parcela&id=<id>`), GeoJSON geometrie pro zvýraznění.
- `GET /api/search?ku=<název nebo kód>&cislo=<číslo>` → seznam parcel (hledání parcely).
- `GET /api/cadastral-areas` → seznam KÚ okresu (pro našeptávač).
- Chyby jako JSON s HTTP kódem (400 neplatný vstup, 404 nenalezeno).

## Frontend

- Jedna stránka, vanilla JS bez build kroku, **MapLibre GL JS** (soubor ve `vendor/`, ať jede i offline).
- Podklad: OpenStreetMap raster; přepínač na **ortofoto ČÚZK** (WMTS/WMS) – pro výkup pozemků užitečné.
- Parcely obarvené podle druhu pozemku (orná, louka, les, zahrada, zastavěná plocha…) s legendou;
  obrysy viditelné od zoomu, kde mají smysl.
- Klik → zvýraznění parcely + boční panel s údaji z `/api/parcels/{id}`; Esc/× zavře.
- Hledání parcely (KÚ + číslo) → přelet na parcelu a otevření panelu.
- Stav mapy a vybraná parcela v URL (`#map=z/lat/lon&parcel=id`) → sdílitelný odkaz.

## PHP struktura

```
public/index.php        front controller (jen bootstrap + router)
src/Http/               Router, Request, JsonResponse
src/Controller/         TileController, ParcelController, SearchController
src/Repository/         TileRepository (SQL pro MVT), ParcelRepository
src/Domain/             Parcel (DTO), ParcelNumber (formátování čísla), TileCoordinate (validace z/x/y)
src/Infrastructure/     Database (PDO factory z env), TileCache
config/                 konfigurace z proměnných prostředí
tests/                  PHPUnit: unit (ParcelNumber, TileCoordinate, Router) + integrační proti DB
```

`declare(strict_types=1)`, PDO s prepared statements, žádný globální stav, malé třídy.

## Docker Compose

- `db`: `postgis/postgis` (16/3.x), volume pro data, healthcheck.
- `app`: `php:8.3-apache` + `pdo_pgsql`, `mod_rewrite`, `mod_deflate`; port 8080.
- `importer`: image GDAL (`ghcr.io/osgeo/gdal`) + `postgresql-client`; spouští `scripts/import.sh`
  (`docker compose run --rm importer`). Datum dat VFR jde zadat parametrem (`VFR_DATE=20261130`),
  výchozí je poslední den předchozího měsíce; README uvádí datum, se kterým bylo testováno.
- *(rozhodnutí autora návrhu)* `.gitattributes` s `eol=lf` pro `*.sh`, `*.sql`, `*.php` (Windows CRLF
  by rozbil skripty v kontejneru). Image volit s podporou amd64 i arm64 tam, kde existuje (Mac s Apple
  Silicon); kde ne, uvést v README `platform: linux/amd64`.

## Odevzdání

- Git repozitář s průběžnými commity (GitHub, účet uživatele), README v češtině: spuštění, předpoklady,
  struktura, **zápisník** (rozhodnutí a proč, co překvapilo, co s víc časem), čas strávený.
- Kód, commity a identifikátory anglicky.

## Rozsah a pohovor

- Na pohovoru poběží aplikace na notebooku autora s předem naimportovanými daty (`docker compose up`).
  Importer zůstává v repu a v README, aby šlo ukázat, jak data vznikla; hotový snímek DB se nebalí.
- Podklady (OSM, ortofoto) potřebují internet; offline provoz není požadavek.
- Časový rozpočet 8–12 h: jádro + všechny doplňky v pořadí z části Frontend/API, integrační testy proti DB.

## Rozhodne builder

- Přesné prahy ploch a tolerance zjednodušení po zoomech (podle měření).
- Názvy souborů číselníků v `sestavy/cis` a mapování na tabulky.
- Zda a jak napojit stavby na parcelu (pokud to z VFR nevychází jednoduše, vypustit).
- Barevná škála druhů pozemků.
- Pořadí doplňků: barvení + legenda a hledání mají přednost před ortofotem a URL stavem.
