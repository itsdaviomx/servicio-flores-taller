import { createBrowserRouter } from 'react-router';

import { AppLayout } from './AppLayout';
import { CustomerDetailPage } from './customers/CustomerDetailPage';
import { EditCustomerPage, NewCustomerPage } from './customers/CustomerFormPage';
import { CustomersPage } from './customers/CustomersPage';
import { EditVehiclePage, NewVehiclePage } from './customers/VehicleFormPage';
import { VehiclesPage } from './customers/VehiclesPage';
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
            { path: 'clientes', element: <CustomersPage /> },
            { path: 'clientes/nuevo', element: <NewCustomerPage /> },
            { path: 'clientes/:customerId', element: <CustomerDetailPage /> },
            { path: 'clientes/:customerId/editar', element: <EditCustomerPage /> },
            { path: 'clientes/:customerId/vehiculos/nuevo', element: <NewVehiclePage /> },
            { path: 'vehiculos', element: <VehiclesPage /> },
            { path: 'vehiculos/:vehicleId/editar', element: <EditVehiclePage /> },
            { path: 'cotizaciones', element: <ComingSoonPage title="Cotizaciones" /> },
            { path: 'ordenes', element: <ComingSoonPage title="Órdenes de trabajo" /> },
            { path: 'colaboradores', element: <ComingSoonPage title="Colaboradores" /> },
            { path: '*', element: <NotFoundPage /> },
        ],
    },
]);
