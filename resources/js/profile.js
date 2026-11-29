const tokenKey = 'baytak_access_token';
const base = '/api/v1/user/profile';
const dashboard = role => `/${role}`;
let avatarUrl;
let avatarVersion = 0;

export function showNavCounts(user) {
    for (const [selector, count] of [['[data-unread-notifications]', user.unread_notifications], ['[data-unread-conversations]', user.unread_conversations]]) {
        const badge = document.querySelector(selector);
        if (!badge) continue;
        badge.hidden = !count;
        badge.textContent = count > 99 ? '99+' : String(count || 0);
    }
}

export async function showAvatar(user) {
    const version = ++avatarVersion;
    if (!user.has_avatar) {
        document.querySelectorAll('[data-avatar-img]').forEach(image => { image.hidden = true; image.removeAttribute('src'); });
        document.querySelectorAll('[data-avatar-icon]').forEach(icon => icon.hidden = false);
        if (avatarUrl) URL.revokeObjectURL(avatarUrl);
        avatarUrl = undefined;
        return;
    }
    try {
        const response = await fetch(`${base}/avatar`, { headers: { Authorization: `Bearer ${sessionStorage.getItem(tokenKey)}` }, cache: 'no-store' });
        if (!response.ok) return;
        const blob = await response.blob();
        if (version !== avatarVersion) return;
        const url = URL.createObjectURL(blob);
        document.querySelectorAll('[data-avatar-img]').forEach(image => { image.src = url; image.hidden = false; });
        document.querySelectorAll('[data-avatar-icon]').forEach(icon => icon.hidden = true);
        if (avatarUrl) URL.revokeObjectURL(avatarUrl);
        avatarUrl = url;
    } catch { /* Keep the profile icon when the image is unavailable. */ }
}

export function configureNavigation(user, context) {
    const { api, errorMessage } = context;
    const role = user.role;
    document.body.dataset.currentRole = role;
    document.querySelector('[data-account-nav]').hidden = false;
    document.querySelector('[data-guest-nav]').hidden = true;
    document.querySelector('[data-public-links]').hidden = true;
    document.querySelector('[data-public-footer]').hidden = true;
    document.querySelectorAll('[data-role-links]').forEach(node => node.hidden = node.dataset.roleLinks !== role);
    document.querySelector('[data-brand-home]').href = role === 'seeker' ? '/bookings' : dashboard(role);
    document.querySelector('[data-profile-link]').href = `${dashboard(role)}/profile`;
    document.querySelectorAll('[data-seeker-action]').forEach(node => node.hidden = role !== 'seeker');
    if (role === 'seeker') {
        document.querySelector('.nav-search').addEventListener('submit', event => {
            event.preventDefault();
            const query = event.currentTarget.elements.q.value.trim();
            if (!query) return;
            sessionStorage.setItem('baytak_ai_nav_query', query);
            window.location.assign(event.currentTarget.action);
        });
    }
    const sidebar = document.getElementById('appSidebar');
    const workspace = ['owner', 'admin'].includes(role);
    sidebar.hidden = !workspace;
    sidebar.querySelectorAll('[data-sidebar-role]').forEach(node => node.hidden = node.dataset.sidebarRole !== role);
    document.querySelector('[data-sidebar-mobile]').hidden = !workspace;
    const collapse = document.querySelector('[data-sidebar-collapse]');
    collapse.hidden = !workspace;
    collapse.addEventListener('click', () => {
        const collapsed = document.body.classList.toggle('sidebar-collapsed');
        collapse.setAttribute('aria-expanded', String(!collapsed));
    });
    document.querySelector('[data-nav-name]').textContent = user.full_name;
    showNavCounts(user);
    showAvatar(user);
    document.querySelectorAll('[data-nav-logout]').forEach(node => node.addEventListener('click', async event => {
        const button = event.currentTarget;
        button.disabled = true;
        try {
            await api('post', '/api/v1/auth/logout', {}, true);
        } catch (error) {
            if (error.response?.status !== 401) {
                const status = document.querySelector('[data-nav-error]');
                status.textContent = errorMessage(error); status.hidden = false; button.disabled = false;
                return;
            }
        }
        sessionStorage.removeItem(tokenKey);
        window.location.replace(role === 'admin' ? '/admin/login' : '/login');
    }));
}

