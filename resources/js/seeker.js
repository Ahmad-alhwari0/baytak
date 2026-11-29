// Seeker pages use the same authenticated APIs and property cards as Discover.
const tokenKey = 'baytak_access_token';
const ratingFields = ['rating', 'cleanliness_rating', 'accuracy_rating', 'communication_rating', 'location_rating', 'value_rating'];

export function reviewData(form) {
    const data = { comment: form.elements.comment.value.trim() || null };
    for (const field of ratingFields) {
        const value = form.elements[field].value;
        data[field] = value === '' ? null : Number(value);
    }
    return data;
}

function setStatus(node, text, error = false) {
    node.textContent = text;
    node.classList.toggle('text-danger', error);
}

async function withButton(button, status, context, work, success = '') {
    if (button.disabled) return;
    button.disabled = true;
    setStatus(status, context.labels.seeker.loading);
    try {
        await work();
        setStatus(status, success);
    } catch (error) {
        setStatus(status, context.errorMessage(error), true);
    } finally {
        button.disabled = false;
    }
}

export function setupFavoriteButton(button, property, context, user) {
    if (!button || user?.role !== 'seeker') return;
    const { api, labels } = context;
    const text = labels.seeker;
    const status = context.element('span', '', 'small');
    status.setAttribute('role', 'status');
    button.after(status);
    button.hidden = false;
    button.addEventListener('click', () => withButton(button, status, context, async () => {
        await api('put', `/api/v1/favorites/${property.id}`, {}, true);
        button.textContent = text.savedProperty;
    }, text.done));
}

// A name keyword is not supported by the saved-search API. Do not silently drop it.
export function savedFilters(params) {
    const filters = {};
    for (const key of ['location_id', 'property_type', 'furnishing_status', 'rental_period', 'min_price', 'max_price', 'bedrooms', 'latitude', 'longitude', 'radius_km']) {
        const value = params.get(key)?.trim();
        if (value) filters[key] = value;
    }
    const amenities = params.getAll('amenity_ids[]').filter(Boolean).map(Number);
    if (amenities.length) filters.amenity_ids = amenities;
    return filters;
}

export function setupManualSave(form, context, user) {
    if (!form || user?.role !== 'seeker') return;
    const { api, labels } = context;
    const text = labels.seeker;
    const status = form.querySelector('[data-save-status]');
    const params = new URLSearchParams(location.search);
    const button = form.querySelector('button[type="submit"]');
    form.hidden = false;
    form.addEventListener('submit', event => {
        event.preventDefault();
        if (params.get('q')?.trim()) return setStatus(status, text.keywordNote, true);
        const filters = savedFilters(params);
        if (!Object.keys(filters).length) return setStatus(status, text.manualNote, true);
        withButton(button, status, context, async () => {
            await api('post', '/api/v1/saved-searches', { name: form.elements.name.value.trim(), filters }, true);
            form.reset();
        }, text.done);
    });
}

