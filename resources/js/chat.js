import { connectChat } from './echo';

const emojis = ['👍', '❤️', '😂', '😮', '😢', '🙏'];
const base = '/api/v1/conversations';
const tokenKey = 'baytak_access_token';

export function setupContactOwner(root, property, context, user) {
    const button = root.querySelector('[data-contact-owner]');
    const status = root.querySelector('[data-contact-status]');
    if (user?.role !== 'seeker') return;
    button.hidden = false;
    button.addEventListener('click', async () => {
        button.disabled = true;
        status.hidden = true;
        try {
            const chat = await context.api('post', base, { type: 'property', property_id: property.id }, true);
            location.assign(`/messages/${encodeURIComponent(chat.id)}`);
        } catch (error) {
            status.textContent = context.errorMessage(error);
            status.hidden = false;
            button.disabled = false;
        }
    });
}

export function setupChat(root, context, user) {
    const { api, element, errorMessage, language } = context;
    const labels = JSON.parse(root.dataset.chatLabels);
    const t = key => labels[key] || key;
    const $ = selector => root.querySelector(selector);
    const access = $('[data-chat-access]');
    if (!user) {
        access.textContent = t('Chat sign in');
        $('[data-chat-login]').hidden = false;
        return;
    }
    access.hidden = true;
    $('[data-chat-content]').hidden = false;
    $('[data-chat-refresh]').hidden = false;
    $('[data-chat-support]').hidden = user.role === 'admin';

    const id = root.dataset.conversation;
    const path = `${base}/${encodeURIComponent(id)}`;
    const list = $('[data-conversation-list]');
    const thread = $('[data-chat-thread]');
    const messages = $('[data-chat-messages]');
    const form = $('[data-chat-form]');
    const input = form.elements.body;
    const sendButton = form.querySelector('[type="submit"]');
    const sendStatus = $('[data-chat-send-status]');
    const connection = $('[data-chat-connection]');
    const status = $('[data-chat-status]');
    const dates = new Intl.DateTimeFormat(language, { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Amman' });
    const call = (method, url, data, params) => api(method, url, data, true, params);
    const same = (a, b) => String(a) === String(b);
    const time = value => value ? dates.format(new Date(value)) : '';
    let chat = null;
    let listPage = 1;
    let messagePage = 1;
    let reply = null;
    let pending = null;
    let sending = false;
    let echo = null;
    let live = false;
    let refreshTimer = null;
    let refreshing = false;
    let refreshAgain = false;
    let stopped = false;
    let lastRead = null;

    function report(text = '') {
        status.textContent = text;
        status.hidden = !text;
    }

    function button(label, action, disabled = false) {
        const node = element('button', label, 'btn btn-sm btn-outline-primary');
        node.type = 'button';
        node.disabled = disabled;
        node.addEventListener('click', action);
        return node;
    }

    function otherName(record) {
        const other = same(record.participant_one_id, user.id) ? record.participant_two : record.participant_one;
        return other?.full_name || `${t('Conversation')} #${record.id}`;
    }

    function chatType(record) {
        return t(record.type === 'support' ? 'Support conversation' : 'Property conversation');
    }

    function hasActivity(record) {
        const read = same(record.participant_one_id, user.id) ? record.participant_one_last_read_at : record.participant_two_last_read_at;
        const local = same(record.id, id) && lastRead && (!read || lastRead > read) ? lastRead : read;
        return record.last_message_at && (!local || new Date(record.last_message_at) > new Date(local));
    }

    function renderList(data) {
        list.replaceChildren();
        for (const record of data.items) {
            const link = element('a', '', 'baytak-chat-item');
            link.href = `/messages/${encodeURIComponent(record.id)}`;
            if (same(record.id, id)) link.setAttribute('aria-current', 'page');
            const details = [chatType(record), t(record.status), time(record.last_message_at)].filter(Boolean).join(' · ');
            link.append(element('strong', otherName(record)), element('small', details, 'text-muted'));
            if (hasActivity(record)) link.append(element('span', ` • ${t('New activity')}`, 'small fw-bold'));
            list.append(link);
        }
        if (!data.items.length) list.append(element('p', t('No conversations yet.'), 'text-muted px-3'));
        const pages = $('[data-conversation-pages]');
        const current = data.pagination.current_page;
        pages.replaceChildren(
            button(t('Previous'), () => { listPage = current - 1; scheduleRefresh(); }, current <= 1),
            element('span', `${current} / ${data.pagination.last_page}`, 'small align-self-center'),
            button(t('Next'), () => { listPage = current + 1; scheduleRefresh(); }, current >= data.pagination.last_page),
        );
    }

    function chooseReply(message) {
        if (sending) return;
        reply = message;
        $('[data-chat-reply]').hidden = !message;
        $('[data-chat-reply-text]').textContent = message ? `${t('Replying to')}: ${message.body.slice(0, 150)}` : '';
        if (message) input.focus();
    }

    async function react(message, emoji, control) {
        control.disabled = true;
        try {
            const url = `${path}/messages/${message.id}/reaction`;
            await call(emoji ? 'put' : 'delete', url, emoji ? { emoji } : undefined);
            scheduleRefresh();
        } catch (error) {
            report(errorMessage(error));
            scheduleRefresh();
        } finally {
            control.disabled = false;
        }
    }

    function renderMessages(data) {
        const nearBottom = messages.scrollHeight - messages.scrollTop - messages.clientHeight < 100;
        const scroll = messages.scrollTop;
        const wasEmpty = !messages.childElementCount;
        messages.replaceChildren();
        const ordered = [...data.items].reverse();
        for (const message of ordered) {
            const mine = same(message.sender_id, user.id);
            const row = element('div', '', `baytak-message${mine ? ' mine' : ''}`);
            const bubble = element('div', '', 'baytak-message-text');
            if (message.reply_to_id) {
                const quoted = ordered.find(item => same(item.id, message.reply_to_id));
                bubble.append(element('blockquote', `${t('Replying to')}: ${quoted ? quoted.body.slice(0, 150) : `#${message.reply_to_id}`}`, 'small border-start border-2 ps-2 mb-2 text-muted'));
            }
            // Never render user-provided text as HTML.
            bubble.append(element('div', message.body));
            const reactions = message.reactions || [];
            const counts = emojis.map(emoji => [emoji, reactions.filter(item => item.emoji === emoji).length]).filter(([, count]) => count);
            if (counts.length) bubble.append(element('div', counts.map(([emoji, count]) => `${emoji} ${count}`).join('  '), 'small mt-2'));
            const actions = element('div', '', 'baytak-message-actions mt-1');
            actions.append(element('time', time(message.sent_at), 'text-muted small'));
            if (chat.status === 'open') {
                actions.append(button(t('Reply to message'), () => chooseReply(message)));
                const select = element('select', '', 'form-select form-select-sm');
                select.setAttribute('aria-label', t('React to message'));
                const own = reactions.find(item => same(item.user_id, user.id));
                select.append(new Option(own ? t('Remove my reaction') : t('React to message'), ''));
                for (const emoji of emojis) select.append(new Option(emoji, emoji));
                select.value = own?.emoji || '';
                select.addEventListener('change', () => react(message, select.value, select));
                actions.append(select);
            }
            row.append(bubble, actions);
            messages.append(row);
        }
        if (!ordered.length) messages.append(element('p', t('No messages yet.'), 'text-muted'));
        const current = data.pagination.current_page;
        $('[data-message-pages]').replaceChildren(
            button(t('Older messages'), () => { messagePage = current + 1; messages.replaceChildren(); scheduleRefresh(); }, current >= data.pagination.last_page),
            button(t('Newer messages'), () => { messagePage = current - 1; messages.replaceChildren(); scheduleRefresh(); }, current <= 1),
            element('span', `${current} / ${data.pagination.last_page}`, 'small align-self-center'),
            ...(current > 1 ? [button(t('Latest messages'), () => { messagePage = 1; messages.replaceChildren(); scheduleRefresh(); })] : []),
        );
        if (current === 1 && (nearBottom || wasEmpty)) messages.scrollTop = messages.scrollHeight;
        else messages.scrollTop = scroll;
        if (current === 1) $('[data-chat-new]').hidden = true;
    }

    function renderHeader() {
        $('[data-chat-placeholder]').hidden = true;
        thread.hidden = false;
        const name = otherName(chat);
        $('[data-chat-name]').textContent = name;
        $('[data-chat-avatar]').textContent = [...name][0] || '';
        $('[data-chat-type]').textContent = chatType(chat);
        $('[data-chat-thread-status]').textContent = t(chat.status);
        const property = $('[data-chat-property]');
        property.hidden = !chat.property_id;
        if (chat.property_id) property.href = `/properties/${encodeURIComponent(chat.property_id)}`;
        form.hidden = chat.status !== 'open';
        $('[data-chat-closed]').hidden = chat.status === 'open';
    }

    async function refresh() {
        if (stopped) return;
        if (refreshing) { refreshAgain = true; return; }
        refreshing = true;
        try {
            const requestedList = listPage;
            const requestedMessages = messagePage;
            const data = await call('get', base, undefined, { page: requestedList, per_page: 15 });
            if (requestedList !== listPage) { refreshAgain = true; return; }
            if (listPage > data.pagination.last_page) {
                listPage = data.pagination.last_page;
                refreshAgain = true;
                return;
            }
            renderList(data);
            if (!id) return;
            // The selected chat may be an older conversation outside the current list page.
            chat = data.items.find(record => same(record.id, id)) || await call('get', path);
            renderHeader();
            const page = await call('get', `${path}/messages`, undefined, { page: requestedMessages, per_page: 30 });
            if (requestedMessages !== messagePage) { refreshAgain = true; return; }
            if (messagePage > page.pagination.last_page) {
                messagePage = page.pagination.last_page;
                refreshAgain = true;
                return;
            }
            renderMessages(page);
            if (messagePage === 1 && !document.hidden && hasActivity(chat)) {
                await call('patch', `${path}/read`);
                context.refreshNav?.();
                lastRead = chat.last_message_at;
                renderList(data);
            }
        } catch (error) {
            const code = error.response?.status;
            if (code === 401 || code === 403) {
                // Do not keep a private message pane visible after an authorization failure.
                messages.replaceChildren();
                thread.hidden = true;
                list.replaceChildren();
                chat = null;
                stopped = true;
                echo?.disconnect();
                $('[data-chat-support]').hidden = true;
                $('[data-chat-refresh]').hidden = true;
            }
            if (code === 404 && id) {
                chat = null;
                thread.hidden = true;
                $('[data-chat-placeholder]').hidden = false;
                $('[data-chat-placeholder]').textContent = t('Conversation unavailable.');
            }
            report(errorMessage(error));
        } finally {
            refreshing = false;
            if (refreshAgain) { refreshAgain = false; scheduleRefresh(); }
        }
    }

    // Refresh on WebSocket events, initial load, or a user action only.
    // A short debounce coalesces bursts; there is no polling interval.
    function scheduleRefresh() {
        if (stopped) return;
        if (refreshing) { refreshAgain = true; return; }
        if (refreshTimer !== null) return;
        refreshTimer = setTimeout(() => { refreshTimer = null; refresh(); }, 250);
    }

    function startLiveChat() {
        live = false;
        connection.textContent = t('Connecting live chat...');
        connection.classList.remove('text-success');
        try {
            echo = connectChat(sessionStorage.getItem(tokenKey), user.id, conversationId => {
                if (id && messagePage > 1 && (conversationId === null || same(conversationId, id))) $('[data-chat-new]').hidden = false;
                scheduleRefresh();
            }, state => {
                live = state === 'subscribed';
                connection.textContent = t(live ? 'Live chat connected'
                    : state === 'subscription_error' ? 'Live chat could not subscribe. Refresh to retry.'
                    : 'Live chat disconnected. Reconnecting if possible.');
                connection.classList.toggle('text-success', state === 'subscribed');
            });
        } catch {
            connection.textContent = t('Live chat could not subscribe. Refresh to retry.');
        }
    }

    $('[data-chat-refresh]').addEventListener('click', () => {
        report();
        if (!live) { echo?.disconnect(); startLiveChat(); }
        scheduleRefresh();
    });
    $('[data-cancel-reply]').addEventListener('click', () => chooseReply(null));
    $('[data-chat-support]').addEventListener('click', async event => {
        const control = event.currentTarget;
        control.disabled = true;
        report();
        try {
            const support = await call('post', base, { type: 'support' });
            location.assign(`/messages/${encodeURIComponent(support.id)}`);
        } catch (error) {
            report(errorMessage(error));
            control.disabled = false;
        }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const body = input.value.trim();
        if (sending || !body || chat?.status !== 'open') return;
        const replyId = reply?.id || null;
        // Retry an ambiguous network failure with the same client UUID.
        if (!pending || pending.body !== body || pending.reply_to_id !== replyId) {
            pending = { client_message_id: crypto.randomUUID(), body, reply_to_id: replyId };
        }
        sending = true;
        sendButton.disabled = true;
        input.readOnly = true;
        $('[data-cancel-reply]').disabled = true;
        sendStatus.className = 'small mt-2 mb-0 text-muted';
        sendStatus.textContent = t('Checking message...');
        try {
            await call('post', `${path}/messages`, pending);
            pending = null;
            input.value = '';
            sending = false;
            chooseReply(null);
            sendStatus.textContent = '';
            messagePage = 1;
            messages.replaceChildren();
            scheduleRefresh();
        } catch (error) {
            const code = error.response?.status;
            const serverMessage = error.response?.data?.message || '';
            const blocked = code === 422 && serverMessage.startsWith('Message blocked.');
            const unavailable = code === 503 && serverMessage.startsWith('Message moderation unavailable');
            const uncertain = !code || (code >= 500 && !unavailable);
            if (!uncertain) pending = null;
            sendStatus.className = 'small mt-2 mb-0 alert alert-warning';
            sendStatus.textContent = t(blocked ? 'Message blocked. Edit your message to keep communication inside Baytak.'
                : unavailable ? 'Message moderation unavailable. The message was not delivered. Try again later.'
                : uncertain ? 'Message delivery could not be confirmed. Retry the same text to avoid duplicates.'
                : errorMessage(error));
            if (code === 409 || code === 401 || code === 403) scheduleRefresh();
        } finally {
            sending = false;
            sendButton.disabled = false;
            input.readOnly = false;
            $('[data-cancel-reply]').disabled = false;
        }
    });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) scheduleRefresh(); });
    window.addEventListener('pagehide', () => {
        stopped = true;
        clearTimeout(refreshTimer);
        refreshTimer = null;
        echo?.disconnect();
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) { stopped = false; startLiveChat(); scheduleRefresh(); }
    });
    startLiveChat();
    scheduleRefresh();
}
