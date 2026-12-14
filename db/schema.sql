-- Final tables served by the application. Rebuilt from scratch on every import.
-- All geometries are stored in Web Mercator (EPSG:3857) so tiles need no reprojection at request time.

CREATE EXTENSION IF NOT EXISTS postgis;
CREATE EXTENSION IF NOT EXISTS unaccent;

DROP TABLE IF EXISTS parcels_generalized, buildings, parcels, cadastral_areas, municipalities,
    land_types, land_uses, protections, building_uses, import_meta CASCADE;

CREATE TABLE land_types    (kod smallint PRIMARY KEY, nazev text NOT NULL); -- druh pozemku
CREATE TABLE land_uses     (kod smallint PRIMARY KEY, nazev text NOT NULL); -- způsob využití pozemku
CREATE TABLE protections   (kod smallint PRIMARY KEY, nazev text NOT NULL); -- způsob ochrany nemovitosti
CREATE TABLE building_uses (kod smallint PRIMARY KEY, nazev text NOT NULL); -- způsob využití stavby

CREATE TABLE municipalities (
    kod          integer PRIMARY KEY,
    nazev        text NOT NULL,
    geom         geometry(MultiPolygon, 3857) NOT NULL,
    geom_simple  geometry(MultiPolygon, 3857) NOT NULL
);

CREATE TABLE cadastral_areas (
    kod          integer PRIMARY KEY,
    nazev        text NOT NULL,
    nazev_search text NOT NULL, -- lower(unaccent(nazev)) for accent-insensitive search
    obec_kod     integer NOT NULL REFERENCES municipalities (kod),
    geom         geometry(MultiPolygon, 3857) NOT NULL,
    geom_simple  geometry(MultiPolygon, 3857) NOT NULL,
    label_point  geometry(Point, 3857) NOT NULL -- one label per area, independent of tile boundaries
);

CREATE TABLE parcels (
    id                 bigint PRIMARY KEY,
    ku_kod             integer NOT NULL REFERENCES cadastral_areas (kod),
    kmenove_cislo      integer NOT NULL,
    pododdeleni        integer,
    druh_cislovani     smallint NOT NULL, -- 1 = stavební parcela, 2 = pozemková parcela
    vymera             integer NOT NULL,  -- official area in m² (výměra z katastru)
    druh_pozemku_kod   smallint NOT NULL,
    zpusob_vyuziti_kod smallint,
    ochrana_kody       smallint[] NOT NULL DEFAULT '{}',
    area               double precision NOT NULL, -- area in EPSG:3857 units, used for zoom filtering
    geom               geometry(MultiPolygon, 3857) NOT NULL,
    label_point        geometry(Point, 3857) NOT NULL
);

-- Pre-simplified parcels for the low zooms (whole-district view), only those big enough to be visible.
CREATE TABLE parcels_generalized (
    zoom             smallint NOT NULL,
    id               bigint NOT NULL,
    druh_pozemku_kod smallint NOT NULL,
    geom             geometry(MultiPolygon, 3857) NOT NULL,
    PRIMARY KEY (zoom, id)
);

CREATE TABLE buildings (
    id             bigint PRIMARY KEY,
    parcel_id      bigint NOT NULL,
    cisla_domovni  integer[] NOT NULL DEFAULT '{}',
    typ_kod        smallint, -- 1 = s číslem popisným, 2 = s číslem evidenčním, 3 = bez čísla
    zpusob_vyuziti_kod smallint,
    pocet_podlazi  smallint,
    zastavena_plocha integer
);

CREATE TABLE import_meta (
    vfr_date    text NOT NULL,
    imported_at timestamptz NOT NULL
);
