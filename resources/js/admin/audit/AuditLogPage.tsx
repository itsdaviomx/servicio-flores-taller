import { useSearchParams } from 'react-router';

import { todayIso } from '@/shared/format';
import { ChoiceSelect, useUrlChoice } from '@/shared/ui/list';
import { PageHeader } from '@/shared/ui/PageHeader';

import { AuditList } from './AuditEntries';
import type { AuditFilters } from './api';

const TYPES = [
    { value: 'todo', label: 'Todo', entity: undefined },
    { value: 'pagos', label: 'Pagos', entity: 'payment' },
    { value: 'cotizaciones', label: 'Cotizaciones', entity: 'quote' },
    { value: 'ordenes', label: 'Órdenes', entity: 'work_order' },
    { value: 'colaboradores', label: 'Colaboradores', entity: 'assignment' },
    { value: 'clientes', label: 'Clientes y vehículos', entity: 'customer,vehicle' },
    { value: 'links', label: 'Links del portal', entity: 'portal_link' },
    { value: 'fotos', label: 'Fotos', entity: 'photo' },
] as const;

type TypeFilter = (typeof TYPES)[number]['value'];

const isDay = (value: string | null): value is string => value !== null && /^\d{4}-\d{2}-\d{2}$/.test(value);

/** `?desde=` y `?hasta=`: días del taller; uno mal escrito se ignora. */
function useUrlDay(name: string): [string, (day: string) => void] {
    const [params, setParams] = useSearchParams();
    const raw = params.get(name);

    function set(day: string) {
        setParams(
            (previous) => {
                const next = new URLSearchParams(previous);

                if (isDay(day)) {
                    next.set(name, day);
                } else {
                    next.delete(name);
                }

                return next;
            },
            { replace: true },
        );
    }

    return [isDay(raw) ? raw : '', set];
}

function DayInput({
    id,
    label,
    value,
    onChange,
    min,
    max,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (day: string) => void;
    min?: string | undefined;
    max?: string | undefined;
}) {
    return (
        <div>
            <label htmlFor={id} className="block text-sm text-slate-600">
                {label}
            </label>
            <input
                id={id}
                type="date"
                value={value}
                min={min}
                max={max}
                onChange={(event) => onChange(event.target.value)}
                className="mt-1 block min-h-12 w-full rounded-lg border border-slate-300 bg-white px-3 text-base sm:w-auto"
            />
        </div>
    );
}

/**
 * La bitácora del taller: pagos, precios, decisiones del cliente, bajas y
 * links, con quién y cuándo. Solo lectura.
 */
export function AuditLogPage() {
    const [type, setType] = useUrlChoice<TypeFilter>(
        'tipo',
        TYPES.map((option) => option.value),
    );
    const [from, setFrom] = useUrlDay('desde');
    const [to, setTo] = useUrlDay('hasta');
    const today = todayIso();
    const entity = TYPES.find((option) => option.value === type)?.entity;
    const filters: AuditFilters = {
        ...(entity === undefined ? {} : { entity }),
        ...(from === '' ? {} : { from }),
        // Un rango al revés no tiene resultados: se toma solo el inicio.
        ...(to === '' || (from !== '' && to < from) ? {} : { to }),
    };

    return (
        <>
            <PageHeader title="Bitácora" subtitle="Quién cambió dinero, precios o decisiones, y cuándo." />

            <div className="mb-6 grid grid-cols-2 gap-3 sm:flex sm:flex-wrap sm:items-end">
                <div className="col-span-2 sm:col-span-1">
                    <ChoiceSelect id="tipo" label="Mostrar" value={type} onChange={setType} options={TYPES} />
                </div>
                <DayInput id="desde" label="Desde" value={from} onChange={setFrom} max={to === '' ? today : to} />
                <DayInput id="hasta" label="Hasta" value={to} onChange={setTo} min={from === '' ? undefined : from} max={today} />
            </div>

            <section aria-label="Cambios" className="rounded-xl border border-slate-200 bg-white p-5">
                <AuditList
                    filters={filters}
                    showContext
                    emptyText={
                        from === '' && to === '' && type === 'todo'
                            ? 'Aún no hay cambios registrados.'
                            : 'No hay cambios con estos filtros.'
                    }
                />
            </section>
        </>
    );
}
