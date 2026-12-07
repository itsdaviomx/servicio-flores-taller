import { useRef, useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { Button } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { CheckboxField, TextField } from '@/shared/ui/fields';
import { fieldErrorsOf, focusFirstInvalid, FormErrorSummary, useFormValues } from '@/shared/ui/forms';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { flash } from '../flash';
import { useDeleteService, useSaveService, useService, useServiceCategories, type Service } from './api';
import { catalogListPath } from './CatalogPage';
import { SERVICE_FIELDS, serviceChanges, serviceFields, serviceFormValues } from './formValues';

export function NewServicePage() {
    return <ServiceForm />;
}

export function EditServicePage() {
    const { serviceId = '' } = useParams();
    const service = useService(serviceId);

    if (service.isPending) {
        return <LoadingState />;
    }

    if (service.isError) {
        return isApiError(service.error, 404) ? (
            <>
                <PageHeader title="Servicio no encontrado" back={{ to: catalogListPath(), label: 'Catálogo' }} />
                <EmptyState title="Este servicio no existe o fue dado de baja." />
            </>
        ) : (
            <ErrorState error={service.error} onRetry={() => void service.refetch()} />
        );
    }

    return <ServiceForm service={service.data} key={service.data.id} />;
}

function ServiceForm({ service }: { service?: Service }) {
    const navigate = useNavigate();
    const save = useSaveService();
    const remove = useDeleteService();
    const categories = useServiceCategories();
    const form = useRef<HTMLFormElement>(null);
    const [original] = useState(() => ({ values: serviceFormValues(service), active: service?.active ?? true }));
    const { values, set } = useFormValues(original.values);
    const [active, setActive] = useState(original.active);
    const [confirming, setConfirming] = useState(false);

    const creating = service === undefined;
    const listPath = catalogListPath();
    const errors = fieldErrorsOf(save.error);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const fields = creating ? serviceFields(values, active) : serviceChanges(original, { values, active });

        if (Object.keys(fields).length === 0) {
            void navigate(listPath);

            return;
        }

        save.mutate(
            { id: service?.id ?? null, fields },
            {
                // Un alta regresa a la lista completa: con la búsqueda anterior
                // el servicio nuevo podría no aparecer.
                onSuccess: (saved) =>
                    void navigate(creating ? '/catalogo' : listPath, {
                        replace: true,
                        state: flash(creating ? `“${saved.name}” se agregó al catálogo.` : 'Cambios guardados.'),
                    }),
                onError: () => focusFirstInvalid(form.current),
            },
        );
    }

    function confirmDelete() {
        if (service === undefined) {
            return;
        }

        remove.mutate(service.id, {
            onSuccess: () =>
                void navigate(listPath, { replace: true, state: flash(`“${service.name}” se dio de baja.`) }),
        });
    }

    return (
        <>
            <PageHeader
                title={creating ? 'Nuevo servicio' : `Editar ${service.name}`}
                back={{ to: listPath, label: 'Catálogo' }}
            />

            <form ref={form} onSubmit={submit} noValidate className="max-w-2xl space-y-6">
                <FormErrorSummary error={save.error} shownFields={SERVICE_FIELDS} />

                <fieldset className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Servicio</legend>
                    <TextField
                        name="name"
                        label="Nombre"
                        required
                        autoComplete="off"
                        autoCapitalize="sentences"
                        maxLength={120}
                        value={values.name}
                        onChange={set('name')}
                        errors={errors.name}
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            name="category"
                            label="Categoría"
                            hint="Agrupa los servicios al cotizar."
                            required
                            list="service-categories"
                            autoComplete="off"
                            autoCapitalize="sentences"
                            maxLength={50}
                            value={values.category}
                            onChange={set('category')}
                            errors={errors.category}
                        />
                        <TextField
                            name="referencePrice"
                            label="Precio sugerido"
                            hint="Con IVA incluido. En cada cotización se puede cambiar."
                            inputMode="decimal"
                            autoComplete="off"
                            placeholder="0.00"
                            value={values.referencePrice}
                            onChange={set('referencePrice')}
                            errors={errors.referencePrice}
                        />
                    </div>
                    <datalist id="service-categories">
                        {categories.map((category) => (
                            <option key={category} value={category} />
                        ))}
                    </datalist>
                </fieldset>

                <fieldset className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Al cotizar</legend>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            name="sortOrder"
                            label="Orden en su categoría"
                            hint="Los números más bajos aparecen primero."
                            inputMode="numeric"
                            autoComplete="off"
                            maxLength={4}
                            placeholder="0"
                            value={values.sortOrder}
                            onChange={set('sortOrder')}
                            errors={errors.sortOrder}
                        />
                    </div>
                    <CheckboxField
                        name="active"
                        label="Disponible al cotizar"
                        hint="Desmárcalo para dejar de ofrecerlo sin darlo de baja."
                        checked={active}
                        onChange={setActive}
                        errors={errors.active}
                    />
                </fieldset>

                <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <LinkButton to={listPath}>Cancelar</LinkButton>
                    <Button type="submit" variant="primary" disabled={save.isPending}>
                        {save.isPending ? 'Guardando…' : creating ? 'Agregar servicio' : 'Guardar cambios'}
                    </Button>
                </div>
            </form>

            {!creating && (
                <>
                    <div className="mt-8 max-w-2xl border-t border-slate-200 pt-6">
                        <Button
                            variant="ghost"
                            className="text-red-700 hover:bg-red-50"
                            onClick={() => setConfirming(true)}
                        >
                            Dar de baja el servicio
                        </Button>
                    </div>
                    <ConfirmDialog
                        open={confirming}
                        title={`¿Dar de baja “${service.name}”?`}
                        confirmLabel="Dar de baja"
                        pending={remove.isPending}
                        onConfirm={confirmDelete}
                        onCancel={() => {
                            setConfirming(false);
                            remove.reset();
                        }}
                    >
                        <p>Sale del catálogo. Las cotizaciones que ya lo incluyen no cambian.</p>
                        <p className="mt-2">Para dejar de ofrecerlo solo por un tiempo, desmarca “Disponible al cotizar”.</p>
                        {remove.isError && (
                            <div className="mt-3">
                                <Banner tone="error">
                                    {isApiError(remove.error)
                                        ? (remove.error.detail ?? remove.error.title)
                                        : 'No se pudo dar de baja.'}
                                </Banner>
                            </div>
                        )}
                    </ConfirmDialog>
                </>
            )}
        </>
    );
}
