import { map, styleReady, openParcel, closePanel, LAND_TYPES } from './app.js';
import { filterParams, restoreFilter } from './filter.js';
import { restoreSelection, selectedIds } from './selection.js';

/* Legend and base-map switch (OpenStreetMap / ČÚZK orthophoto), drawn as one map control. */
class LegendControl {
    onAdd() {
        const container = document.createElement('div');
        container.className = 'maplibregl-ctrl legend';

        const items = LAND_TYPES.map((type) => {
            const row = document.createElement('li');
            const swatch = document.createElement('span');
            swatch.className = 'swatch';
            swatch.style.background = type.color;
            row.append(swatch, document.createTextNode(type.name));
            return row;
        });
        const list = document.createElement('ul');
        list.append(...items);

        const heading = document.createElement('strong');
        heading.textContent = 'Druh pozemku';

        const baseMaps = document.createElement('div');
        baseMaps.className = 'basemaps';
        for (const [value, label] of [['osm', 'Mapa'], ['ortofoto', 'Ortofoto']]) {
            const option = document.createElement('label');
            const radio = Object.assign(document.createElement('input'), {
                type: 'radio', name: 'basemap', value, checked: value === 'osm',
            });
            radio.addEventListener('change', () => {
                map.setLayoutProperty('osm', 'visibility', value === 'osm' ? 'visible' : 'none');
                map.setLayoutProperty('ortofoto', 'visibility', value === 'ortofoto' ? 'visible' : 'none');
            });
            option.append(radio, document.createTextNode(` ${label}`));
            baseMaps.append(option);
        }

        container.append(heading, list, baseMaps);
        return container;
    }

    onRemove() {}
}

map.addControl(new LegendControl(), 'bottom-right');

/* Shareable URL: #map=<zoom>/<lat>/<lon>&parcel=<id>&druh=<codes>&min_vymera=<m²>&ochrana=<type>&obec=<code> (or ku=<code>)&vyber=<ids> */
let selectedParcel = null;

function writeHash() {
    const center = map.getCenter();
    const params = new URLSearchParams({
        map: `${map.getZoom().toFixed(2)}/${center.lat.toFixed(5)}/${center.lng.toFixed(5)}`,
    });
    if (selectedParcel !== null) {
        params.set('parcel', String(selectedParcel));
    }
    for (const [name, value] of filterParams()) {
        params.set(name, value);
    }
    if (selectedIds().length > 0) {
        params.set('vyber', selectedIds().join(','));
    }
    history.replaceState(null, '', `#${params.toString().replace(/%2F/g, '/').replace(/%2C/g, ',')}`);
}

async function readHash() {
    const params = new URLSearchParams(location.hash.slice(1));
    // A restored area moves the map to itself; the view or the parcel from the URL, set below, wins over that.
    await restoreFilter(params);
    const [zoom, lat, lon] = (params.get('map') ?? '').split('/').map(Number);
    if ([zoom, lat, lon].every(Number.isFinite)) {
        map.jumpTo({ zoom, center: [lon, lat] });
    }
    restoreSelection(params.get('vyber'));
    const parcel = params.get('parcel');
    if (parcel && /^\d+$/.test(parcel)) {
        openParcel(parcel, { fly: !params.has('map') });
    } else if (!document.getElementById('panel').hidden) {
        closePanel();
    }
}

document.addEventListener('parcel:open', (event) => { selectedParcel = event.detail.id; writeHash(); });
document.addEventListener('parcel:close', () => { selectedParcel = null; writeHash(); });
document.addEventListener('filter:change', writeHash);
document.addEventListener('selection:change', writeHash);
map.on('moveend', writeHash);

styleReady.then(readHash);
// A link pasted into the open page. writeHash() does not get here: replaceState() fires no hashchange.
window.addEventListener('hashchange', readHash);
