// Los formularios de adelantos admiten importes españoles y decimales con punto, igual que Money::toCents.
const euros = new Intl.NumberFormat('es-ES', { useGrouping: 'always' });

export function cents(value) {
    const input = value.trim();
    const grouped = /^\d{1,3}(?:\.\d{3}){1,4}(?:,\d{1,2})?$/.test(input);
    if (!grouped && !/^\d{1,15}(?:[.,]\d{1,2})?$/.test(input)) return null;
    const [whole, fraction = ''] = (grouped ? input.replaceAll('.', '') : input).split(/[.,]/);
    return BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
}

export function display(amount) {
    return euros.format(amount / 100n) + ',' + String(amount % 100n).padStart(2, '0');
}
