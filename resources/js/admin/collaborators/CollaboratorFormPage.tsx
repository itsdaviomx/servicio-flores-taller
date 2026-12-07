import { useRef, useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { Button } from '@/shared/ui/Button';
import { CheckboxField, SelectField, TextAreaField, TextField } from '@/shared/ui/fields';
import { fieldErrorsOf, focusFirstInvalid, FormErrorSummary, useFormValues } from '@/shared/ui/forms';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { ErrorState, LoadingState } from '@/shared/ui/states';

import { flash } from '../flash';
import { useCollaborator, useSaveCollaborator, type Collaborator } from './api';
import { MissingCollaborator } from './CollaboratorDetailPage';
import { COLLABORATOR_FIELDS, collaboratorChanges, collaboratorFields, collaboratorFormState } from './formValues';
import { collaboratorBackLink, SPECIALTY_OPTIONS } from './parts';

export function NewCollaboratorPage() {
    return <CollaboratorForm />;
}

export function EditCollaboratorPage() {
    const { collaboratorId = '' } = useParams();
    const collaborator = useCollaborator(collaboratorId);

    if (collaborator.isPending) {
        return <LoadingState />;
    }

    if (collaborator.isError) {
        return isApiError(collaborator.error, 404) ? (
            <MissingCollaborator />
        ) : (
            <ErrorState error={collaborator.error} onRetry={() => void collaborator.refetch()} />
        );
    }

    return <CollaboratorForm collaborator={collaborator.data} key={collaborator.data.id} />;
}

function CollaboratorForm({ collaborator }: { collaborator?: Collaborator }) {
    const navigate = useNavigate();
    const save = useSaveCollaborator();
    const form = useRef<HTMLFormElement>(null);
    const [original] = useState(() => collaboratorFormState(collaborator));
    const { values, set } = useFormValues(original.values);
    const [active, setActive] = useState(original.active);

    const creating = collaborator === undefined;
    const back = creating ? collaboratorBackLink() : { to: `/colaboradores/${collaborator.id}`, label: collaborator.contactName };
    const errors = fieldErrorsOf(save.error);

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const fields = creating
            ? collaboratorFields({ values, active })
            : collaboratorChanges(original, { values, active });

        if (Object.keys(fields).length === 0) {
            void navigate(back.to);

            return;
        }

        save.mutate(
            { id: collaborator?.id ?? null, fields },
            {
                onSuccess: (saved) =>
                    void navigate(`/colaboradores/${saved.id}`, {
                        replace: true,
                        state: flash(creating ? 'Colaborador registrado.' : 'Cambios guardados.'),
                    }),
                onError: () => focusFirstInvalid(form.current),
            },
        );
    }

    return (
        <>
            <PageHeader title={creating ? 'Nuevo colaborador' : `Editar a ${collaborator.contactName}`} back={back} />

            <form ref={form} onSubmit={submit} noValidate className="max-w-2xl space-y-6">
                <FormErrorSummary error={save.error} shownFields={COLLABORATOR_FIELDS} />

                <fieldset className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Colaborador</legend>
                    <TextField
                        name="contactName"
                        label="Nombre del maestro"
                        required
                        autoComplete="off"
                        autoCapitalize="words"
                        maxLength={150}
                        value={values.contactName}
                        onChange={set('contactName')}
                        errors={errors.contactName}
                    />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            name="workshopName"
                            label="Nombre del taller"
                            hint="Vacío si trabaja por su cuenta."
                            autoComplete="off"
                            autoCapitalize="words"
                            maxLength={150}
                            value={values.workshopName}
                            onChange={set('workshopName')}
                            errors={errors.workshopName}
                        />
                        <SelectField
                            name="specialty"
                            label="Especialidad"
                            required
                            options={SPECIALTY_OPTIONS}
                            emptyLabel="Elige una"
                            value={values.specialty}
                            onChange={set('specialty')}
                            errors={errors.specialty}
                        />
                    </div>
                </fieldset>

                <fieldset className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Contacto</legend>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <TextField
                            name="phone"
                            label="Teléfono"
                            type="tel"
                            inputMode="tel"
                            autoComplete="off"
                            hint="10 dígitos; con o sin espacios."
                            value={values.phone}
                            onChange={set('phone')}
                            errors={errors.phone}
                        />
                        <TextField
                            name="whatsapp"
                            label="WhatsApp"
                            type="tel"
                            inputMode="tel"
                            autoComplete="off"
                            hint="Solo si es distinto del teléfono."
                            value={values.whatsapp}
                            onChange={set('whatsapp')}
                            errors={errors.whatsapp}
                        />
                    </div>
                    <TextField
                        name="address"
                        label="Dirección"
                        autoComplete="off"
                        maxLength={255}
                        value={values.address}
                        onChange={set('address')}
                        errors={errors.address}
                    />
                    <TextField
                        name="mapsUrl"
                        label="Link del mapa"
                        type="url"
                        inputMode="url"
                        autoCapitalize="none"
                        autoComplete="off"
                        spellCheck={false}
                        hint="Para llegar: en Google Maps, Compartir → Copiar vínculo, y pégalo aquí."
                        maxLength={500}
                        value={values.mapsUrl}
                        onChange={set('mapsUrl')}
                        errors={errors.mapsUrl}
                    />
                </fieldset>

                <fieldset className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="sr-only">Notas</legend>
                    <TextAreaField
                        name="notes"
                        label="Notas"
                        hint="Lo que conviene recordar: cómo cobra, en qué es bueno, su horario…"
                        maxLength={2000}
                        value={values.notes}
                        onChange={set('notes')}
                        errors={errors.notes}
                    />
                    {!creating && (
                        <CheckboxField
                            name="active"
                            label="Recibe trabajos"
                            hint="Desmárcalo si ya no le mandas trabajo: deja de aparecer al mandar, y lo que ya tiene no cambia."
                            checked={active}
                            onChange={setActive}
                            errors={errors.active}
                        />
                    )}
                </fieldset>

                <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <LinkButton to={back.to}>Cancelar</LinkButton>
                    <Button type="submit" variant="primary" disabled={save.isPending}>
                        {save.isPending ? 'Guardando…' : creating ? 'Registrar colaborador' : 'Guardar cambios'}
                    </Button>
                </div>
            </form>
        </>
    );
}
