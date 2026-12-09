import { useEffect, useRef, useState, type ChangeEvent, type FormEvent, type ReactNode } from 'react';
import { Link, useNavigate, useParams } from 'react-router';

import type { FieldErrors } from '@/shared/api/client';
import { formatMoney, plural } from '@/shared/format';
import { centsToDecimal } from '@/shared/money';
import { Button, buttonClass } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { TextAreaField, TextField } from '@/shared/ui/fields';
import { focusFirstInvalid, useFormValues } from '@/shared/ui/forms';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';
import { useOnline } from '@/shared/useOnline';
import { uuidv7 } from '@/shared/uuid';

import { CAR_MAKES } from '../customers/catalogs';
import type { CustomerFormValues, VehicleFormValues } from '../customers/formValues';
import { flash } from '../flash';
import { preparePhoto, takenAtOf } from '../photos/prepare';
import { ItemsEditor } from '../quotes/ItemsEditor';
import { newRow, previewTotals, type ItemRow, type TermValues } from '../quotes/formValues';
import {
    addPhoto,
    captureCustomerName,
    createCapture,
    deleteCapture,
    deletePhoto,
    isBlank,
    STEP_LABELS,
    startEditing,
    stopEditing,
    updateCapture,
    useCapture,
    useCapturePhotos,
    type Capture,
    type CapturePhoto,
    type CaptureStep,
} from './captures';
import { useCatalogCopy, useRefreshCatalogCopy } from './catalog';
import { useSyncState } from './sync';

/** `/campo/nueva`: crea la captura en el iPad y abre su formulario. */
export function NewFieldCapturePage() {
    const navigate = useNavigate();
    const [error, setError] = useState<unknown>(null);
    const started = useRef(false);

    useEffect(() => {
        // StrictMode monta dos veces en desarrollo: una sola captura.
        if (started.current) {
            return;
        }

        started.current = true;
        createCapture().then(
            (capture) => void navigate(`/campo/${capture.id}`, { replace: true }),
            (reason: unknown) => setError(reason),
        );
    }, [navigate]);

    return error === null ? <LoadingState /> : <ErrorState error={error} />;
}

export function FieldCaptureFormPage() {
    const { captureId = '' } = useParams();
    const capture = useCapture(captureId);
    const photos = useCapturePhotos(captureId);

    if (capture.isPending || photos.isPending) {
        return <LoadingState />;
    }

    if (capture.isError || photos.isError) {
        return <ErrorState error={capture.error ?? photos.error} />;
    }

    if (capture.data === null) {
        return (
            <>
                <PageHeader title="Captura en campo" back={{ to: '/campo', label: 'Captura en campo' }} />
                <EmptyState title="Esta captura ya no está en el iPad.">Ya se subió o se descartó.</EmptyState>
            </>
        );
    }

    return <CaptureForm key={capture.data.id} capture={capture.data} photos={photos.data} />;
}

const SAVE_DELAY = 400;

interface Draft {
    customer: CustomerFormValues;
    vehicle: VehicleFormValues;
    terms: TermValues;
    rows: ItemRow[];
}

/** Lo capturado, sobre lo último guardado: una parte que ya se subió no se toca. */
function withDraft(current: Capture, draft: Draft): Capture {
    const { uploaded } = current;

    return {
        ...current,
        updatedAt: new Date().toISOString(),
        customer: uploaded.customer ? current.customer : { ...current.customer, values: draft.customer },
        vehicle: uploaded.vehicle ? current.vehicle : { ...current.vehicle, values: draft.vehicle },
        quote: uploaded.quote
            ? current.quote
            : { ...current.quote, terms: draft.terms, items: draft.rows.map(({ key: _key, ...item }) => item) },
    };
}

