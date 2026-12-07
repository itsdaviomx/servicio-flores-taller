import { useEffect } from 'react';

import { formatCalendarDate, formatDate, formatDateTime, formatMoney, formatPhone, whatsappUrl } from '@/shared/format';
import { buttonClass } from '@/shared/ui/Button';
import { ItemsTable } from '@/shared/ui/ItemsTable';

import type { PortalJob, PortalOrder } from './api';
import { describeStage, HOLD_LABELS, STAGE_LABELS, STAGES, vehicleTitle } from './labels';
import { Badge, Card, Fact } from './parts';
import { PhotoGallery } from './PhotoGallery';
import { QuoteSection } from './QuoteSection';

/** El trabajo del link: avance, cuenta, cotización, fotos y cómo contactar al taller. */
export function JobPage({ job }: { job: PortalJob }) {
    const title = vehicleTitle(job.vehicle);
    const order = job.workOrder;
    const details = [job.vehicle.color, job.vehicle.plate].filter((part) => part !== null && part !== '').join(' · ');

    useEffect(() => {
        document.title = `${title} · ${job.workshop.name}`;
    }, [title, job.workshop.name]);

    return (
        <main className="mx-auto max-w-xl space-y-4 px-4 pt-6 pb-10">
            <header className="px-1">
                <p className="text-sm font-medium text-blue-800">{job.workshop.name}</p>
                <h1 className="mt-1 text-2xl font-semibold text-slate-900">{title}</h1>
                {details !== '' && <p className="mt-0.5 text-slate-600">{details}</p>}
            </header>

            {order !== null && <OrderStatus order={order} />}

            {job.quote !== null && order === null && <QuoteSection quote={job.quote} canDecide />}

            {order !== null && <OrderAccount order={order} />}

            {job.photos.length > 0 && <PhotoGallery photos={job.photos} />}

            {order !== null && order.history.length > 0 && <OrderHistory order={order} />}

            {/* Con orden, la cotización queda como referencia: lo que se cobra es la orden. */}
            {job.quote !== null && order !== null && (
                <details className="group rounded-2xl border border-slate-200 bg-white">
                    <summary className="flex min-h-11 cursor-pointer items-center justify-between px-5 py-3 font-medium text-slate-900">
                        Ver la cotización {job.quote.number}
                        <span aria-hidden="true" className="text-slate-500 transition-transform group-open:rotate-180">
                            ▾
                        </span>
                    </summary>
                    <div className="border-t border-slate-200">
                        <QuoteSection quote={job.quote} canDecide={false} embedded />
                    </div>
                </details>
            )}

            <Contact job={job} />

            {job.expiresAt !== null && (
                <p className="px-1 text-center text-sm text-slate-500">
                    Este link deja de funcionar el {formatDate(job.expiresAt)}.
                </p>
            )}
        </main>
    );
}

function OrderStatus({ order }: { order: PortalOrder }) {
    const step = STAGES.indexOf(order.status as (typeof STAGES)[number]);
    const cancelled = order.status === 'cancelled';
    const delivered = order.status === 'delivered';

    return (
        <Card>
            <p className="text-sm text-slate-600">Orden {order.number}</p>
            <p className={`mt-1 text-2xl font-semibold ${cancelled ? 'text-red-800' : 'text-slate-900'}`}>
                {STAGE_LABELS[order.status]}
            </p>
            {order.holdReason !== null && (
                <p className="mt-2">
                    <Badge tone="amber">{HOLD_LABELS[order.holdReason]}</Badge>
                </p>
            )}

            {step !== -1 && (
                <div className="mt-4">
                    <ol aria-label="Avance" className="grid grid-cols-7 gap-1">
                        {STAGES.map((stage, index) => (
                            <li
                                key={stage}
                                aria-current={index === step ? 'step' : undefined}
                                className={`h-2 rounded-full ${index <= step ? 'bg-blue-700' : 'bg-slate-200'}`}
                            >
                                <span className="sr-only">
                                    {STAGE_LABELS[stage]}
                                    {index < step ? ' (listo)' : index === step ? ' (ahora)' : ''}
                                </span>
                            </li>
                        ))}
                    </ol>
                    <p className="mt-2 text-sm text-slate-600">
                        Paso {step + 1} de {STAGES.length}
                    </p>
                </div>
            )}

            <dl className="mt-4 border-t border-slate-200 pt-3">
                <Fact label="Lo recibimos">{formatDateTime(order.receivedAt)}</Fact>
                {delivered && order.deliveredAt !== null && <Fact label="Entregado">{formatDateTime(order.deliveredAt)}</Fact>}
                {!delivered && !cancelled && (
                    <Fact label="Entrega estimada">
                        {order.promisedOn === null ? 'Por confirmar' : formatCalendarDate(order.promisedOn)}
                    </Fact>
                )}
            </dl>
        </Card>
    );
}

function OrderAccount({ order }: { order: PortalOrder }) {
    const paidInFull = order.balance === '0.00' && order.total !== '0.00';

    return (
        <Card title="Cuenta">
            <ItemsTable items={order.items} subtotal={order.subtotal} discount={order.discount} total={order.total} />
            <dl className="mt-4 ml-auto max-w-xs space-y-1 border-t border-slate-200 pt-4">
                <div className="flex items-center justify-between gap-4">
                    <dt className="text-slate-600">Pagado</dt>
                    <dd className="tabular-nums">{formatMoney(order.paid)}</dd>
                </div>
                <div className="flex items-center justify-between gap-4 text-lg font-semibold">
                    <dt>Por pagar</dt>
                    <dd className={`tabular-nums ${paidInFull ? 'text-emerald-800' : ''}`}>{formatMoney(order.balance)}</dd>
                </div>
            </dl>
            {paidInFull && <p className="mt-2 text-right text-sm font-medium text-emerald-800">Pagado por completo. ¡Gracias!</p>}
        </Card>
    );
}

function OrderHistory({ order }: { order: PortalOrder }) {
    // La API lo manda del primero al último; aquí se lee lo más reciente arriba.
    const steps = order.history.map((stage, index) => ({ stage, text: describeStage(stage, order.history[index - 1]) })).reverse();

    return (
        <Card title="Historial">
            <ol className="space-y-4">
                {steps.map(({ stage, text }, index) => (
                    <li key={`${stage.at}-${index}`} className="border-l-2 border-slate-200 pl-4">
                        <p className="font-medium text-slate-900">{text}</p>
                        <p className="text-sm text-slate-600">{formatDateTime(stage.at)}</p>
                        {stage.note !== null && <p className="mt-1 whitespace-pre-line text-slate-800">{stage.note}</p>}
                    </li>
                ))}
            </ol>
        </Card>
    );
}

function Contact({ job }: { job: PortalJob }) {
    const phone = job.workshop.phone;

    if (phone === null) {
        return null;
    }

    const about = job.workOrder !== null ? `la orden ${job.workOrder.number}` : job.quote !== null ? `la cotización ${job.quote.number}` : 'mi vehículo';
    const message = `Hola, les escribo por ${about} (${vehicleTitle(job.vehicle)}).`;

    return (
        <Card title="¿Tienes dudas?">
            <p className="text-slate-600">Escríbenos o llámanos al {formatPhone(phone)}.</p>
            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                <a
                    href={`${whatsappUrl(phone)}?text=${encodeURIComponent(message)}`}
                    target="_blank"
                    rel="noopener noreferrer"
                    className={buttonClass('primary')}
                >
                    Escribir por WhatsApp
                </a>
                <a href={`tel:+52${phone}`} className={buttonClass('secondary')}>
                    Llamar
                </a>
            </div>
        </Card>
    );
}
