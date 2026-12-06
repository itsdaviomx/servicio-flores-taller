import { Link } from 'react-router';

export interface Tab<T extends string> {
    id: T;
    to: string;
    label: string;
}

/** Pestañas que son enlaces: dos vistas de la misma sección ("Clientes | Vehículos"). */
export function TabNav<T extends string>({ label, tabs, current }: { label: string; tabs: readonly Tab<T>[]; current: T }) {
    return (
        <nav aria-label={label} className="mb-4 inline-flex max-w-full rounded-lg bg-slate-200/70 p-1">
            {tabs.map((tab) => (
                <Link
                    key={tab.id}
                    to={tab.to}
                    aria-current={tab.id === current ? 'page' : undefined}
                    className={`min-h-10 rounded-md px-4 py-2 text-base whitespace-nowrap sm:px-5 ${
                        tab.id === current ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-700'
                    }`}
                >
                    {tab.label}
                </Link>
            ))}
        </nav>
    );
}
