import { map, numberFormat, areasDiffer, mapAreaText, openParcel, closePanel } from './app.js';

/* Selection of several parcels. The server treats it as a filter by `id`, so the total and the exports are the same endpoints. */
const MAX_PARCELS = 100; // the server accepts no more
const M2_PER_HA = 10000;
const NO_FEATURES = { type: 'FeatureCollection', features: [] };

const box = document.getElementById('selection');
const message = document.getElementById('selection-message');
const retry = document.getElementById('selection-retry');
const toggle = document.getElementById('selection-toggle');
const list = document.getElementById('selection-list');
const actions = document.getElementById('selection-actions');

let ids = []; // in the order of choosing
let currentRequest = null;

/** Ids of the chosen parcels, for the shared URL. */
export function selectedIds() {
    return ids;
}

/** Sets the selection from a shared URL: ids separated by commas, or null for none. */
export function restoreSelection(text) {
    const restored = (text ?? '').split(',').filter((id) => /^\d{1,18}$/.test(id)).map(Number);
    changeSelection([...new Set(restored)].slice(0, MAX_PARCELS));
}

function toggleParcel(id) {
    if (ids.includes(id)) {
        changeSelection(ids.filter((other) => other !== id));
    } else if (ids.length < MAX_PARCELS) {
        changeSelection([...ids, id]);
    }
}

function changeSelection(newIds) {
    if (newIds.join() !== ids.join()) {
        ids = newIds;
        updateBox();
        document.dispatchEvent(new CustomEvent('selection:change'));
        loadSelection();
    }
}

async function loadSelection() {
    currentRequest?.abort();
    retry.hidden = true;
    updateDetailButton();
    if (ids.length === 0) {
        showParcels(NO_FEATURES);
        message.textContent = 'Klikněte do mapy na parcely, které chcete sečíst.';
        return;
    }

    const request = new AbortController();
    currentRequest = request;
    message.textContent = 'Počítám…';
    try {
        const [summary, parcels] = await Promise.all(['filter', 'filter.geojson'].map(async (path) => {
            const response = await fetch(`api/${path}?id=${ids}`, { signal: request.signal });
            if (!response.ok) {
                throw new Error();
            }
            return response.json();
        }));
        showParcels(parcels);
        showSummary(summary, parcels.features);
    } catch (error) {
        if (error.name !== 'AbortError') {
            showParcels(NO_FEATURES); // an old list next to a new selection would lie
            message.textContent = 'Výběr se nepodařilo načíst.';
            retry.hidden = false;
        }
    }
}

function showSummary({ count, area_m2: area, blocks }, parcels) {
    const mapArea = parcels.reduce((sum, { properties }) => sum + properties.vymera_z_hranic_m2, 0);
    const hectares = numberFormat.format(Math.round(area / 100) / 100);
    const total = document.createElement('strong');
    total.textContent = `${numberFormat.format(area)} m² (${hectares} ha)`;

    const lines = [`Počet parcel: ${count}`];
    if (areasDiffer(area, mapArea)) {
        lines.push(`Výměra z hranic: ${mapAreaText(area, mapArea)}.`);
    }
    if (count > 1) {
        lines.push(blocks === 1 ? 'Tvoří jeden souvislý celek.' : `Netvoří jeden celek, samostatných částí: ${blocks}.`);
    }
    if (count < ids.length) {
        lines.push(`Parcely, které v datech nejsou: ${ids.length - count}.`);
    }
    if (ids.length === MAX_PARCELS) {
        lines.push(`Víc než ${MAX_PARCELS} parcel najednou vybrat nejde.`);
    }
    message.replaceChildren(total, ...lines.map((text) => Object.assign(document.createElement('p'), { textContent: text })));
}

