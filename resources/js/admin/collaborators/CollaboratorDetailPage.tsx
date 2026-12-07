import { useState, type ReactNode } from 'react';
import { useNavigate, useParams } from 'react-router';

import { isApiError } from '@/shared/api/client';
import { formatPhone, plural, whatsappUrl } from '@/shared/format';
import { Button, buttonClass } from '@/shared/ui/Button';
import { ConfirmDialog } from '@/shared/ui/ConfirmDialog';
import { LinkButton } from '@/shared/ui/LinkButton';
import { PageHeader } from '@/shared/ui/PageHeader';
import { Banner, EmptyState, ErrorState, LoadingState } from '@/shared/ui/states';

import { flash, useFlash } from '../flash';
import { Section } from '../quotes/parts';
import { useCollaborator, useCollaboratorAssignments, useDeleteCollaborator, type Collaborator } from './api';
import { AssignmentLinkRow } from './AssignmentLinkRow';
import { collaboratorBackLink, InactiveTag, SPECIALTY_LABELS } from './parts';

export function CollaboratorDetailPage() {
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

    return <CollaboratorDetail collaborator={collaborator.data} />;
}

export function MissingCollaborator() {
    return (
        <>
            <PageHeader title="Colaborador no encontrado" back={collaboratorBackLink()} />
            <EmptyState title="Este colaborador no existe o fue dado de baja." />
        </>
    );
}

function CollaboratorDetail({ collaborator }: { collaborator: Collaborator }) {
    const navigate = useNavigate();
    const message = useFlash();
    const remove = useDeleteCollaborator();
    const [confirming, setConfirming] = useState(false);
    const whatsapp = collaborator.whatsapp ?? collaborator.phone;
    const hasContact = [collaborator.phone, collaborator.whatsapp, collaborator.address, collaborator.mapsUrl].some(
        (value) => value !== null,
    );

    function confirmDelete() {
        remove.mutate(collaborator.id, {
            onSuccess: () =>
                void navigate('/colaboradores', {
                    replace: true,
                    state: flash(`${collaborator.contactName} fue dado de baja.`),
                }),
        });
    }

    return (
        <>
            <PageHeader
                title={collaborator.contactName}
                subtitle={
                    <span className="flex flex-wrap items-center gap-2">
                        {[collaborator.workshopName, SPECIALTY_LABELS[collaborator.specialty]].filter(Boolean).join(' · ')}
                        {!collaborator.active && <InactiveTag />}
                    </span>
                }
                back={collaboratorBackLink()}
                actions={
                    <LinkButton to={`/colaboradores/${collaborator.id}/editar`} variant="primary">
                        Editar
                    </LinkButton>
                }
            />

            <div className="space-y-6">
                {message !== null && <Banner>{message}</Banner>}

                {!collaborator.active && (
                    <p className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-amber-900">
                        No aparece al mandar trabajos. Para volver a mandarle, márcalo como «Recibe trabajos» en Editar.
                    </p>
                )}

                <Section title="Contacto">
                    {hasContact ? (
                        <>
                            <dl className="grid gap-4 sm:grid-cols-2">
                                <Item label="Teléfono">{collaborator.phone && formatPhone(collaborator.phone)}</Item>
                                <Item label="WhatsApp">{collaborator.whatsapp && formatPhone(collaborator.whatsapp)}</Item>
                                <Item label="Dirección" wide>
                                    {collaborator.address}
                                </Item>
                            </dl>
                            <div className="mt-4 flex flex-wrap gap-2">
                                {collaborator.phone !== null && (
                                    <a href={`tel:+52${collaborator.phone}`} className={buttonClass('secondary')}>
                                        Llamar
                                    </a>
                                )}
                                {whatsapp !== null && (
                                    <a
                                        href={whatsappUrl(whatsapp)}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className={buttonClass('secondary')}
                                    >
                                        WhatsApp
                                    </a>
                                )}
                                {collaborator.mapsUrl !== null && (
                                    <a
                                        href={collaborator.mapsUrl}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className={buttonClass('secondary')}
                                    >
                                        Cómo llegar
                                    </a>
                                )}
                            </div>
                        </>
                    ) : (
                        <p className="text-slate-600">Sin datos de contacto.</p>
                    )}
                </Section>

                <CollaboratorAssignments collaborator={collaborator} />

                {collaborator.notes !== null && (
                    <Section title="Notas">
                        <p className="whitespace-pre-line text-slate-800">{collaborator.notes}</p>
                    </Section>
                )}

                <div className="border-t border-slate-200 pt-6">
                    {collaborator.openAssignments > 0 ? (
                        <p className="text-slate-600">
                            Para darlo de baja, primero termina o cancela sus trabajos abiertos. Si solo ya no le mandarás
                            trabajo, desmarca «Recibe trabajos» en Editar.
                        </p>
                    ) : (
                        <Button
                            variant="ghost"
                            className="text-red-700 hover:bg-red-50"
                            onClick={() => setConfirming(true)}
                        >
                            Dar de baja al colaborador
                        </Button>
                    )}
                </div>
            </div>

            <ConfirmDialog
                open={confirming}
                title={`¿Dar de baja a ${collaborator.contactName}?`}
                confirmLabel="Dar de baja"
                pending={remove.isPending}
                onConfirm={confirmDelete}
                onCancel={() => {
                    setConfirming(false);
                    remove.reset();
                }}
            >
                <p>
                    Deja de aparecer en la lista; los trabajos que ya se le mandaron lo siguen nombrando. Si solo ya no le
                    mandarás trabajo, mejor desmarca «Recibe trabajos» en Editar.
                </p>
                {remove.isError && (
                    <div className="mt-3">
                        <Banner tone="error">
                            {isApiError(remove.error) ? (remove.error.detail ?? remove.error.title) : 'No se pudo dar de baja.'}
                        </Banner>
                    </div>
                )}
            </ConfirmDialog>
        </>
    );
}

