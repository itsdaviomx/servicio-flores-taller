import type { Vehicle } from './api';

/** "Nissan Versa 2019". */
export function vehicleTitle(vehicle: Pick<Vehicle, 'make' | 'model' | 'year'>): string {
    return [vehicle.make, vehicle.model, vehicle.year].filter((part) => part !== null).join(' ');
}

/** Placas con aspecto de placa: fáciles de encontrar con la vista. */
export function PlateBadge({ plate }: { plate: string | null }) {
    if (plate === null) {
        return <span className="shrink-0 text-sm text-slate-500">Sin placas</span>;
    }

    return (
        <span className="shrink-0 rounded-md border-2 border-slate-800 bg-white px-2 py-0.5 font-mono text-sm font-semibold tracking-wider text-slate-900">
            {plate}
        </span>
    );
}
