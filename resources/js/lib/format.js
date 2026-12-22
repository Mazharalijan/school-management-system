import { usePage } from '@inertiajs/react';

/**
 * Format an amount using the school's configured currency symbol, with
 * thousands separators and a fixed number of decimals.
 */
export function formatMoney(value, currency = 'Rs.', decimals = 2) {
    const amount = Number(value || 0);
    const formatted = Math.abs(amount).toLocaleString('en-US', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
    });

    return `${amount < 0 ? '-' : ''}${currency} ${formatted}`;
}

/**
 * Hook returning a money formatter bound to the system currency setting.
 */
export function useMoney() {
    const { props } = usePage();
    const currency = props.system_settings?.currency_symbol || 'Rs.';

    return (value, decimals = 2) => formatMoney(value, currency, decimals);
}

/**
 * Format a date string as "22 Dec 2026". Returns the fallback for empty values.
 */
export function formatDate(value, fallback = '—') {
    if (!value) {
        return fallback;
    }

    const date = new Date(value);
    if (Number.isNaN(date.getTime())) {
        return String(value);
    }

    return date.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}
