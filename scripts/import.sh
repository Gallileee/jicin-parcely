#!/usr/bin/env bash
# Downloads RÚIAN exchange-format (VFR) data for every municipality of the Jičín district
# and loads it into PostGIS. Idempotent: already downloaded files are reused and the final
# tables are rebuilt from scratch on every run.
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
. "$SCRIPT_DIR/lib/codelists.sh"

VFR_BASE_URL="https://vdp.cuzk.gov.cz/vymenny_format/soucasna"
VFR_DIR="/data/vfr"
# RÚIAN publishes the full state as of the last day of each month.
VFR_DATE="${VFR_DATE:-$(date -d "$(date +%Y-%m-01) -1 day" +%Y%m%d)}"

export PGHOST="$DB_HOST" PGPORT="$DB_PORT" PGDATABASE="$DB_NAME" PGUSER="$DB_USER" PGPASSWORD="$DB_PASSWORD"
PG_CONN="PG:host=$DB_HOST port=$DB_PORT dbname=$DB_NAME user=$DB_USER password=$DB_PASSWORD active_schema=staging"
psql_run() { psql -v ON_ERROR_STOP=1 -q "$@"; }

started=$(date +%s)
echo "==> RÚIAN export date: $VFR_DATE, district: $DISTRICT_CODE"

mapfile -t municipalities < <(district_municipalities)
echo "==> ${#municipalities[@]} municipalities in the district"

echo "==> Downloading VFR files"
mkdir -p "$VFR_DIR"
for code in "${municipalities[@]}"; do
    file="${VFR_DATE}_OB_${code}_UKSH.xml.zip"
    if [[ ! -s "$VFR_DIR/$file" ]]; then
        if ! curl -fsSL --retry 3 -o "$VFR_DIR/$file.part" "$VFR_BASE_URL/$file"; then
            echo "Download failed: $VFR_BASE_URL/$file" >&2
            echo "Hint: set VFR_DATE to a published export date (last day of a month, YYYYMMDD)." >&2
            exit 1
        fi
        mv "$VFR_DIR/$file.part" "$VFR_DIR/$file"
    fi
done

echo "==> Loading VFR into the staging schema"
psql_run -c "DROP SCHEMA IF EXISTS staging CASCADE; CREATE SCHEMA staging;"
for code in "${municipalities[@]}"; do
    ogr2ogr -f PostgreSQL "$PG_CONN" "/vsizip/$VFR_DIR/${VFR_DATE}_OB_${code}_UKSH.xml.zip" \
        Obce KatastralniUzemi Parcely StavebniObjekty \
        -append -lco SPATIAL_INDEX=NONE -nlt GEOMETRY \
        --config PG_USE_COPY YES -q
done

echo "==> Loading code lists"
psql_run -f /db/schema.sql
for pair in "SC_D_POZEMKU:land_types" "SC_ZP_VYUZITI_POZ:land_uses" "SC_ZP_OCHRANY_NEM:protections" "SC_ZP_VYUZITI_BUD:building_uses"; do
    codelist_pairs "${pair%%:*}" | psql_run -c "\copy ${pair##*:} (kod, nazev) FROM STDIN WITH (FORMAT csv, DELIMITER ';')"
done

echo "==> Building final tables"
psql_run -f /db/transform.sql
psql_run -c "INSERT INTO import_meta (vfr_date, imported_at) VALUES ('$VFR_DATE', now());"
psql_run -c "VACUUM ANALYZE;"

echo "==> Checking the result"
psql_run -f /db/check.sql

echo "==> Clearing the tile cache (tiles of the previous import must not be served)"
if [[ -d /app-public/tiles ]]; then
    find /app-public/tiles -mindepth 1 -delete
fi

echo "==> Done in $(( $(date +%s) - started )) s. Next: docker compose exec -u www-data app php bin/warm-tiles.php --clear"
