/* global maplibregl */

const DISTRICT_BOUNDS = [[15.104, 50.275], [15.742, 50.547]];
// Panning stops a little beyond the district, where there is no data to load.
const MAX_BOUNDS = [[14.75, 50.1], [16.1, 50.72]];
const GLYPHS = 'https://tiles.openfreemap.org/fonts/{fontstack}/{range}.pbf';

// The tile version changes with every import, so browsers never reuse tiles cached from older data.
const meta = await fetch('api/meta')
    .then((response) => (response.ok ? response.json() : Promise.reject(response.status)))
    .catch(() => ({ dataDate: null, tileVersion: String(Date.now()) }));
const dataDate = meta.dataDate ? new Date(meta.dataDate).toLocaleDateString('cs-CZ') : null;

/** Tile URL for the map source. Filtered tiles are cut on request, the others come from the cache. */
export function tileUrl(filter = new URLSearchParams()) {
    const base = location.origin + location.pathname.replace(/[^/]*$/, '');
    const params = new URLSearchParams(filter);
    params.set('v', meta.tileVersion);
    return `${base}tiles/${filter.size > 0 ? 'filtered/' : ''}{z}/{x}/{y}.pbf?${params}`;
}

/** Land types (druh pozemku, code list SC_D_POZEMKU) and their colors; same order in the legend. */
export const LAND_TYPES = [
    { codes: [2], name: 'orná půda', color: '#e9c46a' },
    { codes: [7, 8], name: 'trvalý travní porost', color: '#a7c957' },
    { codes: [3, 4, 5, 6], name: 'zahrada, sad, vinice, chmelnice', color: '#f4a261' },
    { codes: [10], name: 'lesní pozemek', color: '#2d6a4f' },
    { codes: [11], name: 'vodní plocha', color: '#4895ef' },
    { codes: [13], name: 'zastavěná plocha a nádvoří', color: '#c1121f' },
    { codes: [14], name: 'ostatní plocha', color: '#adb5bd' },
];
const landTypeColor = ['match', ['get', 'druh'], ...LAND_TYPES.flatMap((t) => [t.codes, t.color]), '#999999'];

const map = new maplibregl.Map({
    container: 'map',
    bounds: DISTRICT_BOUNDS,
    maxBounds: MAX_BOUNDS,
    fitBoundsOptions: { padding: 20 },
    maxZoom: 20,
    hash: false,
    style: {
        version: 8,
        glyphs: GLYPHS,
        sources: {
            osm: {
                type: 'raster',
                tiles: ['https://tile.openstreetmap.org/{z}/{x}/{y}.png'],
                tileSize: 256,
                maxzoom: 19,
                attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            },
            parcely: {
                type: 'vector',
                tiles: [tileUrl()],
                minzoom: 8,
                // z15 tiles already carry every parcel in full detail; deeper zooms reuse them.
                maxzoom: 15,
                attribution: `Data © <a href="https://cuzk.gov.cz">ČÚZK</a> (RÚIAN${dataDate ? `, stav k ${dataDate}` : ''})`,
            },
            ortofoto: {
                type: 'raster',
                tiles: ['https://ags.cuzk.gov.cz/arcgis1/rest/services/ORTOFOTO_WM/MapServer/tile/{z}/{y}/{x}'],
                tileSize: 256,
                maxzoom: 20,
                attribution: 'Ortofoto © <a href="https://cuzk.gov.cz">ČÚZK</a>',
            },
            selected: { type: 'geojson', data: { type: 'FeatureCollection', features: [] } },
            selection: { type: 'geojson', data: { type: 'FeatureCollection', features: [] } },
        },
        layers: [
            { id: 'osm', type: 'raster', source: 'osm' },
            { id: 'ortofoto', type: 'raster', source: 'ortofoto', layout: { visibility: 'none' } },
            {
                id: 'parcel-fill',
                type: 'fill',
                source: 'parcely',
                'source-layer': 'parcels',
                paint: { 'fill-color': landTypeColor, 'fill-opacity': ['interpolate', ['linear'], ['zoom'], 10, 0.55, 16, 0.3] },
            },
            {
                id: 'parcel-outline',
                type: 'line',
                source: 'parcely',
                'source-layer': 'parcels',
                minzoom: 13,
                paint: { 'line-color': '#5a4632', 'line-width': ['interpolate', ['linear'], ['zoom'], 13, 0.3, 18, 1.2] },
            },
            {
                id: 'cadastral-area-line',
                type: 'line',
                source: 'parcely',
                'source-layer': 'cadastral_areas',
                paint: { 'line-color': '#3b3f8f', 'line-width': ['interpolate', ['linear'], ['zoom'], 8, 0.6, 14, 2], 'line-dasharray': [3, 2] },
            },
            {
                id: 'municipality-line',
                type: 'line',
                source: 'parcely',
                'source-layer': 'municipalities',
                maxzoom: 13,
                paint: { 'line-color': '#1d2433', 'line-width': 1.2 },
            },
            {
                id: 'selection-fill',
                type: 'fill',
                source: 'selection',
                paint: { 'fill-color': '#0057b8', 'fill-opacity': 0.35 },
            },
            {
                id: 'selection-line',
                type: 'line',
                source: 'selection',
                paint: { 'line-color': '#0057b8', 'line-width': 3 },
            },
            {
                id: 'selected-fill',
                type: 'fill',
                source: 'selected',
                paint: { 'fill-color': '#d1343e', 'fill-opacity': 0.25 },
            },
            {
                id: 'selected-line',
                type: 'line',
                source: 'selected',
                paint: { 'line-color': '#d1343e', 'line-width': 3 },
            },
            {
                id: 'parcel-label',
                type: 'symbol',
                source: 'parcely',
                'source-layer': 'parcels',
                minzoom: 17,
                layout: { 'text-field': ['get', 'label'], 'text-font': ['Noto Sans Bold'], 'text-size': 12 },
                paint: { 'text-color': '#1d2433', 'text-halo-color': '#fff', 'text-halo-width': 1.5 },
            },
            {
                id: 'cadastral-area-label',
                type: 'symbol',
                source: 'parcely',
                'source-layer': 'cadastral_labels',
                minzoom: 9,
                maxzoom: 15,
                layout: {
                    'text-field': ['get', 'nazev'],
                    'text-font': ['Noto Sans Bold'],
                    'text-size': ['interpolate', ['linear'], ['zoom'], 10, 11, 14, 15],
                },
                paint: { 'text-color': '#3b3f8f', 'text-halo-color': '#fff', 'text-halo-width': 1.5 },
            },
        ],
    },
});

