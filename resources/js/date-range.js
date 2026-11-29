const dayMs = 86400000;
const date = value => new Date(`${value}T00:00:00Z`);
const iso = value => value.toISOString().slice(0, 10);
const days = (start, end) => (date(end) - date(start)) / dayMs;
const monthStart = value => value.slice(0, 7) + '-01';
const nextMonth = (value, offset = 1) => {
    const month = date(monthStart(value));
    month.setUTCMonth(month.getUTCMonth() + offset);
    return iso(month);
};

// Match Carbon's addMonthsNoOverflow/addYearsNoOverflow in BookingService.
export function rentalEndDate(start, period, duration) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(start) || !Number.isInteger(duration) || duration < 1 || duration > 3650) return '';
    const end = date(start);
    if (!Number.isFinite(end.getTime()) || iso(end) !== start) return '';
    if (period === 'daily' || period === 'weekly') end.setUTCDate(end.getUTCDate() + duration * (period === 'weekly' ? 7 : 1));
    else if (period === 'monthly' || period === 'yearly') {
        const day = end.getUTCDate();
        end.setUTCDate(1);
        end.setUTCMonth(end.getUTCMonth() + duration * (period === 'yearly' ? 12 : 1));
        end.setUTCDate(Math.min(day, new Date(Date.UTC(end.getUTCFullYear(), end.getUTCMonth() + 1, 0)).getUTCDate()));
    } else return '';
    return iso(end);
}

export function rentalDuration(start, end, period) {
    if (!start || !end || end <= start) return null;
    const first = date(start), last = date(end);
    if (!Number.isFinite(first.getTime()) || !Number.isFinite(last.getTime())) return null;
    const months = (last.getUTCFullYear() - first.getUTCFullYear()) * 12 + last.getUTCMonth() - first.getUTCMonth();
    const duration = { daily: days(start, end), weekly: days(start, end) / 7, monthly: months, yearly: months / 12 }[period];
    return rentalEndDate(start, period, duration) === end ? duration : null;
}

// [start, end) is occupied. A departure on the next booking's start date is allowed.
export function overlapsDates(start, end, unavailable) {
    return Boolean(start && end && unavailable.some(range => range.start_date < end && range.end_date > start));
}

