import { createBrowserRouter } from 'react-router';

import { AppLayout } from './AppLayout';
import { AuditLogPage } from './audit/AuditLogPage';
import { CatalogPage } from './catalog/CatalogPage';
import { EditServicePage, NewServicePage } from './catalog/ServiceFormPage';
import { CollaboratorDetailPage } from './collaborators/CollaboratorDetailPage';
import { EditCollaboratorPage, NewCollaboratorPage } from './collaborators/CollaboratorFormPage';
import { CollaboratorsPage } from './collaborators/CollaboratorsPage';
import { OpenAssignmentsPage } from './collaborators/OpenAssignmentsPage';
import { CustomerDetailPage } from './customers/CustomerDetailPage';
import { EditCustomerPage, NewCustomerPage } from './customers/CustomerFormPage';
import { CustomersPage } from './customers/CustomersPage';
import { EditVehiclePage, NewVehiclePage } from './customers/VehicleFormPage';
import { VehiclesPage } from './customers/VehiclesPage';
import { HomePage } from './dashboard/HomePage';
import { FieldCaptureFormPage, NewFieldCapturePage } from './field/FieldCaptureFormPage';
import { FieldCapturesPage } from './field/FieldCapturesPage';
import { LoginPage } from './LoginPage';
import { OrderDetailPage } from './orders/OrderDetailPage';
import { EditOrderPage, NewOrderPage } from './orders/OrderFormPage';
import { OrdersPage } from './orders/OrdersPage';
import { ReceiveQuotePage } from './orders/ReceiveQuotePage';
import { NotFoundPage, RouteErrorPage } from './pages';
import { PaymentsReportPage } from './payments/PaymentsReportPage';
import { EditQuotePage, NewQuotePage } from './quotes/QuoteFormPage';
import { QuoteDetailPage } from './quotes/QuoteDetailPage';
import { QuotesPage } from './quotes/QuotesPage';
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
            { path: 'campo', element: <FieldCapturesPage /> },
            { path: 'campo/nueva', element: <NewFieldCapturePage /> },
            { path: 'campo/:captureId', element: <FieldCaptureFormPage /> },
            { path: 'cotizaciones', element: <QuotesPage /> },
            { path: 'cotizaciones/nueva', element: <NewQuotePage /> },
            { path: 'cotizaciones/:quoteId', element: <QuoteDetailPage /> },
            { path: 'cotizaciones/:quoteId/editar', element: <EditQuotePage /> },
            { path: 'cotizaciones/:quoteId/recibir', element: <ReceiveQuotePage /> },
            { path: 'ordenes', element: <OrdersPage /> },
            { path: 'ordenes/nueva', element: <NewOrderPage /> },
            { path: 'ordenes/:orderId', element: <OrderDetailPage /> },
            { path: 'ordenes/:orderId/editar', element: <EditOrderPage /> },
            { path: 'pagos', element: <PaymentsReportPage /> },
            { path: 'colaboradores', element: <CollaboratorsPage /> },
            { path: 'colaboradores/trabajos', element: <OpenAssignmentsPage /> },
            { path: 'colaboradores/nuevo', element: <NewCollaboratorPage /> },
            { path: 'colaboradores/:collaboratorId', element: <CollaboratorDetailPage /> },
            { path: 'colaboradores/:collaboratorId/editar', element: <EditCollaboratorPage /> },
            { path: 'catalogo', element: <CatalogPage /> },
            { path: 'catalogo/nuevo', element: <NewServicePage /> },
            { path: 'catalogo/:serviceId/editar', element: <EditServicePage /> },
            { path: 'bitacora', element: <AuditLogPage /> },
            { path: '*', element: <NotFoundPage /> },
        ],
    },
]);
