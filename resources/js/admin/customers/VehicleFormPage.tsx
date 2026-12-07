import { useRef, useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { uuidv7 } from '@/shared/uuid';
import { Button } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { TextAreaField, TextField } from '@/shared/ui/fields';
import { fieldErrorsOf, focusFirstInvalid, FormErrorSummary, useFormValues } from '@/shared/ui/forms';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { flash } from '../flash';
import { useCustomer, useDeleteVehicle, useSaveVehicle, useVehicle, type Vehicle } from './api';
import { CAR_MAKES } from './catalogs';
import { MissingCustomer } from './CustomerDetailPage';
import { allFields, changedFields, VEHICLE_FIELDS, vehicleFormValues, type VehicleFormValues } from './formValues';
import { vehicleTitle } from './vehicleParts';

export function NewVehiclePage() {
    const { customerId = '' } = useParams();
    const owner = useCustomer(customerId);
    const [id] = useState(uuidv7);

    if (owner.isPending) {
        return <LoadingState />;
    }

    if (owner.isError) {
        return isApiError(owner.error, 404) ? (
            <MissingCustomer />
        ) : (
            <ErrorState error={owner.error} onRetry={() => void owner.refetch()} />
        );
    }

    return <VehicleForm id={id} owner={{ id: owner.data.id, name: owner.data.name }} />;
}

export function EditVehiclePage() {
    const { vehicleId = '' } = useParams();
    const vehicle = useVehicle(vehicleId);

    if (vehicle.isPending) {
        return <LoadingState />;
    }

    if (vehicle.isError) {
        return isApiError(vehicle.error, 404) ? (
            <>
                <PageHeader title="Vehículo no encontrado" back={{ to: '/vehiculos', label: 'Vehículos' }} />
                <EmptyState title="Este vehículo no existe o fue dado de baja." />
            </>
        ) : (
            <ErrorState error={vehicle.error} onRetry={() => void vehicle.refetch()} />
        );
    }

    return (
        <VehicleForm
            id={vehicle.data.id}
            owner={{ id: vehicle.data.customerId, name: vehicle.data.customerName }}
            vehicle={vehicle.data}
            key={vehicle.data.id}
        />
    );
}

interface VehicleFormProps {
    id: string;
    owner: { id: string; name: string };
    vehicle?: Vehicle;
}

function VehicleForm({ id, owner, vehicle }: VehicleFormProps) {
    const navigate = useNavigate();
    const save = useSaveVehicle();
    const remove = useDeleteVehicle();
    const form = useRef<HTMLFormElement>(null);
    const [original] = useState<VehicleFormValues>(() => vehicleFormValues(vehicle));
    const { values, set } = useFormValues(original);
    const [confirming, setConfirming] = useState(false);

    const creating = vehicle === undefined;
    const ownerPath = `/clientes/${owner.id}`;
    const errors = fieldErrorsOf(save.error);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const fields = creating ? { ...allFields(values), customerId: owner.id } : changedFields(original, values);

        if (Object.keys(fields).length === 0) {
            void navigate(ownerPath);

            return;
        }

        save.mutate(
            { id, create: creating, fields },
            {
                onSuccess: (saved) =>
                    void navigate(ownerPath, {
                        replace: true,
                        state: flash(creating ? `${vehicleTitle(saved)} registrado.` : 'Cambios guardados.'),
                    }),
                onError: () => focusFirstInvalid(form.current),
            },
        );
    }

    function confirmDelete() {
        if (vehicle === undefined) {
            return;
        }

        remove.mutate(vehicle, {
            onSuccess: () =>
                void navigate(ownerPath, { replace: true, state: flash(`${vehicleTitle(vehicle)} fue dado de baja.`) }),
        });
    }

    return (
        <>
            <PageHeader
                title={creating ? 'Nuevo vehículo' : `Editar ${vehicleTitle(vehicle)}`}
                subtitle={`De ${owner.name}`}
                back={{ to: ownerPath, label: owner.name }}
            />

            <form ref={form} onSubmit={submit} noValidate className="max-w-2xl space-y-6">
                <FormErrorSummary error={save.error} shownFields={VEHICLE_FIELDS} />

                <fieldset className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Vehículo</legend>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <TextField
                            name="make"
                            label="Marca"
                            required
                            list="car-makes"
                            autoComplete="off"
                            autoCapitalize="words"
                            value={values.make}
                            onChange={set('make')}
                            errors={errors.make}
                        />
                        <TextField
                            name="model"
                            label="Modelo"
                            required
                            autoComplete="off"
                            autoCapitalize="words"
                            value={values.model}
                            onChange={set('model')}
                            errors={errors.model}
                        />
                        <TextField
                            name="year"
                            label="Año"
                            inputMode="numeric"
                            autoComplete="off"
                            maxLength={4}
                            value={values.year}
                            onChange={set('year')}
                            errors={errors.year}
                        />
                    </div>
                    <datalist id="car-makes">
                        {CAR_MAKES.map((make) => (
                            <option key={make} value={make} />
                        ))}
                    </datalist>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            name="plate"
                            label="Placas"
                            autoCapitalize="characters"
                            autoComplete="off"
                            spellCheck={false}
                            value={values.plate}
                            onChange={set('plate')}
                            errors={errors.plate}
                        />
                        <TextField
                            name="vin"
                            label="Número de serie (VIN)"
                            hint="17 caracteres, en la tarjeta de circulación."
                            autoCapitalize="characters"
                            autoComplete="off"
                            spellCheck={false}
                            maxLength={20}
                            value={values.vin}
                            onChange={set('vin')}
                            errors={errors.vin}
                        />
                    </div>
                </fieldset>

                <fieldset className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Pintura</legend>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            name="color"
                            label="Color"
                            autoComplete="off"
                            autoCapitalize="sentences"
                            value={values.color}
                            onChange={set('color')}
                            errors={errors.color}
                        />
                        <TextField
                            name="paintCode"
                            label="Clave de pintura"
                            hint="Viene en la etiqueta del marco de la puerta o del cofre."
                            autoCapitalize="characters"
                            autoComplete="off"
                            spellCheck={false}
                            value={values.paintCode}
                            onChange={set('paintCode')}
                            errors={errors.paintCode}
                        />
                    </div>
                    <TextAreaField
                        name="notes"
                        label="Notas"
                        hint="Golpes previos, detalles de la pintura, accesorios…"
                        value={values.notes}
                        onChange={set('notes')}
                        errors={errors.notes}
                    />
                </fieldset>

                <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <LinkButton to={ownerPath}>Cancelar</LinkButton>
                    <Button type="submit" variant="primary" disabled={save.isPending}>
                        {save.isPending ? 'Guardando…' : creating ? 'Registrar vehículo' : 'Guardar cambios'}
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
                            Dar de baja el vehículo
                        </Button>
                    </div>
                    <ConfirmDialog
                        open={confirming}
                        title={`¿Dar de baja ${vehicleTitle(vehicle)}?`}
                        confirmLabel="Dar de baja"
                        pending={remove.isPending}
                        onConfirm={confirmDelete}
                        onCancel={() => {
                            setConfirming(false);
                            remove.reset();
                        }}
                    >
                        <p>Dejará de aparecer en las búsquedas; su historial se conserva.</p>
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