function CaptureForm({ capture, photos }: { capture: Capture; photos: CapturePhoto[] }) {
    const navigate = useNavigate();
    const online = useOnline();
    const sync = useSyncState();
    const form = useRef<HTMLFormElement>(null);
    const customer = useFormValues(capture.customer.values);
    const vehicle = useFormValues(capture.vehicle.values);
    const terms = useFormValues(capture.quote.terms);
    const [rows, setRows] = useState(() => capture.quote.items.map((item) => newRow(item)));
    const [missing, setMissing] = useState<FieldErrors>({});
    const [discarding, setDiscarding] = useState(false);
    const catalog = useCatalogCopy();
    useRefreshCatalogCopy();

    const { id, uploaded, problem } = capture;
    const uploading = sync.current === id;
    const draft: Draft = { customer: customer.values, vehicle: vehicle.values, terms: terms.values, rows };

    // Guardado automático: si iOS cierra la app (por ejemplo al abrir la cámara), no se pierde lo escrito.
    const latest = useRef(draft);
    const pending = useRef(false);
    latest.current = draft;

    useEffect(() => {
        startEditing(id);

        function flush() {
            if (pending.current) {
                pending.current = false;
                void updateCapture(id, (current) => withDraft(current, latest.current));
            }
        }

        function onHidden() {
            if (document.visibilityState === 'hidden') {
                flush();
            }
        }

        document.addEventListener('visibilitychange', onHidden);

        return () => {
            document.removeEventListener('visibilitychange', onHidden);
            flush();
            stopEditing(id);
        };
    }, [id]);

    const firstRender = useRef(true);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;

            return;
        }

        pending.current = true;
        const timer = window.setTimeout(() => {
            pending.current = false;
            void updateCapture(id, (current) => withDraft(current, latest.current));
        }, SAVE_DELAY);

        return () => window.clearTimeout(timer);
    }, [id, customer.values, vehicle.values, terms.values, rows]);

    // Errores del servidor (de la última subida) o de lo que falta aquí.
    const serverErrors = (step: CaptureStep): FieldErrors => (problem?.step === step ? problem.fieldErrors : {});
    const customerErrors = { ...serverErrors('customer'), ...missing };
    const vehicleErrors = { ...serverErrors('vehicle'), ...missing };
    const quoteErrors = serverErrors('quote');
    const totals = previewTotals(rows, terms.values.discount);

    function save(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const absent: FieldErrors = {};

        if (!uploaded.customer && customer.values.name.trim() === '') {
            absent.name = ['Escribe el nombre del cliente.'];
        }

        if (!uploaded.vehicle && vehicle.values.make.trim() === '') {
            absent.make = ['Escribe la marca.'];
        }

        if (!uploaded.vehicle && vehicle.values.model.trim() === '') {
            absent.model = ['Escribe el modelo.'];
        }

        setMissing(absent);

        if (Object.keys(absent).length > 0) {
            focusFirstInvalid(form.current);

            return;
        }

        pending.current = false;
        void updateCapture(id, (current) => ({ ...withDraft(current, draft), status: 'ready', problem: null })).then(() =>
            navigate('/campo', {
                state: flash(
                    online
                        ? `Captura de ${captureCustomerName(capture)} guardada.`
                        : `Captura de ${captureCustomerName(capture)} guardada en el iPad. Se sube sola cuando haya internet.`,
                ),
            }),
        );
    }

    async function discard() {
        pending.current = false;
        await deleteCapture(id);
        void navigate('/campo', { replace: true, state: flash('Captura descartada.') });
    }

    // Al salir sin capturar nada, no queda una captura vacía.
    const blank = useRef(false);
    blank.current = isBlank(withDraft(capture, draft), photos.length);

    useEffect(
        () => () => {
            if (blank.current) {
                void deleteCapture(id);
            }
        },
        [id],
    );

    const uploadedParts = (['customer', 'vehicle', 'quote'] as const).filter((part) => uploaded[part]).map((part) => STEP_LABELS[part]);

    return (
        <>
            <PageHeader
                title={capture.status === 'draft' ? 'Nueva captura' : `Captura de ${captureCustomerName(capture)}`}
                subtitle="Se guarda en este iPad mientras escribes."
                back={{ to: '/campo', label: 'Captura en campo' }}
            />

            <form ref={form} onSubmit={save} noValidate className="max-w-4xl space-y-6">
                {uploading && <Banner>Se está subiendo esta captura; espera a que termine para cambiarla.</Banner>}
                {problem !== null && (
                    <Banner tone="error">
                        El servidor no aceptó {STEP_LABELS[problem.step]}: {problem.message} Corrige y vuelve a guardar.
                    </Banner>
                )}
                {uploadedParts.length > 0 && (
                    <p className="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-slate-700">
                        Ya {uploadedParts.length === 1 ? 'está' : 'están'} en el servidor {uploadedParts.join(', ')}: eso ya no se
                        cambia desde aquí.
                    </p>
                )}

                <fieldset disabled={uploading} className="space-y-6">
                    {uploaded.customer ? (
                        <UploadedPart title="Cliente" to={`/clientes/${capture.customer.id}`}>
                            {capture.customer.values.name}
                        </UploadedPart>
                    ) : (
                        <fieldset className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                            <legend className="px-1 text-lg font-semibold">Cliente nuevo</legend>
                            <TextField
                                name="name"
                                label="Nombre"
                                required
                                autoComplete="off"
                                autoCapitalize="words"
                                value={customer.values.name}
                                onChange={customer.set('name')}
                                errors={customerErrors.name}
                            />
                            <div className="grid gap-4 sm:grid-cols-2">
                                <TextField
                                    name="phone"
                                    label="Teléfono"
                                    type="tel"
                                    inputMode="tel"
                                    autoComplete="off"
                                    hint="10 dígitos; con o sin espacios."
                                    value={customer.values.phone}
                                    onChange={customer.set('phone')}
                                    errors={customerErrors.phone}
                                />
                                <TextField
                                    name="whatsapp"
                                    label="WhatsApp"
                                    type="tel"
                                    inputMode="tel"
                                    autoComplete="off"
                                    hint="Solo si es distinto del teléfono."
                                    value={customer.values.whatsapp}
                                    onChange={customer.set('whatsapp')}
                                    errors={customerErrors.whatsapp}
                                />
                            </div>
                            <TextField
                                name="email"
                                label="Correo"
                                type="email"
                                inputMode="email"
                                autoCapitalize="none"
                                autoComplete="off"
                                value={customer.values.email}
                                onChange={customer.set('email')}
                                errors={customerErrors.email}
                            />
                            <TextAreaField
                                name="customer-notes"
                                label="Notas del cliente"
                                hint="Los datos fiscales se agregan después, en Clientes."
                                value={customer.values.notes}
                                onChange={customer.set('notes')}
                                errors={customerErrors.notes}
                            />
                        </fieldset>
                    )}

                    {uploaded.vehicle ? (
                        <UploadedPart title="Vehículo" to={`/vehiculos/${capture.vehicle.id}/editar`}>
                            {[capture.vehicle.values.make, capture.vehicle.values.model, capture.vehicle.values.year].join(' ').trim()}
                        </UploadedPart>
                    ) : (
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
                                    value={vehicle.values.make}
                                    onChange={vehicle.set('make')}
                                    errors={vehicleErrors.make}
                                />
                                <TextField
                                    name="model"
                                    label="Modelo"
                                    required
                                    autoComplete="off"
                                    autoCapitalize="words"
                                    value={vehicle.values.model}
                                    onChange={vehicle.set('model')}
                                    errors={vehicleErrors.model}
                                />
                                <TextField
                                    name="year"
                                    label="Año"
                                    inputMode="numeric"
                                    autoComplete="off"
                                    maxLength={4}
                                    value={vehicle.values.year}
                                    onChange={vehicle.set('year')}
                                    errors={vehicleErrors.year}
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
                                    value={vehicle.values.plate}
                                    onChange={vehicle.set('plate')}
                                    errors={vehicleErrors.plate}
                                />
                                <TextField
                                    name="vin"
                                    label="Número de serie (VIN)"
                                    autoCapitalize="characters"
                                    autoComplete="off"
                                    spellCheck={false}
                                    maxLength={20}
                                    value={vehicle.values.vin}
                                    onChange={vehicle.set('vin')}
                                    errors={vehicleErrors.vin}
                                />
                                <TextField
                                    name="color"
                                    label="Color"
                                    autoComplete="off"
                                    autoCapitalize="sentences"
                                    value={vehicle.values.color}
                                    onChange={vehicle.set('color')}
                                    errors={vehicleErrors.color}
                                />
                                <TextField
                                    name="paintCode"
                                    label="Clave de pintura"
                                    autoCapitalize="characters"
                                    autoComplete="off"
                                    spellCheck={false}
                                    value={vehicle.values.paintCode}
                                    onChange={vehicle.set('paintCode')}
                                    errors={vehicleErrors.paintCode}
                                />
                            </div>
                            <TextAreaField
                                name="vehicle-notes"
                                label="Notas del vehículo"
                                hint="Golpes previos, detalles de la pintura, accesorios…"
                                value={vehicle.values.notes}
                                onChange={vehicle.set('notes')}
                                errors={vehicleErrors.notes}
                            />
                        </fieldset>
                    )}

                    {uploaded.quote ? (
                        <UploadedPart title="Cotización" to={`/cotizaciones/${capture.quote.id}`}>
                            {capture.quoteNumber ?? 'Cotización'}
                        </UploadedPart>
                    ) : (
                        <fieldset className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
                            <legend className="px-1 text-lg font-semibold">Cotización</legend>
                            <p className="text-sm text-slate-600">
                                Precios con IVA incluido. Queda como borrador; el folio lo pone el servidor al subirla.
                            </p>
                            {quoteErrors.items !== undefined && <Banner tone="error">{quoteErrors.items.join(' ')}</Banner>}
                            <ItemsEditor
                                rows={rows}
                                onChange={setRows}
                                amounts={totals.amounts}
                                errorsFor={(row, field) => quoteErrors[`items.${rows.indexOf(row)}.${field}`] ?? []}
                                catalogCopy={catalog.data ?? null}
                            />
                            <div className="ml-auto max-w-xs space-y-3 border-t border-slate-200 pt-4">
                                <TextField
                                    name="discount"
                                    label="Descuento"
                                    inputMode="decimal"
                                    autoComplete="off"
                                    placeholder="0.00"
                                    hint="Monto con IVA, no porcentaje."
                                    value={terms.values.discount}
                                    onChange={terms.set('discount')}
                                    errors={quoteErrors.discount}
                                />
                                <p className="flex items-center justify-between gap-4 text-lg font-semibold">
                                    <span>Total</span>
                                    <span className="tabular-nums">
                                        {totals.total === null ? '—' : formatMoney(centsToDecimal(totals.total))}
                                    </span>
                                </p>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <TextField
                                    name="validUntil"
                                    label="Vigente hasta"
                                    type="date"
                                    min={terms.values.issuedOn || undefined}
                                    hint="Opcional."
                                    value={terms.values.validUntil}
                                    onChange={terms.set('validUntil')}
                                    errors={quoteErrors.validUntil}
                                />
                            </div>
                            <TextAreaField
                                name="quote-notes"
                                label="Notas para el cliente"
                                hint="Aparecen en la cotización: tiempo de entrega, qué incluye…"
                                value={terms.values.notes}
                                onChange={terms.set('notes')}
                                errors={quoteErrors.notes}
                            />
                            <TextAreaField
                                name="internalNotes"
                                label="Notas internas"
                                hint="Solo las ve el taller."
                                value={terms.values.internalNotes}
                                onChange={terms.set('internalNotes')}
                                errors={quoteErrors.internalNotes}
                            />
                        </fieldset>
                    )}

                    <CapturePhotos captureId={id} photos={photos} problem={problem?.step === 'photos' ? problem : null} />
                </fieldset>

                <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-between">
                    <Button variant="ghost" className="text-red-700 hover:bg-red-50" onClick={() => setDiscarding(true)} disabled={uploading}>
                        Descartar captura
                    </Button>
                    <div className="flex flex-col-reverse gap-3 sm:flex-row">
                        <LinkButton to="/campo">Seguir después</LinkButton>
                        <Button type="submit" variant="primary" disabled={uploading}>
                            {online ? 'Guardar y subir' : 'Guardar para subir'}
                        </Button>
                    </div>
                </div>
            </form>

            <ConfirmDialog
                open={discarding}
                title="¿Descartar esta captura?"
                confirmLabel="Descartar"
                onConfirm={() => void discard()}
                onCancel={() => setDiscarding(false)}
            >
                Se borra del iPad{photos.length > 0 ? ` con ${plural(photos.length, 'foto')}` : ''}.
                {uploadedParts.length > 0 && ` Lo que ya se subió (${uploadedParts.join(', ')}) se queda en el servidor.`}
            </ConfirmDialog>
        </>
    );
}

