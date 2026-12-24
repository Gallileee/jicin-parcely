import { map, numberFormat, tileUrl, LAND_TYPES } from './app.js';
import { areasLoaded } from './search.js';

/* Filter form. The server filters the tiles, the count and the exports by the same parameters. */
const M2_PER_HA = 10000;
const FIRST_PARCEL_ZOOM = 10;

const form = document.getElementById('filter-form');
const { druh, vymera, ochrana, oblast } = form.elements;
const toggle = document.getElementById('filter-toggle');
const result = document.getElementById('filter-result');
const csvLink = document.getElementById('filter-csv');
const geoJsonLink = document.getElementById('filter-geojson');
const areaChoice = document.getElementById('filter-area-choice');

druh.append(...LAND_TYPES.map((type) => new Option(type.name, type.codes.join(','))));

/* The label tells apart a municipality and a cadastral area of the same name, e.g. Jičín. */
let areas = [];
const areasReady = areasLoaded.then((loaded) => {
    areas = loaded.map((area) => ({
        ...area,
        label: area.typ === 'obec' ? `${area.nazev} (obec)` : `${area.nazev} (k. ú., obec ${area.obec})`,
    }));
    document.getElementById('filter-area-list').append(...areas.map((area) => new Option('', area.label)));
    oblast.disabled = false;
});

let active = new URLSearchParams();
let settled = true; // false while the form holds something that cannot be used, so it differs from `active`
let summary = null;
let status = ''; // shown instead of the summary
let currentRequest = null;

/** Parameters of the filter in use; empty when nothing is filtered. */
export function filterParams() {
    return active;
}

/** Lower case without diacritics, so "jicin" finds Jičín (the server does the same for the search). */
function fold(text) {
    return text.trim().normalize('NFD').replace(/\p{Mn}/gu, '').toLowerCase();
}

/** Areas with the typed name; a whole label, as offered by the list, always means just one. */
function findAreas(text) {
    const typed = fold(text);
    const exact = areas.filter((area) => fold(area.label) === typed);
    return exact.length > 0 ? exact : areas.filter((area) => fold(area.nazev) === typed);
}

/** Checks the area field. An unknown name, or a name of more areas, has to be settled before filtering. */
function settleArea() {
    areaChoice.replaceChildren();
    if (oblast.value.trim() === '') {
        return true;
    }
    const found = findAreas(oblast.value);
    if (found.length === 1) {
        oblast.value = found[0].label;
        return true;
    }

    const message = document.createElement('p');
    message.textContent = 'V okrese není obec ani katastrální území tohoto názvu.';
    if (areas.length === 0) {
        message.textContent = 'Seznam obcí se nepodařilo načíst. Zkuste obnovit stránku.';
    } else if (found.length > 1) {
        message.textContent = 'Název má víc oblastí, vyberte jednu:';
    }
    areaChoice.append(message, ...found.map((area) => {
        const button = Object.assign(document.createElement('button'), { type: 'button', textContent: area.label });
        button.addEventListener('click', () => {
            oblast.value = area.label;
            applyFilter();
            druh.focus(); // this button is gone now, so continue with the next field
        });
        return button;
    }));
    toggle.parentElement.open = true; // a shared URL can bring here a closed panel
    return false;
}

/** Fills the form from a shared URL; what the URL does not have is cleared. Values the form does not know are dropped; an unknown area is reported. */
export async function restoreFilter(params) {
    const areaCode = params.get('obec') ?? params.get('ku') ?? '';
    if (areaCode) {
        await areasReady;
    }
    oblast.value = areas.find((area) => params.get(area.typ) === String(area.kod))?.label ?? areaCode;
    druh.value = params.get('druh') ?? '';
    ochrana.value = params.get('ochrana') ?? '';
    vymera.value = params.has('min_vymera') ? String(Number(params.get('min_vymera')) / M2_PER_HA) : '';
    applyFilter();
}

