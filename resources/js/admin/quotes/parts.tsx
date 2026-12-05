import type { ReactNode } from 'react';

import type { Quote, QuoteStatus } from './api';

export const STATUS_LABELS: Record<QuoteStatus, string> = {
    draft: 'Borrador',
    sent: 'Enviada',
    accepted: 'Aceptada',
    rejected: 'Rechazada',
    expired: 'Vencida',
};

const STATUS_TONES: Record<QuoteStatus, string> = {
    draft: 'bg-slate-100 text-slate-800',
    sent: 'bg-blue-100 text-blue-900',
    accepted: 'bg-emerald-100 text-emerald-900',
    rejected: 'bg-red-100 text-red-900',
    expired: 'bg-amber-100 text-amber-900',
};

export function QuoteStatusBadge({ status }: { status: QuoteStatus }) {
    return (
        <span className={`inline-block rounded-full px-2.5 py-0.5 text-sm font-medium ${STATUS_TONES[status]}`}>
            {STATUS_LABELS[status]}
        </span>
    );
}

/** Cantidad de la API sin ceros de relleno: "1.00" → "1"; "1.50" → "1.5". */
export function formatQuantity(quantity: string): string {
    return quantity.includes('.') ? quantity.replace(/\.?0+$/, '') : quantity;
}

/** Solo borradores y enviadas admiten cambios (docs/api.md). */
export function allowsChanges(quote: Pick<Quote, 'status'>): boolean {
    return quote.status === 'draft' || quote.status === 'sent';
}

/** "Nissan Versa 2019" con lo que traiga la cotización. */
export function quoteVehicleTitle(quote: Pick<Quote, 'vehicle'>): string {
    const { make, model, year } = quote.vehicle;

    return [make, model, year].filter((part) => part !== null).join(' ');
}

/** La lista con su búsqueda, filtro y orden: el detalle regresa ahí. */
let lastList = '/cotizaciones';

export function rememberQuoteList(path: string): void {
    lastList = path;
}

export function quoteListPath(): string {
    return lastList;
}

/** Bloque con título de las pantallas de cotización. */
export function Section({ title, children }: { title: string; children: ReactNode }) {
    return (
        <section className="rounded-xl border border-slate-200 bg-white p-5">
            <h2 className="mb-3 text-lg font-semibold text-slate-900">{title}</h2>
            {children}
        </section>
    );
}
