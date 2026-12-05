import { useState } from 'react';

import { formatMoney } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { Sheet } from '@/shared/ui/Sheet';
import { ErrorState, LoadingState } from '@/shared/ui/states';

import { useServiceList, type Service } from '../catalog/api';

/** Sin acentos ni mayúsculas: "pintura" encuentra "Pintura de puertas". */
function normalize(text: string): string {
    return text.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
}

interface ServicePickerProps {
    open: boolean;
    onClose: () => void;
    onPick: (services: Service[]) => void;
}

/**
 * Elegir servicios del catálogo para agregarlos como partidas: se marcan
 * varios y se agregan de una vez. Solo los disponibles al cotizar. El
 * catálogo casi siempre cabe en una página (100), así que la búsqueda filtra
 * aquí, sin esperar a la red.
 */
export function ServicePicker({ open, onClose, onPick }: ServicePickerProps) {
    const [text, setText] = useState('');
    const [selected, setSelected] = useState<Service[]>([]);
    const list = useServiceList('', 'active');

    const services = list.data?.pages.flatMap((page) => page.data) ?? [];
    // Cada palabra en cualquier parte: "reparacion defensa" encuentra "Reparación de defensa trasera".
    const words = normalize(text).split(/\s+/).filter((word) => word !== '');
    const visible = services.filter((service) => {
        const haystack = normalize(`${service.name} ${service.category}`);

        return words.every((word) => haystack.includes(word));
    });
    const groups = [...new Set(visible.map((service) => service.category))];

    function close() {
        setText('');
        setSelected([]);
        onClose();
    }

    function toggle(service: Service) {
        setSelected((current) =>
            current.some((item) => item.id === service.id)
                ? current.filter((item) => item.id !== service.id)
                : [...current, service],
        );
    }

    return (
        <Sheet
            open={open}
            title="Agregar del catálogo"
            onClose={close}
            footer={
                <>
                    <Button onClick={close}>Cancelar</Button>
                    <Button
                        variant="primary"
                        disabled={selected.length === 0}
                        onClick={() => {
                            onPick(selected);
                            close();
                        }}
                    >
                        {selected.length === 0
                            ? 'Agregar'
                            : `Agregar ${selected.length} ${selected.length === 1 ? 'servicio' : 'servicios'}`}
                    </Button>
                </>
            }
        >
            <label htmlFor="service-search" className="sr-only">
                Buscar en el catálogo
            </label>
            <input
                id="service-search"
                type="search"
                autoComplete="off"
                enterKeyHint="search"
                placeholder="Buscar servicio o categoría"
                value={text}
                onChange={(event) => setText(event.target.value)}
                className="mb-4 block w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-base focus:border-blue-600 focus:outline-2 focus:outline-blue-600/30"
            />

            {list.isPending ? (
                <LoadingState />
            ) : list.isError ? (
                <ErrorState error={list.error} onRetry={() => void list.refetch()} />
            ) : visible.length === 0 ? (
                <p className="py-6 text-center text-slate-600">
                    {services.length === 0 ? 'No hay servicios disponibles en el catálogo.' : `Nada coincide con “${text.trim()}”.`}
                </p>
            ) : (
                <div className="space-y-4">
                    {groups.map((category) => (
                        <fieldset key={category}>
                            <legend className="mb-1 text-sm font-semibold text-slate-700">{category}</legend>
                            <ul className="divide-y divide-slate-200 rounded-lg border border-slate-200">
                                {visible
                                    .filter((service) => service.category === category)
                                    .map((service) => {
                                        const checked = selected.some((item) => item.id === service.id);

                                        return (
                                            <li key={service.id}>
                                                <label
                                                    className={`flex min-h-12 cursor-pointer items-center gap-3 px-3 py-2 ${checked ? 'bg-blue-50' : ''}`}
                                                >
                                                    <input
                                                        type="checkbox"
                                                        checked={checked}
                                                        onChange={() => toggle(service)}
                                                        className="size-5 shrink-0 accent-blue-700"
                                                    />
                                                    <span className="min-w-0 flex-1 break-words text-slate-900">{service.name}</span>
                                                    <span className="shrink-0 text-sm text-slate-600 tabular-nums">
                                                        {service.referencePrice === null ? 'Sin precio' : formatMoney(service.referencePrice)}
                                                    </span>
                                                </label>
                                            </li>
                                        );
                                    })}
                            </ul>
                        </fieldset>
                    ))}
                    {list.hasNextPage && (
                        <Button className="w-full" onClick={() => void list.fetchNextPage()} disabled={list.isFetchingNextPage}>
                            {list.isFetchingNextPage ? 'Cargando…' : 'Ver más servicios'}
                        </Button>
                    )}
                </div>
            )}
        </Sheet>
    );
}
