import '../../css/app.css';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';

import { isApiError } from '@/shared/api/client';

import { listenForNewLinks, takeTokenFromUrl } from './api';
import { PortalApp } from './PortalApp';

// Antes de pintar: el token sale de la barra de direcciones y del historial.
takeTokenFromUrl();

const queryClient = new QueryClient({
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

listenForNewLinks(queryClient);

const root = document.getElementById('app');

if (root === null) {
    throw new Error('No se encontró el contenedor #app.');
}

createRoot(root).render(
    <StrictMode>
        <QueryClientProvider client={queryClient}>
            <PortalApp />
        </QueryClientProvider>
    </StrictMode>,
);
