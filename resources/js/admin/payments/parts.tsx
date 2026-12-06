import { formatMoney, todayIso } from '@/shared/format';

import type { PaymentMethod } from './api';

export const METHOD_LABELS: Record<PaymentMethod, string> = {
    cash: 'Efectivo',
    transfer: 'Transferencia',
    card: 'Tarjeta',
};

export const METHODS = ['cash', 'transfer', 'card'] as const satisfies readonly PaymentMethod[];

/** Cómo va la cuenta de una orden, según su saldo ("2000.00", "0.00", "-200.00"). */
export type BalanceState = 'owing' | 'paid' | 'credit';

export function balanceState(balance: string): BalanceState {
    if (balance.startsWith('-')) {
        return 'credit';
    }

    return /^0+(\.0+)?$/.test(balance) ? 'paid' : 'owing';
}

/** "-200.00" → "200.00": lo que queda a favor del cliente. */
export function absoluteAmount(amount: string): string {
    return amount.replace(/^-/, '');
}

/** El saldo en palabras del taller: "Debe $2,000.00", "Pagada", "A favor del cliente: $200.00". */
export function balanceLabel(balance: string): string {
    switch (balanceState(balance)) {
        case 'owing':
            return `Debe ${formatMoney(balance)}`;
        case 'paid':
            return 'Pagada';
        case 'credit':
            return `A favor del cliente: ${formatMoney(absoluteAmount(balance))}`;
    }
}

/** Vista previa mientras se captura: cómo queda la cuenta con este pago. */
export function afterPaymentLabel(balance: string): string {
    switch (balanceState(balance)) {
        case 'owing':
            return `Después de este pago queda debiendo ${formatMoney(balance)}.`;
        case 'paid':
            return 'Con este pago queda pagada.';
        case 'credit':
            return `Con este pago quedan ${formatMoney(absoluteAmount(balance))} a favor del cliente.`;
    }
}

export const BALANCE_TONES: Record<BalanceState, string> = {
    owing: 'text-amber-900',
    paid: 'text-emerald-800',
    credit: 'text-blue-800',
};

const tagClass = 'inline-block rounded-full px-2 py-0.5 text-xs font-medium';

export function DepositTag() {
    return <span className={`${tagClass} bg-slate-100 text-slate-800`}>Anticipo</span>;
}

export function InvoicedTag({ invoiceNumber }: { invoiceNumber: string | null }) {
    return (
        <span className={`${tagClass} bg-emerald-100 text-emerald-900`}>
            Facturado{invoiceNumber === null ? '' : ` · ${invoiceNumber}`}
        </span>
    );
}

export function CancelledTag() {
    return <span className={`${tagClass} bg-red-100 text-red-900`}>Cancelado</span>;
}

/** El mes en curso en el dispositivo: "2026-12". */
export function currentMonth(now: Date = new Date()): string {
    return todayIso(now).slice(0, 7);
}

/** "2026-12" + 1 → "2027-01". */
export function shiftMonth(month: string, delta: number): string {
    const [year = 0, monthNumber = 1] = month.split('-').map(Number);
    const index = year * 12 + (monthNumber - 1) + delta;

    return `${Math.floor(index / 12)}-${String((index % 12) + 1).padStart(2, '0')}`;
}

export function isMonth(value: string | null): value is string {
    return value !== null && /^2\d{3}-(0[1-9]|1[0-2])$/.test(value);
}

const monthFormat = new Intl.DateTimeFormat('es-MX', { month: 'long', year: 'numeric', timeZone: 'UTC' });

/** "2026-12" → "diciembre de 2026". */
export function formatMonth(month: string): string {
    const [year = 0, monthNumber = 1] = month.split('-').map(Number);

    return monthFormat.format(new Date(Date.UTC(year, monthNumber - 1, 1)));
}
