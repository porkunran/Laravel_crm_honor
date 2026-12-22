import { resumeSession } from './errors';

const pad = (number) => String(number).padStart(2, '0');
const toIso = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

/** Reads a typed dd/mm/yyyy date; returns null for anything that is not a real date. */
const parseIndianDate = (text) => {
    const match = /^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/.exec(text.trim());
    if (!match) return null;

    const [day, month, year] = match.slice(1).map(Number);
    const date = new Date(year, month - 1, day);

    return date.getDate() === day && date.getMonth() === month - 1 ? date : null;
};

export function registerComponents(Alpine) {
    Alpine.data('snackbars', (initial) => ({
        items: [],
        nextId: 1,
        init() {
            if (initial) this.push({ type: 'success', message: initial });
        },
        push({ type = 'success', message, reference = null, retry = null }) {
            // The same message twice in a row is one snackbar, not a stack.
            this.items = this.items.filter((item) => item.message !== message);

            const id = this.nextId++;
            this.items.push({ id, type, message, reference, retry });

            if (type === 'success') setTimeout(() => this.close(id), 4000);
            if (type === 'warning') setTimeout(() => this.close(id), 8000);
        },
        close(id) {
            this.items = this.items.filter((item) => item.id !== id);
        },
        runRetry(item) {
            this.close(item.id);
            item.retry();
        },
    }));

    Alpine.data('connectionBanners', () => ({
        offline: !navigator.onLine,
        signedOut: false,
        init() {
            window.addEventListener('offline', () => this.setOffline(true));
            window.addEventListener('online', () => this.setOffline(false));
            window.addEventListener('session-ended', () => (this.signedOut = true));
            window.addEventListener('focus', () => this.checkSession());
            this.setOffline(this.offline);
        },
        setOffline(offline) {
            this.offline = offline;
            document.documentElement.toggleAttribute('data-offline', offline);
            Alpine.store('connection').offline = offline;
        },
        async checkSession() {
            if (this.signedOut && (await resumeSession().catch(() => false))) this.signedOut = false;
        },
    }));

    Alpine.store('connection', { offline: !navigator.onLine });

    Alpine.data('combobox', ({ options, value = null }) => ({
        options,
        value,
        open: false,
        search: '',
        active: 0,
        get selected() {
            return this.options.find((option) => String(option.value) === String(this.value)) ?? null;
        },
        get filtered() {
            const term = this.search.trim().toLowerCase();
            return term ? this.options.filter((option) => option.label.toLowerCase().includes(term)) : this.options;
        },
        show() {
            if (this.open) return;
            this.open = true;
            this.search = '';
            this.active = Math.max(0, this.options.indexOf(this.selected));
        },
        hide() {
            this.open = false;
            this.search = '';
        },
        move(step) {
            if (!this.open) return this.show();
            this.active = Math.min(Math.max(this.active + step, 0), Math.max(this.filtered.length - 1, 0));
            this.$nextTick(() => this.$refs.list.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' }));
        },
        choose(option) {
            if (!option) return;
            this.value = option.value;
            this.hide();
        },
        clear() {
            this.value = null;
            this.$refs.input.focus();
        },
    }));

    // The chart library is loaded only by screens that show a chart.
    Alpine.data('chart', ({ label, names, values, links, colour, type, height }) => ({
        chart: null,
        async init() {
            const { default: ApexCharts } = await import('apexcharts');
            if (!this.$root.isConnected) return;

            const token = (name) => getComputedStyle(document.documentElement).getPropertyValue(`--color-${name}`).trim();
            const open = (index) => links[index] && (window.location = links[index]);

            this.chart = new ApexCharts(this.$root, {
                chart: {
                    type, height, fontFamily: 'inherit', foreColor: token('muted'), background: 'transparent',
                    toolbar: { show: false }, zoom: { enabled: false }, animations: { enabled: false }, sparkline: { enabled: false },
                    events: { markerClick: (event, context, { dataPointIndex }) => open(dataPointIndex), dataPointSelection: (event, context, { dataPointIndex }) => open(dataPointIndex) },
                },
                series: [{ name: label, data: values }],
                colors: [token(`chart-${colour}`)],
                stroke: type === 'bar' ? { width: 0 } : { width: 2, curve: 'straight' },
                fill: type === 'area' ? { type: 'solid', opacity: 0.12 } : { type: 'solid', opacity: 1 },
                markers: { size: 0, hover: { size: 5 }, strokeColors: token('surface') },
                plotOptions: { bar: { columnWidth: '60%', borderRadius: 4, borderRadiusApplication: 'end' } },
                dataLabels: { enabled: false },
                grid: { borderColor: token('line'), strokeDashArray: 0, padding: { left: 8, right: 8, top: -12, bottom: 0 } },
                xaxis: { categories: names, tickAmount: Math.min(6, names.length), axisBorder: { show: false }, axisTicks: { show: false }, tooltip: { enabled: false }, labels: { rotate: 0, hideOverlappingLabels: true, style: { fontSize: '11px' } } },
                yaxis: { min: 0, max: Math.max(...values) < 4 ? 4 : undefined, tickAmount: 4, forceNiceScale: true, labels: { formatter: (value) => Math.round(value).toLocaleString('en-IN'), style: { fontSize: '11px' } } },
                tooltip: { theme: document.documentElement.classList.contains('dark') ? 'dark' : 'light', y: { formatter: (value) => value.toLocaleString('en-IN') } },
                legend: { show: false },
            });
            this.chart.render();
        },
        destroy() {
            this.chart?.destroy();
        },
    }));

    // Waits while the person is typing or has another panel open, so the pop-up never takes their work away.
    Alpine.data('matchPopup', () => ({
        shown: false,
        timer: null,
        init() {
            this.check();
            this.timer = setInterval(() => this.check(), 2000);
        },
        destroy() {
            clearInterval(this.timer);
        },
        check() {
            if (this.shown) return;
            const typing = document.activeElement?.matches('input, textarea, select, [contenteditable]');
            const panel = [...document.querySelectorAll('[role="dialog"]')].some((dialog) => dialog !== this.$root && dialog.checkVisibility());
            this.shown = !typing && !panel && !window.hasUnsavedChanges();
        },
    }));

    Alpine.data('datePicker', ({ value = null, min = null, max = null }) => ({
        value, // yyyy-mm-dd, what the server receives
        text: '', // dd/mm/yyyy, what the person sees
        open: false,
        invalid: false,
        month: new Date(),
        focused: null,
        init() {
            this.render();
            this.$watch('value', () => this.render());
        },
        render() {
            const date = this.value ? new Date(`${this.value}T00:00:00`) : null;
            this.text = date ? date.toLocaleDateString('en-GB') : '';
            this.month = new Date((date ?? new Date()).getFullYear(), (date ?? new Date()).getMonth(), 1);
        },
        toggle() {
            this.open = !this.open;
            if (this.open) this.focusDay(this.value ?? toIso(new Date()));
        },
        close() {
            this.open = false;
            this.$refs.input.focus();
        },
        commitText() {
            if (this.text.trim() === '') {
                this.invalid = false;
                this.value = null;
                return;
            }
            const date = parseIndianDate(this.text);
            this.invalid = !date || !this.allowed(toIso(date));
            if (!this.invalid) this.value = toIso(date);
        },
        allowed(iso) {
            return (!min || iso >= min) && (!max || iso <= max);
        },
        get title() {
            return this.month.toLocaleDateString('en-IN', { month: 'long', year: 'numeric' });
        },
        get days() {
            const offset = (this.month.getDay() + 6) % 7; // weeks start on Monday
            return Array.from({ length: 42 }, (_, index) => {
                const date = new Date(this.month.getFullYear(), this.month.getMonth(), index - offset + 1);
                const iso = toIso(date);
                return {
                    iso,
                    day: date.getDate(),
                    label: date.toLocaleDateString('en-IN', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
                    outside: date.getMonth() !== this.month.getMonth(),
                    today: iso === toIso(new Date()),
                    disabled: !this.allowed(iso),
                };
            });
        },
        shiftMonth(step) {
            this.month = new Date(this.month.getFullYear(), this.month.getMonth() + step, 1);
            this.focused = null;
        },
        focusDay(iso) {
            const date = new Date(`${iso}T00:00:00`);
            this.month = new Date(date.getFullYear(), date.getMonth(), 1);
            this.focused = iso;
            this.$nextTick(() => this.$refs.grid.querySelector(`[data-date="${iso}"]`)?.focus());
        },
        moveFocus(step) {
            const date = new Date(`${this.focused ?? this.value ?? toIso(new Date())}T00:00:00`);
            date.setDate(date.getDate() + step);
            this.focusDay(toIso(date));
        },
        pick(day) {
            if (day.disabled) return;
            this.value = day.iso;
            this.invalid = false;
            this.close();
        },
    }));
}
