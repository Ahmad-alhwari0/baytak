import axios from 'axios';
import { bindMapPicker } from './maps';

// All administrator operations use the existing protected endpoints.
export async function setupAdmin(root, context, user) {
    const { api, labels, money, number, element, errorMessage, language } = context;
    const translations = JSON.parse(document.getElementById('admin-labels').textContent);
    const t = key => typeof translations[key] === 'string' ? translations[key] : key;
    const find = selector => root.querySelector(selector);
    const access = find('[data-admin-access]');
    if (!user || user.role !== 'admin') {
        access.textContent = t('This page is for administrators only.');
        find('[data-admin-login]').hidden = false;
        return;
    }
    access.hidden = true;
    find('[data-admin-content]').hidden = false;
    const status = find('[data-admin-status]');
    const box = find('[data-admin-list]');
    const editor = find('[data-admin-editor]');
    const pages = find('[data-admin-pages]');
    const filter = find('[data-admin-filter]');
    const section = root.dataset.section;
    const types = JSON.parse(root.dataset.types);
    const periods = JSON.parse(root.dataset.periods);
    const request = (method, path, data, params) => api(method, `/api/v1/admin${path}`, data, true, params);
    const date = value => value ? String(value).slice(0, 10) : '—';
    const dateTimeFormat = new Intl.DateTimeFormat(language, { timeZone: 'Asia/Amman', dateStyle: 'medium', timeStyle: 'short' });
    const time = value => value && !Number.isNaN(Date.parse(value)) ? dateTimeFormat.format(new Date(value)) : '—';
    const amount = value => value == null ? '—' : money.format(value);
    const name = record => record?.[`name_${language}`] || record?.name_en || record?.name_ar || '';
    const values = form => Object.fromEntries(new FormData(form));
    const nulls = data => Object.fromEntries(Object.entries(data).map(([key, value]) => [key, value === '' ? null : value]));
    let busy = false;
    let currentPage = 1;
    let reload;
    let catalogPicker;

    function say(text, error = false) {
        status.textContent = text;
        status.classList.toggle('text-danger', error);
    }
    async function work(task, success = '') {
        if (busy) return;
        busy = true;
        say(t('Loading admin data...'));
        try {
            await task();
            say(success);
        } catch (error) {
            if (error.response && [401, 403].includes(error.response.status)) {
                say(errorMessage(error), true);
                if (error.response.status === 401) {
                    sessionStorage.removeItem('baytak_access_token');
                    find('[data-admin-content]').hidden = true;
                    access.hidden = false;
                    access.textContent = t('This page is for administrators only.');
                    find('[data-admin-login]').hidden = false;
                }
            } else say(error.response ? errorMessage(error) : error.message || labels.error, true);
        } finally { busy = false; }
    }
    function button(text, action, danger = false) {
        const node = element('button', t(text), `btn btn-sm ${danger ? 'btn-outline-danger' : 'btn-outline-primary'}`);
        node.type = 'button';
        node.addEventListener('click', () => work(action));
        return node;
    }
    function link(text, href) {
        const node = element('a', t(text), 'btn btn-sm btn-outline-primary');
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
            dl.append(element('dt', t(key)), element('dd', String(value), 'text-break preserve-lines'));
        }
        node.append(dl);
    }
    function empty(node) { node.replaceChildren(element('p', t('No records to display.'), 'text-muted')); }
    function actions(node, ...children) {
        const row = element('div', '', 'd-flex flex-wrap gap-2 mt-2');
        row.append(...children); node.append(row);
    }
    function field(key, title, type = 'text', attrs = {}, options = []) {
        const label = element('label', t(title), 'form-label w-100');
        const input = document.createElement(type === 'select' ? 'select' : type === 'textarea' ? 'textarea' : 'input');
        input.name = key;
        input.className = type === 'select' ? 'form-select' : type === 'checkbox' ? 'form-check-input ms-2' : 'form-control';
        if (!['select', 'textarea'].includes(type)) input.type = type;
        for (const [value, text] of options) {
            const option = element('option', t(text)); option.value = value; input.append(option);
        }
        for (const [attribute, value] of Object.entries(attrs)) input[attribute] = value;
        label.append(input);
        return label;
    }
    const choices = items => items.map(item => [item, item]);
    function form(node, title, fields, submit, task, confirmAction = false) {
        const f = element('form', '', 'border rounded p-3 mt-3');
        f.append(element('h3', t(title), 'h6'), ...fields);
        const send = element('button', t(submit), 'btn btn-accent'); send.type = 'submit';
        f.append(send);
        f.addEventListener('submit', event => {
            event.preventDefault();
            if (confirmAction && !window.confirm(t('Confirm this action?'))) return;
            work(async () => { await task(f); }, t('Operation completed.'));
        });
        node.append(f); return f;
    }
    function decisionForm(node, title, options, extraFields, path, payload = {}) {
        return form(node, title, [field('decision', 'Decision', 'select', { required: true }, options), ...extraFields], 'Save changes', async f => {
            const data = { ...nulls(values(f)), ...payload };
            if (data.decision === 'approved') delete data.rejection_reason;
            await request('post', path, data); await reload();
        }, true);
    }
    function mutate(text, method, path, data, danger = false) {
        return button(text, async () => {
            if (!window.confirm(t('Confirm this action?'))) return;
            await request(method, path, data); await reload();
        }, danger);
    }
    async function privateFile(path) {
        const response = await axios.get(path, { responseType: 'blob', headers: { Authorization: `Bearer ${sessionStorage.getItem('baytak_access_token')}`, Accept: 'application/octet-stream' } });
        return response.data;
    }
    function download(text, path, fileName) {
        return button(text, async () => {
            try {
                const blob = await privateFile(path);
                const extension = ({ 'image/jpeg': 'jpg', 'image/png': 'png', 'application/pdf': 'pdf' })[blob.type] || 'bin';
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a'); a.href = url; a.download = `${fileName}.${extension}`; a.click();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
            } catch { throw new Error(t('Download failed.')); }
        });
    }
    function pager(pagination, load) {
        pages.replaceChildren();
        if (pagination.last_page <= 1) return;
        const previous = button('Previous', () => load(pagination.current_page - 1));
        const next = button('Next', () => load(pagination.current_page + 1));
        previous.disabled = pagination.current_page <= 1;
        next.disabled = pagination.current_page >= pagination.last_page;
        pages.append(previous, element('span', `${pagination.current_page} / ${pagination.last_page}`, 'align-self-center'), next);
    }
    async function list(path, render, page = currentPage) {
        const filters = filter ? Object.fromEntries(Object.entries(values(filter)).filter(([, v]) => v !== '')) : {};
        const data = await request('get', path, undefined, { ...filters, page, per_page: 15 });
        currentPage = data.pagination.current_page;
        if (!data.items.length && currentPage > 1) return list(path, render, currentPage - 1);
        box.replaceChildren(...data.items.map(render));
        if (!data.items.length) empty(box);
        pager(data.pagination, target => list(path, render, target));
    }

    function auditCard(record) {
        const card = panel(record.action || `#${record.id}`);
        facts(card, [['User number', record.user_id], ['Audit target', `${record.auditable_type || '—'} #${record.auditable_id ?? '—'}`], ['Created at', time(record.created_at)]]);
        // Only display the already-redacted values returned by the audit API.
        for (const [key, title] of [['old_values', 'Before change'], ['new_values', 'After change']]) {
            if (record[key] != null) {
                card.append(element('h3', t(title), 'h6'), element('pre', JSON.stringify(record[key], null, 2), 'small text-wrap text-break'));
            }
        }
        return card;
    }
    async function dashboard() {
        const data = await request('get', '/dashboard', undefined, { days: find('[data-admin-days]').value });
        const summary = find('[data-admin-summary]');
        summary.replaceChildren();
        for (const [title, value, href] of [
            ['Total users', number.format(data.users.total), '/admin/users'], ['Verified accounts', number.format(data.users.verified)],
            ['Total properties', number.format(data.properties.total), '/admin/properties'], ['Visible properties', number.format(data.properties.visible)],
            ['Total bookings', number.format(data.bookings.total), '/admin/bookings'], ['Pending identities', number.format(data.moderation.identity_pending), '/admin/identity-verifications'],
            ['Pending properties', number.format(data.moderation.property_pending), '/admin/properties'], ['Pending reviews', number.format(data.moderation.review_pending), '/admin/reviews'],
            ['Pending replies', number.format(data.moderation.reply_pending), '/admin/reviews'], ['Property views', number.format(data.analytics.detail_views)],
            ['Total charges', amount(data.payments.charges), '/admin/payments'], ['Total refunds', amount(data.payments.refunds)],
            ['Booking commission', amount(data.payments.booking_commission)], ['Platform-funded discounts', amount(data.payments.platform_discounts)],
            ['Paid payouts', amount(data.payouts.paid), '/admin/payouts'], ['Pending payouts', amount(data.payouts.pending)],
        ]) {
            const col = element('div', '', 'col-sm-6 col-xl-4');
            const card = element('div', '', 'panel h-100');
            card.append(element('p', t(title), 'text-muted small'), element('strong', value, 'h4 d-block'));
            if (href) card.append(link('View record', href));
            col.append(card); summary.append(col);
        }
        const chart = find('[data-admin-chart]'); chart.replaceChildren();
        const max = Math.max(1, ...data.analytics.daily_views.map(day => day.views));
        for (const day of data.analytics.daily_views) {
            const col = element('div', '', 'owner-chart-day'); col.title = `${day.date}: ${day.views}`;
            const bar = element('div', '', 'owner-chart-bar'); bar.style.height = `${day.views / max * 100}px`;
            col.append(element('span', String(day.views)), bar, element('span', day.date.slice(5))); chart.append(col);
        }
        const recent = panel(t('Recent bookings'));
        for (const booking of data.recent_bookings) {
            const row = element('div', '', 'd-flex flex-wrap gap-2 align-items-center justify-content-between border-bottom py-2');
            row.append(element('span', `${booking.booking_reference} · ${t(booking.status)} · ${amount(booking.total_amount)}`), link('View record', `/admin/bookings/${booking.id}`)); recent.append(row);
        }
        if (!data.recent_bookings.length) recent.append(element('p', t('No records to display.')));
        const activity = panel(t('Recent activity'));
        for (const record of data.recent_activity) facts(activity, [['Audit action', record.action], ['User number', record.user_id], ['Created at', time(record.created_at)]]);
        if (!data.recent_activity.length) activity.append(element('p', t('No records to display.')));
        box.replaceChildren(recent, activity);
    }
    function userCard(record) {
        const card = panel(`${record.full_name} · #${record.id}`);
        facts(card, [['Email address', record.email], ['Phone number', record.phone], ['Role', t(record.role)], ['Account status', t(record.status)], ['Email verification date', time(record.email_verified_at)]]);
        if (record.role !== 'admin') form(card, 'Change account status', [field('status', 'Account status', 'select', { value: record.status }, choices(['active','suspended','banned']))], 'Save changes', async f => {
            await request('patch', `/users/${record.id}/status`, values(f)); await reload();
        }, true);
        return card;
    }
    function identityCard(record) {
        const card = panel(`${t('Verification number')} #${record.id}`);
        const path = `/identity-verifications/${record.id}`;
        facts(card, [['User number', record.user_id], ['Verification status', t(record.status)], ['AI verification status', t(record.ai_status)], ['Document expiration date', date(record.document_expires_at)], ['Rejection reason', record.rejection_reason], ['Reviewed at', time(record.reviewed_at)]]);
        actions(card, download('Download front ID', `/api/v1/admin${path}/documents/front`, `identity-${record.id}-front`), download('Download back ID', `/api/v1/admin${path}/documents/back`, `identity-${record.id}-back`));
        if (['pending','under_review'].includes(record.status)) {
            const review = decisionForm(card, 'Review identity', [['approved','Approve identity'],['rejected','Reject identity']], [
                field('legal_full_name','Legal full name','text',{maxLength:150,required:true}),
                field('national_id','National ID (10 digits)','text',{pattern:'[0-9]{10}',maxLength:10,required:true,inputMode:'numeric',autocomplete:'off',dir:'ltr'}),
                field('document_expires_at','Document expiration date','date'), field('rejection_reason','Rejection reason','textarea',{maxLength:1000}),
                field('admin_notes','Admin notes','textarea',{maxLength:2000}),
            ], `${path}/review`);
            function sync() {
                const approve = review.elements.decision.value === 'approved';
                for (const key of ['legal_full_name','national_id','document_expires_at']) { review.elements[key].disabled = !approve; review.elements[key].parentElement.hidden = !approve; }
                review.elements.rejection_reason.required = !approve;
            }
            review.elements.decision.addEventListener('change', sync); sync();
        } else if (record.status === 'approved') form(card, 'Revoke identity', [field('reason','Decision reason','textarea',{required:true,maxLength:1000})], 'Revoke identity', async f => { await request('post', `${path}/revoke`, values(f)); await reload(); }, true);
        return card;
    }
    function propertyCard(record) {
        const card = panel(record.title || `#${record.id}`);
        facts(card, [['Property number', record.id], ['Owner number', record.owner_id], ['Property status', t(record.status)], ['Location', name(record.location)], ['Rejection reason', record.rejection_reason]]);
        actions(card, link('Review property', `/admin/properties/${record.id}`));
        return card;
    }
    async function propertyDetail() {
        const id = Number(root.dataset.property);
        const [record, verifications] = await Promise.all([request('get', `/properties/${id}`), request('get', `/properties/${id}/verifications`)]);
        const card = propertyCard(record);
        facts(card, [['Property description', record.description], ['Property type', labels.types[record.property_type]], ['Furnishing', labels.furnishing[record.furnishing_status]], ['Bedrooms', record.bedrooms], ['Bathrooms', record.bathrooms], ['Area (m²)', record.area], ['Amenities', record.amenities.map(name).join(', ')], ['Exact address', record.address_details]]);
        for (const price of record.prices) facts(card, [['Rental period', t(price.rental_period)], ['Price per period', amount(price.price)]]);
        const photos = panel(t('Property photos'));
        for (const image of record.images) {
            const cell = element('div', '', 'mb-2');
            const show = button(image.is_primary ? 'Primary photo' : 'Show photo', async () => {
                const blob = await privateFile(`/api/v1/private/properties/${id}/images/${Number(image.id)}`);
                if (!['image/jpeg','image/png','image/webp'].includes(blob.type)) throw new Error(t('Photo unavailable'));
                const url = URL.createObjectURL(blob); const img = document.createElement('img');
                img.alt = t('Property photos'); img.className = 'img-fluid rounded d-block mt-2'; img.style.maxHeight = '320px';
                img.onload = img.onerror = () => URL.revokeObjectURL(url); img.src = url;
                cell.querySelector('img')?.remove(); cell.append(img);
            });
            cell.append(show); photos.append(cell);
        }
        const docs = panel(t('Property verification details'));
        for (const v of verifications) {
            facts(docs, [['Verification number', v.id], ['Document type', t(v.document_type)], ['Verification status', t(v.status)], ['AI verification status', t(v.ai_status)], ['Rejection reason', v.rejection_reason], ['Document expiration date', date(v.expires_at)]]);
            docs.append(download('Download ownership document', `/api/v1/admin/property-verifications/${Number(v.id)}/document`, `ownership-${v.id}`));
        }
        if (!verifications.length) docs.append(element('p', t('No document requests.')));
        if (record.status === 'pending_review') {
            const review = decisionForm(docs, 'Review property', [['approved','Approve and publish'],['rejected','Reject property']], [field('rejection_reason','Rejection reason','textarea',{maxLength:1000}), field('document_number','Document number','text',{maxLength:100}), field('expires_at','Document expiration date','date'), field('admin_notes','Admin notes','textarea',{maxLength:2000})], `/properties/${id}/review`);
            const sync = () => {
                const reject = review.elements.decision.value === 'rejected';
                review.elements.rejection_reason.required = reject;
                for (const key of ['document_number','expires_at']) { review.elements[key].disabled = reject; review.elements[key].parentElement.hidden = reject; }
            };
            review.elements.decision.addEventListener('change', sync); sync();
        } else if (record.status === 'published') form(docs, 'Suspend property', [field('reason','Decision reason','textarea',{required:true,maxLength:1000})], 'Suspend property', async f => { await request('post', `/properties/${id}/suspend`, values(f)); await reload(); }, true);
        else if (record.status === 'suspended') docs.append(mutate('Restore to unpublished','post',`/properties/${id}/restore`,undefined,true));
        box.replaceChildren(card, photos, docs);
    }
    function bookingCard(record) {
        const card = panel(`${record.booking_reference} · ${record.property_title || `#${record.property_id}`}`);
        facts(card, [['Booking status', t(record.status)], ['Owner number', record.owner_id], ['Seeker number', record.seeker_id], ['Rental period', t(record.rental_period)], ['Start date', date(record.start_date)], ['End date', date(record.end_date)], ['Final total', amount(record.total_amount)], ['Cancellation request status', t(record.cancellation_status)], ['Cancellation reason', record.cancellation_reason]]);
        if (!root.dataset.booking) actions(card, link('View record', `/admin/bookings/${record.id}`));
        return card;
    }
    async function bookingDetail() {
        const id = Number(root.dataset.booking);
        const [record, payments] = await Promise.all([request('get', `/bookings/${id}`), request('get', `/bookings/${id}/payments`)]);
        const card = bookingCard(record);
        facts(card, [['Owner amount', amount(record.owner_amount)], ['Platform commission', amount(record.commission_amount)], ['Refund amount', amount(record.refund_amount)], ['Admin notes', record.admin_notes]]);
        if (record.cancellation_status === 'pending' && ['confirmed','in_progress','completed'].includes(record.status)) decisionForm(card, 'Review cancellation', [['approved','Approve cancellation and refund'],['rejected','Reject cancellation']], [field('admin_notes','Admin notes','textarea',{maxLength:1000})], `/bookings/${id}/review-cancellation`);
        const paymentSection = panel(t('Booking payments'));
        for (const payment of payments) paymentSection.append(paymentCard(payment));
        if (!payments.length) paymentSection.append(element('p', t('No records to display.')));
        box.replaceChildren(card, paymentSection);
    }
    function paymentCard(payment) {
        const card = panel(payment.payment_reference || `#${payment.id}`);
        facts(card, [['Booking number', payment.booking_id], ['Transaction type', t(payment.transaction_type)], ['Transaction status', t(payment.status)], ['Transaction amount', amount(payment.amount)], ['Payment method', t(payment.payment_method)], ['Processed at', time(payment.processed_at)]]);
        return card;
    }
    function payoutCard(record) {
        const card = panel(`#${record.id}`);
        facts(card, [['Booking number', record.booking_id], ['Owner number', record.owner_id], ['Payout status', t(record.status)], ['Gross amount', amount(record.gross_amount)], ['Platform commission', amount(record.commission_amount)], ['Refund amount', amount(record.refund_amount)], ['Net payout', amount(record.net_amount)], ['Available at', time(record.available_at)], ['Processed at', time(record.processed_at)]]);
        return card;
    }
    function reviewCard(record) {
        const card = panel(`★ ${record.rating} / 5 · #${record.id}`);
        facts(card, [['Booking number', record.booking_id], ['Property number', record.property_id], ['Seeker number', record.seeker_id], ['Review status', t(record.status)], ['Review comment', record.comment], ['Owner reply status', t(record.owner_reply_status)], ['Owner reply', record.owner_reply]]);
        const options = [['published','Publish'],['rejected','Reject'],['hidden','Hide']];
        decisionForm(card, 'Moderate review', options, [], `/reviews/${record.id}/moderate`, {target:'review'});
        if (record.owner_reply && record.status === 'published') decisionForm(card, 'Moderate reply', options, [], `/reviews/${record.id}/moderate`, {target:'reply'});
        return card;
    }
    function moderationCard(record) {
        const card = panel(`#${record.id} · ${t(record.decision)}`);
        facts(card, [['User number', record.user_id], ['Audit target', `${record.moderatable_type} #${record.moderatable_id}`], ['Moderation source', t(record.source)], ['Moderation category', record.category], ['Moderation reason', record.reason], ['Model name', record.model_name], ['Review status', t(record.review_status)], ['Created at', time(record.created_at)]]);
        if (record.review_status === 'pending') card.append(mutate('Mark resolved','patch',`/moderation-logs/${record.id}/resolve`));
        return card;
    }
    function conversationCard(record) {
        const card = panel(`${t('Conversation number')} #${record.id}`);
        facts(card, [['Conversation type', t(record.type)], ['Participant one', record.participant_one_id], ['Participant two', record.participant_two_id], ['Property number', record.property_id], ['Status', t(record.status)], ['Created at', time(record.created_at)]]);
        card.append(mutate(record.status === 'open' ? 'Close conversation' : 'Reopen conversation','patch',`/conversations/${record.id}/status`,{status:record.status === 'open' ? 'closed' : 'open'},record.status === 'open'));
        return card;
    }
    async function settings() {
        const record = await request('get', '/settings/booking');
        editor.replaceChildren();
        const card = panel(t('Booking settings'));
        form(card, 'Booking settings', [
            field('commission_rate','Commission rate (%)','number',{required:true,min:0,max:100,step:'0.01',value:record.commission_rate}),
            field('owner_response_hours','Owner response (hours)','number',{required:true,min:1,max:72,value:record.owner_response_hours}),
            field('payment_window_minutes','Payment window (minutes)','number',{required:true,min:5,max:120,value:record.payment_window_minutes}),
            field('payout_delay_hours','Payout delay (hours)','number',{required:true,min:1,max:168,value:record.payout_delay_hours}),
            field('cancellation_policy','Cancellation policy','select',{value:record.cancellation_policy},choices(['admin_full_refund_before_check_in','admin_no_paid_cancellation'])),
        ], 'Save changes', async source => { await request('patch','/settings/booking',values(source)); await settings(); }, true);
        editor.append(card);
    }
    async function catalog() {
        const isLocation = section === 'locations';
        const records = await request('get', `/${section}`);
        const governors = isLocation ? records.filter(record => record.type === 'governorate') : [];
        function edit(record = null) {
            catalogPicker?.destroy();
            editor.replaceChildren();
            const title = isLocation ? (record ? 'Edit location' : 'Add location') : (record ? 'Edit amenity' : 'Add amenity');
            const fields = [field('name_ar','Arabic name','text',{required:true,maxLength:150,value:record?.name_ar || ''}),field('name_en','English name','text',{required:true,maxLength:150,value:record?.name_en || ''}),field('slug','Slug','text',{required:true,maxLength:150,pattern:'[a-z0-9]+(-[a-z0-9]+)*',value:record?.slug || ''})];
            if (isLocation) {
                fields.push(field('type','Location type','select',{value:record?.type || 'governorate',disabled:!!record},choices(['governorate','area'])),field('parent_id','Parent governorate','select',{value:record?.parent_id || ''},[['','Select a governorate'],...governors.map(g=>[g.id,name(g)])]),field('latitude','Latitude','number',{min:29,max:33.5,step:'any',value:record?.latitude ?? ''}),field('longitude','Longitude','number',{min:34.5,max:39.5,step:'any',value:record?.longitude ?? ''}));
            } else {
                fields.push(field('icon','Icon','text',{maxLength:100,value:record?.icon || ''}));
                const group = element('fieldset','','border rounded p-2 mb-2'); group.append(element('legend',t('Applicable property types'),'h6'), element('p',t('All property types'),'small text-muted'));
                for (const type of types) group.append(field('applicable_types',type,'checkbox',{value:type,checked:record?.applicable_types?.includes(type) || false}));
                fields.push(group);
            }
            fields.push(field('is_active','Active record','checkbox',{checked:record?.is_active ?? true}));
            const card = panel(t(title));
            const f = form(card,title,fields,'Save changes',async source=>{
                const data = nulls(values(source)); data.is_active = source.elements.is_active.checked;
                if (isLocation) {
                    data.type = source.elements.type.value;
                    if (data.type === 'governorate') delete data.parent_id;
                } else {
                    const applicable = new FormData(source).getAll('applicable_types'); data.applicable_types = applicable.length ? applicable : null;
                }
                await request(record?'put':'post', `/${section}${record?`/${record.id}`:''}`,data); await catalog();
            });
            if (isLocation) {
                const sync = () => { const area = f.elements.type.value === 'area'; f.elements.parent_id.disabled = !area; f.elements.parent_id.required = area; f.elements.parent_id.parentElement.hidden = !area; };
                f.elements.type.addEventListener('change',sync); sync();
                const map = document.getElementById('catalog-map-template').content.cloneNode(true);
                f.insertBefore(map, f.querySelector('button[type="submit"]'));
                catalogPicker = bindMapPicker(f);
            }
            if (record) card.append(button('Cancel editing',()=>edit()));
            editor.append(card);
        }
        edit();
        box.replaceChildren();
        for (const record of records) {
            const card = panel(`${name(record)} · #${record.id}`);
            facts(card,[['Arabic name',record.name_ar],['English name',record.name_en],['Slug',record.slug],['Active record',t(record.is_active?'active':'inactive')],...(isLocation?[['Location type',t(record.type)],['Parent governorate',name(governors.find(g=>g.id===record.parent_id))],['Latitude',record.latitude],['Longitude',record.longitude]]:[['Icon',record.icon],['Applicable property types',record.applicable_types?.map(t).join(', ') || t('All property types')]])]);
            actions(card,button(isLocation?'Edit location':'Edit amenity',()=>{edit(record);editor.scrollIntoView({block:'start'});}),...(record.is_active?[mutate('Deactivate record','delete',`/${section}/${record.id}`,undefined,true)]:[]));
            box.append(card);
        }
        if (!records.length) empty(box);
    }
    function discountCard(record) {
        const card = panel(record.name);
        facts(card,[['Coupon code (optional)',record.code],['Discount scope',t(record.scope==='platform'?'All platform properties':record.scope==='owner_properties'?'All owner properties':'One property')],['Property number',record.property_id],['Discount funding',t(record.funded_by)],['Discount value',record.discount_type==='percentage'?`${record.value}%`:amount(record.value)],['Minimum booking amount',amount(record.minimum_amount)],['Maximum discount amount',amount(record.maximum_discount)],['Usage limit',record.usage_limit],['Limit per user',record.per_user_limit],['Rental period',t(record.rental_period)],['Starts at (Jordan time)',time(record.starts_at)],['Ends at (Jordan time)',time(record.ends_at)],['Status',t(record.is_active?'Discount active':'Discount inactive')]]);
        card.append(mutate(record.is_active?'Deactivate discount':'Activate discount','patch',`/discounts/${record.id}`,{is_active:!record.is_active})); return card;
    }
    function discountEditor() {
        const card = panel(t('Create discount'));
        const f = form(card,'Create discount',[
            field('name','Discount name','text',{required:true,maxLength:100}),field('code','Coupon code (optional)','text',{maxLength:40,pattern:'[A-Za-z0-9_\\-]+'}),field('scope','Discount scope','select',{},[['platform','All platform properties'],['property','One property']]),field('property_id','Property number','number',{min:1}),field('discount_type','Discount type','select',{},[['percentage','Percentage'],['fixed','Fixed amount']]),field('value','Discount value','number',{min:0.001,max:100,step:'0.001',required:true}),
            ...[['minimum_amount','Minimum booking amount'],['maximum_discount','Maximum discount amount']].map(([key,title])=>field(key,title,'number',{min:0.001,max:999999999.999,step:'0.001'})),
            ...[['usage_limit','Usage limit'],['per_user_limit','Limit per user']].map(([key,title])=>field(key,title,'number',{min:1,max:1000000})),field('rental_period','Rental period','select',{},[['','All rental periods'],...choices(periods)]),field('first_booking_only','First booking only','checkbox'),field('starts_at','Starts at (Jordan time)','datetime-local',{required:true}),field('ends_at','Ends at (Jordan time)','datetime-local',{required:true}),
        ],'Create discount',async source=>{
            const data=nulls(values(source)); data.first_booking_only=source.elements.first_booking_only.checked;
            if(data.scope!=='property')delete data.property_id;
            for(const key of ['starts_at','ends_at'])data[key]=new Date(`${data[key]}:00+03:00`).toISOString().slice(0,19).replace('T',' ');
            await request('post','/discounts',data); source.reset(); sync(); await reload();
        });
        function sync(){const property=f.elements.scope.value==='property'; f.elements.property_id.disabled=!property; f.elements.property_id.required=property; f.elements.property_id.parentElement.hidden=!property; f.elements.value.max=f.elements.discount_type.value==='percentage'?'100':'999999999.999';}
        f.elements.scope.addEventListener('change',sync); f.elements.discount_type.addEventListener('change',sync); sync(); editor.append(card);
    }
    const renderers={users:userCard,'identity-verifications':identityCard,properties:propertyCard,bookings:bookingCard,payments:paymentCard,payouts:payoutCard,reviews:reviewCard,discounts:discountCard,'moderation-logs':moderationCard,conversations:conversationCard,'audit-logs':auditCard};
    if(section==='overview') { reload=dashboard; find('[data-admin-days]').addEventListener('change',()=>work(reload)); }
    else if(section==='settings') reload=settings;
    else if(section==='locations'||section==='amenities') reload=catalog;
    else if(section==='properties'&&root.dataset.property) reload=propertyDetail;
    else if(section==='bookings'&&root.dataset.booking) reload=bookingDetail;
    else { reload=()=>list(`/${section}`,renderers[section]); if(section==='discounts')discountEditor(); }
    filter?.addEventListener('submit',event=>{event.preventDefault();currentPage=1;work(reload);});
    await work(reload);
}
