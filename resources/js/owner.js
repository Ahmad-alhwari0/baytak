import axios from 'axios';
import { needsIdentityDocuments } from './identity-verification.js';
import { bindMapPicker, coordinates } from './maps';
import { bindPropertyLocation, bindOwnerLocationFields } from './property-location';
import { bindDateRange } from './date-range';

// Owner pages are views of the existing APIs, not a second implementation of business rules.
export async function setupOwner(root, context, user) {
    const { api, get, labels, money, number, element, errorMessage, language } = context;
    const t = JSON.parse(document.getElementById('owner-labels').textContent);
    const label = key => t[key] || key;
    const find = selector => root.querySelector(selector);
    const access = find('[data-owner-access]');
    if (!user) {
        access.textContent = labels.seeker.login;
        find('[data-owner-login]').hidden = false;
        return;
    }
    if (user.role !== 'owner') {
        access.textContent = label('This page is for owners only.');
        return;
    }
    access.hidden = true;
    find('[data-owner-content]').hidden = false;
    const status = find('[data-owner-status]');
    const base = '/api/v1/owner';
    const request = (method, path, data, params) => api(method, `${base}${path}`, data, true, params);
    const asDate = value => value ? String(value).slice(0, 10) : '—';
    const jordanTime = new Intl.DateTimeFormat(language, { timeZone: 'Asia/Amman', dateStyle: 'medium', timeStyle: 'short' });
    const asDateTime = value => value ? jordanTime.format(new Date(value)) : '—';
    const amount = value => value == null ? '—' : money.format(value);
    const name = record => record?.[`name_${language}`] || record?.name_en || record?.name_ar || '';
    const values = form => Object.fromEntries(new FormData(form));
    const nulls = data => Object.fromEntries(Object.entries(data).map(([key, value]) => [key, value === '' ? null : value]));
    let busy = false;

    function say(message, error = false) {
        status.textContent = message;
        status.classList.toggle('text-danger', error);
    }
    async function work(fn, success = '') {
        if (busy) return;
        busy = true;
        say(label('Loading owner data...'));
        try {
            await fn();
            say(success);
        } catch (error) {
            say(error.response ? errorMessage(error) : error.message || labels.error, true);
        } finally {
            busy = false;
        }
    }
    function bind(form, fn) {
        form.addEventListener('submit', event => {
            event.preventDefault();
            work(() => fn(form), label('Save completed.'));
        });
    }
    function button(text, action, danger = false) {
        const node = element('button', label(text), `btn btn-sm ${danger ? 'btn-outline-danger' : 'btn-outline-primary'}`);
        node.type = 'button';
        node.addEventListener('click', () => work(action));
        return node;
    }
    function link(text, href) {
        const node = element('a', label(text), 'btn btn-sm btn-outline-primary');
        node.href = href;
        return node;
    }
    function panel(title) {
        const node = element('article', '', 'panel');
        node.append(element('h2', title, 'h5'));
        return node;
    }
    function facts(node, entries) {
        const dl = element('dl', '', 'booking-totals mb-3');
        for (const [key, value] of entries) {
            if (value == null || value === '') continue;
            dl.append(element('dt', label(key)), element('dd', String(value)));
        }
        node.append(dl);
    }
    function empty(node) {
        node.replaceChildren(element('p', label('No records to display.'), 'text-muted mb-0'));
    }
    function pager(nav, page, load) {
        nav.replaceChildren();
        if (page.last_page <= 1) return;
        const prev = button(labels.previous, () => load(page.current_page - 1));
        const next = button(labels.next, () => load(page.current_page + 1));
        prev.disabled = page.current_page <= 1;
        next.disabled = page.current_page >= page.last_page;
        nav.append(prev, element('span', `${page.current_page} / ${page.last_page}`, 'align-self-center'), next);
    }
    async function list(path, render, page = 1) {
        const filter = find('[data-owner-filter]')?.value;
        const data = await request('get', path, undefined, { page, per_page: 15, ...(filter ? { status: filter } : {}) });
        const box = find('[data-owner-list]');
        box.replaceChildren(...data.items.map(item => render(item)));
        if (!data.items.length) empty(box);
        pager(find('[data-owner-pages]'), data.pagination, target => list(path, render, target));
    }

    async function dashboard() {
        const data = await request('get', '/dashboard', undefined, { days: find('[data-owner-days]').value });
        const summary = find('[data-owner-summary]');
        summary.replaceChildren();
        for (const [key, value] of [
            ['Total properties', number.format(data.properties.total)], ['Visible properties', number.format(data.properties.visible)],
            ['Total bookings', number.format(data.bookings.total)], ['Pending requests', number.format(data.bookings.by_status.pending)],
            ['Paid payouts', amount(data.payouts.paid)], ['Pending payouts', amount(data.payouts.pending)],
            ['Property views', number.format(data.analytics.detail_views)],
        ]) {
            const col = element('div', '', 'col-sm-6 col-xl-4');
            const card = element('div', '', 'panel h-100');
            card.append(element('p', label(key), 'text-muted small'), element('strong', value, 'h4'));
            col.append(card); summary.append(col);
        }
        const chart = find('[data-owner-chart]');
        chart.replaceChildren();
        const max = Math.max(1, ...data.analytics.daily_views.map(day => day.views));
        for (const day of data.analytics.daily_views) {
            const col = element('div', '', 'owner-chart-day');
            col.title = `${day.date}: ${day.views}`;
            col.append(element('span', String(day.views)));
            const bar = element('div', '', 'owner-chart-bar');
            bar.style.height = `${day.views / max * 100}px`;
            col.append(bar, element('span', day.date.slice(5)));
            chart.append(col);
        }
        const recent = find('[data-owner-recent]');
        recent.replaceChildren();
        for (const booking of data.recent_bookings) {
            const row = element('div', '', 'd-flex flex-wrap align-items-center justify-content-between gap-2 border-bottom py-2');
            row.append(element('span', `${booking.booking_reference} · ${label(booking.status)} · ${amount(booking.total_amount)}`), link('Booking requests', `/owner/bookings/${booking.id}`));
            recent.append(row);
        }
        if (!data.recent_bookings.length) empty(recent);
    }

    function propertyCard(property) {
        const card = panel(property.title || `#${property.id}`);
        facts(card, [['Property number', property.id], ['Property status', label(property.status)], [labels.types[property.property_type] || property.property_type, name(property.location)], ['Rejection reason', property.rejection_reason]]);
        card.append(link('Go to property', `/owner/properties/${property.id}`));
        return card;
    }

    function verificationFacts(box, record) {
        box.replaceChildren();
        if (!record) {
            box.append(element('p', label('No verification request yet.'), 'text-muted'));
            return;
        }
        facts(box, [['Verification status', label(record.status)], ['Document expiration date', asDate(record.document_expires_at || record.expires_at)], ['Rejection reason', record.rejection_reason]]);
    }
    async function verification() {
        const phone = find('[data-owner-phone]');
        const identity = find('[data-owner-identity-form]');
        phone.elements.phone.value = user.phone || '';
        phone.hidden = Boolean(user.phone);
        bind(phone, async form => {
            await request('patch', '/profile/phone', values(form));
            phone.hidden = true;
        });

        async function refresh() {
            const record = await request('get', '/identity-verification');
            verificationFacts(find('[data-owner-identity]'), record);
            const reviewInProgress = ['pending', 'under_review'].includes(record?.status);
            find('[data-owner-review-notice]').hidden = !reviewInProgress;
            identity.hidden = !needsIdentityDocuments(record);
        }

        bind(identity, async form => {
            await request('post', '/identity-verification', new FormData(form));
            form.reset(); await refresh();
        });
        await refresh();
    }

    async function propertyEditor() {
        const id = root.dataset.property;
        const path = `/properties/${id}`;
        const form = find('[data-owner-property-form]');
        const fields = form.querySelector('fieldset');
        const [locations, amenities] = await Promise.all([get('/api/v1/locations'), get('/api/v1/amenities')]);
        const locationFields = bindOwnerLocationFields(form, locations, language);
        const locationPicker = bindMapPicker(form, () => coordinates(locations.find(location => String(location.id) === form.elements.location_id.value)) || [36.1, 31.2], (lat, lon) => addressLookup.autofill(lat, lon));
        const addressLookup = bindPropertyLocation(form, locations, language, locationPicker, { locationFields });
        let selected = new Set();
        function showAmenities() {
            const box = find('[data-owner-amenities]');
            box.replaceChildren();
            for (const amenity of amenities) {
                if (amenity.applicable_types && !amenity.applicable_types.includes(form.elements.property_type.value)) continue;
                const checkbox = document.createElement('input');
                checkbox.type = 'checkbox'; checkbox.value = amenity.id; checkbox.checked = selected.has(String(amenity.id));
                const caption = element('label', '', 'd-flex align-items-center gap-2');
                caption.append(checkbox, element('span', name(amenity)));
                box.append(caption);
            }
        }
        const chosen = () => [...find('[data-owner-amenities]').querySelectorAll('input:checked')].map(input => Number(input.value));
        form.elements.property_type.addEventListener('change', () => { selected = new Set(chosen().map(String)); showAmenities(); });
        bind(form, async source => {
            const data = nulls(values(source));
            if (!coordinates(data)) throw new Error(label('Select the property location on the map first.'));
            if (!data.location_id) throw new Error(label('Select a governorate'));
            data.address_details = locationFields.address();
            data.location_id = form.elements.location_id.value;
            data.amenity_ids = chosen();
            const property = await request(id ? 'patch' : 'post', id ? path : '/properties', data);
            if (!id) window.location.assign(`/owner/properties/${property.id}`);
            else await refresh();
        });
        if (!id) { showAmenities(); fields.disabled = false; locationPicker.open(); return; }

        const priceForm = find('[data-owner-prices]');
        const imageForm = find('[data-owner-image]');
        const submitForm = find('[data-owner-submit]');
        const blockForm = find('[data-owner-block]');
        const blockCalendar = bindDateRange(blockForm, { language });
        const editableStatuses = ['draft', 'rejected', 'unpublished'];
        const photoUrls = new Map();
        function clearPhotos() { photoUrls.forEach(url => URL.revokeObjectURL(url)); photoUrls.clear(); }
        window.addEventListener('pagehide', clearPhotos, { once: true });
        async function photos(property, editable) {
            const imageIds = new Set(property.images.map(image => image.id));
            for (const [id, url] of photoUrls) {
                if (!imageIds.has(id)) { URL.revokeObjectURL(url); photoUrls.delete(id); }
            }
            const box = find('[data-owner-photos]'); box.replaceChildren();
            if (!property.images.length) { box.append(element('p', label('No photo uploaded yet.'))); return; }
            for (const image of property.images) {
                const col = element('div', '', 'col-sm-6 col-lg-4');
                const caption = element('div', '', 'small py-1');
                const photo = document.createElement('img'); photo.className = 'owner-photo'; photo.alt = property.title || '';
                const imagePath = `/api/v1/private/properties/${id}/images/${image.id}`;
                try {
                    if (!photoUrls.has(image.id)) {
                        const response = await axios.get(imagePath, { responseType: 'blob', headers: { Authorization: `Bearer ${sessionStorage.getItem('baytak_access_token')}` } });
                        photoUrls.set(image.id, URL.createObjectURL(response.data));
                    }
                    photo.src = photoUrls.get(image.id); col.append(photo);
                } catch { col.append(element('p', label('Photo unavailable'), 'text-muted')); }
                if (image.is_primary) caption.textContent = label('Primary photo');
                col.append(caption);
                if (editable) {
                    const actions = element('div', '', 'd-flex flex-wrap gap-1');
                    if (!image.is_primary) actions.append(button('Make primary photo', async () => { await request('patch', `${path}/images/${image.id}/primary`); await refresh(); }));
                    actions.append(button('Remove photo', async () => { if (confirm(label('Confirm this action?'))) { await request('delete', `${path}/images/${image.id}`); await refresh(); } }, true));
                    col.append(actions);
                }
                box.append(col);
            }
        }
        function updatePriceRow(row) {
            const enabled = row.querySelector('[data-price-enabled]').checked;
            for (const input of row.querySelectorAll('input[type=number]')) input.disabled = !enabled;
            row.querySelector('[data-price]').required = enabled;
            row.querySelector('[data-min]').required = enabled;
        }
        for (const row of priceForm.querySelectorAll('[data-price-row]')) row.querySelector('[data-price-enabled]').addEventListener('change', () => updatePriceRow(row));
        async function blocks(page = 1) {
            const result = await request('get', `${path}/availability-blocks`, undefined, { page });
            const box = find('[data-owner-blocks]'); box.replaceChildren();
            for (const block of result.items) {
                const line = element('div', '', 'border-bottom py-2 d-flex flex-wrap justify-content-between gap-2');
                line.append(element('span', `${asDate(block.start_date)} — ${asDate(block.end_date)} · ${label(({maintenance:'Maintenance',personal_use:'Personal use',unavailable:'Unavailable dates',other:'Other reason'})[block.reason] || block.reason)}${block.notes ? ` · ${block.notes}` : ''}`));
                line.append(button('Remove date block', async () => { if (confirm(label('Confirm this action?'))) { await request('delete', `${path}/availability-blocks/${block.id}`); await blocks(); } }, true));
                box.append(line);
            }
            if (!result.items.length) empty(box);
            pager(find('[data-block-pages]'), result.pagination, blocks);
        }
        async function refresh() {
            const property = await request('get', path);
            const editable = editableStatuses.includes(property.status);
            for (const input of form.querySelectorAll('input[name],textarea[name],select[name]')) {
                const value = property[input.name];
                input.value = value ?? '';
            }
            selected = new Set(property.amenities.map(amenity => String(amenity.id)));
            showAmenities(); fields.disabled = !editable;
            addressLookup.cancel();
            locationFields.restore();
            locationPicker.sync();
            locationPicker.open();
            find('[data-property-state]').textContent = `${label('Property status')}: ${label(property.status)}${editable ? '' : ` — ${label('Property is read-only in its current status.')}`}${property.rejection_reason ? ` — ${property.rejection_reason}` : ''}`;
            find('[data-property-extra]').hidden = false;
            for (const form of [priceForm, imageForm, submitForm]) form.querySelector('fieldset').disabled = !editable;
            for (const row of priceForm.querySelectorAll('[data-price-row]')) {
                const price = property.prices.find(price => price.rental_period === row.dataset.priceRow && price.is_active);
                row.querySelector('[data-price-enabled]').checked = Boolean(price);
                row.querySelector('[data-price]').value = price?.price ?? '';
                row.querySelector('[data-min]').value = price?.min_duration ?? 1;
                row.querySelector('[data-max]').value = price?.max_duration ?? '';
                updatePriceRow(row);
            }
            find('[data-unpublish]').hidden = property.status !== 'published';
            find('[data-archive]').hidden = !editable;
            blockForm.querySelector('fieldset').disabled = ['suspended', 'archived'].includes(property.status);
            await Promise.all([photos(property, editable), blocks(), request('get', `${path}/verification`).then(record => verificationFacts(find('[data-property-verification]'), record))]);
        }
        bind(priceForm, async () => {
            const prices = [...priceForm.querySelectorAll('[data-price-row]')].filter(row => row.querySelector('[data-price-enabled]').checked).map(row => ({ rental_period: row.dataset.priceRow, price: row.querySelector('[data-price]').value, min_duration: Number(row.querySelector('[data-min]').value), max_duration: row.querySelector('[data-max]').value ? Number(row.querySelector('[data-max]').value) : null }));
            if (!prices.length) throw new Error(label('Select at least one rental price.'));
            await request('put', `${path}/prices`, { prices }); await refresh();
        });
        bind(imageForm, async source => { await request('post', `${path}/images`, new FormData(source)); source.reset(); await refresh(); });
        bind(submitForm, async source => { await request('post', `${path}/submit`, new FormData(source)); source.reset(); await refresh(); });
        bind(blockForm, async source => { if (!blockCalendar.valid()) { blockCalendar.show(); throw new Error(label('Select a valid date range for this rental period.')); } await request('post', `${path}/availability-blocks`, nulls(values(source))); source.reset(); await blocks(); });
        find('[data-unpublish]').addEventListener('click', () => work(async () => { if (confirm(label('Confirm this action?'))) { await request('post', `${path}/unpublish`); await refresh(); } }));
        find('[data-archive]').addEventListener('click', () => work(async () => { if (confirm(label('Confirm this action?'))) { await request('delete', path); window.location.assign('/owner/properties'); } }));
        await refresh();
    }

    function bookingCard(booking, detail = false) {
        const card = panel(booking.booking_reference);
        facts(card, [['Property title', booking.property_title], ['Property number', booking.property_id], ['Booking number', booking.id], ['Booking status', label(booking.status)], ['Rental period', labels.periods[booking.rental_period]], ['Start date', asDate(booking.start_date)], ['End date', asDate(booking.end_date)], ['Final total', amount(booking.total_amount)], ['Owner amount', amount(booking.owner_amount)], ['Platform commission', amount(booking.commission_amount)]]);
        if (!detail) { card.append(link('Booking requests', `/owner/bookings/${booking.id}`)); return card; }
        facts(card, [['Response or payment deadline', asDateTime(booking.expires_at)], ['Seeker notes', booking.seeker_notes], ['Cancellation request status', label(booking.cancellation_status || '—')], ['Cancellation reason', booking.cancellation_reason], ['Rejection reason', booking.rejection_reason]]);
        const path = `/bookings/${booking.id}`;
        const beforeDeadline = !booking.expires_at || Date.parse(booking.expires_at) > Date.now();
        const actions = element('div', '', 'd-flex flex-wrap gap-2 mb-3');
        if (booking.status === 'pending' && beforeDeadline) {
            actions.append(button('Approve booking', async () => { if (confirm(label('Confirm this action?'))) { await request('post', `${path}/decision`, { decision: 'approved' }); await bookingDetail(); } }));
            actions.append(button('Reject booking', async () => { const reason = prompt(label('Decision reason')); if (reason?.trim()) { await request('post', `${path}/decision`, { decision: 'rejected', reason: reason.trim() }); await bookingDetail(); } }, true));
        }
        const canCancel = (['pending', 'awaiting_payment'].includes(booking.status) && beforeDeadline) || (booking.status === 'confirmed' && Date.parse(booking.check_in_at) > Date.now() && booking.cancellation_policy === 'admin_full_refund_before_check_in' && booking.cancellation_status !== 'pending');
        if (canCancel) actions.append(button('Request cancellation', async () => { const reason = prompt(label('Decision reason')); if (reason?.trim()) { await request('post', `${path}/cancel`, { reason: reason.trim() }); await bookingDetail(); } }, true));
        actions.append(button('Refresh data', bookingDetail), link('Booking requests', '/owner/bookings'));
        card.append(actions);
        return card;
    }
    async function bookingDetail() {
        const path = `/bookings/${root.dataset.booking}`;
        const [booking, payments] = await Promise.all([request('get', path), request('get', `${path}/payments`)]);
        const list = find('[data-owner-list]'); list.replaceChildren(bookingCard(booking, true));
        const panelNode = panel(label('Booking payments'));
        if (!payments.length) empty(panelNode);
        for (const payment of payments) facts(panelNode, [['Transaction reference', payment.payment_reference], ['Transaction type', label(payment.transaction_type)], ['Booking status', label(payment.status)], ['Transaction amount', amount(payment.amount)], ['Payment method', label(payment.payment_method)], ['Processed at', asDateTime(payment.processed_at)]]);
        list.append(panelNode);
    }
    function payoutCard(payout) {
        const card = panel(`#${payout.id}`);
        facts(card, [['Booking number', payout.booking_id], ['Booking status', label(payout.status)], ['Gross amount', amount(payout.gross_amount)], ['Platform commission', amount(payout.commission_amount)], ['Refund amount', amount(payout.refund_amount)], ['Net payout', amount(payout.net_amount)], ['Available at', asDateTime(payout.available_at)], ['Processed at', asDateTime(payout.processed_at)]]);
        return card;
    }
    function discountCard(discount) {
        const card = panel(discount.name);
        facts(card, [['Coupon code (optional)', discount.code], ['Discount scope', label(discount.scope === 'property' ? 'One property' : 'All my properties')], ['Property number', discount.property_id], ['Discount value', discount.discount_type === 'percentage' ? `${discount.value}%` : amount(discount.value)], ['Starts at (Jordan time)', asDateTime(discount.starts_at)], ['Ends at (Jordan time)', asDateTime(discount.ends_at)], ['Usage limit', discount.usage_limit], ['Limit per user', discount.per_user_limit], ['Rental period', labels.periods[discount.rental_period]], ['Minimum booking amount', amount(discount.minimum_amount)], ['Maximum discount amount', amount(discount.maximum_discount)]]);
        card.append(element('p', label(discount.is_active ? 'Discount active' : 'Discount inactive'), 'small'));
        card.append(button(discount.is_active ? 'Deactivate discount' : 'Activate discount', async () => { await request('patch', `/discounts/${discount.id}`, { is_active: !discount.is_active }); await list('/discounts', discountCard); }));
        return card;
    }
    async function discounts() {
        const form = find('[data-owner-discount]');
        const select = form.elements.property_id;
        let page = 1, result;
        do {
            result = await request('get', '/properties', undefined, { page, per_page: 50 });
            for (const property of result.items) { const option = element('option', `#${property.id} · ${property.title || labels.types[property.property_type]}`); option.value = property.id; select.append(option); }
            page++;
        } while (page <= result.pagination.last_page);
        function scope() { select.disabled = form.elements.scope.value !== 'property'; select.required = !select.disabled; }
        function type() { form.elements.value.max = form.elements.discount_type.value === 'percentage' ? '100' : '999999999.999'; }
        form.elements.scope.addEventListener('change', scope); form.elements.discount_type.addEventListener('change', type);
        form.querySelector('fieldset').disabled = false; scope(); type();
        bind(form, async source => {
            const data = nulls(values(source));
            data.first_booking_only = source.elements.first_booking_only.checked;
            if (data.scope !== 'property') delete data.property_id;
            // Jordan uses UTC+03:00. The backend stores discount dates in UTC.
            for (const key of ['starts_at', 'ends_at']) data[key] = new Date(`${data[key]}:00+03:00`).toISOString().slice(0, 19).replace('T', ' ');
            await request('post', '/discounts', data); source.reset(); scope(); type(); await list('/discounts', discountCard);
        });
        await list('/discounts', discountCard);
    }
    function reviewCard(review) {
        const card = panel(`★ ${review.rating} / 5`);
        facts(card, [['Property number', review.property_id], ['Booking number', review.booking_id], ['Owner reply status', review.owner_reply_status ? label(review.owner_reply_status) : '—']]);
        if (review.comment) card.append(element('p', review.comment, 'preserve-lines'));
        if (review.owner_reply) card.append(element('p', review.owner_reply, 'preserve-lines'));
        const form = element('form', '', 'mt-2');
        const input = document.createElement('textarea'); input.name = 'reply'; input.className = 'form-control mb-2'; input.maxLength = 2000; input.required = true; input.value = review.owner_reply || ''; input.setAttribute('aria-label', label('Reply to review'));
        const send = element('button', label('Submit reply'), 'btn btn-accent');
        form.append(input, send); card.append(form);
        bind(form, async source => { await request('put', `/reviews/${review.id}/reply`, values(source)); await list('/reviews', reviewCard); });
        return card;
    }

    const section = root.dataset.section;
    await work(async () => {
        if (section === 'overview') { find('[data-owner-days]').addEventListener('change', () => work(dashboard)); await dashboard(); }
        else if (section === 'verification') await verification();
        else if (section === 'property') await propertyEditor();
        else if (section === 'discounts') await discounts();
        else if (section === 'bookings' && root.dataset.booking) { find('[data-owner-filter]').parentElement.hidden = true; await bookingDetail(); }
        else {
            const render = { properties: propertyCard, bookings: bookingCard, payouts: payoutCard, reviews: reviewCard }[section];
            const load = () => list(`/${section}`, render);
            find('[data-owner-filter]')?.addEventListener('change', () => work(load));
            await load();
        }
    });
}
