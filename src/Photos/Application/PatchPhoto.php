<?php

declare(strict_types=1);

namespace Workshop\Photos\Application;

use Workshop\Photos\Domain\PhotoId;
use Workshop\Photos\Domain\PhotoKind;
use Workshop\Photos\Domain\PhotoNotFound;
use Workshop\Photos\Domain\PhotoRepository;
use Workshop\Shared\Application\FieldParser;

/**
 * Actualización parcial (JSON Merge Patch): el tipo y si el cliente la ve.
 * El archivo no cambia; una foto equivocada se borra y se sube otra.
 */
final readonly class PatchPhoto
{
    public function __construct(private PhotoRepository $photos) {}

    /** @param  array<string, mixed>  $changes  ya validados como texto (`kind`) y booleano (`visibleToCustomer`) */
    public function handle(PhotoId $id, array $changes): void
    {
        $photo = $this->photos->find($id) ?? throw PhotoNotFound::withId($id);
        $fields = new FieldParser;

        if (array_key_exists('kind', $changes)) {
            $kind = is_string($changes['kind']) ? $changes['kind'] : null;

            $fields->parse('kind', fn () => $photo->changeKind(
                $photo->workOrderId() === null ? PhotoKind::forQuote($kind) : PhotoKind::forOrder($kind),
            ));
        }

        $fields->throwIfInvalid();

        if (array_key_exists('visibleToCustomer', $changes)) {
            $photo->showToCustomer($changes['visibleToCustomer'] === true);
        }

        $this->photos->save($photo);
    }
}
