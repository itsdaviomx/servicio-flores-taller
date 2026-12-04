import { useEffect } from 'react';
import { Link, useLocation } from 'react-router';

const DIRECTORY_TABS = [
    { id: 'customers', to: '/clientes', label: 'Clientes' },
    { id: 'vehicles', to: '/vehiculos', label: 'Vehículos' },
] as const;

/**
 * La última lista del directorio que se vio, con su búsqueda y orden. La ficha
 * del cliente regresa ahí: en el iPad como app instalada no hay botón "atrás".
 */
let lastDirectory: { to: string; label: string } = DIRECTORY_TABS[0];

export function directoryBackLink(): { to: string; label: string } {
    return lastDirectory;
}

/** Pestañas Clientes | Vehículos: la misma sección, dos formas de buscar. */
export function DirectoryTabs({ current }: { current: 'customers' | 'vehicles' }) {
    const { pathname, search } = useLocation();
    const label = current === 'customers' ? 'Clientes' : 'Vehículos';

    useEffect(() => {
        lastDirectory = { to: pathname + search, label };
    }, [pathname, search, label]);

    return (
        <nav aria-label="Buscar en" className="mb-4 inline-flex rounded-lg bg-slate-200/70 p-1">
            {DIRECTORY_TABS.map((tab) => (
                <Link
                    key={tab.id}
                    to={tab.to}
                    aria-current={tab.id === current ? 'page' : undefined}
                    className={`min-h-10 rounded-md px-5 py-2 text-base ${
                        tab.id === current ? 'bg-white font-semibold text-slate-900 shadow-sm' : 'text-slate-700'
                    }`}
                >
                    {tab.label}
                </Link>
            ))}
        </nav>
    );
}
