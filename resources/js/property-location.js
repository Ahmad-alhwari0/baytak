// Photon supplies place names. Baytak's active catalog remains authoritative for location IDs.
const normalize = value => String(value || '').normalize('NFKD').toLowerCase()
    .replace(/[\u064b-\u065f\u0670]/g, '').replace(/[أإآ]/g, 'ا')
    .replace(/(?:\bgovernorate\b|\bprovince\b|محافظة)/g, '').trim()
    .replace(/^(?:al|az|as|ad|ar|at)[\s-]+/, '').replace(/^ال/, '')
    .replace(/[^\p{L}\p{N}]/gu, '');

export function catalogLocation(places, locations) {
    const names = keys => new Set(places.flatMap(place => keys.map(key => normalize(place[key]))).filter(Boolean));
    const governors = names(['state', 'region', 'state_district']);
    const fallbackGovernors = names(['county', 'city', 'town', 'name']);
    const districts = names(['district', 'suburb', 'neighbourhood', 'locality', 'city', 'town', 'village', 'municipality', 'name']);
    const matches = (row, set) => [row.name_ar, row.name_en, row.slug].some(name => normalize(name) && set.has(normalize(name)));
    const governorates = locations.filter(row => row.type === 'governorate');
    const preferred = governorates.filter(row => matches(row, governors));
    const parents = preferred.length ? preferred : governorates.filter(row => matches(row, fallbackGovernors));
    const children = locations.filter(row => row.type === 'area' && matches(row, districts) &&
        (parents.length === 0 || parents.some(parent => String(parent.id) === String(row.parent_id))));
    if (children.length === 1) return children[0];
    return parents.length === 1 ? parents[0] : null;
}

export function jordanPlaces(payload) {
    return (Array.isArray(payload?.features) ? payload.features : []).filter(feature => {
        const [lon, lat] = feature.geometry?.coordinates || [];
        return feature.properties?.countrycode?.toUpperCase() === 'JO' && Number.isFinite(lat) && Number.isFinite(lon) &&
            lat >= 29 && lat <= 33.5 && lon >= 34.5 && lon <= 39.5;
    });
}

export function areaText(place = {}) {
    return place.neighbourhood || place.suburb || place.district || place.locality || place.city || place.town || place.village ||
        (['district', 'locality', 'city', 'town', 'village', 'neighbourhood'].includes(place.type) ? place.name || '' : '');
}

export function addressText(place = {}) {
    const street = [place.street || (place.type === 'street' ? place.name : ''), place.housenumber].filter(Boolean).join(' ');
    return [...new Set([street, areaText(place), place.city || place.town || place.village, place.state || place.region].filter(Boolean))].join(', ').slice(0, 500);
}

async function photon(params, signal) {
    const url = new URL('/api/v1/places', window.location.origin);
    // The fixed Laravel endpoint forwards the lookup; no browser cross-origin request.
    Object.entries(params).forEach(([name, value]) => url.searchParams.set(name, value));
    const response = await fetch(url, { signal, headers: { Accept: 'application/json' } });
    if (!response.ok) throw new Error('Geocoding unavailable');
    return jordanPlaces((await response.json()).data);
}

// Separate visible fields, one existing location_id. An unregistered district is kept in the address.
export function bindOwnerLocationFields(form, locations, language) {
    const governorate = form.querySelector('[data-governorate]');
    const area = form.querySelector('[data-area-name]');
    const options = form.querySelector('[data-area-options]');
    const location = form.elements.location_id;
    const address = form.elements.address_details;
    const name = record => record?.[`name_${language}`] || record?.name_en || record?.name_ar || '';
    const byId = id => locations.find(row => String(row.id) === String(id));
    const children = () => locations.filter(row => row.type === 'area' && String(row.parent_id) === governorate.value);
    function updateOptions() {
        options.replaceChildren(...children().map(row => {
            const option = document.createElement('option'); option.value = name(row); return option;
        }));
    }
    function sync() {
        const matched = children().find(row => [row.name_en, row.name_ar, row.slug].some(value => normalize(value) === normalize(area.value) && normalize(value)));
        location.value = matched?.id || governorate.value;
    }
    for (const row of locations.filter(row => row.type === 'governorate')) {
        const option = document.createElement('option'); option.value = row.id; option.textContent = name(row); governorate.append(option);
    }
    governorate.addEventListener('change', () => { area.value = ''; updateOptions(); sync(); });
    area.addEventListener('input', sync);
    return {
        apply(matched, place) {
            governorate.value = matched ? String(matched.type === 'area' ? matched.parent_id : matched.id) : '';
            updateOptions();
            const detected = areaText(place);
            area.value = matched?.type === 'area' ? name(matched) : detected;
            if (matched?.type === 'governorate' && [matched.name_ar, matched.name_en, matched.slug].some(value => normalize(value) === normalize(detected))) area.value = '';
            sync();
        },
        restore() {
            const row = byId(location.value);
            governorate.value = row ? String(row.type === 'area' ? row.parent_id : row.id) : '';
            updateOptions();
            area.value = row?.type === 'area' ? name(row) : (address.value.includes('\n') ? address.value.split('\n')[0] : '');
            if (row?.type !== 'area' && address.value.includes('\n')) address.value = address.value.split('\n').slice(1).join('\n');
            if (row?.type === 'area' && normalize(address.value.split('\n')[0]) === normalize(name(row)) && address.value.includes('\n')) address.value = address.value.split('\n').slice(1).join('\n');
            sync();
        },
        address() {
            sync();
            const district = area.value.trim();
            const details = address.value.trim();
            // Preserve the detected district in the existing address even if the admin has not cataloged it.
            if (byId(location.value)?.type === 'area' || !district) return details;
            return [district, details].filter(Boolean).join('\n').slice(0, 500);
        },
    };
}

