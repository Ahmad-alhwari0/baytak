import { setupBookingReview } from './seeker';
import { coordinates, showMap } from './maps';

import { bindDateRange } from './date-range';
export { rentalEndDate } from './date-range';

function fillDetails(container, rows, element) {
    container.replaceChildren();
    for (const [label, value] of rows) {
        if (value === null || value === undefined || value === '') continue;
        container.append(element('dt', label), element('dd', String(value)));
    }
}

export function setupPropertyBooking(root, property, context, user) {
    const { api, get, labels, money, element, errorMessage, language } = context;
    const text = labels.booking;
    const form = root.querySelector('[data-booking-request]');
    const access = root.querySelector('[data-booking-access]');
    const status = root.querySelector('[data-booking-status]');
    const prices = property.prices.filter(price => price.is_active);
    fillDetails(root.querySelector('[data-stay-details]'), [
        [text.checkIn, property.check_in_time], [text.checkOut, property.check_out_time],
    ], element);
    if (!user || user.role !== 'seeker' || !prices.length) {
        access.textContent = !prices.length ? labels.noPrice : user ? text.seekerOnly : text.login;
        root.querySelector('[data-booking-login]').hidden = Boolean(user) || !prices.length;
        return;
    }
    access.hidden = true;
    form.hidden = false;
    const fields = form.querySelector('[data-booking-fields]');
    const period = form.elements.rental_period;
    const duration = form.elements.duration;
    for (const price of prices) {
        const option = element('option', `${labels.periods[price.rental_period]} — ${money.format(price.price)}`);
        option.value = price.rental_period;
        period.append(option);
    }
    function currentPrice() {
        return prices.find(price => price.rental_period === period.value);
    }
    const calendar = bindDateRange(form, {
        language, price: currentPrice,
        loadUnavailable: (start_date, end_date) => get(`/api/v1/properties/${property.id}/calendar`, { start_date, end_date }),
        onChange: preview,
    });
    function dates() { return calendar.dates(); }
    function preview() {
        const price = currentPrice();
        fillDetails(form.querySelector('[data-booking-estimate]'), [
            [text.endDate, form.elements.duration.value ? calendar.dates().end_date : null],
            [text.estimate, duration.value ? money.format(Number(price.price) * Number(duration.value)) : null],
        ], element);
        status.textContent = '';
    }
    period.addEventListener('change', () => calendar.clear());
    preview();

    async function run(work) {
        if (fields.disabled) return;
        fields.disabled = true;
        status.className = 'small mt-3 mb-0';
        status.textContent = text.loading;
        try { await work(); }
        catch (error) { status.classList.add('text-danger'); status.textContent = errorMessage(error); }
        finally { fields.disabled = false; }
    }
    form.querySelector('[data-check-availability]').addEventListener('click', () => {
        if (!calendar.valid()) { status.textContent = text.selectDates; calendar.show(); return; }
        const selection = dates();
        run(async () => {
            const result = await get(`/api/v1/properties/${property.id}/availability`, selection);
            status.textContent = result.available ? text.available : text.unavailable;
            status.classList.add(result.available ? 'text-success' : 'text-danger');
        });
    });
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (!calendar.valid()) { status.textContent = text.selectDates; calendar.show(); return; }
        // Read fields before disabling them for the request.
        const data = Object.fromEntries(new FormData(form));
        data.property_id = property.id;
        run(async () => {
            const booking = await api('post', '/api/v1/bookings', data, true);
            window.location.assign(`/bookings/${encodeURIComponent(booking.id)}`);
        });
    });
}

