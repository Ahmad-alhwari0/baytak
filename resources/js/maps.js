// Use the same MapLibre/OpenFreeMap stack as Makan. Maps are loaded on demand.
const centerJordan = [36.1, 31.2];
const panels = new WeakMap();
let libraryPromise;

function mapLibrary() {
    if (!libraryPromise) {
        libraryPromise = Promise.all([
            import('maplibre-gl'),
            import('maplibre-gl/dist/maplibre-gl.css'),
            import('maplibre-gl/dist/maplibre-gl-worker.mjs?worker&url'),
        ]).then(([library, , { default: workerUrl }]) => {
            // MapLibre v6 uses ESM and requires an explicit worker URL with Vite.
            library.setWorkerUrl(workerUrl);
            return library;
        }).catch(error => {
            libraryPromise = null;
            throw error;
        });
    }
    return libraryPromise;
}

export function coordinates(record) {
    if (record?.latitude == null || record?.longitude == null ||
        String(record.latitude).trim() === '' || String(record.longitude).trim() === '') return null;
    const latitude = Number(record.latitude);
    const longitude = Number(record.longitude);
    return Number.isFinite(latitude) && Number.isFinite(longitude) &&
        Math.abs(latitude) <= 90 && Math.abs(longitude) <= 180 ? [longitude, latitude] : null;
}

function languageLabels(map) {
    const arabic = document.documentElement.lang === 'ar';
    const fields = arabic ? ['name:ar', 'name_ar', 'name'] : ['name:en', 'name_en', 'name:latin', 'name'];
    for (const layer of map.getStyle()?.layers || []) {
        const text = layer.layout?.['text-field'];
        if (layer.type === 'symbol' && text && JSON.stringify(text).includes('name')) {
            map.setLayoutProperty(layer.id, 'text-field', ['coalesce', ...fields.map(field => ['get', field]), '']);
        }
    }
}

function configureMap(panel, { pick = null, zoom = 11, center = () => centerJordan } = {}) {
    const canvas = panel.querySelector('[data-map-canvas]');
    const button = panel.querySelector('[data-map-open]');
    const status = panel.querySelector('[data-map-status]');
    let library, map, markers = [], points = [], disposed = false, pendingFocus = null;

    function draw(recenter = true) {
        if (!map) return;
        markers.forEach(marker => marker.remove());
        markers = points.map(point => {
            const marker = new library.Marker({ color: point.color || '#29483d' }).setLngLat(point.coordinates);
            if (point.label) {
                const caption = document.createElement(point.href ? 'a' : 'span');
                if (point.href) caption.href = point.href;
                caption.textContent = point.label;
                caption.dir = 'auto';
                marker.setPopup(new library.Popup().setDOMContent(caption));
            }
            return marker.addTo(map);
        });
        if (!recenter) return;
        if (!points.length) map.jumpTo({ center: center(), zoom: 7 });
        else if (points.length === 1) map.jumpTo({ center: points[0].coordinates, zoom });
        else {
            const bounds = new library.LngLatBounds();
            points.forEach(point => bounds.extend(point.coordinates));
            map.fitBounds(bounds, { padding: 40, maxZoom: zoom, duration: 0 });
        }
    }

    async function open() {
        if (map || disposed || button.disabled) return;
        button.disabled = true;
        status.textContent = panel.dataset.loading;
        try {
            library = await mapLibrary();
            if (disposed || !panel.isConnected || (!pick && !points.length)) return;
            canvas.hidden = false;
            map = new library.Map({
                container: canvas,
                style: 'https://tiles.openfreemap.org/styles/liberty',
                center: points[0]?.coordinates || center(), zoom: points.length ? zoom : 7,
                attributionControl: { compact: true },
                renderWorldCopies: false,
                locale: {
                    'NavigationControl.ZoomIn': panel.dataset.zoomIn,
                    'NavigationControl.ZoomOut': panel.dataset.zoomOut,
                },
            });
            const activeMap = map;
            map.addControl(new library.NavigationControl({ showCompass: false }));
            map.on('style.load', () => { if (map === activeMap && !disposed) languageLabels(activeMap); });
            map.on('load', () => { if (map === activeMap && !disposed) status.textContent = ''; });
            map.on('error', () => { if (map === activeMap && !disposed) status.textContent = panel.dataset.error; });
            if (pick) map.on('click', event => {
                if (map === activeMap && !disposed && !event.originalEvent?.target?.closest?.('.maplibregl-marker, .maplibregl-popup')) pick(event.lngLat);
            });
            draw();
            if (pendingFocus) { map.jumpTo({ center: pendingFocus, zoom: 13 }); pendingFocus = null; }
            button.hidden = true;
        } catch {
            map?.remove(); map = null;
            canvas.hidden = true;
            status.textContent = panel.dataset.error;
        } finally { button.disabled = false; }
    }
    button.addEventListener('click', open);

    const controller = {
        open,
        focus(point) {
            if (!point) return;
            if (map) map.jumpTo({ center: point, zoom: 13 });
            else pendingFocus = point;
        },
        update(next, recenter = true) {
            points = next;
            // Do not invent a point when the property has no coordinates.
            if (!pick) {
                button.hidden = !points.length || Boolean(map);
                status.textContent = points.length ? '' : panel.dataset.empty;
                if (!points.length && map) {
                    map.remove(); map = null; markers = []; canvas.hidden = true;
                }
            }
            draw(recenter);
        },
        destroy() {
            disposed = true;
            map?.remove(); map = null;
            panels.delete(panel);
        },
    };
    panels.set(panel, controller);
    return controller;
}

