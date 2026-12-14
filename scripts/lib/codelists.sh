#!/usr/bin/env bash
# Code lists (číselníky) published by ČÚZK as cp1250-encoded, `;`-separated CSV files.

CIS_BASE_URL="https://services.cuzk.gov.cz/sestavy/cis"
CIS_DIR="/data/cis"
DISTRICT_CODE="${DISTRICT_CODE:-3604}" # okres Jičín

# download_codelist NAME -> writes $CIS_DIR/NAME.csv in UTF-8 (skips when already present)
download_codelist() {
    local name="$1"
    mkdir -p "$CIS_DIR"
    if [[ ! -s "$CIS_DIR/$name.csv" ]]; then
        curl -fsSL --retry 3 -o "$CIS_DIR/$name.zip" "$CIS_BASE_URL/$name.zip"
        unzip -p "$CIS_DIR/$name.zip" | iconv -f cp1250 -t utf-8 | tr -d '\r' > "$CIS_DIR/$name.csv"
        rm "$CIS_DIR/$name.zip"
    fi
}

# district_municipalities -> prints codes of currently valid municipalities in the district, one per line
district_municipalities() {
    download_codelist UI_OBEC
    # columns: KOD;NAZEV;STATUS_KOD;POU_KOD;OKRES_KOD;...;PLATI_OD;PLATI_DO;DATUM_VZNIKU
    awk -F';' -v okres="$DISTRICT_CODE" 'NR > 1 && $5 == okres && $9 == "" { print $1 }' "$CIS_DIR/UI_OBEC.csv"
}

# codelist_pairs NAME -> prints "KOD;NAZEV" rows (header dropped), the first two columns of every code list
codelist_pairs() {
    download_codelist "$1"
    awk -F';' 'NR > 1 && $1 != "" { print $1 ";" $2 }' "$CIS_DIR/$1.csv"
}