function UploadedPart({ title, to, children }: { title: string; to: string; children: ReactNode }) {
    return (
        <section className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-5">
            <div>
                <h2 className="text-lg font-semibold">{title}</h2>
                <p className="text-slate-700">{children}</p>
            </div>
            <Link to={to} className="text-blue-800 underline">
                Ver en la app
            </Link>
        </section>
    );
}

/**
 * Fotos de la captura: se reducen al tomarlas (como al subirlas con
 * conexión) y se guardan en el iPad hasta subirlas a la cotización.
 */
function CapturePhotos({
    captureId,
    photos,
    problem,
}: {
    captureId: string;
    photos: CapturePhoto[];
    problem: { photoId: string | null; message: string } | null;
}) {
    const [saving, setSaving] = useState(0);
    const [error, setError] = useState<string | null>(null);
    const [removing, setRemoving] = useState<CapturePhoto | null>(null);

    async function pick(event: ChangeEvent<HTMLInputElement>) {
        const files = Array.from(event.target.files ?? []);
        // Así se pueden volver a elegir las mismas.
        event.target.value = '';
        setError(null);
        setSaving((count) => count + files.length);

        for (const file of files) {
            try {
                const image = await preparePhoto(file);
                await addPhoto({
                    id: uuidv7(),
                    captureId,
                    data: await image.arrayBuffer(),
                    type: image.type || 'image/jpeg',
                    takenAt: takenAtOf(file),
                    addedAt: new Date().toISOString(),
                });
            } catch {
                setError('No se pudo guardar una foto en el iPad. Revisa que tenga espacio libre.');
            } finally {
                setSaving((count) => count - 1);
            }
        }
    }

    return (
        <section className="space-y-4 rounded-xl border border-slate-200 bg-white p-5">
            <h2 className="text-lg font-semibold">{photos.length > 0 ? `Fotos (${photos.length})` : 'Fotos'}</h2>
            <label className={buttonClass('primary', 'w-full cursor-pointer has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-blue-600 sm:w-auto')}>
                <input type="file" accept="image/*" multiple onChange={(event) => void pick(event)} className="sr-only" />
                Agregar fotos
            </label>
            {saving > 0 && (
                <p role="status" className="flex items-center gap-3 text-slate-700">
                    <span className="size-5 animate-spin rounded-full border-2 border-slate-300 border-t-blue-700" aria-hidden="true" />
                    Guardando {plural(saving, 'foto', 'fotos')}…
                </p>
            )}
            {error !== null && <Banner tone="error">{error}</Banner>}
            {photos.length === 0 ? (
                <p className="text-slate-600">Las del daño ayudan a explicar la cotización.</p>
            ) : (
                <ul className="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                    {photos.map((photo, index) => {
                        const rejected = problem?.photoId === photo.id;

                        return (
                            <li key={photo.id} className={`space-y-1 ${rejected ? 'rounded-lg ring-2 ring-red-600' : ''}`}>
                                <LocalImage photo={photo} alt={`Foto ${index + 1}`} />
                                {rejected && problem !== null && <p className="px-1 text-xs text-red-700">{problem.message}</p>}
                                <button
                                    type="button"
                                    onClick={() => setRemoving(photo)}
                                    className="min-h-11 w-full rounded-lg text-sm text-red-700 hover:bg-red-50"
                                >
                                    Quitar<span className="sr-only"> la foto {index + 1}</span>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
            <ConfirmDialog
                open={removing !== null}
                title="¿Quitar esta foto?"
                confirmLabel="Quitar"
                onConfirm={() => {
                    if (removing !== null) {
                        void deletePhoto(removing);
                    }

                    setRemoving(null);
                }}
                onCancel={() => setRemoving(null)}
            >
                Se borra del iPad; todavía no se ha subido.
            </ConfirmDialog>
        </section>
    );
}

/** La foto guardada en el iPad (`blob:`, permitido por la CSP para esto). */
function LocalImage({ photo, alt }: { photo: CapturePhoto; alt: string }) {
    const [url, setUrl] = useState<string | null>(null);

    useEffect(() => {
        const objectUrl = URL.createObjectURL(new Blob([photo.data], { type: photo.type }));
        setUrl(objectUrl);

        return () => URL.revokeObjectURL(objectUrl);
        // Una foto no cambia: su URL se crea una vez por ID.
    }, [photo.id]);

    return url === null ? (
        <div className="aspect-square rounded-lg bg-slate-100" />
    ) : (
        <img src={url} alt={alt} className="aspect-square w-full rounded-lg object-cover" />
    );
}
