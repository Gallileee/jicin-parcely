-- Builds the final tables from the staging schema loaded by ogr2ogr (GML driver, laundered names).
--
-- Staging layers and the columns used (from `ogrinfo -so` on 20261130_OB_572659_UKSH.xml.zip):
--   staging.obce:              kod, nazev, okreskod, originalnihranice, generalizovanehranice
--   staging.katastralniuzemi:  kod, nazev, obeckod, originalnihranice, generalizovanehranice
--   staging.parcely:           id, kmenovecislo, pododdelenicisla, vymeraparcely, druhcislovanikod,
--                              druhpozemkukod, zpusobyvyuzitipozemku, katastralniuzemikod,
--                              zpusobochranykod (int[]), definicnibod, originalnihranice, originalnihraniceompv
--   staging.stavebniobjekty:   kod, identifikacniparcelaid, cislodomovni (int[]), typstavebnihoobjektukod,
--                              zpusobvyuzitikod, pocetpodlazi, zastavenaplocha
-- Source CRS is S-JTSK / Krovak East North (EPSG:5514).

\set ON_ERROR_STOP on
BEGIN;

INSERT INTO municipalities (kod, nazev, geom, geom_simple)
SELECT DISTINCT ON (kod)
       kod, nazev, g, ST_Multi(ST_SimplifyPreserveTopology(g, 50))
FROM staging.obce,
     LATERAL (SELECT ST_Multi(ST_MakeValid(ST_Transform(originalnihranice, 3857))) AS g) t
WHERE okreskod = 3604 AND originalnihranice IS NOT NULL
ORDER BY kod;

INSERT INTO cadastral_areas (kod, nazev, nazev_search, obec_kod, geom, geom_simple, label_point)
SELECT DISTINCT ON (ku.kod)
       ku.kod, ku.nazev, lower(unaccent(ku.nazev)), ku.obeckod, g, ST_Multi(ST_SimplifyPreserveTopology(g, 50)),
       ST_PointOnSurface(g)
FROM staging.katastralniuzemi ku
JOIN municipalities m ON m.kod = ku.obeckod,
     LATERAL (SELECT ST_Multi(ST_MakeValid(ST_Transform(ku.originalnihranice, 3857))) AS g) t
WHERE ku.originalnihranice IS NOT NULL
ORDER BY ku.kod;

INSERT INTO parcels (id, ku_kod, kmenove_cislo, pododdeleni, druh_cislovani, vymera, druh_pozemku_kod,
                     zpusob_vyuziti_kod, ochrana_kody, area, geom, label_point)
SELECT DISTINCT ON (p.id)
       p.id, p.katastralniuzemikod, p.kmenovecislo, p.pododdelenicisla, p.druhcislovanikod, p.vymeraparcely,
       p.druhpozemkukod, p.zpusobyvyuzitipozemku, COALESCE(p.zpusobochranykod::smallint[], '{}'),
       ST_Area(g), g,
       COALESCE(ST_Transform(p.definicnibod, 3857), ST_PointOnSurface(g))
FROM staging.parcely p
JOIN cadastral_areas ku ON ku.kod = p.katastralniuzemikod,
     LATERAL (
         SELECT ST_Multi(ST_CollectionExtract(ST_MakeValid(ST_Transform(
                    COALESCE(p.originalnihranice, p.originalnihraniceompv), 3857)), 3)) AS g
     ) t
WHERE COALESCE(p.originalnihranice, p.originalnihraniceompv) IS NOT NULL
  AND NOT ST_IsEmpty(g)
ORDER BY p.id;

CREATE INDEX parcels_geom_idx ON parcels USING gist (geom);
CREATE INDEX parcels_ku_number_idx ON parcels (ku_kod, kmenove_cislo, pododdeleni);

-- Whole-district view: keep parcels larger than 4 px² (TileRepository::MIN_PIXELS) at the given zoom, simplified to half a pixel.
-- Pixel size of a 256 px tile at zoom z in EPSG:3857 units: 156543.03392804097 / 2^z.
INSERT INTO parcels_generalized (zoom, id, druh_pozemku_kod, geom)
SELECT z.zoom, p.id, p.druh_pozemku_kod, s.g
FROM (VALUES (10), (11), (12)) AS z (zoom),
     LATERAL (SELECT 156543.03392804097 / 2 ^ z.zoom AS px) AS ps
JOIN parcels p ON p.area >= 4 * ps.px * ps.px,
     LATERAL (SELECT ST_Multi(ST_CollectionExtract(ST_SimplifyPreserveTopology(p.geom, ps.px / 2), 3)) AS g) s
WHERE NOT ST_IsEmpty(s.g);

CREATE INDEX parcels_generalized_geom_idx ON parcels_generalized USING gist (geom);

INSERT INTO buildings (id, parcel_id, cisla_domovni, typ_kod, zpusob_vyuziti_kod, pocet_podlazi, zastavena_plocha)
SELECT DISTINCT ON (s.kod)
       s.kod, s.identifikacniparcelaid, COALESCE(s.cislodomovni, '{}'), s.typstavebnihoobjektukod,
       s.zpusobvyuzitikod, s.pocetpodlazi, s.zastavenaplocha
FROM staging.stavebniobjekty s
JOIN parcels p ON p.id = s.identifikacniparcelaid
ORDER BY s.kod;

CREATE INDEX buildings_parcel_idx ON buildings (parcel_id);

COMMIT;

DROP SCHEMA staging CASCADE;
