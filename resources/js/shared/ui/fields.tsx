import type { InputHTMLAttributes, ReactNode, SelectHTMLAttributes, TextareaHTMLAttributes } from 'react';

/**
 * Campos de formulario accesibles: etiqueta visible, ayuda y errores ligados
 * con aria-describedby, y aria-invalid para que el formulario pueda llevar
 * el foco al primer campo con error.
 */

interface ShellProps {
    name: string;
    label: string;
    hint?: string | undefined;
    errors?: string[] | undefined;
    required?: boolean | undefined;
    children: (control: { id: string; describedBy: string | undefined; invalid: boolean }) => ReactNode;
}

function FieldShell({ name, label, hint, errors = [], required = false, children }: ShellProps) {
    const id = `field-${name}`;
    const hintId = hint === undefined ? undefined : `${id}-hint`;
    const errorId = errors.length === 0 ? undefined : `${id}-errors`;
    const describedBy = [hintId, errorId].filter(Boolean).join(' ') || undefined;

    return (
        <div>
            <label htmlFor={id} className="block text-sm font-medium text-slate-700">
                {label}
                {required && (
                    <span className="text-red-700" aria-hidden="true">
                        {' '}
                        *
                    </span>
                )}
            </label>
            {children({ id, describedBy, invalid: errors.length > 0 })}
            {hint !== undefined && (
                <p id={hintId} className="mt-1 text-sm text-slate-500">
                    {hint}
                </p>
            )}
            {errorId !== undefined && (
                <ul id={errorId} className="mt-1 text-sm text-red-700">
                    {errors.map((error) => (
                        <li key={error}>{error}</li>
                    ))}
                </ul>
            )}
        </div>
    );
}

const controlClass =
    'mt-1 block w-full rounded-lg border bg-white px-3 py-2.5 text-base text-slate-900 shadow-xs ' +
    'focus:border-blue-600 focus:outline-2 focus:outline-blue-600/30 ' +
    'aria-invalid:border-red-600 aria-invalid:bg-red-50';

interface CommonProps {
    name: string;
    label: string;
    value: string;
    onChange: (value: string) => void;
    hint?: string | undefined;
    errors?: string[] | undefined;
}

type TextFieldProps = CommonProps & Omit<InputHTMLAttributes<HTMLInputElement>, 'id' | 'name' | 'value' | 'onChange'>;

export function TextField({ name, label, value, onChange, hint, errors, required, ...input }: TextFieldProps) {
    return (
        <FieldShell name={name} label={label} hint={hint} errors={errors} required={required}>
            {({ id, describedBy, invalid }) => (
                <input
                    id={id}
                    name={name}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    required={required}
                    aria-invalid={invalid || undefined}
                    aria-describedby={describedBy}
                    className={`${controlClass} border-slate-300`}
                    {...input}
                />
            )}
        </FieldShell>
    );
}

type TextAreaFieldProps = CommonProps &
    Omit<TextareaHTMLAttributes<HTMLTextAreaElement>, 'id' | 'name' | 'value' | 'onChange'>;

export function TextAreaField({ name, label, value, onChange, hint, errors, required, ...textarea }: TextAreaFieldProps) {
    return (
        <FieldShell name={name} label={label} hint={hint} errors={errors} required={required}>
            {({ id, describedBy, invalid }) => (
                <textarea
                    id={id}
                    name={name}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    required={required}
                    aria-invalid={invalid || undefined}
                    aria-describedby={describedBy}
                    rows={3}
                    className={`${controlClass} border-slate-300`}
                    {...textarea}
                />
            )}
        </FieldShell>
    );
}

export interface Option {
    value: string;
    label: string;
}

type SelectFieldProps = CommonProps & {
    options: readonly Option[];
    /** Texto de la opción vacía; null si el campo no admite quedar vacío. */
    emptyLabel?: string | null;
} & Omit<SelectHTMLAttributes<HTMLSelectElement>, 'id' | 'name' | 'value' | 'onChange'>;

export function SelectField({
    name,
    label,
    value,
    onChange,
    hint,
    errors,
    required,
    options,
    emptyLabel = 'Sin especificar',
    ...select
}: SelectFieldProps) {
    // Un valor guardado que ya no está en el catálogo se conserva visible.
    const known = value === '' || options.some((option) => option.value === value);

    return (
        <FieldShell name={name} label={label} hint={hint} errors={errors} required={required}>
            {({ id, describedBy, invalid }) => (
                <select
                    id={id}
                    name={name}
                    value={value}
                    onChange={(event) => onChange(event.target.value)}
                    required={required}
                    aria-invalid={invalid || undefined}
                    aria-describedby={describedBy}
                    className={`${controlClass} border-slate-300`}
                    {...select}
                >
                    {emptyLabel !== null && <option value="">{emptyLabel}</option>}
                    {!known && <option value={value}>{value}</option>}
                    {options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
            )}
        </FieldShell>
    );
}

interface CheckboxFieldProps {
    name: string;
    label: string;
    checked: boolean;
    onChange: (checked: boolean) => void;
    hint?: string | undefined;
    errors?: string[] | undefined;
}

/** Casilla con la etiqueta como zona táctil: todo el renglón la marca. */
export function CheckboxField({ name, label, checked, onChange, hint, errors = [] }: CheckboxFieldProps) {
    const id = `field-${name}`;
    const hintId = hint === undefined ? undefined : `${id}-hint`;
    const errorId = errors.length === 0 ? undefined : `${id}-errors`;

    return (
        <div>
            <label htmlFor={id} className="inline-flex min-h-11 cursor-pointer items-center gap-3 font-medium text-slate-800">
                <input
                    id={id}
                    name={name}
                    type="checkbox"
                    checked={checked}
                    onChange={(event) => onChange(event.target.checked)}
                    aria-invalid={errors.length > 0 || undefined}
                    aria-describedby={[hintId, errorId].filter(Boolean).join(' ') || undefined}
                    className="size-6 shrink-0 accent-blue-700"
                />
                {label}
            </label>
            {hint !== undefined && (
                <p id={hintId} className="text-sm text-slate-500 sm:pl-9">
                    {hint}
                </p>
            )}
            {errorId !== undefined && (
                <ul id={errorId} className="mt-1 text-sm text-red-700 sm:pl-9">
                    {errors.map((error) => (
                        <li key={error}>{error}</li>
                    ))}
                </ul>
            )}
        </div>
    );
}
