import type { ReactNode } from 'react';

/** Bloque de la página del cliente; `flat` dentro de otro bloque (sin marco propio). */
export function Card({ title, flat = false, children }: { title?: string | undefined; flat?: boolean; children: ReactNode }) {
    return (
        <section className={flat ? 'p-5' : 'rounded-2xl border border-slate-200 bg-white p-5'}>
            {title !== undefined && <h2 className="mb-3 text-lg font-semibold text-slate-900">{title}</h2>}
            {children}
        </section>
    );
}

/** Dato con su etiqueta ("Entrega estimada: 12 dic 2026"). */
export function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex items-baseline justify-between gap-4 py-1">
            <dt className="text-slate-600">{label}</dt>
            <dd className="text-right font-medium text-slate-900">{children}</dd>
        </div>
    );
}

export function Badge({ tone, children }: { tone: 'amber' | 'emerald' | 'red' | 'blue'; children: ReactNode }) {
    const tones = {
        amber: 'bg-amber-100 text-amber-900',
        emerald: 'bg-emerald-100 text-emerald-900',
        red: 'bg-red-100 text-red-900',
        blue: 'bg-blue-100 text-blue-900',
    };

    return <span className={`inline-block rounded-full px-2.5 py-0.5 text-sm font-medium ${tones[tone]}`}>{children}</span>;
}
