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

/**
 * `offline`: sin conexión con el servidor, la app abre con el último usuario
 * que inició sesión en este iPad, para la captura en campo. Al volver la red
 * se le pregunta al servidor (field/sync.ts) y, si la sesión venció, se pide
 * iniciar sesión.
 */
export type SessionUser = User & { offline?: true };

export const sessionKey = ['session'] as const;

const REMEMBERED_USER = 'taller.user';

function rememberUser(user: User): void {
    try {
        localStorage.setItem(REMEMBERED_USER, JSON.stringify({ id: user.id, name: user.name, email: user.email }));
    } catch {
        // Sin almacenamiento (modo privado): sin conexión, la app pedirá iniciar sesión.
    }
}

function forgetUser(): void {
    try {
        localStorage.removeItem(REMEMBERED_USER);
    } catch {
        // Nada que borrar.
    }
}

function rememberedUser(): User | null {
    try {
        const value: unknown = JSON.parse(localStorage.getItem(REMEMBERED_USER) ?? 'null');

        if (typeof value === 'object' && value !== null && 'id' in value && 'name' in value && 'email' in value) {
            const { id, name, email } = value;

            if (typeof id === 'number' && typeof name === 'string' && typeof email === 'string') {
                return { id, name, email };
            }
        }
    } catch {
        // Dato dañado: como si no hubiera.
    }

    return null;
}

/** Usuario actual, o null si no hay sesión. */
export function useSession() {
    return useQuery({
        queryKey: sessionKey,
        queryFn: async ({ signal }): Promise<SessionUser | null> => {
            try {
                const user = (await api.get<Resource<User>>('/session', { signal })).data;
                rememberUser(user);

                return user;
            } catch (error) {
                if (isApiError(error, 401)) {
                    return null;
                }

                const remembered = isApiError(error) && error.isNetworkError ? rememberedUser() : null;

                if (remembered !== null) {
                    return { ...remembered, offline: true };
                }

                throw error;
            }
        },
        staleTime: Infinity,
        // Sin red también se pregunta: falla al momento y abre con el usuario guardado.
        networkMode: 'always',
        retry: false,
    });
}

export function useLogin() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: (credentials: { email: string; password: string }) =>
            api.post<Resource<User>>('/session', credentials),
        onSuccess: ({ data }) => {
            rememberUser(data);
            queryClient.setQueryData(sessionKey, data);
        },
    });
}

export function useLogout() {
    const queryClient = useQueryClient();

    return useMutation({
        mutationFn: () => api.delete('/session'),
        onSettled: () => {
            // Nada de los datos del usuario queda en memoria al salir. Las capturas
            // pendientes sí se quedan en el iPad: se suben con la siguiente sesión.
            forgetUser();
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
