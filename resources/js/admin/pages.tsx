import { useRouteError } from 'react-router';

import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { EmptyState, ErrorState } from '@/shared/ui/states';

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
