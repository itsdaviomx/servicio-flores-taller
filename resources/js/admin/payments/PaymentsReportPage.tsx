import { useState } from 'react';
import { Link, useSearchParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { formatCalendarDate, formatMoney, plural } from '@/shared/format';
import { Button } from '@/shared/ui/Button';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { quoteVehicleTitle } from '../quotes/parts';
import { downloadPaymentReport, usePaymentReport, type PaymentReport, type ReportedPayment } from './api';
import { currentMonth, DepositTag, formatMonth, InvoicedTag, isMonth, METHOD_LABELS, shiftMonth } from './parts';

/** `?mes=2026-12`; sin él (o mal escrito), el mes en curso. */
function useUrlMonth(): [string, (month: string) => void] {
    const [params, setParams] = useSearchParams();
    const raw = params.get('mes');
    const today = currentMonth();
    const month = isMonth(raw) && raw <= today ? raw : today;

    function set(next: string) {
        setParams(next === today ? {} : { mes: next }, { replace: true });
    }

    return [month, set];
}

/** Guarda el archivo con el nombre que propone el servidor. */
function saveFile(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.append(link);
    link.click();
    link.remove();
    // Safari necesita el enlace vivo un momento después del clic.
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/**
 * Lo cobrado en un mes, pago por pago, con base e IVA separados, y el CSV
 * para la contadora. Los pagos cancelados no cuentan.
 */
export function PaymentsReportPage() {
    const [month, setMonth] = useUrlMonth();
    const report = usePaymentReport(month);
    const [downloading, setDownloading] = useState(false);
    const [downloadError, setDownloadError] = useState<unknown>(null);
    const isCurrent = month === currentMonth();

    async function download() {
        setDownloading(true);
        setDownloadError(null);

        try {
            const file = await downloadPaymentReport(month);
            saveFile(file.blob, file.filename ?? `pagos-${month}.csv`);
        } catch (error) {
            setDownloadError(error);
        } finally {
            setDownloading(false);
        }
    }

    return (
        <>
            <PageHeader
                title="Pagos del mes"
                subtitle="Lo cobrado, con el IVA separado para la contadora. Los pagos cancelados no cuentan."
                actions={
                    <Button
                        variant="primary"
                        onClick={() => void download()}
                        disabled={downloading || report.data === undefined || report.data.count === 0}
                    >
                        {downloading ? 'Descargando…' : 'Descargar CSV'}
                    </Button>
                }
            />

            <div className="space-y-6">
                {downloadError !== null && (
                    <Banner tone="error">
                        {isApiError(downloadError)
                            ? (downloadError.detail ?? downloadError.title)
                            : 'No se pudo descargar el archivo. Intenta de nuevo.'}
                    </Banner>
                )}

                <div className="flex flex-wrap items-end gap-2">
                    <Button aria-label="Mes anterior" onClick={() => setMonth(shiftMonth(month, -1))}>
                        <span aria-hidden="true">‹</span>
                    </Button>
                    <div>
                        <label htmlFor="report-month" className="block text-sm font-medium text-slate-700">
                            Mes
                        </label>
                        <input
                            id="report-month"
                            type="month"
                            value={month}
                            max={currentMonth()}
                            onChange={(event) => {
                                if (isMonth(event.target.value)) {
                                    setMonth(event.target.value);
                                }
                            }}
                            className="mt-1 block min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-base text-slate-900 shadow-xs focus:border-blue-600 focus:outline-2 focus:outline-blue-600/30"
                        />
                    </div>
                    <Button aria-label="Mes siguiente" onClick={() => setMonth(shiftMonth(month, 1))} disabled={isCurrent}>
                        <span aria-hidden="true">›</span>
                    </Button>
                </div>

                {report.isPending ? (
                    <LoadingState />
                ) : report.isError ? (
                    <ErrorState error={report.error} onRetry={() => void report.refetch()} />
                ) : (
                    <div className={report.isPlaceholderData ? 'opacity-60' : undefined}>
                        <ReportBody report={report.data} />
                    </div>
                )}
            </div>
        </>
    );
}

function ReportBody({ report }: { report: PaymentReport }) {
    const percent = `${Number(report.taxRate) * 100} %`;

    return (
        <div className="space-y-6">
            <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <Tile label="Cobrado" value={formatMoney(report.total)} strong />
                <Tile label="Base" value={formatMoney(report.base)} />
                <Tile label={`IVA (${percent})`} value={formatMoney(report.tax)} />
                <Tile label="Pagos" value={String(report.count)} />
            </dl>

            {report.count === 0 ? (
                <EmptyState title={`Sin pagos en ${formatMonth(report.month)}`}>
                    Los pagos se registran en cada orden, en la sección «Pagos».
                </EmptyState>
            ) : (
                <section aria-label={`Pagos de ${formatMonth(report.month)}`} className="@container">
                    <p className="mb-2 text-sm text-slate-600">
                        {plural(report.count, 'pago')} en {formatMonth(report.month)}
                    </p>
                    <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
                        <div
                            aria-hidden="true"
                            className="hidden gap-3 border-b border-slate-200 bg-slate-50 px-4 py-2 text-sm font-medium text-slate-600 @3xl:grid @3xl:grid-cols-[6.5rem_8.5rem_minmax(0,1fr)_7rem_7rem_6.5rem]"
                        >
                            <span>Fecha</span>
                            <span>Folio</span>
                            <span>Cliente</span>
                            <span className="text-right">Monto</span>
                            <span className="text-right">Base</span>
                            <span className="text-right">IVA</span>
                        </div>
                        <ul className="divide-y divide-slate-200">
                            {report.payments.map((payment) => (
                                <li key={payment.id}>
                                    <ReportRow payment={payment} />
                                </li>
                            ))}
                        </ul>
                        <div className="flex justify-between gap-3 border-t-2 border-slate-300 bg-slate-50 px-4 py-3 font-semibold text-slate-900 @3xl:grid @3xl:grid-cols-[6.5rem_8.5rem_minmax(0,1fr)_7rem_7rem_6.5rem]">
                            <span className="@3xl:col-span-3">Total del mes</span>
                            <span className="text-right tabular-nums">{formatMoney(report.total)}</span>
                            <span className="hidden text-right tabular-nums @3xl:block">{formatMoney(report.base)}</span>
                            <span className="hidden text-right tabular-nums @3xl:block">{formatMoney(report.tax)}</span>
                        </div>
                    </div>
                </section>
            )}
        </div>
    );
}

function Tile({ label, value, strong = false }: { label: string; value: string; strong?: boolean }) {
    return (
        <div className="rounded-xl border border-slate-200 bg-white p-4">
            <dt className="text-sm text-slate-600">{label}</dt>
            <dd className={`mt-1 tabular-nums ${strong ? 'text-xl font-semibold text-slate-900' : 'text-lg font-medium text-slate-900'}`}>
                {value}
            </dd>
        </div>
    );
}

/** Una fila: tarjeta en el celular y el iPad vertical, columnas cuando caben. */
function ReportRow({ payment }: { payment: ReportedPayment }) {
    const order = (
        <Link to={`/ordenes/${payment.workOrderId}`} className="font-mono font-semibold text-blue-700 hover:underline">
            {payment.workOrderNumber}
        </Link>
    );
    const tags = (
        <span className="flex flex-wrap gap-2">
            <span className="text-sm text-slate-700">{METHOD_LABELS[payment.method]}</span>
            {payment.isDeposit && <DepositTag />}
            {payment.invoiced && <InvoicedTag invoiceNumber={payment.invoiceNumber} />}
        </span>
    );
    const customer = (
        <>
            <span className="block truncate font-medium text-slate-900">{payment.customerName}</span>
            <span className="block truncate text-sm text-slate-600">
                {payment.customerTaxId === null ? 'Sin RFC' : `RFC ${payment.customerTaxId}`} · {quoteVehicleTitle(payment)}
            </span>
        </>
    );

    return (
        <>
            <div className="space-y-1 px-4 py-3 @3xl:hidden">
                <p className="flex items-baseline justify-between gap-3">
                    <span>
                        <span className="text-slate-700">{formatCalendarDate(payment.paidOn)}</span> · {order}
                    </span>
                    <span className="shrink-0 font-semibold text-slate-900 tabular-nums">{formatMoney(payment.amount)}</span>
                </p>
                <div className="min-w-0">{customer}</div>
                {tags}
                <p className="text-sm text-slate-600 tabular-nums">
                    Base {formatMoney(payment.base)} · IVA {formatMoney(payment.tax)}
                </p>
            </div>
            <div className="hidden items-center gap-3 px-4 py-3 @3xl:grid @3xl:grid-cols-[6.5rem_8.5rem_minmax(0,1fr)_7rem_7rem_6.5rem]">
                <span className="text-slate-700">{formatCalendarDate(payment.paidOn)}</span>
                <span>{order}</span>
                <span className="min-w-0 space-y-1">
                    {customer}
                    {tags}
                </span>
                <span className="text-right font-semibold text-slate-900 tabular-nums">{formatMoney(payment.amount)}</span>
                <span className="text-right text-slate-700 tabular-nums">{formatMoney(payment.base)}</span>
                <span className="text-right text-slate-700 tabular-nums">{formatMoney(payment.tax)}</span>
            </div>
        </>
    );
}
