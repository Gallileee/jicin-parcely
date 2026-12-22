import { map, numberFormat, tileUrl, LAND_TYPES } from './app.js';

/* Filter form. The server filters the tiles, the count and the CSV by the same parameters. */
const PARAMS = ['druh', 'min_vymera', 'ochrana'];
const M2_PER_HA = 10000;
const FIRST_PARCEL_ZOOM = 10;

const form = document.getElementById('filter-form');
const { druh, vymera, ochrana } = form.elements;
const toggle = document.getElementById('filter-toggle');
const result = document.getElementById('filter-result');
const exportLink = document.getElementById('filter-export');

druh.append(...LAND_TYPES.map((type) => new Option(type.name, type.codes.join(','))));

let active = new URLSearchParams();
let summary = null;
let currentRequest = null;

/** Parameters of the filter in use; empty when nothing is filtered. */
export function filterParams() {
    return active;
}

/** Fills the form from a shared URL. Values the form does not know are dropped. */
export function restoreFilter(params) {
    druh.value = params.get('druh') ?? '';
    ochrana.value = params.get('ochrana') ?? '';
    vymera.value = params.has('min_vymera') ? String(Number(params.get('min_vymera')) / M2_PER_HA) : '';
    if (PARAMS.some((name) => params.has(name))) {
        applyFilter();
    }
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
    return params;
}

async function applyFilter() {
    if (!form.reportValidity()) {
        return;
    }
    const params = readForm();
    if (params.toString() === active.toString()) {
        return;
    }
    active = params;
    summary = null;
    currentRequest?.abort();
    exportLink.hidden = true;
    toggle.classList.toggle('active', active.size > 0);
    map.getSource('parcely').setTiles([tileUrl(active)]);
    document.dispatchEvent(new CustomEvent('filter:change'));

    if (active.size === 0) {
        result.textContent = '';
        return;
    }
    result.textContent = 'Počítám…';
    const request = new AbortController();
    currentRequest = request;
    try {
        const response = await fetch(`api/filter?${active}`, { signal: request.signal });
        if (!response.ok) {
            throw new Error();
        }
        summary = await response.json();
        exportLink.href = `api/filter.csv?${active}`;
        exportLink.hidden = summary.count === 0;
        showResult();
    } catch (error) {
        if (error.name !== 'AbortError') {
            result.textContent = 'Počet parcel se nepodařilo načíst. Zkuste obnovit stránku.';
        }
    }
}

/** The count is for the whole district; far zooms draw only bigger parcels, so say how many are on the map. */
function showResult() {
    if (summary === null) {
        return;
    }
    if (summary.count === 0) {
        result.textContent = 'V okrese nevyhovuje žádná parcela.'
            + (ochrana.value === 'mimo_zpf' ? ' Orná půda, zahrady, sady, vinice a louky mají v datech ochranu ZPF vždy.' : '');
        return;
    }

    const hectares = numberFormat.format(Math.round(summary.area_m2 / 100) / 100);
    const lines = [`V okrese vyhovuje parcel: ${numberFormat.format(summary.count)} (${hectares} ha).`];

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
    result.replaceChildren(...lines.map((text) => Object.assign(document.createElement('p'), { textContent: text })));
}

form.addEventListener('change', applyFilter);
form.addEventListener('submit', (event) => {
    event.preventDefault();
    applyFilter();
});
form.addEventListener('reset', () => setTimeout(applyFilter)); // the fields are cleared only after this event
map.on('zoomend', showResult);
