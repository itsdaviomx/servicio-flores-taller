import { formatMoney, formatQuantity } from '@/shared/format';

/** Una partida como la manda la API (cotización u orden). */
export interface Item {
    description: string;
    quantity: string;
    unitPrice: string;
    amount: string;
}

interface ItemsTableProps {
    items: readonly Item[];
    subtotal: string;
    discount: string;
    total: string;
}

/** Partidas y totales de solo lectura (cotización u orden). */
export function ItemsTable({ items, subtotal, discount, total }: ItemsTableProps) {
    return (
        <>
            {items.length === 0 ? (
                <p className="text-slate-600">Sin partidas todavía.</p>
            ) : (
                <table className="w-full text-left">
                    <thead className="sr-only md:not-sr-only">
                        <tr className="border-b border-slate-200 text-sm text-slate-600">
                            <th scope="col" className="pb-2 font-medium">
                                Descripción
                            </th>
                            <th scope="col" className="pb-2 text-right font-medium">
                                Cantidad
                            </th>
                            <th scope="col" className="pb-2 pl-4 text-right font-medium">
                                Precio unitario
                            </th>
                            <th scope="col" className="pb-2 pl-4 text-right font-medium">
                                Importe
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-200">
                        {items.map((item, index) => (
                            // Una fila en iPad; en el celular, descripción arriba y números abajo.
                            <tr key={index} className="grid grid-cols-[1fr_auto] gap-x-3 py-3 md:table-row">
                                <td className="col-span-full break-words text-slate-900 md:py-3 md:pr-4">
                                    {item.description}
                                </td>
                                <td className="text-sm text-slate-600 tabular-nums md:py-3 md:text-right md:text-base md:text-slate-900">
                                    {formatQuantity(item.quantity)}
                                    <span className="md:hidden"> × {formatMoney(item.unitPrice)}</span>
                                </td>
                                <td className="hidden tabular-nums md:table-cell md:py-3 md:pl-4 md:text-right">
                                    {formatMoney(item.unitPrice)}
                                </td>
                                <td className="text-right font-medium tabular-nums md:py-3 md:pl-4">
                                    {formatMoney(item.amount)}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}

            <dl className="mt-4 ml-auto max-w-xs space-y-1 border-t border-slate-200 pt-4">
                <Total label="Subtotal" amount={subtotal} />
                {discount !== '0.00' && <Total label="Descuento" amount={`-${discount}`} />}
                <Total label="Total" amount={total} strong />
            </dl>
            <p className="mt-2 text-right text-sm text-slate-500">Precios con IVA incluido.</p>
        </>
    );
}

function Total({ label, amount, strong = false }: { label: string; amount: string; strong?: boolean }) {
    return (
        <div className={`flex items-center justify-between gap-4 ${strong ? 'text-lg font-semibold' : ''}`}>
            <dt className={strong ? '' : 'text-slate-600'}>{label}</dt>
            <dd className="tabular-nums">{formatMoney(amount)}</dd>
        </div>
    );
}
