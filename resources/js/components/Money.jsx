import { useMoney } from '@/lib/format';

/**
 * Renders an amount in the school's configured currency.
 *
 * @param {{ value: number|string, decimals?: number }} props
 */
export default function Money({ value, decimals = 2 }) {
    const money = useMoney();

    return money(value, decimals);
}
