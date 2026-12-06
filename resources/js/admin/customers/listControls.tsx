import { useEffect } from 'react';
import { useLocation } from 'react-router';

import { TabNav } from '@/shared/ui/TabNav';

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

    return <TabNav label="Buscar en" tabs={DIRECTORY_TABS} current={current} />;
}
