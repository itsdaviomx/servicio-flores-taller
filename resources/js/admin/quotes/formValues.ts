import { moneyInput, todayIso } from '@/shared/format';
import { lineAmount, parseMoney, parseQuantity } from '@/shared/money';

import type { Quote, QuoteItemFields, QuoteTermFields } from './api';
import { formatQuantity } from './parts';

/**
 * Conversión entre la API y el formulario de cotización. En pantalla todo es
 * texto ('' = vacío); hacia la API, el texto vacío es null y el servidor
 * valida, calcula y manda.
 */

export const TERM_FIELDS = ['issuedOn', 'validUntil', 'discount', 'notes', 'internalNotes'] as const;

export type TermValues = Record<(typeof TERM_FIELDS)[number], string>;

/** Una partida en el formulario. `key` es solo de la pantalla (React y errores). */
export interface ItemRow {
    key: string;
    serviceId: string | null;
    description: string;
    quantity: string;
    unitPrice: string;
}

let lastKey = 0;

export function newRow(fields: Partial<Omit<ItemRow, 'key'>> = {}): ItemRow {
    lastKey += 1;

    return { key: `item-${lastKey}`, serviceId: null, description: '', quantity: '1', unitPrice: '', ...fields };
}

export function termValues(quote?: Quote): TermValues {
    return {
        issuedOn: quote?.issuedOn ?? todayIso(),
        validUntil: quote?.validUntil ?? '',
        // Sin descuento, el campo queda vacío en lugar de "0.00".
        discount: quote === undefined || quote.discount === '0.00' ? '' : quote.discount,
        notes: quote?.notes ?? '',
        internalNotes: quote?.internalNotes ?? '',
    };
}

/** Partidas de una cotización u orden, listas para editar. */
export function itemRows(source?: Pick<Quote, 'items'>): ItemRow[] {
    return (source?.items ?? []).map((item) =>
        newRow({
            serviceId: item.serviceId,
            description: item.description,
            quantity: formatQuantity(item.quantity),
            unitPrice: item.unitPrice,
        }),
    );
}

function textOrNull(text: string): string | null {
    const trimmed = text.trim();

    return trimmed === '' ? null : trimmed;
}

function termToApi(field: (typeof TERM_FIELDS)[number], text: string): string | null {
    return field === 'discount' ? textOrNull(moneyInput(text)) : textOrNull(text);
}

/** Todas las condiciones, para el alta. */
export function allTerms(values: TermValues): QuoteTermFields {
    return Object.fromEntries(TERM_FIELDS.map((field) => [field, termToApi(field, values[field])]));
}

/** Solo las condiciones que cambiaron, para el Merge Patch. */
export function changedTerms(original: TermValues, values: TermValues): QuoteTermFields {
    return Object.fromEntries(
        TERM_FIELDS.filter((field) => termToApi(field, values[field]) !== termToApi(field, original[field])).map(
            (field) => [field, termToApi(field, values[field])],
        ),
    );
}

export function itemFields(rows: ItemRow[]): QuoteItemFields[] {
    return rows.map((row) => ({
        serviceId: row.serviceId,
        description: textOrNull(row.description),
        quantity: textOrNull(row.quantity),
        unitPrice: textOrNull(moneyInput(row.unitPrice)),
    }));
}

/** Compara lo que se enviaría: un espacio de más o "$" no cuenta como cambio. */
export function itemsChanged(original: ItemRow[], rows: ItemRow[]): boolean {
    const normalize = (list: ItemRow[]) =>
        JSON.stringify(
            itemFields(list).map((item) => ({
                ...item,
                quantity: parseQuantity(item.quantity ?? '')?.toString() ?? item.quantity,
                unitPrice: parseMoney(item.unitPrice ?? '')?.toString() ?? item.unitPrice,
            })),
        );

    return normalize(original) !== normalize(rows);
}

export interface TotalsPreview {
    /** Importe de cada partida, o null si su precio o cantidad aún no son válidos. */
    amounts: (bigint | null)[];
    subtotal: bigint | null;
    discount: bigint | null;
    total: bigint | null;
}

/** Totales mientras se captura (el servidor recalcula al guardar). */
export function previewTotals(rows: ItemRow[], discountText: string): TotalsPreview {
    const amounts = rows.map((row) => {
        const price = parseMoney(row.unitPrice);
        const quantity = parseQuantity(row.quantity);

        return price === null || quantity === null ? null : lineAmount(price, quantity);
    });
    const complete = amounts.every((amount) => amount !== null);
    const subtotal = complete ? amounts.reduce<bigint>((sum, amount) => sum + (amount ?? 0n), 0n) : null;
    const discount = discountText.trim() === '' ? 0n : parseMoney(discountText);

    return {
        amounts,
        subtotal,
        discount,
        total: subtotal === null || discount === null ? null : subtotal - discount,
    };
}
