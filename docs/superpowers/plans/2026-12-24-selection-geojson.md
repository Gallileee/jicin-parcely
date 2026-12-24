# Výběr více parcel a export do GeoJSON

## 1. Export do GeoJSON

**Cíl:** vyfiltrované parcely i s hranicemi otevřít v QGIS nebo jiném GIS.

- `GET /api/filter.geojson` bere stejné parametry a stejnou podmínku jako CSV. Souřadnice jsou ve WGS84 (RFC 7946).
- PHP zapisuje jednu parcelu po druhé, celý soubor nikdy neskládá v paměti. Nejvýš 10 000 parcel, od největší.

Kritéria přijetí: soubor je platný GeoJSON i pro nula parcel; počet sedí s panelem; typ je `application/geo+json`,
jméno `parcely.geojson`; když je parcel víc než limit, panel to napíše předem.

## 2. Výběr více parcel

**Cíl:** naklikat parcely, o které jde, a vidět jejich seznam a celkovou výměru.

- Filtr dostane parametr `id` (nejvýš 100 parcel). Součet, CSV, GeoJSON i obrysy na mapě tak použijí to, co už existuje.
- Tlačítko u mapy přepne klikání na vybírání. Parcelu z hledání přidá tlačítko v jejím detailu (jde i z klávesnice).
- Výběr je v adrese (`vyber=…`), takže jde poslat odkazem. Parcely, které v datech nejsou, panel ohlásí.

Kritéria přijetí: klik přidá, druhý klik odebere; součet sedí se SQL; odkaz obnoví výběr; výběr nezávisí na
zapnutém filtru; při 375 px nic nepřečnívá.

## 3. Souvislé celky

**Cíl:** říct, jestli vybrané pozemky leží u sebe. Souvislý blok má pro výkup větší cenu než roztroušené parcely.

- `/api/filter` vrátí při zadaném `id` také `blocks`: kolik samostatných ploch zbude po sloučení parcel.
- Parcely, které se dotýkají jen rohem, nejsou jeden celek.

Kritéria přijetí: sousední parcely dají 1, vzdálené 2, dotyk rohem 2.
