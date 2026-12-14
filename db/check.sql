-- Sanity checks after import; fails the import when the data does not look like the whole district.
\set ON_ERROR_STOP on

SELECT
    (SELECT count(*) FROM municipalities)                       AS municipalities,
    (SELECT count(*) FROM cadastral_areas)                      AS cadastral_areas,
    (SELECT count(*) FROM parcels)                              AS parcels,
    (SELECT count(*) FROM parcels_generalized WHERE zoom = 10)  AS generalized_z10,
    (SELECT count(*) FROM buildings)                            AS buildings;

DO $$
BEGIN
    IF (SELECT count(*) FROM municipalities) <> 111 THEN
        RAISE EXCEPTION 'expected 111 municipalities, got %', (SELECT count(*) FROM municipalities);
    END IF;
    IF (SELECT count(*) FROM cadastral_areas) <> 240 THEN
        RAISE EXCEPTION 'expected 240 cadastral areas, got %', (SELECT count(*) FROM cadastral_areas);
    END IF;
    IF (SELECT count(*) FROM parcels) < 200000 THEN
        RAISE EXCEPTION 'expected at least 200000 parcels, got %', (SELECT count(*) FROM parcels);
    END IF;
    IF (SELECT count(*) FROM parcels WHERE ku_kod = 659541) < 10000 THEN
        RAISE EXCEPTION 'cadastral area Jičín (659541) has too few parcels';
    END IF;
    IF EXISTS (SELECT 1 FROM parcels WHERE NOT ST_IsValid(geom)) THEN
        RAISE EXCEPTION 'invalid parcel geometries found';
    END IF;
    IF NOT EXISTS (SELECT 1 FROM parcels_generalized WHERE zoom = 10) THEN
        RAISE EXCEPTION 'generalized parcels for zoom 10 are missing';
    END IF;
END $$;
