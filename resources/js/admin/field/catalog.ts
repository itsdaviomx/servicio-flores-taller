import { useQuery } from '@tanstack/react-query';

import { api, type Paginated } from '@/shared/api/client';

import type { Service } from '../catalog/api';
import { queryClient } from '../queryClient';
import { fieldKeys } from './captures';
import { getRecord, putRecord } from './db';

/**
 * Copia en el iPad de los servicios que se ofrecen al cotizar, para elegir
 * partidas del catálogo sin señal. No trae datos de clientes. Se renueva cada
 * vez que se abre la captura con conexión.
 */

export interface CatalogCopy {
    savedAt: string;
    services: Service[];
}

const KEY = 'services';
const PER_PAGE = 100;
const copyKey = [...fieldKeys.all, 'catalog'] as const;

async function fetchActiveServices(): Promise<Service[]> {
    const services: Service[] = [];

    for (let page = 1; ; page++) {
        const result = await api.get<Paginated<Service>>('/services', {
            query: { page, perPage: PER_PAGE, 'filter[active]': 'true' },
        });
        services.push(...result.data);

        if (result.meta.currentPage >= result.meta.lastPage) {
            return services;
        }
    }
}

/** La copia guardada, o null si nunca se guardó. */
export function useCatalogCopy() {
    return useQuery({
        queryKey: copyKey,
        queryFn: async () => (await getRecord<CatalogCopy>('catalog', KEY)) ?? null,
        networkMode: 'always',
        staleTime: Infinity,
        retry: false,
    });
}

/** Con conexión, guarda una copia al día del catálogo. Sin conexión no hace nada. */
export function useRefreshCatalogCopy() {
    return useQuery({
        // Fuera de fieldKeys: los cambios a las capturas no la vuelven a pedir.
        queryKey: ['catalog-copy-refresh'],
        queryFn: async () => {
            const copy: CatalogCopy = { savedAt: new Date().toISOString(), services: await fetchActiveServices() };
            await putRecord('catalog', copy, KEY);
            queryClient.setQueryData(copyKey, copy);

            return copy.savedAt;
        },
        staleTime: 10 * 60_000,
        retry: false,
    });
}
