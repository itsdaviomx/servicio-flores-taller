import { Button } from '@/shared/ui/Button';
import { Banner } from '@/shared/ui/states';

export interface EditRecordRefresh {
    error: unknown;
    fetching: boolean;
    reload: () => void;
}

export function EditRecordNotice({
    refresh,
    changed,
    missing,
}: {
    refresh: EditRecordRefresh;
    changed: boolean;
    missing: boolean;
}) {
    if (missing) {
        return <Banner tone="error">El registro ya no está disponible. Puedes copiar lo que escribiste.</Banner>;
    }

    return (
        <>
            {changed && (
                <div className="space-y-2">
                    <Banner tone="error">
                        El registro cambió mientras lo editabas. Puedes revisar o copiar lo que escribiste antes de cargar la versión actual.
                    </Banner>
                    <Button onClick={refresh.reload} disabled={refresh.fetching}>
                        {refresh.fetching ? 'Cargando versión actual…' : 'Descartar y cargar versión actual'}
                    </Button>
                </div>
            )}
            {refresh.error != null && (
                <Banner tone="error">No se pudo consultar la versión actual. Lo que escribiste sigue en el formulario.</Banner>
            )}
        </>
    );
}