/** Draws the parcels on the map and lists them in the order of choosing. */
function showParcels(collection) {
    map.getSource('selection').setData(collection);
    actions.hidden = collection.features.length === 0;
    document.getElementById('selection-csv').href = `api/filter.csv?id=${ids}`;
    document.getElementById('selection-geojson').href = `api/filter.geojson?id=${ids}`;

    const parcels = collection.features.sort((a, b) => ids.indexOf(a.id) - ids.indexOf(b.id));
    list.replaceChildren(...parcels.map(({ id, properties }) => {
        const open = Object.assign(document.createElement('button'), { type: 'button', className: 'selection-open' });
        open.append(
            Object.assign(document.createElement('span'), { textContent: `${properties.cislo}, k. ú. ${properties.ku}` }),
            Object.assign(document.createElement('small'), {
                textContent: `${properties.druh}, ${numberFormat.format(properties.vymera_m2)} m²`,
            }),
        );
        open.addEventListener('click', () => openParcel(id, { fly: true }));

        const remove = Object.assign(document.createElement('button'), {
            type: 'button', className: 'selection-remove', textContent: '×', ariaLabel: `Odebrat parcelu ${properties.cislo}`,
        });
        remove.addEventListener('click', () => {
            toggleParcel(id);
            message.focus(); // this button is about to go
        });

        const row = document.createElement('li');
        row.append(open, remove);
        return row;
    }));
}

/* Switch on the map: a click then chooses parcels instead of opening their detail. */
const modeButton = Object.assign(document.createElement('button'), {
    type: 'button', className: 'selection-mode', textContent: 'Vybírat parcely', ariaPressed: 'false',
});

function setMode(on) {
    modeButton.ariaPressed = String(on);
    updateBox();
    if (on) {
        closePanel();
    }
}

function isChoosing() {
    return modeButton.ariaPressed === 'true';
}

/** The box is shown while choosing and as long as anything is chosen. */
function updateBox() {
    box.hidden = !isChoosing() && ids.length === 0;
    if (box.hidden) {
        expandBox(false); // or the detail would stay closed with no button to open it
    }
}

/** On a phone only one of the two is open: the selection, or the detail above it. Elsewhere this changes nothing. */
function expandBox(on) {
    box.classList.toggle('expanded', on);
    toggle.textContent = on ? 'Zpět na detail' : 'Zobrazit výběr';
}

toggle.addEventListener('click', () => expandBox(!box.classList.contains('expanded')));
document.addEventListener('parcel:open', () => expandBox(false));
document.addEventListener('parcel:close', () => expandBox(false));

modeButton.addEventListener('click', () => setMode(!isChoosing()));
map.addControl({
    onAdd() {
        const container = document.createElement('div');
        container.className = 'maplibregl-ctrl maplibregl-ctrl-group';
        container.append(modeButton);
        return container;
    },
    onRemove() {},
}, 'top-right');

map.on('click', 'parcel-fill', (event) => {
    const id = event.features[0]?.id;
    if (id === undefined) {
        return;
    }
    if (isChoosing()) {
        toggleParcel(id);
    } else {
        openParcel(id);
    }
});

/* Button in the parcel detail, for parcels found by the search and for work without a mouse. */
const detailButton = Object.assign(document.createElement('button'), { type: 'button', className: 'selection-add' });
let openedParcel = null;

function updateDetailButton() {
    const chosen = ids.includes(openedParcel);
    detailButton.disabled = !chosen && ids.length === MAX_PARCELS;
    detailButton.textContent = chosen ? 'Odebrat z výběru' : 'Přidat do výběru';
    if (detailButton.disabled) {
        detailButton.textContent = `Výběr je plný (${MAX_PARCELS} parcel)`;
    }
}

detailButton.addEventListener('click', () => toggleParcel(openedParcel));
document.addEventListener('parcel:open', (event) => {
    openedParcel = event.detail.id;
    updateDetailButton();
    document.querySelector('#panel-body .subtitle').after(detailButton); // near the top, so it needs no scrolling
});

document.getElementById('selection-clear').addEventListener('click', () => {
    changeSelection([]);
    setMode(false);
    modeButton.focus();
});
retry.addEventListener('click', loadSelection);
