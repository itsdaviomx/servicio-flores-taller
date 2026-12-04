import { createBrowserRouter } from 'react-router';

import { AppLayout } from './AppLayout';
import { LoginPage } from './LoginPage';
import { ComingSoonPage, HomePage, NotFoundPage, RouteErrorPage } from './pages';
import { RequireSession } from './session';

/** Rutas de la app interna. Laravel entrega el mismo HTML en todas (routes/web.php). */
export const router = createBrowserRouter([
    { path: '/login', element: <LoginPage />, errorElement: <RouteErrorPage /> },
    {
        path: '/',
        element: (
            <RequireSession>
                <AppLayout />
            </RequireSession>
        ),
        errorElement: <RouteErrorPage />,
        children: [
            { index: true, element: <HomePage /> },
            { path: 'clientes', element: <ComingSoonPage title="Clientes" /> },
            { path: 'cotizaciones', element: <ComingSoonPage title="Cotizaciones" /> },
            { path: 'ordenes', element: <ComingSoonPage title="Órdenes de trabajo" /> },
            { path: 'colaboradores', element: <ComingSoonPage title="Colaboradores" /> },
            { path: '*', element: <NotFoundPage /> },
        ],
    },
]);