export async function setupSeeker(root, context, user) {
    const { api, get, labels, number, element, card } = context;
    const text = labels.seeker;
    const section = root.dataset.section;
    const access = root.querySelector('[data-seeker-access]');
    if (!user || (section !== 'notifications' && user.role !== 'seeker')) {
        access.textContent = user ? text.seekerOnly : text.login;
        root.querySelector('[data-seeker-login]').hidden = Boolean(user);
        return;
    }
    access.hidden = true;
    root.querySelector('[data-seeker-content]').hidden = false;
    const status = root.querySelector('[data-seeker-status]');
    const list = root.querySelector('[data-seeker-list]');
    const params = { per_page: 12, page: 1 };
    const call = (method, path, data, query) => api(method, `/api/v1${path}`, data, true, query);
    const fetchList = (path, query = params) => call('get', path, undefined, query);
    const time = value => value ? new Date(value).toLocaleString(context.language, { timeZone: 'Asia/Amman' }) : '';
    const caption = (value, className = 'small text-muted') => element('p', value, className);
    const panel = () => element('article', '', 'panel');
    const link = (title, href) => { const a = element('a', title, 'btn btn-outline-primary'); a.href = href; return a; };
    const button = (title, work, className = 'btn btn-outline-primary', feedback = status, success = '') => {
        const node = element('button', title, className);
        node.type = 'button';
        node.addEventListener('click', () => withButton(node, feedback, context, work, success));
        return node;
    };
    const checkbox = (name, title, checked) => {
        const field = document.createElement('input');
        field.type = 'checkbox'; field.name = name; field.checked = Boolean(checked); field.className = 'form-check-input me-2';
        const label = element('label', '', 'form-check-label d-block');
        label.append(field, document.createTextNode(title));
        return label;
    };
    let catalogs;
    async function criteria(container, filters) {
        // Show names, not database IDs, whenever a catalog entry is available.
        if (!catalogs) catalogs = Promise.all([get('/api/v1/locations'), get('/api/v1/amenities')]).catch(() => [[], []]);
        const [locations, amenities] = await catalogs;
        const named = (rows, id) => {
            const row = rows.find(item => Number(item.id) === Number(id));
            return row?.[`name_${context.language}`] || row?.name_en || id;
        };
        const facts = [];
        for (const [key, raw] of Object.entries(filters || {})) {
            if (['latitude', 'longitude'].includes(key)) continue;
            let value = raw;
            if (key === 'location_id') value = named(locations, raw);
            if (key === 'amenity_ids') value = raw.map(id => named(amenities, id)).join(', ');
            if (key === 'property_type') value = labels.types[raw] || raw;
            if (key === 'furnishing_status') value = labels.furnishing[raw] || raw;
            if (key === 'rental_period') value = labels.periods[raw] || raw;
            facts.push(element('span', `${text[key] || key}: ${value}`));
        }
        container.replaceChildren(...facts);
        container.classList.add('property-facts');
    }
    function pages(nav, pagination, load, feedback = status) {
        nav.replaceChildren();
        nav.hidden = pagination.last_page <= 1;
        if (nav.hidden) return;
        for (const [offset, title] of [[-1, labels.previous], [1, labels.next]]) {
            const target = pagination.current_page + offset;
            if (target >= 1 && target <= pagination.last_page) nav.append(button(title, () => load(target), 'btn btn-outline-primary', feedback));
        }
        nav.append(element('span', `${number.format(pagination.current_page)} / ${number.format(pagination.last_page)}`, 'align-self-center text-muted'));
    }
    async function favorites(page = 1) {
        params.page = page;
        const data = await fetchList('/favorites');
        if (!data.items.length && page > 1) return favorites(page - 1);
        const cards = root.querySelector('[data-property-list]');
        const listStatus = root.querySelector('[data-list-status]');
        cards.replaceChildren();
        for (const favorite of data.items) {
            const property = favorite.property;
            const fragment = card(property, '', false);
            const body = fragment.querySelector('.prop-body');
            const form = document.createElement('form');
            form.className = 'border-top pt-2 mt-2 d-grid gap-2';
            form.append(checkbox('price_drop_alert_enabled', text.priceAlert, favorite.price_drop_alert_enabled));
            const select = document.createElement('select');
            select.name = 'watched_rental_period'; select.className = 'form-select';
            select.setAttribute('aria-label', text.choosePeriod);
            const first = element('option', text.choosePeriod); first.value = ''; select.append(first);
            for (const price of property.prices.filter(price => price.is_active)) {
                const option = element('option', labels.periods[price.rental_period]); option.value = price.rental_period; select.append(option);
            }
            select.value = favorite.watched_rental_period || '';
            const save = element('button', text.save, 'btn btn-outline-primary'); save.type = 'submit';
            const feedback = caption(''); feedback.setAttribute('role', 'status');
            form.append(select, save, button(text.remove, async () => {
                if (!window.confirm(text.confirmRemove)) return;
                await call('delete', `/favorites/${property.id}`); await favorites(params.page);
            }, 'btn btn-outline-danger', feedback), feedback);
            form.addEventListener('submit', event => {
                event.preventDefault();
                if (form.elements.price_drop_alert_enabled.checked && !select.value) return setStatus(feedback, text.choosePeriod, true);
                withButton(save, feedback, context, () => call('put', `/favorites/${property.id}`, {
                    price_drop_alert_enabled: form.elements.price_drop_alert_enabled.checked,
                    watched_rental_period: select.value || null,
                }), text.done);
            });
            body.append(form); cards.append(fragment);
        }
        listStatus.textContent = data.items.length ? `${text.favorites}: ${number.format(data.pagination.total)}` : text.empty;
        pages(root.querySelector('[data-pagination]'), data.pagination, favorites);
    }
    let activeMatch;
    async function renderMatches(data, title, loadPage) {
        const matchPanel = root.querySelector('[data-match-panel]');
        matchPanel.hidden = false;
        root.querySelector('[data-match-heading]').textContent = title;
        const list = matchPanel.querySelector('[data-property-list]');
        list.replaceChildren();
        for (const item of data.items) {
            const fragment = card(item.property, '', true);
            fragment.querySelector('.prop-body').prepend(element('strong', `${text.score}: ${number.format(item.match_score)}%`, 'eyebrow'));
            list.append(fragment);
        }
        const feedback = matchPanel.querySelector('[data-list-status]');
        feedback.textContent = data.items.length ? `${labels.results}: ${number.format(data.pagination.total)}` : labels.empty;
        pages(matchPanel.querySelector('[data-pagination]'), data.pagination, loadPage);
    }
    async function saved(page = 1) {
        params.page = page;
        const data = await fetchList('/saved-searches');
        if (!data.items.length && page > 1) return saved(page - 1);
        list.replaceChildren();
        for (const record of data.items) {
            const item = panel();
            const form = document.createElement('form'); form.className = 'row g-3 align-items-end';
            const title = element('h2', record.name, 'h5');
            const filters = element('div', '', 'mb-3'); criteria(filters, record.filters);
            const input = document.createElement('input'); input.name = 'name'; input.value = record.name; input.maxLength = 100; input.required = true; input.className = 'form-control';
            const name = element('label', text.searchName, 'col-md-6'); name.append(input);
            const score = document.createElement('input'); score.type = 'number'; score.name = 'minimum_match_score'; score.min = '75'; score.max = '100'; score.value = record.minimum_match_score; score.required = true; score.className = 'form-control';
            const minimum = element('label', text.minimum, 'col-md-6'); minimum.append(score);
            const flags = element('div', '', 'col-12 d-flex flex-wrap gap-3');
            flags.append(checkbox('alerts_enabled', text.alerts, record.alerts_enabled), checkbox('price_drop_alert_enabled', text.priceAlert, record.price_drop_alert_enabled), checkbox('is_active', text.active, record.is_active));
            const feedback = caption(''); feedback.setAttribute('role', 'status');
            const actions = element('div', '', 'col-12 d-flex flex-wrap gap-2');
            const save = element('button', text.save, 'btn btn-accent'); save.type = 'submit';
            const matches = async (page = 1) => {
                const data = await fetchList(`/saved-searches/${record.id}/matches`, { page, per_page: 12 });
                activeMatch = record.id;
                await renderMatches(data, title.textContent, matches);
                root.querySelector('[data-match-panel]').scrollIntoView({ block: 'start' });
            };
            actions.append(save, button(text.matches, () => matches(), 'btn btn-outline-primary', feedback), button(text.remove, async () => {
                if (!window.confirm(text.confirmRemove)) return;
                await call('delete', `/saved-searches/${record.id}`);
                if (activeMatch === record.id) root.querySelector('[data-match-panel]').hidden = true;
                await saved(params.page);
            }, 'btn btn-outline-danger', feedback));
            form.append(name, minimum, flags, actions);
            form.addEventListener('submit', event => {
                event.preventDefault();
                withButton(save, feedback, context, async () => {
                    const result = await call('patch', `/saved-searches/${record.id}`, {
                        name: input.value.trim(), minimum_match_score: Number(score.value),
                        alerts_enabled: form.elements.alerts_enabled.checked,
                        price_drop_alert_enabled: form.elements.price_drop_alert_enabled.checked,
                        is_active: form.elements.is_active.checked,
                    });
                    title.textContent = result.name;
                    if (activeMatch === record.id) root.querySelector('[data-match-panel]').hidden = true;
                }, text.done);
            });
            item.append(title, filters, form, feedback); list.append(item);
        }
        if (!data.items.length) list.append(caption(text.empty));
        pages(root.querySelector('[data-seeker-pages]'), data.pagination, saved);
    }
    let currentHistoryId;
    async function aiResults(data, historyId, filters) {
        currentHistoryId = historyId;
        await criteria(root.querySelector('[data-match-filters]'), filters);
        root.querySelector('[data-save-ai]').hidden = !historyId;
        const load = async page => {
            const result = await call('post', '/properties/match', { filters, minimum_match_score: 75, page, per_page: 12 });
            await renderMatches(result, text.matches, load);
        };
        await renderMatches(data, text.matches, load);
    }
    async function history(page = 1) {
        params.page = page;
        const data = await fetchList('/ai/search-history');
        list.replaceChildren();
        for (const record of data.items) {
            const item = panel();
            item.append(element('h2', record.original_query, 'h6 preserve-lines'), caption(`${text[record.status] || record.status} · ${time(record.created_at)}`));
            if (record.status === 'completed' && record.parsed_filters) {
                const filters = element('div', '', 'mb-3'); criteria(filters, record.parsed_filters); item.append(filters);
                item.append(button(text.matches, async () => {
                    const result = await call('post', '/properties/match', { filters: record.parsed_filters, minimum_match_score: 75, per_page: 12 });
                    await aiResults(result, record.id, record.parsed_filters);
                    root.querySelector('[data-match-panel]').scrollIntoView({ block: 'start' });
                }));
            }
            list.append(item);
        }
        if (!data.items.length) list.append(caption(text.empty));
        pages(root.querySelector('[data-seeker-pages]'), data.pagination, history);
    }
    async function ai() {
        const form = root.querySelector('[data-ai-search]');
        const aiStatus = root.querySelector('[data-ai-status]');
        // Submit once after an explicit navbar search, without keeping the query in the URL.
        const navQuery = sessionStorage.getItem('baytak_ai_nav_query');
        sessionStorage.removeItem('baytak_ai_nav_query');
        form.elements.query.value = (navQuery || new URLSearchParams(location.search).get('q') || '').slice(0, 1000);
        const save = root.querySelector('[data-save-ai]');
        form.addEventListener('submit', event => {
            event.preventDefault();
            withButton(form.querySelector('button'), aiStatus, context, async () => {
                root.querySelector('[data-match-panel]').hidden = true;
                currentHistoryId = undefined;
                try {
                    const result = await call('post', '/ai/search', { query: form.elements.query.value.trim(), per_page: 12 });
                    await aiResults(result, result.history_id, result.filters);
                } finally { await history(); }
            });
        });
        save.addEventListener('submit', event => {
            event.preventDefault();
            if (!currentHistoryId) return;
            withButton(save.querySelector('button'), aiStatus, context, async () => {
                await call('post', '/saved-searches', { name: save.elements.name.value.trim(), history_id: currentHistoryId });
                save.reset();
            }, text.done);
        });
        const clear = root.querySelector('[data-clear-history]');
        clear.addEventListener('click', () => withButton(clear, status, context, async () => {
            if (!window.confirm(text.confirmHistory)) return;
            await call('delete', '/ai/search-history');
            currentHistoryId = undefined;
            root.querySelector('[data-match-panel]').hidden = true;
            await history();
        }));
        if (navQuery?.trim()) form.requestSubmit();
        else await history();
    }
    async function notifications(page = 1) {
        params.page = page;
        const unread = root.querySelector('[data-unread-only]').checked;
        const data = await fetchList('/notifications', { ...params, unread: unread ? 1 : 0 });
        const badge = document.querySelector('[data-unread-notifications]');
        if (badge) { badge.hidden = !data.unread_count; badge.textContent = data.unread_count > 99 ? '99+' : String(data.unread_count); }
        if (!data.items.length && page > 1) return notifications(page - 1);
        root.querySelector('[data-unread-count]').textContent = `${text.unread}: ${number.format(data.unread_count)}`;
        list.replaceChildren();
        for (const record of data.items) {
            const item = panel();
            item.append(element('h2', record.title, 'h6'), caption(record.body, 'preserve-lines'), caption(time(record.created_at)));
            const actions = element('div', '', 'd-flex flex-wrap gap-2');
            if (!record.read_at) actions.append(button(text.markRead, async () => { await call('patch', `/notifications/${record.id}/read`); await notifications(params.page); }));
            else actions.append(element('span', text.read, 'text-muted small align-self-center'));
            if (user.role === 'seeker' && record.data?.booking_id) actions.append(link(text.viewBooking, `/bookings/${encodeURIComponent(record.data.booking_id)}`));
            if (record.data?.property_id) actions.append(link(text.viewProperty, `/properties/${encodeURIComponent(record.data.property_id)}`));
            if (record.data?.conversation_id) actions.append(link(text.viewConversation, `/messages/${encodeURIComponent(record.data.conversation_id)}`));
            actions.append(button(text.remove, async () => {
                if (!window.confirm(text.confirmRemove)) return;
                await call('delete', `/notifications/${record.id}`); await notifications(params.page);
            }, 'btn btn-outline-danger'));
            item.append(actions); list.append(item);
        }
        if (!data.items.length) list.append(caption(text.empty));
        pages(root.querySelector('[data-seeker-pages]'), data.pagination, notifications);
    }
    async function reviews(page = 1) {
        params.page = page;
        const data = await fetchList('/reviews');
        if (!data.items.length && page > 1) return reviews(page - 1);
        list.replaceChildren();
        for (const review of data.items) {
            const item = panel();
            item.append(element('h2', `${text.rating}: ${number.format(review.rating)} / 5`, 'h5'), caption(`${text.reviewStatus}: ${text[review.status] || review.status} · ${time(review.created_at)}`));
            if (review.comment) item.append(caption(review.comment, 'preserve-lines'));
            if (review.owner_reply && review.owner_reply_status === 'published') item.append(caption(`${text.reply}: ${review.owner_reply}`, 'preserve-lines'));
            const actions = element('div', '', 'd-flex flex-wrap gap-2');
            actions.append(link(text.viewBooking, `/bookings/${review.booking_id}`), link(text.viewProperty, `/properties/${review.property_id}`));
            const feedback = caption(''); feedback.setAttribute('role', 'status');
            const editable = ['pending', 'published', 'rejected'].includes(review.status) && Date.parse(review.created_at) >= Date.now() - 48 * 3600000;
            if (editable) {
                const form = document.getElementById('review-edit-template').content.cloneNode(true).querySelector('form');
                for (const field of [...ratingFields, 'comment']) form.elements[field].value = review[field] ?? '';
                form.hidden = true;
                const edit = element('button', text.edit, 'btn btn-outline-primary'); edit.type = 'button'; edit.addEventListener('click', () => { form.hidden = !form.hidden; });
                actions.append(edit);
                form.addEventListener('submit', event => {
                    event.preventDefault();
                    withButton(form.querySelector('button'), status, context, async () => {
                        await call('patch', `/reviews/${review.id}`, reviewData(form)); await reviews(params.page);
                    }, text.reviewSaved);
                });
                item.append(form);
            }
            actions.append(button(text.remove, async () => {
                if (!window.confirm(text.confirmRemove)) return;
                await call('delete', `/reviews/${review.id}`); await reviews(params.page);
            }, 'btn btn-outline-danger', feedback));
            item.append(actions, feedback); list.append(item);
        }
        if (!data.items.length) list.append(caption(text.empty));
        pages(root.querySelector('[data-seeker-pages]'), data.pagination, reviews);
    }
    setStatus(status, text.loading);
    try {
        if (section === 'favorites') await favorites();
        if (section === 'saved') await saved();
        if (section === 'ai') await ai();
        if (section === 'reviews') await reviews();
        if (section === 'notifications') {
            root.querySelector('[data-unread-only]').addEventListener('change', async () => {
                try { await notifications(); } catch (error) { setStatus(status, context.errorMessage(error), true); }
            });
            const all = root.querySelector('[data-read-all]');
            all.addEventListener('click', () => withButton(all, status, context, async () => { await call('patch', '/notifications/read-all'); await notifications(); }));
            await notifications();
        }
        setStatus(status, '');
    } catch (error) {
        setStatus(status, context.errorMessage(error), true);
        if (error.response?.status === 401) sessionStorage.removeItem(tokenKey);
    }
}

export function setupBookingReview(form, booking, context) {
    if (!form) return;
    const feedback = form.querySelector('[data-review-feedback]');
    form.hidden = form.dataset.submitted === 'true' || booking.status !== 'completed' || !booking.completed_at || Date.parse(booking.completed_at) < Date.now() - 30 * 86400000;
    if (form.hidden) return;
    form.onsubmit = event => {
        event.preventDefault();
        withButton(form.querySelector('button'), feedback, context, async () => {
            await context.api('post', `/api/v1/bookings/${booking.id}/review`, reviewData(form), true);
            form.reset();
            form.dataset.submitted = 'true';
            form.hidden = true;
            const message = context.element('p', context.labels.seeker.reviewSaved, 'alert alert-success mt-3');
            message.setAttribute('role', 'status');
            form.after(message);
        }, context.labels.seeker.reviewSaved);
    };
}
