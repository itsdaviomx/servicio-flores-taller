import { useState } from 'react';

import { formatMoney } from '@/shared/format';
import { centsToDecimal } from '@/shared/money';
import { Button } from '@/shared/ui/Button';

import type { Service } from '../catalog/api';
import type { CatalogCopy } from '../field/catalog';
import { newRow, type ItemRow } from './formValues';
import { ServicePicker } from './ServicePicker';

type ItemField = 'description' | 'quantity' | 'unitPrice' | 'serviceId';

interface ItemsEditorProps {
    rows: ItemRow[];
    onChange: (rows: ItemRow[]) => void;
    /** Importe de cada partida mientras se captura (null si aún no se puede calcular). */
    amounts: (bigint | null)[];
    /** Errores del servidor de una partida y campo. */
    errorsFor: (row: ItemRow, field: ItemField) => string[];
    /** Captura en campo: el catálogo guardado en el iPad, para elegir sin conexión. */
    catalogCopy?: CatalogCopy | null | undefined;
}

const inputClass =
    'block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base text-slate-900 shadow-xs ' +
    'focus:border-blue-600 focus:outline-2 focus:outline-blue-600/30 aria-invalid:border-red-600 aria-invalid:bg-red-50';

/**
 * Partidas de la cotización: del catálogo (copian nombre y precio, que se
 * pueden ajustar) o libres. Con espacio (iPad horizontal, computadora) se
 * ven como tabla; si no, una tarjeta por partida.
 */
export function ItemsEditor({ rows, onChange, amounts, errorsFor, catalogCopy = null }: ItemsEditorProps) {
    const [picking, setPicking] = useState(false);

    function update(key: string, field: 'description' | 'quantity' | 'unitPrice', value: string) {
        onChange(rows.map((row) => (row.key === key ? { ...row, [field]: value } : row)));
    }

    function addServices(services: Service[]) {
        onChange([
            ...rows,
            ...services.map((service) =>
                newRow({ serviceId: service.id, description: service.name, unitPrice: service.referencePrice ?? '' }),
            ),
        ]);
    }

    function addFree() {
        const row = newRow();
        onChange([...rows, row]);
        // El campo existe hasta el siguiente render.
        requestAnimationFrame(() => document.getElementById(`${row.key}-description`)?.focus());
    }

    // Tabla o tarjetas según el ancho del formulario, no de la pantalla: en el
    // iPad vertical la barra lateral deja poco espacio para la tabla.
    return (
        <div className="@container">
            {rows.length === 0 ? (
                <p className="rounded-lg border border-dashed border-slate-300 px-4 py-6 text-center text-slate-600">
                    Agrega servicios del catálogo o una partida libre (material, refacción…).
                </p>
            ) : (
                <>
                    <div
                        aria-hidden="true"
                        className="hidden gap-3 px-1 pb-1 text-sm font-medium text-slate-600 @xl:grid @xl:grid-cols-[minmax(0,1fr)_5rem_8rem_7rem_2.75rem]"
                    >
                        <span>Descripción</span>
                        <span>Cantidad</span>
                        <span>Precio unitario</span>
                        <span className="text-right">Importe</span>
                        <span />
                    </div>
                    <ol className="space-y-3 @xl:space-y-2">
                        {rows.map((row, index) => (
                            <ItemRowEditor
                                key={row.key}
                                row={row}
                                position={index + 1}
                                amount={amounts[index] ?? null}
                                errorsFor={(field) => errorsFor(row, field)}
                                onField={(field, value) => update(row.key, field, value)}
                                onRemove={() => onChange(rows.filter((item) => item.key !== row.key))}
                            />
                        ))}
                    </ol>
                </>
            )}

            <div className="mt-4 flex flex-col gap-3 sm:flex-row">
                <Button variant="primary" onClick={() => setPicking(true)}>
                    + Del catálogo
                </Button>
                <Button onClick={addFree}>+ Partida libre</Button>
            </div>

            <ServicePicker open={picking} onClose={() => setPicking(false)} onPick={addServices} offlineCopy={catalogCopy} />
        </div>
    );
}

interface ItemRowEditorProps {
    row: ItemRow;
    position: number;
    amount: bigint | null;
    errorsFor: (field: ItemField) => string[];
    onField: (field: 'description' | 'quantity' | 'unitPrice', value: string) => void;
    onRemove: () => void;
}

function ItemRowEditor({ row, position, amount, errorsFor, onField, onRemove }: ItemRowEditorProps) {
    const errors = {
        description: [...errorsFor('description'), ...errorsFor('serviceId')],
        quantity: errorsFor('quantity'),
        unitPrice: errorsFor('unitPrice'),
    };
    const messages = [...errors.description, ...errors.quantity, ...errors.unitPrice];
    const errorId = `${row.key}-errors`;

    function input(field: 'description' | 'quantity' | 'unitPrice', label: string, props: Record<string, string> = {}) {
        const id = `${row.key}-${field}`;
        const invalid = errors[field].length > 0;

        return (
            <div className={field === 'description' ? 'col-span-full @xl:col-span-1' : ''}>
                <label htmlFor={id} className="block text-sm font-medium text-slate-700 @xl:sr-only">
                    {label}
                    <span className="sr-only"> de la partida {position}</span>
                </label>
                <input
                    id={id}
                    value={row[field]}
                    onChange={(event) => onField(field, event.target.value)}
                    autoComplete="off"
                    aria-invalid={invalid || undefined}
                    aria-describedby={invalid ? errorId : undefined}
                    className={`mt-1 @xl:mt-0 ${inputClass} ${field === 'description' ? '' : 'tabular-nums'}`}
                    {...props}
                />
            </div>
        );
    }

    return (
        <li className="rounded-xl border border-slate-200 bg-slate-50/60 p-3 @xl:rounded-none @xl:border-0 @xl:bg-transparent @xl:p-0">
            <div className="grid grid-cols-2 items-end gap-3 @xl:grid-cols-[minmax(0,1fr)_5rem_8rem_7rem_2.75rem] @xl:items-center">
                {input('description', 'Descripción', { autoCapitalize: 'sentences' })}
                {input('quantity', 'Cantidad', { inputMode: 'decimal' })}
                {input('unitPrice', 'Precio unitario', { inputMode: 'decimal', placeholder: '0.00' })}
                <p className="col-span-full flex items-center justify-between text-slate-900 @xl:col-span-1 @xl:block @xl:text-right">
                    <span className="text-sm text-slate-600 @xl:sr-only">Importe</span>
                    <span className="font-medium tabular-nums">{amount === null ? '—' : formatMoney(centsToDecimal(amount))}</span>
                </p>
                <button
                    type="button"
                    onClick={onRemove}
                    aria-label={`Quitar la partida ${position}${row.description.trim() === '' ? '' : `: ${row.description.trim()}`}`}
                    className="col-span-full inline-flex min-h-11 items-center justify-center rounded-lg text-red-700 hover:bg-red-50 @xl:col-span-1"
                >
                    <span className="@xl:hidden">Quitar partida</span>
                    <span aria-hidden="true" className="hidden text-2xl leading-none @xl:inline">
                        ×
                    </span>
                </button>
            </div>
            {row.serviceId !== null && <p className="mt-1 px-1 text-xs text-slate-500">Del catálogo</p>}
            {messages.length > 0 && (
                <ul id={errorId} className="mt-1 px-1 text-sm text-red-700">
                    {messages.map((message) => (
                        <li key={message}>{message}</li>
                    ))}
                </ul>
            )}
        </li>
    );
}