export async function loadPropertyReviews(root, property, context) {
    const { get, labels, element, number, errorMessage } = context;
    const status = root.querySelector('[data-review-status]');
    const list = root.querySelector('[data-review-list]');
    const more = root.querySelector('[data-more-reviews]');
    let page = 1;
    async function load() {
        more.disabled = true;
        status.textContent = labels.booking.loading;
        try {
            const result = await get(`/api/v1/properties/${property.id}/reviews`, { page, per_page: 5 });
            for (const review of result.items) {
                const article = element('article', '', 'booking-review py-3');
                article.append(element('p', `★ ${number.format(review.rating)} / 5`, 'fw-semibold mb-1'));
                if (review.comment) article.append(element('p', review.comment, 'preserve-lines mb-2'));
                if (review.owner_reply) {
                    article.append(element('strong', labels.booking.reply), element('p', review.owner_reply, 'preserve-lines mb-0'));
                }
                list.append(article);
            }
            status.textContent = result.pagination.total ? '' : labels.noReviews;
            more.hidden = result.pagination.current_page >= result.pagination.last_page;
            page = result.pagination.current_page + 1;
        } catch (error) { status.textContent = errorMessage(error); }
        finally { more.disabled = false; }
    }
    more.addEventListener('click', load);
    await load();
}

