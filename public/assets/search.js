import { numberFormat, openParcel } from './app.js';

const slot = document.getElementById('search-slot');
slot.innerHTML = `
    <form class="search" id="search-form" autocomplete="off">
        <input id="search-ku" list="search-ku-list" placeholder="Katastrální území" aria-label="Katastrální území" required>
        <datalist id="search-ku-list"></datalist>
        <input id="search-number" placeholder="Číslo, např. 1854/42 nebo st. 12" aria-label="Číslo parcely" required>
        <button type="submit">Najít</button>
        <div class="search-results" id="search-results" hidden></div>
    </form>
`;

const form = document.getElementById('search-form');
const kuInput = document.getElementById('search-ku');
const numberInput = document.getElementById('search-number');
const results = document.getElementById('search-results');

/** Municipalities and cadastral areas of the district; the filter uses them too. Empty when loading fails. */
export const areasLoaded = fetch('api/areas')
    .then((response) => (response.ok ? response.json() : Promise.reject(response.status)))
    .catch(() => []); // search still works with typed names

areasLoaded.then((areas) => {
    const list = document.getElementById('search-ku-list');
    for (const area of areas.filter(({ typ }) => typ === 'ku')) {
        const option = document.createElement('option');
        option.value = area.nazev;
        option.label = area.obec !== area.nazev ? `obec ${area.obec}` : '';
        list.append(option);
    }
});

function showMessage(text) {
    results.replaceChildren(Object.assign(document.createElement('p'), { textContent: text }));
    results.hidden = false;
}

let lastSearch = new AbortController();

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    lastSearch.abort(); // a slow answer must not replace the result of this search
    lastSearch = new AbortController();
    const { signal } = lastSearch;
    const params = new URLSearchParams({ ku: kuInput.value.trim(), cislo: numberInput.value.trim() });

    let found;
    try {
        const response = await fetch(`api/search?${params}`, { signal });
        if (response.status === 400) {
            showMessage('Zadejte katastrální území a číslo parcely, např. 1854/42 nebo st. 12.');
            return;
        }
        if (!response.ok) {
            throw new Error();
        }
        found = await response.json();
    } catch {
        if (signal.aborted) {
            return;
        }
        showMessage('Hledání se nepodařilo.');
        return;
    }

    const { total, parcels } = found;
    if (total === 0) {
        showMessage('Parcela nebyla nalezena.');
        return;
    }
    if (total === 1) {
        results.hidden = true;
        openParcel(parcels[0].id, { fly: true });
        return;
    }

    showMessage(`Nalezeno parcel: ${numberFormat.format(total)}${parcels.length < total
        ? `, seznam jich ukazuje prvních ${numberFormat.format(parcels.length)}. Zadejte i číslo za lomítkem.`
        : ''}`);
    results.append(...parcels.map((parcel) => {
        const button = Object.assign(document.createElement('button'), {
            type: 'button', textContent: `${parcel.number} – k. ú. ${parcel.cadastralArea.nazev}`,
        });
        button.append(Object.assign(document.createElement('small'), {
            textContent: `${parcel.landType}, ${numberFormat.format(parcel.area_m2)} m²`,
        }));
        button.addEventListener('click', () => {
            results.hidden = true;
            openParcel(parcel.id, { fly: true });
        });
        return button;
    }));
    results.scrollTop = 0; // a longer list before could be scrolled down
});

document.addEventListener('click', (event) => {
    if (!form.contains(event.target)) {
        results.hidden = true;
    }
});
