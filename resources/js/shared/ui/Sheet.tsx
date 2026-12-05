import { useEffect, useRef, type ReactNode } from 'react';

interface SheetProps {
    open: boolean;
    title: string;
    onClose: () => void;
    children: ReactNode;
    /** Botones fijos abajo; el contenido se desplaza entre el título y ellos. */
    footer: ReactNode;
}

/**
 * Panel modal para elegir de una lista (<dialog> nativo: atrapa el foco y se
 * cierra con Esc). En el celular ocupa la pantalla; en iPad y computadora es
 * una ventana centrada.
 */
export function Sheet({ open, title, onClose, children, footer }: SheetProps) {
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
            aria-labelledby="sheet-title"
            onCancel={(event) => {
                event.preventDefault();
                onClose();
            }}
            className="m-0 h-dvh max-h-none w-full max-w-none p-0 backdrop:bg-slate-900/40 sm:m-auto sm:h-[min(42rem,calc(100dvh-4rem))] sm:w-[min(36rem,calc(100%-2rem))] sm:rounded-2xl sm:shadow-xl"
        >
            {open && (
                <div className="flex h-full flex-col pt-[env(safe-area-inset-top)] pb-[env(safe-area-inset-bottom)]">
                    <h2 id="sheet-title" className="border-b border-slate-200 px-5 py-4 text-lg font-semibold text-slate-900">
                        {title}
                    </h2>
                    <div className="min-h-0 flex-1 overflow-y-auto px-5 py-4">{children}</div>
                    <div className="flex flex-col-reverse gap-3 border-t border-slate-200 px-5 py-4 sm:flex-row sm:justify-end">
                        {footer}
                    </div>
                </div>
            )}
        </dialog>
    );
}
