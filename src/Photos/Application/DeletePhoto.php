<?php

declare(strict_types=1);

namespace Workshop\Photos\Application;

use Workshop\Photos\Domain\PhotoId;
use Workshop\Photos\Domain\PhotoNotFound;
use Workshop\Photos\Domain\PhotoRepository;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\TransactionRunner;

/** Borra la foto: sus datos y sus archivos. No se puede deshacer. */
final readonly class DeletePhoto
{
    public function __construct(
        private PhotoRepository $photos,
        private PhotoFiles $files,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    public function handle(PhotoId $id): void
    {
        $photo = $this->photos->find($id) ?? throw PhotoNotFound::withId($id);

        $this->transaction->run(function () use ($id, $photo): void {
            $this->photos->delete($id);
            $this->audit->record(new AuditEntry(
                AuditEntity::Photo,
                $id->toString(),
                AuditAction::Deleted,
                AuditChange::final(['kind' => $photo->kind()->value]),
                workOrderId: $photo->workOrderId()?->toString(),
                quoteId: $photo->quoteId()?->toString(),
            ));
        });

        // El archivo, ya fuera de la transacción: si falla, queda huérfano pero nadie lo ve.
        $this->files->delete($photo->file());
    }
}
