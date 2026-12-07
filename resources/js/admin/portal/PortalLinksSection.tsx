import { useState } from 'react';

import { isApiError } from '@/shared/api/client';
import { formatDate, formatDateTime, whatsappUrl } from '@/shared/format';
import { Button, buttonClass } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { Banner, ErrorState, LoadingState } from '@/shared/ui/states';

import { useCustomer } from '../customers/api';
import { Section } from '../quotes/parts';
import { useCreateLink, useOwnerLinks, useRevokeLink, type CreatedPortalLink, type LinkOwner, type PortalLink } from './api';

interface PortalLinksSectionProps {
    owner: LinkOwner;
    customerId: string;
    /** Para el mensaje de WhatsApp: "COT-0001" o "OT-0001". */
    number: string;
    /** "Nissan Versa 2019". */
    vehicle: string;
    /** Por qué todavía no se puede generar (una cotización sin partidas); null si se puede. */
    blockedReason?: string | null;
    /** Un borrador queda enviado al generar el link: se avisa antes. */
    sendsDraft?: boolean;
}

/**
 * El link que el taller le manda al cliente para ver su trabajo. El link
 * completo se ve una sola vez, al generarlo; después solo se puede revocar.
 */
export function PortalLinksSection({ owner, customerId, number, vehicle, blockedReason = null, sendsDraft = false }: PortalLinksSectionProps) {
    const links = useOwnerLinks(owner);
    const create = useCreateLink(owner);
    const [created, setCreated] = useState<CreatedPortalLink | null>(null);

    return (
        <Section title="Link para el cliente">
            <p className="text-slate-700">
                {owner.type === 'quote'
                    ? 'El cliente ve la cotización en su celular y la puede aceptar o rechazar desde ahí.'
                    : 'El cliente ve en su celular la etapa, la entrega estimada, la cuenta y las fotos que marques.'}
            </p>

            {created !== null ? (
                <NewLink link={created} customerId={customerId} owner={owner} number={number} vehicle={vehicle} onDone={() => setCreated(null)} />
            ) : (
                <div className="mt-4">
                    <Button
                        variant="primary"
                        onClick={() => create.mutate(undefined, { onSuccess: setCreated })}
                        disabled={create.isPending || blockedReason !== null}
                    >
                        {create.isPending ? 'Generando…' : 'Generar link'}
                    </Button>
                    {blockedReason !== null ? (
                        <p className="mt-2 text-sm text-slate-500">{blockedReason}</p>
                    ) : (
                        sendsDraft && <p className="mt-2 text-sm text-slate-500">La cotización quedará como enviada.</p>
                    )}
                    {create.isError && (
                        <div className="mt-3">
                            <Banner tone="error">
                                {isApiError(create.error) ? (create.error.detail ?? create.error.title) : 'No se pudo generar el link.'}
                            </Banner>
                        </div>
                    )}
                </div>
            )}

            {links.isPending ? (
                <LoadingState />
            ) : links.isError ? (
                <div className="mt-4">
                    <ErrorState error={links.error} onRetry={() => void links.refetch()} />
                </div>
            ) : (
                links.data.data.length > 0 && (
                    <ul className="mt-5 divide-y divide-slate-200 border-t border-slate-200">
                        {links.data.data.map((link) => (
                            <LinkRow key={link.id} link={link} owner={owner} />
                        ))}
                    </ul>
                )
            )}
        </Section>
    );
}