export function bindDateRange(form, { language = 'en', price = null, loadUnavailable = null, onChange = () => {} } = {}) {
    const root = form.querySelector('[data-date-range]');
    const dialog = root.querySelector('[data-calendar-dialog]');
    const open = root.querySelector('[data-calendar-open]');
    const months = root.querySelector('[data-calendar-months]');
    const title = root.querySelector('[data-calendar-title]');
    const summary = root.querySelector('[data-calendar-summary]');
    const status = root.querySelector('[data-calendar-status]');
    const startDisplay = root.querySelector('[data-start-display]');
    const endDisplay = root.querySelector('[data-end-display]');
    const min = root.dataset.min, max = root.dataset.max;
    const format = (value, options) => new Intl.DateTimeFormat(language, { timeZone: 'UTC', calendar: 'gregory', ...options }).format(date(value));
    const short = value => value ? format(value, { day: 'numeric', month: 'short', year: 'numeric' }) : root.dataset.choose;
    let start = '', end = '', month = monthStart(min), unavailable = [], availabilityError = false, loading = false;

    function validEnd(value) {
        if (!start || !value || value <= start || value > max || overlapsDates(start, value, unavailable)) return false;
        if (!price) return true;
        const current = price();
        if (!current) return false;
        const duration = rentalDuration(start, value, current.rental_period);
        return duration !== null && duration >= Number(current.min_duration) && duration <= Math.min(3650, Number(current.max_duration ?? 3650));
    }
    function validStart(value) {
        if (value < min || value >= max || overlapsDates(value, iso(new Date(date(value).getTime() + dayMs)), unavailable)) return false;
        if (!price) return true;
        const current = price();
        const firstEnd = current && rentalEndDate(value, current.rental_period, Number(current.min_duration));
        return Boolean(firstEnd && firstEnd <= max && !overlapsDates(value, firstEnd, unavailable));
    }
    function sync() {
        form.elements.start_date.value = start;
        if (price) form.elements.duration.value = end ? String(rentalDuration(start, end, price().rental_period) ?? '') : '';
        else form.elements.end_date.value = end;
        startDisplay.textContent = short(start);
        endDisplay.textContent = short(end);
        title.textContent = start && !end ? root.dataset.end : root.dataset.start;
        summary.textContent = start && end ? `${new Intl.NumberFormat(language).format(days(start, end))} ${root.dataset.nights} · ${short(start)} — ${short(end)}` : start ? short(start) : '';
        onChange();
    }
    function choose(value) {
        if (start && !end && value > start) {
            if (!validEnd(value)) return;
            end = value;
        } else {
            if (!validStart(value)) return;
            start = value; end = '';
        }
        sync(); render();
    }
    function render() {
        months.replaceChildren();
        root.querySelector('[data-calendar-prev]').disabled = month <= monthStart(min);
        root.querySelector('[data-calendar-next]').disabled = nextMonth(month) >= monthStart(max);
        status.textContent = loading ? '' : availabilityError ? root.dataset.error : loadUnavailable ? root.dataset.unavailable : '';
        for (let offset = 0; offset < 2; offset++) {
            const first = nextMonth(month, offset);
            const section = document.createElement('section');
            const heading = document.createElement('h3'); heading.className = 'h6 text-center mb-3'; heading.textContent = format(first, { month: 'long', year: 'numeric' });
            const grid = document.createElement('div'); grid.className = 'bt-calendar-grid';
            for (let weekday = 0; weekday < 7; weekday++) {
                const label = document.createElement('span'); label.className = 'bt-calendar-weekday'; label.textContent = format(`2026-11-${String(22 + weekday).padStart(2, '0')}`, { weekday: 'short' }); grid.append(label);
            }
            for (let blank = 0; blank < date(first).getUTCDay(); blank++) grid.append(document.createElement('span'));
            const count = days(first, nextMonth(first));
            for (let index = 1; index <= count; index++) {
                const value = first.slice(0, 8) + String(index).padStart(2, '0');
                const day = document.createElement('button'); day.type = 'button'; day.className = 'bt-calendar-day';
                day.textContent = new Intl.NumberFormat(language).format(index);
                day.setAttribute('aria-label', short(value));
                day.setAttribute('aria-pressed', String(value === start || value === end));
                const occupied = unavailable.some(range => range.start_date <= value && range.end_date > value);
                day.disabled = loading || !(start && !end && value > start ? validEnd(value) : validStart(value));
                day.classList.toggle('bt-calendar-unavailable', occupied && day.disabled);
                day.classList.toggle('bt-calendar-selected', value === start || value === end);
                day.classList.toggle('bt-calendar-between', Boolean(start && end && start < value && value < end));
                day.addEventListener('click', () => choose(value)); grid.append(day);
            }
            section.append(heading, grid); months.append(section);
        }
    }
    function clear() { start = end = ''; sync(); if (dialog.open) render(); }
    open.addEventListener('click', async () => {
        if (dialog.open) return;
        month = monthStart(start || min);
        if (month >= monthStart(max)) month = nextMonth(monthStart(max), -1);
        loading = Boolean(loadUnavailable);
        render(); dialog.showModal();
        if (!loadUnavailable) return;
        try { unavailable = await loadUnavailable(min, max); availabilityError = false; }
        catch { unavailable = []; availabilityError = true; }
        finally {
            loading = false;
            if (start && (!validStart(start) || (end && !validEnd(end)))) clear();
            if (dialog.open) render();
        }
    });
    root.querySelector('[data-calendar-prev]').addEventListener('click', () => { month = nextMonth(month, -1); render(); });
    root.querySelector('[data-calendar-next]').addEventListener('click', () => { month = nextMonth(month); render(); });
    root.querySelector('[data-calendar-clear]').addEventListener('click', clear);
    root.querySelectorAll('[data-calendar-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
    form.addEventListener('reset', () => setTimeout(clear, 0));
    return {
        dates: () => ({ start_date: start, end_date: end }),
        valid: () => validStart(start) && validEnd(end),
        clear,
        show() { open.click(); },
    };
}