/** Lo que se le ha mandado, lo más reciente primero: lo abierto queda arriba casi siempre. */
function CollaboratorAssignments({ collaborator }: { collaborator: Collaborator }) {
    const assignments = useCollaboratorAssignments(collaborator.id);
    const list = assignments.data?.pages.flatMap((page) => page.data) ?? [];
    const total = assignments.data?.pages[0]?.meta.total ?? 0;

    return (
        <Section title={assignments.isSuccess ? `Trabajos (${total})` : 'Trabajos'}>
            {collaborator.openAssignments > 0 && (
                <p className="-mt-1 mb-3 text-slate-700">
                    {plural(collaborator.openAssignments, 'abierto', 'abiertos')} ahora.
                </p>
            )}
            {assignments.isPending ? (
                <LoadingState />
            ) : assignments.isError ? (
                <ErrorState error={assignments.error} onRetry={() => void assignments.refetch()} />
            ) : list.length === 0 ? (
                <p className="text-slate-600">Aún no se le ha mandado trabajo. Se manda desde cada orden.</p>
            ) : (
                <>
                    <ul className="-mx-5 divide-y divide-slate-200 border-y border-slate-200">
                        {list.map((assignment) => (
                            <li key={assignment.id}>
                                <AssignmentLinkRow assignment={assignment} showCollaborator={false} />
                            </li>
                        ))}
                    </ul>
                    {assignments.hasNextPage && (
                        <Button
                            className="mt-4 w-full"
                            onClick={() => void assignments.fetchNextPage()}
                            disabled={assignments.isFetchingNextPage}
                        >
                            {assignments.isFetchingNextPage ? 'Cargando…' : 'Ver más'}
                        </Button>
                    )}
                </>
            )}
        </Section>
    );
}

function Item({ label, wide = false, children }: { label: string; wide?: boolean; children: ReactNode }) {
    return (
        <div className={wide ? 'sm:col-span-2' : undefined}>
            <dt className="text-sm text-slate-500">{label}</dt>
            <dd className="mt-0.5 text-slate-900">{children === null || children === '' ? '—' : children}</dd>
        </div>
    );
}