export function bindPropertyLocation(form, locations, language, picker, options = {}) {
    const panel = options.panel || form.querySelector('[data-location-search]');
    const search = panel.querySelector('[data-place-query]');
    const button = panel.querySelector('[data-place-find]');
    const results = panel.querySelector('[data-place-results]');
    const status = panel.querySelector('[data-place-status]');
    const { latitude, longitude, location_id: location, address_details: address } = form.elements;
    let request;
    let revision = 0;
    function cancel() {
        revision++;
        request?.abort();
        request = null;
        results.replaceChildren();
        status.textContent = '';
    }
    function begin() {
        cancel();
        request = new AbortController();
        return { controller: request, version: revision };
    }
    function editable() { return !latitude.matches(':disabled') && !longitude.matches(':disabled'); }
    function applyPlace(place) {
        const matched = catalogLocation([place], locations);
        const details = addressText(place);
        if (options.locationFields) options.locationFields.apply(matched, place);
        else if (location) location.value = matched ? String(matched.id) : '';
        if (address) address.value = details;
        status.textContent = matched && details ? panel.dataset.filled : panel.dataset.partial;
    }
    async function autofill(lat, lon, selectedPlace = null) {
        if (!editable() || !address) return;
        const { controller, version } = begin();
        // A forward-search selection already contains its own address. Do not replace it with a nearby unrelated result.
        if (selectedPlace) { applyPlace(selectedPlace); return; }
        // A newly selected map point must not keep a previous point's address.
        options.locationFields?.apply(null, {});
        address.value = '';
        const timer = setTimeout(() => controller.abort(), 12000);
        status.textContent = panel.dataset.loading;
        try {
            const replies = await photon({ lat, lon, lang: language }, controller.signal);
            if (version !== revision || !editable() || Number(latitude.value) !== Number(lat) || Number(longitude.value) !== Number(lon)) return;
            if (replies.length) applyPlace(replies[0].properties);
            else status.textContent = panel.dataset.partial;
        } catch {
            if (version === revision) status.textContent = panel.dataset.partial;
        } finally { clearTimeout(timer); }
    }
    function selectPoint(lat, lon, place = null) {
        if (!editable()) return;
        latitude.value = lat.toFixed(7);
        longitude.value = lon.toFixed(7);
        picker.sync(false);
        picker.open();
        picker.focus();
        if (address) autofill(Number(latitude.value), Number(longitude.value), place);
        else {
            cancel();
            status.textContent = panel.dataset.selected;
            options.onSelect?.(place);
        }
    }
    // Fall back to an actual saved catalog point, never an invented city center.
    function localMatches(q) {
        const term = normalize(q);
        if (!term) return [];
        return locations.filter(row => [row.name_ar, row.name_en, row.slug].some(name => normalize(name) && normalize(name).includes(term)))
            .filter(row => row.latitude != null && row.longitude != null && Number.isFinite(Number(row.latitude)) && Number.isFinite(Number(row.longitude)))
            .map(row => ({ geometry: { coordinates: [Number(row.longitude), Number(row.latitude)] }, properties: {
                countrycode: 'JO', name: row[`name_${language}`],
                state: locations.find(parent => parent.id === row.parent_id)?.[`name_${language}`] || row[`name_${language}`],
                ...(row.type === 'area' ? { district: row[`name_${language}`] } : {}),
            } }));
    }
    function showChoices(features) {
        status.textContent = features.length ? panel.dataset.choose : panel.dataset.empty;
        if (features.length === 1) {
            const [lon, lat] = features[0].geometry.coordinates;
            selectPoint(lat, lon, features[0].properties);
            return;
        }
        for (const feature of features) {
            const place = feature.properties;
            const choice = document.createElement('button');
            choice.type = 'button'; choice.className = 'list-group-item list-group-item-action text-start';
            choice.textContent = [...new Set([place.name, addressText(place)].filter(Boolean))].join(' — ');
            choice.addEventListener('click', () => {
                const [lon, lat] = feature.geometry.coordinates;
                selectPoint(lat, lon, place);
            });
            results.append(choice);
        }
    }
    button.addEventListener('click', async () => {
        const q = search.value.trim();
        if (q.length < 3) { status.textContent = panel.dataset.minimum; return; }
        const { controller, version } = begin();
        button.disabled = true;
        status.textContent = panel.dataset.searching;
        const timer = setTimeout(() => controller.abort(), 12000);
        try {
            let features = await photon({ q, lang: language }, controller.signal);
            if (version !== revision) return;
            if (!features.length) {
                const match = catalogLocation([{ name: q }], locations);
                if (language === 'ar' && match?.name_en && match.name_en !== q) {
                    features = await photon({ q: match.name_en, lang: 'en' }, controller.signal);
                }
                if (version !== revision) return;
                if (!features.length) features = jordanPlaces({ features: localMatches(q) });
            }
            showChoices(features);
        } catch {
            if (version !== revision) return;
            const fallback = jordanPlaces({ features: localMatches(q) });
            if (fallback.length) showChoices(fallback);
            else status.textContent = panel.dataset.searchError;
        } finally { clearTimeout(timer); button.disabled = false; }
    });
    search.addEventListener('input', cancel);
    search.addEventListener('keydown', event => { if (event.key === 'Enter') { event.preventDefault(); button.click(); } });
    for (const field of [latitude, longitude, location, address, form.querySelector('[data-governorate]'), form.querySelector('[data-area-name]')].filter(Boolean)) field.addEventListener('input', cancel);
    form.addEventListener('submit', cancel);
    return { autofill, cancel };
}
