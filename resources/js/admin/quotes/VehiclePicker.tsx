import { useEffect, useState } from 'react';
import { Link } from 'react-router';

import { Button } from '@/shared/ui/Button';
import { ErrorState, LoadingState } from '@/shared/ui/states';

import { useVehicleList, type Vehicle } from '../customers/api';
import { PlateBadge, vehicleTitle } from '../customers/vehicleParts';

/** El texto ya tranquilo: espera 300 ms sin teclear antes de buscar. */
function useDebounced(text: string, delay = 300): string {
    const [value, setValue] = useState(text);

    useEffect(() => {
        const timer = setTimeout(() => setValue(text), delay);

        return () => clearTimeout(timer);
    }, [text, delay]);

    return value;
}

interface VehiclePickerProps {
    onPick: (vehicle: Vehicle) => void;
    errors: string[];
}

/** Buscar el vehículo a cotizar por placas, serie, marca o modelo. */
export function VehiclePicker({ onPick, errors }: VehiclePickerProps) {
    const [text, setText] = useState('');
    const q = useDebounced(text.trim());
    const list = useVehicleList(q, '-createdAt');
    const vehicles = list.data?.pages[0]?.data ?? [];
    const invalid = errors.length > 0;

    return (
        <div>
            <label htmlFor="field-vehicleId" className="block text-sm font-medium text-slate-700">
                Busca el vehículo
                <span className="text-red-700" aria-hidden="true">
                    {' '}
                    *
                </span>
            </label>
            <input
                id="field-vehicleId"
                type="search"
                autoComplete="off"
                enterKeyHint="search"
                placeholder="Placas, serie, marca o modelo"
                value={text}
                onChange={(event) => setText(event.target.value)}
                aria-invalid={invalid || undefined}
                aria-describedby={invalid ? 'field-vehicleId-errors' : undefined}
                className="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-4 py-3 text-base focus:border-blue-600 focus:outline-2 focus:outline-blue-600/30 aria-invalid:border-red-600 aria-invalid:bg-red-50"
            />
            {invalid && (
                <ul id="field-vehicleId-errors" className="mt-1 text-sm text-red-700">
                    {errors.map((error) => (
                        <li key={error}>{error}</li>
                    ))}
                </ul>
            )}

            <div className="mt-3">
                {list.isPending ? (
                    <LoadingState label="Buscando…" />
                ) : list.isError ? (
                    <ErrorState error={list.error} onRetry={() => void list.refetch()} />
                ) : vehicles.length === 0 ? (
                    <p className="py-4 text-slate-600">
                        {q === '' ? 'Aún no hay vehículos registrados.' : `Ningún vehículo coincide con “${q}”.`}{' '}
                        <Link to="/clientes/nuevo" className="text-blue-700 underline">
                            Registrar cliente nuevo
                        </Link>
                    </p>
                ) : (
                    <>
                        <p className="mb-1 text-sm text-slate-600">{q === '' ? 'Registrados recientemente' : 'Resultados'}</p>
                        <ul
                            className={`max-h-80 divide-y divide-slate-200 overflow-y-auto rounded-lg border border-slate-200 ${
                                list.isPlaceholderData ? 'opacity-60' : ''
                            }`}
                        >
                            {vehicles.map((vehicle) => (
                                <li key={vehicle.id}>
                                    <button
                                        type="button"
                                        onClick={() => onPick(vehicle)}
                                        className="flex min-h-14 w-full items-center justify-between gap-3 px-3 py-2 text-left hover:bg-blue-50"
                                    >
                                        <span className="min-w-0">
                                            <span className="block truncate font-medium text-slate-900">
                                                {vehicleTitle(vehicle)}
                                            </span>
                                            <span className="block truncate text-sm text-slate-600">
                                                De {vehicle.customerName}
                                            </span>
                                        </span>
                                        <PlateBadge plate={vehicle.plate} />
                                    </button>
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </div>
        </div>
    );
}

/** El vehículo elegido, con su dueño (a quien se le cotiza). */
export function VehicleCard({
    title,
    plate,
    customerName,
    onChange,
}: {
    title: string;
    plate: string | null;
    customerName: string | null;
    onChange?: () => void;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
            <div className="min-w-0">
                <p className="font-semibold text-slate-900">{title}</p>
                <p className="text-sm text-slate-600">Cliente: {customerName ?? '—'}</p>
            </div>
            <div className="flex items-center gap-3">
                <PlateBadge plate={plate} />
                {onChange !== undefined && (
                    <Button variant="ghost" onClick={onChange}>
                        Cambiar
                    </Button>
                )}
            </div>
        </div>
    );
}
