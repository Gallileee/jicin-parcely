# Filtr podle obce nebo KÚ a testy v prohlížeči

## 1. Filtr podle obce nebo katastrálního území

**Cíl:** omezit filtr na jednu obec nebo KÚ, bez nového importu, indexu a dlaždic.

- V datech (240 KÚ, 111 obcí) nemají dvě obce ani dvě KÚ stejný název, ale 82 obcí má KÚ stejného jména. Název
  sám tedy nestačí: do URL a API jde kód (`obec=572659` nebo `ku=659541`) a formulář se při shodě zeptá.
- `ParcelFilter` ověří kódy, `FilterCondition` k nim přidá podmínku. Dlaždice, počet i CSV ji převezmou samy.
- `/api/cadastral-areas` nahradí `/api/areas`: KÚ i obce s ohraničením. Jeden seznam pro hledání i filtr.

Kritéria přijetí:

1. `jicin` i `Jičín` nabídne obec a KÚ, `robousy` se vybere rovnou, neznámý název panel ohlásí.
2. Výběr přesune mapu; odkaz obnoví filtr a jeho pohled na mapu má přednost.
3. Počet, CSV i dlaždice odpovídají stejnému dotazu v SQL na naimportované databázi i na výřezu pro CI.
4. Neplatný kód vrátí 400 `invalid_filter`.

## 2. Testy v prohlížeči (Playwright)

**Cíl:** hlavní cesty uživatele ověřit v CI nad výřezem dat, bez internetu.

- npm je jen ve složce `e2e/`, aplikace zůstává bez build kroku.
- Test se mapy ptá, co nakreslila (`queryRenderedFeatures`), a neporovnává pixely.
- Požadavky mimo aplikaci (podkladová mapa, písma) dostanou prázdnou odpověď přímo v testu.
- Testy běží proti vlastnímu kontejneru s databází `parcely_test` a vlastní cache dlaždic.

Kritéria přijetí: klik na parcelu, hledání, filtr, export, sdílený odkaz a šířka 375 px projdou v CI; když se
funkce rozbije, test selže; CI zůstane pod dvě minuty.
