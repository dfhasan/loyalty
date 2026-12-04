import { usePage } from '@inertiajs/vue3';

// Arabic UI keeps Latin digits so codes, counts and dates line up with the rest of the app.
const intlLocale = () => (usePage().props.locale === 'ar' ? 'ar-u-nu-latn' : 'en-GB');

export function formatDate(iso, options = { dateStyle: 'medium' }) {
    if (!iso) return '—';
    return new Intl.DateTimeFormat(intlLocale(), options).format(new Date(iso));
}

export function formatDateTime(iso) {
    return formatDate(iso, { dateStyle: 'medium', timeStyle: 'short' });
}

/** "3 days ago" / "in 2 hours", falling back to a date after a month. */
export function fromNow(iso) {
    if (!iso) return '—';
    const seconds = (new Date(iso).getTime() - Date.now()) / 1000;
    const abs = Math.abs(seconds);
    if (abs > 60 * 60 * 24 * 30) return formatDate(iso);
    const rtf = new Intl.RelativeTimeFormat(intlLocale(), { numeric: 'auto' });
    const [value, unit] = abs < 60 ? [seconds, 'second']
        : abs < 3600 ? [seconds / 60, 'minute']
            : abs < 86400 ? [seconds / 3600, 'hour']
                : [seconds / 86400, 'day'];
    return rtf.format(Math.round(value), unit);
}
