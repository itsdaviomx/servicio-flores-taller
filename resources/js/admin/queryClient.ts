import { MutationCache, QueryCache, QueryClient } from '@tanstack/react-query';

import { isApiError } from '@/shared/api/client';

import { auditKeys } from './audit/api';
import { sessionKey } from './session';

/**
 * Un 401 en cualquier petición significa que la sesión venció: se marca como
 * cerrada y RequireSession manda al login.
 */
function onUnauthenticated(error: unknown): void {
    if (isApiError(error, 401)) {
        queryClient.setQueryData(sessionKey, null);
    }
}

export const queryClient: QueryClient = new QueryClient({
    queryCache: new QueryCache({ onError: onUnauthenticated }),
    mutationCache: new MutationCache({
        onError: onUnauthenticated,
        // Casi todo cambio deja un renglón en la bitácora: la sección "Cambios" se vuelve a pedir.
        onSuccess: () => void queryClient.invalidateQueries({ queryKey: auditKeys.all }),
    }),
    defaultOptions: {
        queries: {
            staleTime: 30_000,
            // Reintentar solo fallas de red o del servidor; un 4xx no cambia al repetirlo.
            retry: (failureCount, error) =>
                failureCount < 2 && (!isApiError(error) || error.isNetworkError || error.status >= 500),
        },
        mutations: { retry: false },
    },
});