/** Sources and layers exist from now on. The `load` event would also wait for the base map, which can be slow. */
export const styleReady = new Promise((resolve) => { map.once('style.load', resolve); });

map.addControl(new maplibregl.NavigationControl({ visualizePitch: false }), 'top-right');
map.addControl(new maplibregl.ScaleControl({ unit: 'metric' }), 'bottom-left');

const panel = document.getElementById('panel');
const panelBody = document.getElementById('panel-body');
let currentRequest = null;

/** Escapes text for safe insertion into HTML. */
function esc(value) {
    return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
}

export const numberFormat = new Intl.NumberFormat('cs-CZ');

/** The official area and the one the boundaries enclose are rarely equal; only a difference over 5 % (and 5 m²) is worth a warning. */
export function areasDiffer(official, fromMap) {
    return Math.abs(fromMap - official) > Math.max(5, official * 0.05);
}

/** Area enclosed by the boundaries, compared with the official one when they differ. Under 1 m² it has decimals. */
export function mapAreaText(official, fromMap) {
    const area = fromMap < 1 ? '< 1 m²' : `${numberFormat.format(Math.round(fromMap))} m²`;
    if (!areasDiffer(official, fromMap)) {
        return area;
    }
    const difference = numberFormat.format(Math.round(Math.abs(fromMap - official)));
    return `${area}, o ${difference} m² ${fromMap > official ? 'víc' : 'méně'} než zapsaná`;
}

function renderParcel(p) {
    const rows = [
        ['Katastrální území', `${p.cadastralArea.nazev} (${p.cadastralArea.kod})`],
        ['Obec', p.municipality.nazev],
        ['Výměra', `${numberFormat.format(p.area_m2)} m²`],
        ['Výměra z hranic', mapAreaText(p.area_m2, p.map_area_m2)],
        ['Druh pozemku', p.landType.nazev],
        ['Způsob využití', p.landUse ? p.landUse.nazev : '—'],
    ];
    const protections = p.protections.length
        ? `<h3>Způsob ochrany</h3><ul>${p.protections.map((o) => `<li>${esc(o.nazev)}</li>`).join('')}</ul>`
        : '';
    const buildings = p.buildings.length
        ? `<h3>Stavba na parcele</h3><ul>${p.buildings.map((b) => `<li>${esc(b.label)}${b.use ? `, ${esc(b.use)}` : ''}${b.floors ? `, ${esc(b.floors)} podl.` : ''}</li>`).join('')}</ul>`
        : '';

    return `
        <h2>Parcela ${esc(p.number)}</h2>
        <p class="subtitle">k. ú. ${esc(p.cadastralArea.nazev)}</p>
        <dl>${rows.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('')}</dl>
        ${protections}
        ${buildings}
        <a class="cadastre-link" href="${esc(p.cadastreUrl)}" target="_blank" rel="noopener">Otevřít v Nahlížení do KN ↗</a>
    `;
}

export async function openParcel(id, { fly = false } = {}) {
    currentRequest?.abort();
    const request = new AbortController();
    currentRequest = request;

    panel.hidden = false;
    panelBody.innerHTML = '<p class="subtitle">Načítám…</p>';
    map.getSource('selected').setData({ type: 'FeatureCollection', features: [] });

    try {
        const response = await fetch(`api/parcels/${encodeURIComponent(id)}`, { signal: request.signal });
        if (!response.ok) {
            throw new Error(response.status === 404 ? 'Parcela nebyla nalezena.' : 'Údaje se nepodařilo načíst.');
        }
        const parcel = await response.json();

        panelBody.innerHTML = renderParcel(parcel);
        map.getSource('selected').setData({ type: 'Feature', geometry: parcel.geometry, properties: {} });
        if (fly) {
            map.fitBounds(boundsOf(parcel.geometry), { padding: 80, maxZoom: 18 });
        }
        document.dispatchEvent(new CustomEvent('parcel:open', { detail: parcel }));
    } catch (error) {
        if (error.name !== 'AbortError') {
            panelBody.innerHTML = `<p class="error">${esc(error.message)}</p>`;
        }
    }
}

export function closePanel() {
    currentRequest?.abort();
    panel.hidden = true;
    map.getSource('selected')?.setData({ type: 'FeatureCollection', features: [] });
    document.dispatchEvent(new CustomEvent('parcel:close'));
}

function boundsOf(geometry) {
    const bounds = new maplibregl.LngLatBounds();
    for (const polygon of geometry.coordinates) {
        for (const [lon, lat] of polygon[0]) {
            bounds.extend([lon, lat]);
        }
    }
    return bounds;
}

map.on('mouseenter', 'parcel-fill', () => { map.getCanvas().style.cursor = 'pointer'; });
map.on('mouseleave', 'parcel-fill', () => { map.getCanvas().style.cursor = ''; });

document.getElementById('panel-close').addEventListener('click', closePanel);
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && !panel.hidden) {
        closePanel();
    }
});

export { map };