function readForm() {
    const params = new URLSearchParams();
    if (druh.value) {
        params.set('druh', druh.value);
    }
    if (vymera.valueAsNumber > 0) {
        params.set('min_vymera', String(Math.round(vymera.valueAsNumber * M2_PER_HA)));
    }
    if (ochrana.value) {
        params.set('ochrana', ochrana.value);
    }
    const [area] = findAreas(oblast.value);
    if (area) {
        params.set(area.typ, String(area.kod));
    }
    return params;
}

/**
 * Switches the map to the tiles of the filter in use by replacing their source. Its setTiles() is not enough:
 * tiles still on their way would come from the previous filter and stay on the map.
 */
function updateTiles() {
    const style = map.getStyle();
    style.sources.parcely.tiles = [tileUrl(active)];
    map.setStyle(style); // MapLibre compares the styles and changes only this source and its layers
}

async function applyFilter() {
    settled = settleArea() && form.reportValidity();
    const params = readForm();
    if (!settled || params.toString() === active.toString()) {
        showResult();
        return;
    }
    const [area] = findAreas(oblast.value);
    if (area && active.get(area.typ) !== String(area.kod)) {
        map.fitBounds(area.bounds, { padding: 40 });
    }
    active = params;
    summary = null;
    status = active.size > 0 ? 'Počítám…' : '';
    showResult();
    currentRequest?.abort();
    toggle.classList.toggle('active', active.size > 0);
    updateTiles();
    document.dispatchEvent(new CustomEvent('filter:change'));

    if (active.size === 0) {
        return;
    }
    const request = new AbortController();
    currentRequest = request;
    try {
        const response = await fetch(`api/filter?${active}`, { signal: request.signal });
        if (!response.ok) {
            throw new Error();
        }
        summary = await response.json();
        csvLink.href = `api/filter.csv?${active}`;
        geoJsonLink.href = `api/filter.geojson?${active}`;
        showResult();
    } catch (error) {
        if (error.name !== 'AbortError') {
            status = 'Počet parcel se nepodařilo načíst. Zkuste obnovit stránku.';
            showResult();
        }
    }
}

/** The count is for the whole district or the chosen area; far zooms draw only bigger parcels, so say how many are on the map. */
function showResult() {
    csvLink.hidden = !settled || summary === null || summary.count === 0;
    geoJsonLink.hidden = csvLink.hidden;
    if (!settled) {
        result.textContent = 'Zadání není dokončené, mapa ukazuje předchozí výběr.';
        return;
    }
    if (summary === null) {
        result.textContent = status;
        return;
    }
    const place = active.has('obec') || active.has('ku') ? 'Ve vybrané oblasti' : 'V okrese';
    if (summary.count === 0) {
        result.textContent = place + ' nevyhovuje žádná parcela.'
            + (ochrana.value === 'mimo_zpf' ? ' Orná půda, zahrady, sady, vinice a louky mají v datech ochranu ZPF vždy.' : '');
        return;
    }

    const hectares = numberFormat.format(Math.round(summary.area_m2 / 100) / 100);
    const lines = [`${place} vyhovuje parcel: ${numberFormat.format(summary.count)} (${hectares} ha).`];

    const zoom = Math.floor(map.getZoom());
    const drawn = summary.drawnAtZoom[zoom] ?? summary.count;
    if (zoom < FIRST_PARCEL_ZOOM) {
        lines.push('Na mapě se ukážou po přiblížení.');
    } else if (drawn < summary.count) {
        lines.push(`Mapa jich v tomto přiblížení kreslí ${numberFormat.format(drawn)}, menší se ukážou po přiblížení.`);
    }
    if (summary.count > summary.exportLimit) {
        lines.push(`CSV bude obsahovat jen ${numberFormat.format(summary.exportLimit)} největších.`);
    }
    if (summary.count > summary.geoJsonLimit) {
        lines.push(`GeoJSON bude obsahovat jen ${numberFormat.format(summary.geoJsonLimit)} největších.`);
    }
    result.replaceChildren(...lines.map((text) => Object.assign(document.createElement('p'), { textContent: text })));
}

form.addEventListener('change', applyFilter);
form.addEventListener('submit', (event) => {
    event.preventDefault();
    applyFilter();
});
form.addEventListener('reset', () => setTimeout(applyFilter)); // the fields are cleared only after this event
map.on('zoomend', showResult);