export function setupProfile(root, context, user) {
    const { api, errorMessage } = context;
    const status = root.querySelector('[data-profile-status]');
    const call = (method, url = '', data) => api(method, `${base}${url}`, data, true);
    if (!user) { window.location.replace(root.dataset.role === 'admin' ? '/admin/login' : '/login'); return; }
    if (root.dataset.role !== user.role) { window.location.replace(`${dashboard(user.role)}/profile`); return; }
    const form = root.querySelector('[data-profile-form]');
    const passwordForm = root.querySelector('[data-password-form]');
    const avatarForm = root.querySelector('[data-avatar-form]');
    const removeAvatar = root.querySelector('[data-remove-avatar]');
    function render(data) {
        root.querySelector('[data-profile-name]').textContent = data.full_name;
        root.querySelector('[data-profile-email]').textContent = data.email;
        const role = root.querySelector('[data-profile-role]');
        role.textContent = role.dataset[data.role];
        form.elements.full_name.value = data.full_name;
        root.querySelector('#profile-email').value = data.email;
        form.elements.phone.value = data.phone || '';
        form.elements.phone.disabled = data.role === 'admin';
        form.elements.phone.required = data.role === 'owner';
        root.querySelector('[data-profile-phone]').hidden = data.role === 'admin';
        root.querySelector('[data-profile-preferences]').hidden = data.role !== 'seeker';
        form.elements.email_alerts.checked = data.email_alerts;
        root.querySelector('[data-owner-identity]').hidden = data.role !== 'owner';
        root.querySelector('[data-identity-status]').textContent = data.identity_verified ? root.dataset.verified : root.dataset.unverified;
        passwordForm.hidden = !data.has_password;
        const note = root.querySelector('[data-google-password-note]');
        note.hidden = data.has_password; note.textContent = root.dataset.noPassword;
        document.querySelector('[data-nav-name]').textContent = data.full_name;
        root.querySelector('[data-profile-content]').hidden = false;
        showNavCounts(data);
        removeAvatar.hidden = !data.has_avatar;
    }
    function bind(form, action) {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            const button = form.querySelector('[type=submit]');
            button.disabled = true;
            if (form === avatarForm) removeAvatar.disabled = true;
            status.hidden = true;
            try { await action(); }
            catch (error) { status.textContent = errorMessage(error); status.className = 'alert alert-danger'; status.hidden = false; }
            finally { button.disabled = false; if (form === avatarForm) removeAvatar.disabled = false; }
        });
    }
    const saved = () => { status.textContent = root.dataset.saved; status.className = 'alert alert-success'; status.hidden = false; };
    render(user);
    status.hidden = true;
    bind(form, async () => {
        const data = { full_name: form.elements.full_name.value };
        if (user.role !== 'admin') data.phone = form.elements.phone.value || null;
        if (user.role === 'seeker') data.email_alerts = form.elements.email_alerts.checked;
        render(await call('patch', '', data)); saved();
    });
    bind(avatarForm, async () => {
        const data = await call('post', '/avatar', new FormData(avatarForm));
        avatarForm.reset(); render(data); await showAvatar(data); saved();
    });
    removeAvatar.addEventListener('click', async () => {
        if (!confirm(root.dataset.confirmAvatar)) return;
        removeAvatar.disabled = true;
        const upload = avatarForm.querySelector('[type=submit]');
        upload.disabled = true;
        status.hidden = true;
        try {
            const data = await call('delete', '/avatar');
            avatarForm.reset(); render(data); await showAvatar(data); saved();
        } catch (error) {
            status.textContent = errorMessage(error); status.className = 'alert alert-danger'; status.hidden = false;
        } finally { removeAvatar.disabled = false; upload.disabled = false; }
    });
    bind(passwordForm, async () => {
        await call('patch', '/password', Object.fromEntries(new FormData(passwordForm)));
        sessionStorage.removeItem(tokenKey);
        sessionStorage.setItem('baytak_login_notice', 'passwordChanged');
        window.location.replace(user.role === 'admin' ? '/admin/login' : '/login');
    });
}
