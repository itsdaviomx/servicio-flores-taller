import type { FieldErrors } from '@/shared/api/client';
import { SelectField, TextAreaField, TextField } from '@/shared/ui/fields';

import type { DetailField, DetailValues } from './formValues';
import { FUEL_OPTIONS } from './parts';

interface FieldsProps {
    values: DetailValues;
    set: (field: DetailField) => (value: string) => void;
    errors: FieldErrors;
}

const fieldsetClass = 'space-y-4 rounded-xl border border-slate-200 bg-white p-5';
const legendClass = 'px-1 text-lg font-semibold';

/** Cómo llegó el carro: protege al taller si después hay reclamos. */
export function ReceptionFieldset({ values, set, errors }: FieldsProps) {
    return (
        <fieldset className={fieldsetClass}>
            <legend className={legendClass}>Cómo llegó</legend>
            <div className="grid gap-4 sm:grid-cols-2">
                <TextField
                    name="mileage"
                    label="Kilometraje"
                    inputMode="numeric"
                    autoComplete="off"
                    placeholder="84500"
                    hint="Opcional."
                    value={values.mileage}
                    onChange={set('mileage')}
                    errors={errors.mileage}
                />
                <SelectField
                    name="fuelEighths"
                    label="Gasolina"
                    options={FUEL_OPTIONS}
                    emptyLabel="Sin registrar"
                    value={values.fuelEighths}
                    onChange={set('fuelEighths')}
                    errors={errors.fuelEighths}
                />
            </div>
            <TextAreaField
                name="existingDamage"
                label="Daños que ya traía"
                hint="Rayones, golpes o piezas rotas que no son parte del trabajo."
                value={values.existingDamage}
                onChange={set('existingDamage')}
                errors={errors.existingDamage}
                maxLength={2000}
            />
            <TextAreaField
                name="belongings"
                label="Objetos que deja en el carro"
                hint="Gato, llanta de refacción, estéreo, documentos…"
                value={values.belongings}
                onChange={set('belongings')}
                errors={errors.belongings}
                maxLength={2000}
            />
        </fieldset>
    );
}

/** Para cuándo y lo que solo ve el taller. */
export function DeliveryFieldset({ values, set, errors }: FieldsProps) {
    return (
        <fieldset className={fieldsetClass}>
            <legend className={legendClass}>Entrega y notas</legend>
            <div className="sm:max-w-xs">
                <TextField
                    name="promisedOn"
                    label="Entrega estimada"
                    type="date"
                    hint="La verá el cliente. Opcional."
                    value={values.promisedOn}
                    onChange={set('promisedOn')}
                    errors={errors.promisedOn}
                />
            </div>
            <TextAreaField
                name="notes"
                label="Notas internas"
                hint="Solo las ve el taller."
                value={values.notes}
                onChange={set('notes')}
                errors={errors.notes}
                maxLength={2000}
            />
        </fieldset>
    );
}
