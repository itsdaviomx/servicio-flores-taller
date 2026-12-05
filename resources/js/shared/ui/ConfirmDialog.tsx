import { useEffect, useId, useRef, type ReactNode } from 'react';

import { Button } from './Button';

interface ConfirmDialogProps {
    open: boolean;
    title: string;
    children: ReactNode;
    confirmLabel: string;
    /** Botón para cerrar sin hacer nada; cámbialo si la acción misma es "cancelar algo". */
    cancelLabel?: string;
    /** Rojo para lo destructivo (por omisión); azul para confirmar algo normal. */
    confirmVariant?: 'danger' | 'primary';
    pending?: boolean;
    onConfirm: () => void;
    onCancel: () => void;
}

/**
 * Confirmación de acciones importantes con <dialog> nativo: atrapa el foco,
 * se cierra con Esc y funciona igual con el teclado del iPad.
 */
export function ConfirmDialog({
    open,
    title,
    children,
    confirmLabel,
    cancelLabel = 'Cancelar',
    confirmVariant = 'danger',
    pending = false,
    onConfirm,
    onCancel,
}: ConfirmDialogProps) {
    const dialog = useRef<HTMLDialogElement>(null);
    // Puede haber varios en la misma pantalla.
    const titleId = useId();

    useEffect(() => {
        const element = dialog.current;

        if (element === null) {
            return;
        }

        if (open && !element.open) {
            element.showModal();
        } else if (!open && element.open) {
            element.close();
        }
    }, [open]);

    return (
        <dialog
            ref={dialog}
            aria-labelledby={titleId}
            onCancel={(event) => {
                event.preventDefault();

                if (!pending) {
                    onCancel();
                }
            }}
            className="m-auto w-[min(28rem,calc(100%-2rem))] rounded-2xl p-0 shadow-xl backdrop:bg-slate-900/40"
        >
            <div className="p-6">
                <h2 id={titleId} className="text-lg font-semibold text-slate-900">
                    {title}
                </h2>
                <div className="mt-2 text-slate-700">{children}</div>
                <div className="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <Button onClick={onCancel} disabled={pending}>
                        {cancelLabel}
                    </Button>
                    <Button variant={confirmVariant} onClick={onConfirm} disabled={pending}>
                        {pending ? 'Procesando…' : confirmLabel}
                    </Button>
                </div>
            </div>
        </dialog>
    );
}
