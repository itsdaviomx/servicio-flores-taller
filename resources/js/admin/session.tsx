import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { Navigate, useLocation } from 'react-router';

import { api, isApiError, type Resource } from '@/shared/api/client';
import { ErrorState, LoadingState } from '@/shared/ui/states';

export interface User {
    id: number;
    name: string;
    email: string;
}

export const sessionKey = ['session'] as const;

/** Usuario actual, o null si no hay sesión. */
export function useSession() {
    return useQuery({
        queryKey: sessionKey,
        queryFn: async ({ signal }): Promise<User | null> => {
            try {
                return (await api.get<Resource<User>>('/session', { signal })).data;
            } catch (error) {
                if (isApiError(error, 401)) {
                    return null;
                }

                throw error;
            }
        },
        staleTime: Infinity,
    });
}

export function useLogin() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (credentials: { email: string; password: string }) =>
            api.post<Resource<User>>('/session', credentials),
        onSuccess: ({ data }) => queryClient.setQueryData(sessionKey, data),
    });
}

export function useLogout() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: () => api.delete('/session'),
        onSettled: () => {
            // Nada de los datos del usuario queda en memoria al salir.
            queryClient.clear();
            queryClient.setQueryData(sessionKey, null);
        },
    });
}

/**
 * Solo rutas internas: evita redirigir a otro sitio con ?next=//otro.com. Se
 * resuelve con el parser del navegador porque variantes como `/\otro.com` o
 * con tabuladores también apuntan a otro origen.
 */
export function safeNextPath(value: string | null): string {
    if (value === null || !value.startsWith('/')) {
        return '/';
    }

    const url = new URL(value, window.location.origin);

    return url.origin === window.location.origin ? url.pathname + url.search + url.hash : '/';
}

/** Muestra la app solo con sesión; si no, manda al login y recuerda a dónde iba. */
export function RequireSession({ children }: { children: ReactNode }) {
    const session = useSession();
    const location = useLocation();

    if (session.isPending) {
        return <LoadingState label="Abriendo el taller…" />;
    }

    if (session.isError) {
        return (
            <div className="p-6">
                <ErrorState error={session.error} onRetry={() => void session.refetch()} />
            </div>
        );
    }

    if (session.data === null) {
        const next = `${location.pathname}${location.search}`;

        return <Navigate to={next === '/' ? '/login' : `/login?next=${encodeURIComponent(next)}`} replace />;
    }

    return children;
}
