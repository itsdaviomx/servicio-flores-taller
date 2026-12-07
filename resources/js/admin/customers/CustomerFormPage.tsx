import { useRef, useState, type FormEvent } from 'react';
import { useNavigate, useParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { uuidv7 } from '@/shared/uuid';
import { Button } from '@/shared/ui/Button';
import { SelectField, TextAreaField, TextField } from '@/shared/ui/fields';
import { fieldErrorsOf, focusFirstInvalid, FormErrorSummary, useFormValues } from '@/shared/ui/forms';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { ErrorState, LoadingState } from '@/shared/ui/states';

import { flash } from '../flash';
import { useCustomer, useSaveCustomer, type Customer } from './api';
import { CFDI_USES, TAX_REGIMES } from './catalogs';
import { MissingCustomer } from './CustomerDetailPage';
import {
    allFields,
    changedFields,
    CUSTOMER_FIELDS,
    customerFormValues,
    TAX_FIELDS,
    type CustomerFormValues,
} from './formValues';

export function NewCustomerPage() {
    // Un ID por formulario: si "Guardar" se repite, es la misma alta.
    const [id] = useState(uuidv7);

    return <CustomerForm id={id} />;
}

export function EditCustomerPage() {
    const { customerId = '' } = useParams();
    const customer = useCustomer(customerId);

    if (customer.isPending) {
        return <LoadingState />;
    }

    if (customer.isError) {
        return isApiError(customer.error, 404) ? (
            <MissingCustomer />
        ) : (
            <ErrorState error={customer.error} onRetry={() => void customer.refetch()} />
        );
    }

    return <CustomerForm id={customer.data.id} customer={customer.data} key={customer.data.id} />;
}

function CustomerForm({ id, customer }: { id: string; customer?: Customer }) {
    const navigate = useNavigate();
    const save = useSaveCustomer();
    const form = useRef<HTMLFormElement>(null);
    const [original] = useState<CustomerFormValues>(() => customerFormValues(customer));
    const { values, set } = useFormValues(original);

    const creating = customer === undefined;
    const detailPath = `/clientes/${id}`;
    const errors = fieldErrorsOf(save.error);
    // Estado propio: si dependiera del error, se cerraría al reenviar (el error se limpia).
    const [taxOpen, setTaxOpen] = useState(() => TAX_FIELDS.some((field) => original[field] !== ''));

    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const fields = creating ? allFields(values) : changedFields(original, values);

        if (Object.keys(fields).length === 0) {
            void navigate(detailPath);

            return;
        }

        save.mutate(
            { id, create: creating, fields },
            {
                onSuccess: () =>
                    void navigate(detailPath, {
                        replace: true,
                        state: flash(creating ? 'Cliente registrado.' : 'Cambios guardados.'),
                    }),
                onError: (error) => {
                    const invalid = fieldErrorsOf(error);

                    if (TAX_FIELDS.some((field) => invalid[field] !== undefined)) {
                        setTaxOpen(true);
                    }

                    focusFirstInvalid(form.current);
                },
            },
        );
    }

    return (
        <>
            <PageHeader
                title={creating ? 'Nuevo cliente' : `Editar a ${customer.name}`}
                back={creating ? { to: '/clientes', label: 'Clientes' } : { to: detailPath, label: customer.name }}
            />

            <form ref={form} onSubmit={submit} noValidate className="max-w-2xl space-y-6">
                <FormErrorSummary error={save.error} shownFields={CUSTOMER_FIELDS} />

                <fieldset className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="px-1 text-lg font-semibold">Contacto</legend>
                    <TextField
                        name="name"
                        label="Nombre"
                        required
                        autoComplete="off"
                        autoCapitalize="words"
                        value={values.name}
                        onChange={set('name')}
                        errors={errors.name}
                    />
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
                        name="email"
                        label="Correo"
                        type="email"
                        inputMode="email"
                        autoCapitalize="none"
                        autoComplete="off"
                        value={values.email}
                        onChange={set('email')}
                        errors={errors.email}
                    />
                </fieldset>

                <details
                    open={taxOpen}
                    onToggle={(event) => setTaxOpen(event.currentTarget.open)}
                    className="group rounded-xl border border-slate-200 bg-white p-5 [&_summary::-webkit-details-marker]:hidden"
                >
                    <summary className="flex min-h-11 cursor-pointer list-none items-center justify-between text-lg font-semibold">
                        Datos fiscales
                        <span className="text-sm font-normal text-blue-700 group-open:hidden">Solo si pide factura</span>
                    </summary>
                    <div className="mt-4 space-y-4">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TextField
                                name="taxId"
                                label="RFC"
                                autoCapitalize="characters"
                                autoComplete="off"
                                spellCheck={false}
                                value={values.taxId}
                                onChange={set('taxId')}
                                errors={errors.taxId}
                            />
                            <TextField
                                name="taxZip"
                                label="Código postal fiscal"
                                inputMode="numeric"
                                autoComplete="off"
                                maxLength={5}
                                value={values.taxZip}
                                onChange={set('taxZip')}
                                errors={errors.taxZip}
                            />
                        </div>
                        <TextField
                            name="legalName"
                            label="Razón social"
                            hint="Como aparece en su constancia de situación fiscal."
                            autoComplete="off"
                            value={values.legalName}
                            onChange={set('legalName')}
                            errors={errors.legalName}
                        />
                        <div className="grid gap-4 sm:grid-cols-2">
                            <SelectField
                                name="taxRegime"
                                label="Régimen fiscal"
                                options={TAX_REGIMES}
                                value={values.taxRegime}
                                onChange={set('taxRegime')}
                                errors={errors.taxRegime}
                            />
                            <SelectField
                                name="cfdiUse"
                                label="Uso de CFDI"
                                options={CFDI_USES}
                                value={values.cfdiUse}
                                onChange={set('cfdiUse')}
                                errors={errors.cfdiUse}
                            />
                        </div>
                    </div>
                </details>

                <fieldset className="rounded-xl border border-slate-200 bg-white p-5">
                    <legend className="sr-only">Notas</legend>
                    <TextAreaField
                        name="notes"
                        label="Notas"
                        hint="Lo que conviene recordar: cómo paga, quién lo recomendó…"
                        value={values.notes}
                        onChange={set('notes')}
                        errors={errors.notes}
                    />
                </fieldset>

                <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <LinkButton to={creating ? '/clientes' : detailPath}>Cancelar</LinkButton>
                    <Button type="submit" variant="primary" disabled={save.isPending}>
                        {save.isPending ? 'Guardando…' : creating ? 'Registrar cliente' : 'Guardar cambios'}
                    </Button>
                </div>
            </form>
        </>
    );
}
