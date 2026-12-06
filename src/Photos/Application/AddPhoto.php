<?php

declare(strict_types=1);

namespace Workshop\Photos\Application;

use Throwable;
use Workshop\Photos\Domain\Photo;
use Workshop\Photos\Domain\PhotoId;
use Workshop\Photos\Domain\PhotoKind;
use Workshop\Photos\Domain\PhotoRepository;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\IdGenerator;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;

/**
 * Sube una foto a una orden o a una cotización. Una orden cerrada también
 * recibe fotos: las de entrega se toman al entregar. El archivo se guarda
 * antes que los datos; si los datos fallan, se borra.
 */
final readonly class AddPhoto
{
    public function __construct(
        private PhotoOwners $owners,
        private PhotoProcessor $processor,
        private PhotoFiles $files,
        private PhotoRepository $photos,
        private IdGenerator $ids,
        private Clock $clock,
    ) {}

    public function toOrder(WorkOrderId $orderId, PhotoInput $input): PhotoId
    {
        $owner = $this->owners->order($orderId) ?? throw WorkOrderNotFound::withId($orderId);

        return $this->add($owner, $input);
    }

    public function toQuote(QuoteId $quoteId, PhotoInput $input): PhotoId
    {
        $owner = $this->owners->quote($quoteId) ?? throw QuoteNotFound::withId($quoteId);

        return $this->add($owner, $input);
    }

    private function add(PhotoOwner $owner, PhotoInput $input): PhotoId
    {
        $fields = new FieldParser;
        $kind = $fields->parse('kind', fn (): PhotoKind => $owner->kindFrom($input->kind));
        $takenAt = $fields->parse('takenAt', fn () => Photo::parseTakenAt($input->takenAt, $this->clock->now()));
        $processed = $fields->parse('file', fn (): ProcessedPhoto => $this->processor->process($input->filePath));

        $fields->throwIfInvalid();
        assert($kind !== null && $takenAt !== null && $processed !== null);

        $id = PhotoId::fromString($this->ids->next());
        $file = $this->files->store($id, $owner->vehicleId, $processed);

        $photo = $owner->newPhoto($id, $kind, $file, $input->visibleToCustomer, $takenAt);

        try {
            $this->photos->save($photo);
        } catch (Throwable $error) {
            $this->files->delete($file);

            throw $error;
        }

        return $id;
    }
}