function NewLink({
    link,
    customerId,
    owner,
    number,
    vehicle,
    onDone,
}: {
    link: CreatedPortalLink;
    customerId: string;
    owner: LinkOwner;
    number: string;
    vehicle: string;
    onDone: () => void;
}) {
    const customer = useCustomer(customerId);
    const [copied, setCopied] = useState<'yes' | 'failed' | null>(null);
    const whatsapp = customer.data?.whatsapp ?? customer.data?.phone ?? null;
    const what = owner.type === 'quote' ? `la cotización ${number} de tu ${vehicle}` : `cómo va tu ${vehicle} (orden ${number})`;
    // Sin nombre: "Hola Dr." o "Hola Taller…" se lee mal; el taller lo puede editar en WhatsApp.
    const message = `Hola, aquí puedes ver ${what}: ${link.url}`;
    // Sin número, WhatsApp pregunta a quién mandarlo.
    const send = `${whatsapp === null ? 'https://wa.me/' : whatsappUrl(whatsapp)}?text=${encodeURIComponent(message)}`;

    function copy() {
        // El portapapeles solo existe con HTTPS (o en localhost).
        if (!window.isSecureContext) {
            setCopied('failed');

            return;
        }

        navigator.clipboard.writeText(link.url).then(
            () => setCopied('yes'),
            () => setCopied('failed'),
        );
    }

    return (
        <div className="mt-4 rounded-lg border border-emerald-200 bg-emerald-50 p-4">
            <p className="font-medium text-emerald-900">Link listo. Mándalo ahora: por seguridad, no se vuelve a mostrar.</p>
            <label htmlFor="portal-link-url" className="sr-only">
                Link para el cliente
            </label>
            <input
                id="portal-link-url"
                readOnly
                value={link.url}
                onFocus={(event) => event.target.select()}
                className="mt-3 w-full rounded-lg border border-emerald-300 bg-white px-3 py-2 font-mono text-sm text-slate-900"
            />
            {copied === 'failed' && <p className="mt-2 text-sm text-red-800">No se pudo copiar: selecciónalo y cópialo a mano.</p>}
            <div className="mt-3 flex flex-col gap-3 sm:flex-row">
                <a href={send} target="_blank" rel="noopener noreferrer" className={buttonClass('primary')}>
                    Enviar por WhatsApp
                </a>
                <Button onClick={copy}>{copied === 'yes' ? 'Copiado' : 'Copiar'}</Button>
                <Button variant="ghost" className="sm:ml-auto" onClick={onDone}>
                    Listo
                </Button>
            </div>
        </div>
    );
}

function LinkRow({ link, owner }: { link: PortalLink; owner: LinkOwner }) {
    const revoke = useRevokeLink();
    const [confirming, setConfirming] = useState(false);
    // La orden lista también los links de su cotización, y al revés.
    const fromOther = owner.type === 'order' ? link.workOrderId === null : link.quoteId === null;

    return (
        <li className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div className="min-w-0">
                <p className="flex flex-wrap items-center gap-2 font-medium text-slate-900">
                    Generado el {formatDateTime(link.createdAt)}
                    <LinkStatus link={link} />
                </p>
                <p className="text-sm text-slate-600">
                    {link.lastUsedAt === null ? 'Aún no lo abre' : `Lo abrió por última vez el ${formatDateTime(link.lastUsedAt)}`}
                    {link.active && link.expiresAt !== null && ` · sirve hasta el ${formatDate(link.expiresAt)}`}
                    {fromOther && (owner.type === 'order' ? ' · de la cotización' : ' · de la orden')}
                </p>
            </div>
            {link.active && (
                <Button variant="ghost" className="text-red-700 hover:bg-red-50" onClick={() => setConfirming(true)}>
                    Revocar
                </Button>
            )}

            <ConfirmDialog
                open={confirming}
                title="¿Revocar este link?"
                confirmLabel="Revocar link"
                pending={revoke.isPending}
                onConfirm={() => revoke.mutate(link, { onSuccess: () => setConfirming(false) })}
                onCancel={() => {
                    setConfirming(false);
                    revoke.reset();
                }}
            >
                <p>El cliente ya no podrá abrirlo. Si lo necesita, genera uno nuevo y mándaselo.</p>
                {revoke.isError && (
                    <div className="mt-3">
                        <Banner tone="error">
                            {isApiError(revoke.error) ? (revoke.error.detail ?? revoke.error.title) : 'No se pudo revocar.'}
                        </Banner>
                    </div>
                )}
            </ConfirmDialog>
        </li>
    );
}

function LinkStatus({ link }: { link: PortalLink }) {
    const [label, tone] = link.active
        ? ['Activo', 'bg-emerald-100 text-emerald-900']
        : link.revokedAt !== null
          ? ['Revocado', 'bg-slate-200 text-slate-800']
          : ['Vencido', 'bg-amber-100 text-amber-900'];

    return <span className={`inline-block rounded-full px-2 py-0.5 text-xs font-medium ${tone}`}>{label}</span>;
}
