import { Link } from 'react-router';

import { useUpdateAvailable } from '@/shared/appVersion';
import { Button } from '@/shared/ui/Button';
import { useOnline } from '@/shared/useOnline';

/**
 * Avisos de la app arriba del contenido: sin conexión y versión nueva. Se
 * quedan fijos al hacer scroll y no tapan los botones de guardar, que van
 * abajo. `gutter`: los márgenes laterales del contenido.
 */
export function AppNotices({ gutter }: { gutter: string }) {
    const online = useOnline();
    const updateAvailable = useUpdateAvailable();

    return (
        <div role="status" className="sticky top-0 z-20">
            {!online && (
                <p className={`border-b border-amber-200 bg-amber-50 py-3 text-amber-950 ${gutter}`}>
                    <strong className="font-semibold">Sin conexión.</strong> Para guardar cambios hace falta internet; en{' '}
                    <Link to="/campo" className="font-medium underline">
                        Captura en campo
                    </Link>{' '}
                    puedes registrar un cliente nuevo y cotizar, y se sube después.
                </p>
            )}
            {updateAvailable && (
                <div
                    className={`flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-blue-200 bg-blue-50 py-2 ${gutter}`}
                >
                    <p className="text-blue-950">Hay una versión nueva.</p>
                    <Button variant="primary" onClick={() => window.location.reload()}>
                        Actualizar
                    </Button>
                </div>
            )}
        </div>
    );
}