// The map shows the exact pin of each published property, not the area's center.
export function propertyLocationPoints(properties, language) {
    return properties.flatMap(property => {
        const point = coordinates(property);
        if (!point) return [];
        const title = property.title || property.location?.[`name_${language}`] || property.location?.name_en || property.location?.name_ar || '';
        return [{ coordinates: point, label: title, href: `/properties/${encodeURIComponent(property.id)}` }];
    });
}

export function showMap(panel, points, zoom = 15) {
    if (!panel) return;
    const controller = panels.get(panel) || configureMap(panel, { zoom });
    controller.update(points);
    if (points.length && panel.hasAttribute('data-map-auto')) controller.open();
}

// Owner and search pickers store coordinates in the existing form fields.
export function bindMapPicker(form, center = () => centerJordan, onPick = null, options = {}) {
    const panel = options.panel || form.querySelector('[data-map]');
    const latitude = form.elements.latitude, longitude = form.elements.longitude;
    let results = [];
    function sync(recenter = true) {
        const point = latitude.validity.valid && longitude.validity.valid
            ? coordinates({ latitude: latitude.value, longitude: longitude.value }) : null;
        const selected = point ? [{ coordinates: point, ...(options.panel ? { color: '#a34c32', label: panel.dataset.selection } : {}) }] : [];
        controller.update([...results, ...selected], recenter);
    }
    const controller = configureMap(panel, {
        zoom: 15, center,
        pick({ lat, lng }) {
            if (latitude.matches(':disabled') || longitude.matches(':disabled')) return;
            if (lat < Number(latitude.dataset.min ?? latitude.min) || lat > Number(latitude.dataset.max ?? latitude.max) ||
                lng < Number(longitude.dataset.min ?? longitude.min) || lng > Number(longitude.dataset.max ?? longitude.max)) {
                panel.querySelector('[data-map-status]').textContent = panel.dataset.outside;
                return;
            }
            latitude.value = lat.toFixed(7);
            longitude.value = lng.toFixed(7);
            panel.querySelector('[data-map-status]').textContent = '';
            sync(false);
            onPick?.(Number(latitude.value), Number(longitude.value));
        },
    });
    latitude.addEventListener('change', () => sync());
    longitude.addEventListener('change', () => sync());
    form.addEventListener('reset', () => setTimeout(() => sync(), 0));
    sync();
    return {
        sync, open: controller.open,
        focus() { controller.focus(coordinates({ latitude: latitude.value, longitude: longitude.value })); },
        setResults(points) { results = points; sync(!coordinates({ latitude: latitude.value, longitude: longitude.value })); },
        destroy: () => controller.destroy(),
    };
}
