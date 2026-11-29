import axios from 'axios';
import { bindMapPicker, coordinates, propertyLocationPoints, showMap } from './maps';
import { bindPropertyLocation } from './property-location';
import { configureNavigation, setupProfile, showNavCounts } from './profile';
import { setupAdmin } from './admin';
import { setupChat, setupContactOwner } from './chat';
import { setupOwner } from './owner';
import { setupSeeker, setupFavoriteButton, setupManualSave } from './seeker';
import { setupPropertyBooking, loadPropertyReviews, setupBookings } from './booking';

const marketplace = document.querySelector('[data-marketplace]');

if (marketplace) {
    const labels = JSON.parse(marketplace.dataset.labels);
    const language = document.documentElement.lang === 'ar' ? 'ar' : 'en';
    const number = new Intl.NumberFormat(language);
    const money = new Intl.NumberFormat(language, {
        style: 'currency', currency: 'JOD', minimumFractionDigits: 3, maximumFractionDigits: 3,
    });
    const query = new URLSearchParams(window.location.search);
    let discoverPicker;
    let discoverPoints = [];

    async function api(method, url, data, authenticated = false, params) {
        const headers = { Accept: 'application/json' };
        if (authenticated) headers.Authorization = `Bearer ${sessionStorage.getItem('baytak_access_token')}`;
        const response = await axios({ method, url, data, params, headers });
        return response.data.data;
    }

    function get(url, params) {
        return api('get', url, undefined, false, params);
    }

    function localizedName(record) {
        return record?.[`name_${language}`] || record?.name_en || record?.name_ar || '';
    }

    function element(tag, text, className = '') {
        const node = document.createElement(tag);
        node.textContent = text;
        node.className = className;
        return node;
    }

    function errorMessage(error) {
        const response = error.response?.data;
        if (response?.errors?.phone?.includes('This phone number is unavailable. Please use another number.')) {
            return labels.phoneUnavailable;
        }
        return Object.values(response?.errors || {}).flat()[0] || response?.message || labels.error;
    }

    function showFacts(container, property) {
        const facts = [
            labels.types[property.property_type], labels.furnishing[property.furnishing_status],
            property.bedrooms == null ? null : `${number.format(property.bedrooms)} ${labels.bedrooms}`,
            property.bathrooms == null ? null : `${number.format(property.bathrooms)} ${labels.bathrooms}`,
            property.area == null ? null : `${number.format(property.area)} ${labels.area}`,
        ];
        container.replaceChildren(...facts.filter(Boolean).map(fact => element('span', fact)));
    }

    function showPrices(container, property, period = '') {
        const prices = (property.prices || []).filter(price => price.is_active && (!period || price.rental_period === period));
        container.replaceChildren(...prices.map(price => element('span', `${money.format(price.price)} / ${labels.periods[price.rental_period] || price.rental_period}`, 'fw-semibold')));
        if (!prices.length) container.append(element('span', labels.noPrice, 'text-muted small'));
    }

    function rating(property) {
        return property.reviews_count > 0
            ? `★ ${number.format(property.average_rating)} (${number.format(property.reviews_count)})`
            : labels.noReviews;
    }

    function card(property, period, enableFavorite = true) {
        const fragment = document.getElementById('property-card-template').content.cloneNode(true);
        for (const link of fragment.querySelectorAll('[data-property-link]')) {
            link.href = `/properties/${encodeURIComponent(property.id)}`;
        }
        fragment.querySelector('[data-title]').textContent = property.title || labels.types[property.property_type] || '';
        fragment.querySelector('[data-description]').textContent = property.description?.length > 145 ? `${property.description.slice(0, 145)}…` : property.description || '';
        fragment.querySelector('[data-location]').textContent = localizedName(property.location);
        fragment.querySelector('[data-rating]').textContent = rating(property);
        showFacts(fragment.querySelector('[data-facts]'), property);
        showPrices(fragment.querySelector('[data-prices]'), property, period);

        const primary = property.images?.find(image => image.is_primary) || property.images?.[0];
        if (primary?.url) {
            const photo = fragment.querySelector('[data-photo]');
            const placeholder = fragment.querySelector('[data-no-photo]');
            photo.addEventListener('error', () => { photo.hidden = true; placeholder.hidden = false; });
            photo.alt = property.title || '';
            photo.src = primary.url;
            photo.hidden = false;
            placeholder.hidden = true;
        }
        if (enableFavorite) {
            const button = fragment.querySelector('[data-favorite-button]');
            account.then(user => setupFavoriteButton(button, property, bookingContext, user));
        }
        return fragment;
    }

    // Only supported, non-empty filters are sent to the API.
    function searchParams() {
        const params = new URLSearchParams();
        for (const key of ['q', 'location_id', 'property_type', 'furnishing_status', 'rental_period', 'min_price', 'max_price', 'bedrooms', 'latitude', 'longitude', 'radius_km', 'page']) {
            if (query.get(key)?.trim()) params.set(key, query.get(key).trim());
        }
        for (const id of query.getAll('amenity_ids[]')) {
            if (id.trim()) params.append('amenity_ids[]', id.trim());
        }
        params.set('per_page', '12');
        return params;
    }

    function pagination(data) {
        const nav = document.querySelector('[data-pagination]');
        nav.replaceChildren();
        nav.hidden = data.last_page <= 1;
        if (nav.hidden) return;
        for (const [offset, label] of [[-1, labels.previous], [1, labels.next]]) {
            const target = data.current_page + offset;
            const valid = target >= 1 && target <= data.last_page;
            const link = element(valid ? 'a' : 'span', label, 'btn btn-outline-primary' + (valid ? '' : ' disabled'));
            if (valid) {
                const params = searchParams();
                params.delete('per_page');
                params.set('page', String(target));
                link.href = `/discover?${params}`;
            } else {
                link.setAttribute('aria-disabled', 'true');
            }
            if (offset > 0) nav.append(element('span', `${number.format(data.current_page)} / ${number.format(data.last_page)}`, 'text-muted'));
            nav.append(link);
        }
    }

    async function loadProperties() {
        const status = document.querySelector('[data-list-status]');
        const home = marketplace.dataset.page === 'home';
        const params = home ? { per_page: 6 } : searchParams();
        try {
            const data = await get('/api/v1/properties', params);
            const list = document.querySelector('[data-property-list]');
            list.replaceChildren(...data.items.map(property => card(property, home ? '' : query.get('rental_period'))));
            status.textContent = data.items.length ? `${labels.results}: ${number.format(data.pagination.total)}` : labels.empty;
            if (!home) {
                pagination(data.pagination);
                discoverPoints = propertyLocationPoints(data.items, language);
                discoverPicker?.setResults(discoverPoints);
            }
        } catch (error) {
            status.classList.add('text-danger');
            status.textContent = errorMessage(error);
        }
    }

    async function loadFilters() {
        const form = document.querySelector('[data-filters]');
        const fields = form.querySelector('[data-filter-fields]');
        const status = form.querySelector('[data-filter-status]');
        const period = form.elements.rental_period;
        const min = form.elements.min_price;
        const max = form.elements.max_price;
        const checkPricePeriod = () => {
            period.setCustomValidity((min.value || max.value) && !period.value ? labels.choosePeriod : '');
        };
        for (const input of [period, min, max]) input.addEventListener('input', checkPricePeriod);
        try {
            const [locations, amenities] = await Promise.all([get('/api/v1/locations'), get('/api/v1/amenities')]);
            for (const location of locations) {
                const option = element('option', localizedName(location));
                option.value = String(location.id);
                form.elements.location_id.append(option);
            }
            for (const name of ['q', 'location_id', 'property_type', 'furnishing_status', 'rental_period', 'min_price', 'max_price', 'bedrooms']) {
                form.elements[name].value = query.get(name) || '';
            }
            const amenityList = form.querySelector('[data-amenities]');
            let selected = new Set(query.getAll('amenity_ids[]'));
            const showAmenities = () => {
                const type = form.elements.property_type.value;
                amenityList.replaceChildren();
                for (const amenity of amenities) {
                    if (type && amenity.applicable_types && !amenity.applicable_types.includes(type)) continue;
                    const label = element('label', '', 'form-check');
                    const input = document.createElement('input');
                    input.type = 'checkbox';
                    input.name = 'amenity_ids[]';
                    input.value = String(amenity.id);
                    input.className = 'form-check-input';
                    input.checked = selected.has(input.value);
                    label.append(input, element('span', localizedName(amenity), 'form-check-label'));
                    amenityList.append(label);
                }
            };
            showAmenities();
            form.elements.property_type.addEventListener('change', () => {
                selected = new Set([...amenityList.querySelectorAll('input:checked')].map(input => input.value));
                showAmenities();
            });
            checkPricePeriod();
            fields.disabled = false;
            const panel = document.querySelector('[data-map="discover"]');
            const geo = document.querySelector('[data-geo-filter]');
            const radius = form.elements.radius_km;
            const latitude = form.elements.latitude;
            const longitude = form.elements.longitude;
            function updateGeo() {
                const selected = Boolean(coordinates({ latitude: latitude.value, longitude: longitude.value }));
                geo.hidden = !selected;
                radius.disabled = !selected;
                radius.required = selected;
                if (selected && !radius.value) radius.value = '5';
            }
            for (const key of ['latitude', 'longitude', 'radius_km']) form.elements[key].value = query.get(key) || '';
            updateGeo();
            const selectArea = () => { form.elements.location_id.value = ''; updateGeo(); };
            discoverPicker = bindMapPicker(form, undefined, selectArea, { panel });
            bindPropertyLocation(form, locations, language, discoverPicker, {
                panel: document.querySelector('[data-location-search]'), onSelect: () => { selectArea(); form.requestSubmit(); },
            });
            discoverPicker.setResults(discoverPoints);
            discoverPicker.open();
            if (coordinates({ latitude: latitude.value, longitude: longitude.value })) discoverPicker.focus();
            geo.querySelector('[data-clear-geo]').addEventListener('click', () => {
                latitude.value = longitude.value = radius.value = '';
                updateGeo(); discoverPicker.sync();
            });
            // Empty hidden fields must not be sent as coordinate filters.
            form.addEventListener('submit', () => {
                latitude.disabled = longitude.disabled = radius.disabled;
            });
        } catch (error) {
            status.textContent = errorMessage(error);
            status.hidden = false;
        }
    }

    async function loadProperty() {
        const detail = document.querySelector('[data-property-detail]');
        const status = detail.querySelector('[data-detail-status]');
        const content = detail.querySelector('[data-detail-content]');
        try {
            const property = await get(`/api/v1/properties/${encodeURIComponent(detail.dataset.propertyId)}`);
            detail.querySelector('[data-detail-title]').textContent = property.title || labels.types[property.property_type] || '';
            detail.querySelector('[data-detail-location]').textContent = localizedName(property.location);
            detail.querySelector('[data-detail-rating]').textContent = rating(property);
            detail.querySelector('[data-detail-description]').textContent = property.description || '';
            showFacts(detail.querySelector('[data-detail-facts]'), property);
            showPrices(detail.querySelector('[data-detail-prices]'), property);
            const gallery = detail.querySelector('[data-gallery]');
            const images = [...(property.images || [])].sort((a, b) => Number(b.is_primary) - Number(a.is_primary));
            for (const image of images) {
                const column = element('div', '', 'col-6 col-md-4');
                const photo = document.createElement('img');
                photo.className = 'gallery-photo';
                photo.alt = property.title || '';
                photo.loading = 'lazy';
                photo.addEventListener('error', () => column.replaceChildren(element('div', labels.noImage, 'photo-placeholder')));
                photo.src = image.url;
                column.append(photo);
                gallery.append(column);
            }
            if (!images.length) gallery.append(element('p', labels.noImage, 'text-muted'));
            detail.querySelector('[data-detail-amenities]').replaceChildren(...(property.amenities || []).map(amenity => element('li', localizedName(amenity))));
            content.hidden = false;
            status.hidden = true;
            showMap(detail.querySelector('[data-map="property"]'), propertyLocationPoints([property], language));
            loadPropertyReviews(detail, property, bookingContext);
            const user = await account;
            setupPropertyBooking(detail, property, bookingContext, user);
            setupFavoriteButton(detail.querySelector('[data-favorite-button]'), property, bookingContext, user);
            setupContactOwner(detail, property, bookingContext, user);
        } catch (error) {
            status.classList.add('text-danger');
            status.textContent = error.response?.status === 404 ? labels.unavailable : errorMessage(error);
        }
    }

    // A stored token is not proof of a valid session; the account API checks it.
    async function loadNavigation() {
        const token = sessionStorage.getItem('baytak_access_token');
        if (!token) return;
        try {
            const user = await api('get', '/api/v1/user/profile', undefined, true);
            configureNavigation(user, bookingContext);
            const aiNav = document.querySelector('[data-ai-nav]');
            if (aiNav) aiNav.hidden = user.role !== 'seeker';
            if (marketplace.dataset.page === 'home') window.location.replace(user.role === 'seeker' ? '/bookings' : `/${user.role}`);
            return user;
        } catch (error) {
            if ([401, 403].includes(error.response?.status)) sessionStorage.removeItem('baytak_access_token');
        }
    }

    const bookingContext = { api, get, labels, money, number, element, errorMessage, language, card };
    bookingContext.refreshNav = async () => {
        try { showNavCounts(await api('get', '/api/v1/user/profile', undefined, true)); } catch { /* Do not block the current operation. */ }
    };
    const account = loadNavigation();
    if (marketplace.dataset.page === 'discover') {
        loadFilters();
        account.then(user => setupManualSave(document.querySelector('[data-save-manual]'), bookingContext, user));
    }
    if (marketplace.dataset.page === 'property') loadProperty();
    else if (marketplace.dataset.page === 'bookings') {
        account.then(user => setupBookings(document.querySelector('[data-bookings]'), bookingContext, user));
    } else if (marketplace.dataset.page === 'seeker') {
        account.then(user => setupSeeker(document.querySelector('[data-seeker-panel]'), bookingContext, user));
    } else if (marketplace.dataset.page === 'owner') {
        account.then(user => setupOwner(document.querySelector('[data-owner-panel]'), bookingContext, user));
    } else if (marketplace.dataset.page === 'chat') {
        account.then(user => setupChat(document.querySelector('[data-chat-panel]'), bookingContext, user));
    } else if (marketplace.dataset.page === 'admin') {
        account.then(user => setupAdmin(document.querySelector('[data-admin-panel]'), bookingContext, user));
    } else if (marketplace.dataset.page === 'profile') {
        account.then(user => setupProfile(document.querySelector('[data-profile]'), bookingContext, user));
    } else loadProperties();
}