export async function setupBookings(root, context, user) {
    const { api, labels, element, money, number, errorMessage, language } = context;
    const text = labels.booking;
    const status = root.querySelector('[data-bookings-status]');
    if (user?.role !== 'seeker') {
        status.textContent = user ? text.seekerOnly : text.login;
        root.querySelector('[data-bookings-login]').hidden = Boolean(user);
        return;
    }
    const label = value => text.statuses[value] || value;
    const dates = booking => `${booking.start_date} — ${booking.end_date}`;
    const timestamp = value => value ? new Date(value).toLocaleString(language, { timeZone: 'Asia/Amman' }) : null;
    const id = root.dataset.bookingId;
    function showStatus(message, error = false) {
        status.className = error ? 'alert alert-danger' : 'text-muted';
        status.textContent = message;
    }
    async function loadList() {
        const page = Math.max(1, Number(new URLSearchParams(location.search).get('page')) || 1);
        const data = await api('get', '/api/v1/bookings', undefined, true, { page, per_page: 12 });
        const cards = root.querySelector('[data-booking-cards]');
        cards.replaceChildren();
        for (const booking of data.items) {
            const card = element('article', '', 'panel booking-card');
            const summary = element('div', '');
            summary.append(element('h2', booking.property_title || booking.booking_reference, 'h5'),
                element('p', dates(booking), 'text-muted mb-1'), element('span', label(booking.status), 'eyebrow'));
            const action = element('div', '', 'd-grid gap-2');
            const link = element('a', text.details, 'btn btn-outline-primary');
            link.href = `/bookings/${encodeURIComponent(booking.id)}`;
            action.append(element('strong', money.format(booking.total_amount), 'text-end'), link);
            card.append(summary, action); cards.append(card);
        }
        const pages = root.querySelector('[data-booking-pages]');
        pages.replaceChildren();
        for (const [target, title] of [[data.pagination.current_page - 1, labels.previous], [data.pagination.current_page + 1, labels.next]]) {
            if (target < 1 || target > data.pagination.last_page) continue;
            const link = element('a', title, 'btn btn-outline-primary'); link.href = `/bookings?page=${target}`; pages.append(link);
        }
        root.querySelector('[data-bookings-list]').hidden = false;
        showStatus(data.items.length ? '' : text.noBookings);
    }
    const pay = root.querySelector('[data-booking-pay]');
    const cancel = root.querySelector('[data-booking-cancel]');
    const refresh = root.querySelector('[data-refresh-booking]');
    const url = `/api/v1/bookings/${encodeURIComponent(id)}`;
    async function loadDetail() {
        const booking = await api('get', url, undefined, true);
        root.querySelector('[data-booking-title]').textContent = booking.property_title || booking.booking_reference;
        root.querySelector('[data-booking-state]').textContent = label(booking.status);
        root.querySelector('[data-booking-total]').textContent = money.format(booking.total_amount);
        root.querySelector('[data-booked-property]').href = `/properties/${encodeURIComponent(booking.property_id)}`;
        fillDetails(root.querySelector('[data-booking-facts]'), [
            [text.reference, booking.booking_reference], [text.dates, dates(booking)],
            [text.period, labels.periods[booking.rental_period]], [text.duration, number.format(booking.duration)],
            [text.expires, timestamp(booking.expires_at)],
            [text.policy, label(booking.cancellation_policy)], [text.cancellation, label(booking.cancellation_status)],
            [text.reason, booking.cancellation_reason], [text.rejection, booking.rejection_reason],
            [text.address, booking.address_details],
            [text.checkIn, timestamp(booking.check_in_at)], [text.checkOut, timestamp(booking.check_out_at)],
        ], element);
        fillDetails(root.querySelector('[data-booking-costs]'), [
            [text.subtotal, money.format(booking.subtotal)], [text.ownerDiscount, money.format(booking.owner_discount_amount)],
            [text.platformDiscount, money.format(booking.platform_discount_amount)],
            [text.refund, booking.refund_amount == null ? null : money.format(booking.refund_amount)],
        ], element);
        const pending = ['pending', 'awaiting_payment'].includes(booking.status);
        const beforeDeadline = !booking.expires_at || Date.parse(booking.expires_at) > Date.now();
        pay.hidden = booking.status !== 'awaiting_payment' || !beforeDeadline;
        const canRequestRefund = booking.status === 'confirmed' && Date.parse(booking.check_in_at) > Date.now()
            && booking.cancellation_policy === 'admin_full_refund_before_check_in' && booking.cancellation_status !== 'pending';
        cancel.hidden = !(pending && beforeDeadline) && !canRequestRefund;
        root.querySelector('[data-booking-detail]').hidden = false;
        const locationPanel = root.querySelector('[data-booked-map-panel]');
        const point = coordinates(booking);
        const permitted = ['confirmed', 'in_progress', 'completed'].includes(booking.status) && point;
        showMap(locationPanel.querySelector('[data-map]'), permitted ? [{ coordinates: point }] : [], 16);
        locationPanel.hidden = !permitted;
        setupBookingReview(root.querySelector('[data-booking-review]'), booking, context);
        const payments = root.querySelector('[data-booking-payments]');
        payments.replaceChildren();
        try {
            const records = await api('get', `${url}/payments`, undefined, true);
            if (!records.length) payments.append(element('p', text.noPayments, 'text-muted mb-0'));
            for (const record of records) {
                const facts = element('dl', '', 'booking-totals border-bottom pb-3 mb-3');
                fillDetails(facts, [[text.transaction, record.payment_reference], [text.type, label(record.transaction_type)],
                    [text.status, label(record.status)], [text.method, label(record.payment_method)],
                    [text.amount, money.format(record.amount)], [text.processed, timestamp(record.processed_at)]], element);
                payments.append(facts);
            }
        } catch (error) { payments.append(element('p', errorMessage(error), 'text-danger')); }
    }
    let busy = false;
    async function run(work, success = '') {
        if (busy) return;
        busy = true;
        const buttons = [refresh, ...pay.querySelectorAll('button'), ...cancel.querySelectorAll('button')];
        buttons.forEach(button => button.disabled = true);
        showStatus(text.loading);
        try { await work(); showStatus(success); }
        catch (error) { showStatus(errorMessage(error), true); }
        finally { busy = false; buttons.forEach(button => button.disabled = false); }
    }
    if (!id) {
        try { await loadList(); } catch (error) { showStatus(errorMessage(error), true); }
        return;
    }
    refresh.addEventListener('click', () => run(loadDetail));
    for (const [form, action, success] of [[pay, 'pay', text.paid], [cancel, 'cancel', text.cancelled]]) {
        form.addEventListener('submit', event => {
            event.preventDefault();
            const data = Object.fromEntries(new FormData(form));
            run(async () => { await api('post', `${url}/${action}`, data, true); await loadDetail(); }, success);
        });
    }
    await run(loadDetail);
}
