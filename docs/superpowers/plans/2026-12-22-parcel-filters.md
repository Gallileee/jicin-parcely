# Filtr parcel a export do CSV

**Cíl:** na mapě nechat jen parcely podle druhu pozemku, minimální výměry a ochrany a vyhovující parcely
stáhnout do CSV. Bez nového importu, bez změny schématu a bez přegenerování dlaždic.

## Co říkají data (271 714 parcel, stav k 30. 11. 2026)

- Každá orná půda, zahrada, sad, vinice i trvalý travní porost má ochranu „zemědělský půdní fond“ (kód 27).
  Dotaz „orná půda nad 2 ha mimo ZPF“ proto vrací **0** z 4 818 parcel. Aplikace to musí vysvětlit, ne jen ukázat nulu.
- Pro výkup dává smysl „bez další ochrany“: nic kromě ZPF a lesa (kódy 26, 27 a dočasná odnětí 36, 37).
- 92 578 parcel nemá žádný kód ochrany. Chybějící údaj a „bez ochrany“ se v datech nedají rozlišit.
- Výměra a druh pozemku nechybí nikde.

## Návrh

- `Domain/ParcelFilter` ověří parametry `druh`, `min_vymera` (m²) a `ochrana`; `Repository/FilterCondition` z nich složí
  jedinou podmínku SQL pro dlaždice, počet i export. Mapa a počet si tak nemůžou odporovat.
- Filtrované dlaždice mají vlastní cestu a do cache na disku se neukládají (kombinací filtrů je neomezeně).
- Na malém přiblížení mapa malé parcely vynechává. Souhrn proto vrací i počet parcel, které mapa na každém zoomu
  opravdu kreslí, a UI rozdíl napíše.
- CSV: středník, UTF-8 s BOM, číslo parcely ve dvou sloupcích (jinak Excel udělá z `12/5` datum), ochrana proti
  vzorcům, nejvýš 50 000 největších parcel a upozornění v UI.

## Kritéria přijetí

1. Filtr funguje na už naimportované databázi a se stávající cache dlaždic.
2. Neplatný parametr vrátí 400 `invalid_filter`; hodnoty jdou do SQL jen jako parametry.
3. Počet v souhrnu = počet řádků CSV (do limitu) = počet parcel v dlaždicích na stejném zoomu.
4. Filtr je v URL a po otevření odkazu se obnoví.
5. CI spustí unit i integrační testy nad malým výřezem dat, bez stahování z ČÚZK.
