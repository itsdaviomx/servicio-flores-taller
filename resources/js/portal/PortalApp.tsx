import type { ReactNode } from 'react';

import { isApiError } from '@/shared/api/client';
import { ErrorState, LoadingState } from '@/shared/ui/states';

import { openedWithToken, usePortalJob } from './api';
import { JobPage } from './JobPage';

/**
 * Portal del cliente: pensado primero para celular, que es donde abrirá el
 * link de WhatsApp. En pantallas grandes se centra con un ancho máximo.
 */
export function PortalApp() {
    const job = usePortalJob();

    if (job.isPending) {
        return (
            <Shell>
                <LoadingState label="Cargando tu vehículo…" />
            </Shell>
        );
    }

    if (job.isError) {
        return (
            <Shell>
                {isApiError(job.error, 401) ? (
                    <InvalidLink detail={job.error.detail} />
                ) : (
                    <ErrorState error={job.error} onRetry={() => void job.refetch()} />
                )}
            </Shell>
        );
    }

    return <JobPage job={job.data} />;
}

function Shell({ children }: { children: ReactNode }) {
    return <main className="mx-auto max-w-xl px-4 py-10">{children}</main>;
}

/** Link vencido, revocado o mal copiado; o la página se abrió sin link. */
function InvalidLink({ detail }: { detail: string | null }) {
    const withToken = openedWithToken();

    return (
        <div role="alert" className="rounded-2xl border border-slate-200 bg-white p-6">
            <h1 className="text-xl font-semibold text-slate-900">
                {withToken ? 'Este link ya no sirve' : 'Abre el link que te mandó el taller'}
            </h1>
            <p className="mt-2 text-slate-700">
                {withToken
                    ? (detail ?? 'Pídele al taller un link nuevo.')
                    : 'Para ver tu vehículo, toca el link del mensaje que te mandó el taller.'}
            </p>
        </div>
    );
}
