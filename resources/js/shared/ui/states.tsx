import type { ReactNode } from 'react';

import { isApiError } from '@/shared/api/client';

import { Button } from './Button';

export function LoadingState({ label = 'Cargando…' }: { label?: string }) {
    return (
        <div role="status" className="flex items-center gap-3 py-10 text-slate-600">
            <span className="size-5 animate-spin rounded-full border-2 border-slate-300 border-t-blue-700" aria-hidden="true" />
            {label}
        </div>
    );
}

/** Error de carga: lo que pasó, qué hacer y el código para buscarlo en el log. */
export function ErrorState({ error, onRetry }: { error: unknown; onRetry?: () => void }) {
    const apiError = isApiError(error) ? error : null;

    return (
        <div role="alert" className="rounded-xl border border-red-200 bg-red-50 p-5 text-red-900">
            <p className="font-semibold">{apiError?.title ?? 'Algo salió mal'}</p>
            <p className="mt-1">{apiError?.detail ?? 'Intenta de nuevo en un momento.'}</p>
            {apiError?.correlationId !== null && apiError?.correlationId !== undefined && (
                <p className="mt-2 text-sm text-red-800">Código de soporte: {apiError.correlationId}</p>
            )}
            {onRetry !== undefined && (
                <Button className="mt-4" onClick={onRetry}>
                    Reintentar
                </Button>
            )}
        </div>
    );
}

export function EmptyState({ title, children }: { title: string; children?: ReactNode }) {
    return (
        <div className="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center">
            <p className="font-semibold text-slate-800">{title}</p>
            {children !== undefined && <div className="mt-2 text-slate-600">{children}</div>}
        </div>
    );
}

/** Aviso breve (por ejemplo, "Cliente dado de baja"). */
export function Banner({ children, tone = 'success' }: { children: ReactNode; tone?: 'success' | 'error' }) {
    const tones = {
        success: 'border-emerald-200 bg-emerald-50 text-emerald-900',
        error: 'border-red-200 bg-red-50 text-red-900',
    };

    return (
        <p role={tone === 'error' ? 'alert' : 'status'} className={`rounded-lg border px-4 py-3 ${tones[tone]}`}>
            {children}
        </p>
    );
}
