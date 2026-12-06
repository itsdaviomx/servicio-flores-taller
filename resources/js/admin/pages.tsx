import { useRouteError } from 'react-router';

import { LinkButton } from '@/shared/ui/Button';
import { PageHeader } from '@/shared/ui/PageHeader';
import { EmptyState, ErrorState } from '@/shared/ui/states';

import { useSession } from './session';

export function HomePage() {
    const session = useSession();

    return (
        <>
            <PageHeader title={`Hola, ${session.data?.name ?? ''}`} subtitle="Resumen del taller" />
            <div className="flex flex-wrap gap-3">
                <LinkButton to="/cotizaciones/nueva" variant="primary">
                    Nueva cotización
                </LinkButton>
                <LinkButton to="/clientes/nuevo">Nuevo cliente</LinkButton>
                <LinkButton to="/clientes">Buscar cliente</LinkButton>
                <LinkButton to="/vehiculos">Buscar por placas</LinkButton>
                <LinkButton to="/ordenes?status=owing">Órdenes con saldo</LinkButton>
                <LinkButton to="/pagos">Pagos del mes</LinkButton>
                <LinkButton to="/catalogo">Catálogo de servicios</LinkButton>
            </div>
            <p className="mt-8 text-slate-600">
                Aquí irán los carros en proceso, las entregas próximas y los saldos pendientes.
            </p>
        </>
    );
}

/** Secciones que llegan en los siguientes módulos. */
export function ComingSoonPage({ title }: { title: string }) {
    return (
        <>
            <PageHeader title={title} />
            <EmptyState title="Próximamente">Esta sección llega en un siguiente módulo.</EmptyState>
        </>
    );
}

export function NotFoundPage() {
    return (
        <>
            <PageHeader title="Página no encontrada" />
            <EmptyState title="Esta dirección no existe.">
                <LinkButton to="/" className="mt-2">
                    Ir al inicio
                </LinkButton>
            </EmptyState>
        </>
    );
}

/** Error inesperado al mostrar una pantalla (no al pedir datos). */
export function RouteErrorPage() {
    const error = useRouteError();

    return (
        <div className="p-6">
            <ErrorState error={error} onRetry={() => window.location.reload()} />
        </div>
    );
}
