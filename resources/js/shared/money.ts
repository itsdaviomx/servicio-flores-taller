import { moneyInput } from './format';

/**
 * Importes y cantidades como enteros (centavos y centésimas), sin float.
 * Sirven para mostrar totales mientras se captura; al guardar, el servidor
 * recalcula con las mismas reglas y su resultado es el que vale.
 */

const AMOUNT = /^(\d{1,10})(?:\.(\d{1,2}))?$/;
const QUANTITY = /^(\d{1,6})(?:\.(\d{1,2}))?$/;

function hundredths(text: string, pattern: RegExp): bigint | null {
    const match = pattern.exec(text);

    if (match === null) {
        return null;
    }

    const [, whole = '0', fraction = ''] = match;

    return BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
}

/** "$1,250.5" → 125050n centavos; null si no es un importe válido. */
export function parseMoney(text: string): bigint | null {
    return hundredths(moneyInput(text).trim(), AMOUNT);
}

/** "1.5" → 150n centésimas; vacío es 1. Null si no es válida o es cero. */
export function parseQuantity(text: string): bigint | null {
    const trimmed = text.trim();
    const value = trimmed === '' ? 100n : hundredths(trimmed, QUANTITY);

    return value === null || value === 0n ? null : value;
}

/** Precio × cantidad, redondeado al centavo con medio hacia arriba (igual que `Money::multiply`). */
export function lineAmount(unitPrice: bigint, quantity: bigint): bigint {
    return (unitPrice * quantity + 50n) / 100n;
}

/** 125050n → "1250.50", el formato de la API. */
export function centsToDecimal(cents: bigint): string {
    const sign = cents < 0n ? '-' : '';
    const absolute = cents < 0n ? -cents : cents;

    return `${sign}${absolute / 100n}.${String(absolute % 100n).padStart(2, '0')}`;
}
