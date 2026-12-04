import { useEffect, useRef, type ReactNode } from 'react';

import { Button } from './Button';

interface ConfirmDialogProps {
    open: boolean;
    title: string;
    children: ReactNode;
    confirmLabel: string;
    pending?: boolean;
    onConfirm: () => void;
    onCancel: () => void;
}

/**
 * Confirmación de acciones destructivas con <dialog> nativo: atrapa el foco,
 * se cierra con Esc y funciona igual con el teclado del iPad.
 */
export function ConfirmDialog({ open, title, children, confirmLabel, pending = false, onConfirm, onCancel }: ConfirmDialogProps) {
    const dialog = useRef<HTMLDialogElement>(null);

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
            aria-labelledby="confirm-dialog-title"
            onCancel={(event) => {
                event.preventDefault();

                if (!pending) {
                    onCancel();
                }
            }}
            className="m-auto w-[min(28rem,calc(100%-2rem))] rounded-2xl p-0 shadow-xl backdrop:bg-slate-900/40"
        >
            <div className="p-6">
                <h2 id="confirm-dialog-title" className="text-lg font-semibold text-slate-900">
                    {title}
                </h2>
                <div className="mt-2 text-slate-700">{children}</div>
                <div className="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <Button onClick={onCancel} disabled={pending}>
                        Cancelar
                    </Button>
                    <Button variant="danger" onClick={onConfirm} disabled={pending}>
                        {pending ? 'Procesando…' : confirmLabel}
                    </Button>
                </div>
            </div>
        </dialog>
    );
}
