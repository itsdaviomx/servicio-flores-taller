import { useEffect } from 'react';
import { Link } from 'react-router';

import { formatMoney, plural } from '@/shared/format';
import { centsToDecimal } from '@/shared/money';
import { Button } from '@/shared/ui/Button';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, ErrorState, LoadingState } from '@/shared/ui/states';
import { useOnline } from '@/shared/useOnline';

import { useFlash } from '../flash';
import { newRow, previewTotals } from '../quotes/formValues';
import {
    captureCustomerName,
    captureVehicleTitle,
    STEP_LABELS,
    useCaptures,
    usePhotoCounts,
    type Capture,
} from './captures';
import { syncCaptures, useSyncState, type SyncState } from './sync';

/**
 * Captura en campo: lo capturado en este iPad que falta subir. Al abrir la
 * pantalla se intenta subir lo que esté listo.
 */
export function FieldCapturesPage() {
    const captures = useCaptures();
    const photoCounts = usePhotoCounts();
    const sync = useSyncState();
    const online = useOnline();
    const message = useFlash();

    // Al volver del formulario la captura ya no está abierta: se sube.
    useEffect(() => {
        void syncCaptures();
    }, []);

    const list = captures.data ?? [];
    const ready = list.filter((capture) => capture.status === 'ready' && capture.problem === null);

    return (
        <>
            <PageHeader
                title="Captura en campo"
                subtitle="Para cotizar donde no hay señal."
                actions={
                    <LinkButton to="/campo/nueva" variant="primary">
                        Nueva captura
                    </LinkButton>
                }
            />

            <div className="max-w-3xl space-y-6">
                {message !== null && <Banner>{message}</Banner>}

                <p className="text-slate-700">
                    Lo que captures aquí se guarda en este iPad, aun sin internet, y se sube solo cuando hay conexión: el
                    cliente, su vehículo, la cotización (el folio lo pone el servidor al subirla) y las fotos. Es para
                    clientes nuevos; los que ya están registrados se buscan en Clientes, con internet.
                </p>

                <SyncStatus sync={sync} online={online} pending={ready.length} />

                {sync.uploaded.length > 0 && (
                    <section aria-labelledby="uploaded-title" className="rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                        <h2 id="uploaded-title" className="font-semibold text-emerald-950">
                            Ya se subieron
                        </h2>
                        <ul className="mt-2 space-y-1">
                            {sync.uploaded.map((item) => (
                                <li key={item.quoteId}>
                                    <Link to={`/cotizaciones/${item.quoteId}`} className="text-blue-800 underline">
                                        {item.quoteNumber ?? 'Cotización'} · {item.customerName}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {captures.isPending ? (
                    <LoadingState />
                ) : captures.isError ? (
                    <ErrorState error={captures.error} onRetry={() => void captures.refetch()} />
                ) : list.length === 0 ? (
                    <p className="rounded-xl border border-dashed border-slate-300 px-4 py-8 text-center text-slate-600">
                        No hay nada pendiente en este iPad.
                    </p>
                ) : (
                    <ul className="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white">
                        {list.map((capture) => (
                            <CaptureRow
                                key={capture.id}
                                capture={capture}
                                photos={photoCounts.data?.get(capture.id) ?? 0}
                                uploading={sync.current === capture.id}
                            />
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

function SyncStatus({ sync, online, pending }: { sync: SyncState; online: boolean; pending: number }) {
    if (sync.current !== null) {
        return (
            <p role="status" className="flex items-center gap-3 text-slate-700">
                <span className="size-5 animate-spin rounded-full border-2 border-slate-300 border-t-blue-700" aria-hidden="true" />
                Subiendo…
            </p>
        );
    }

    if (pending === 0) {
        return null;
    }

    if (!online) {
        return (
            <p role="status" className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-amber-950">
                Sin conexión: {plural(pending, 'captura espera', 'capturas esperan')} a que haya señal.
            </p>
        );
    }

    return (
        <div role="status" className="flex flex-wrap items-center gap-x-4 gap-y-2">
            <p className="text-slate-700">
                {sync.interrupted
                    ? 'No se pudo conectar con el servidor. Se vuelve a intentar cada minuto.'
                    : `${plural(pending, 'captura lista', 'capturas listas')} para subir.`}
            </p>
            <Button onClick={() => void syncCaptures()}>Subir ahora</Button>
        </div>
    );
}

function CaptureRow({ capture, photos, uploading }: { capture: Capture; photos: number; uploading: boolean }) {
    const vehicle = captureVehicleTitle(capture);
    const totals = previewTotals(capture.quote.items.map((item) => newRow(item)), capture.quote.terms.discount);
    const details = [
        vehicle === '' ? 'Sin vehículo' : vehicle,
        plural(capture.quote.items.length, 'partida'),
        totals.total === null || capture.quote.items.length === 0 ? null : formatMoney(centsToDecimal(totals.total)),
        plural(photos, 'foto'),
    ].filter((part) => part !== null);

    return (
        <li>
            <Link to={`/campo/${capture.id}`} className="block px-4 py-3 hover:bg-slate-50">
                <span className="flex flex-wrap items-center justify-between gap-2">
                    <span className="font-medium text-slate-900">{captureCustomerName(capture)}</span>
                    <CaptureBadge capture={capture} uploading={uploading} />
                </span>
                <span className="mt-1 block text-sm text-slate-600">{details.join(' · ')}</span>
                {capture.problem !== null && (
                    <span className="mt-1 block text-sm text-red-700">
                        El servidor no aceptó {STEP_LABELS[capture.problem.step]}: {capture.problem.message}
                    </span>
                )}
            </Link>
        </li>
    );
}

function CaptureBadge({ capture, uploading }: { capture: Capture; uploading: boolean }) {
    const [label, tone] = uploading
        ? ['Subiendo', 'bg-blue-100 text-blue-900']
        : capture.problem !== null
          ? ['Revisar', 'bg-red-100 text-red-900']
          : capture.status === 'draft'
            ? ['Sin terminar', 'bg-slate-100 text-slate-800']
            : ['Por subir', 'bg-amber-100 text-amber-950'];

    return <span className={`rounded-full px-2.5 py-0.5 text-sm font-medium ${tone}`}>{label}</span>;
}
