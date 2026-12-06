<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Http\V1;

use Workshop\Collaborators\Application\Queries\AssignmentView;
use Workshop\Collaborators\Application\Queries\CollaboratorView;
use Workshop\Shared\Infrastructure\Http\ApiJson;

/** Contrato JSON de salida del módulo (camelCase; dinero como texto). */
final class CollaboratorsJson
{
    /** @return array<string, mixed> */
    public static function collaborator(CollaboratorView $collaborator): array
    {
        return [
            'id' => $collaborator->id,
            'contactName' => $collaborator->contactName,
            'workshopName' => $collaborator->workshopName,
            'specialty' => $collaborator->specialty,
            'phone' => $collaborator->phone,
            'whatsapp' => $collaborator->whatsapp,
            'address' => $collaborator->address,
            'mapsUrl' => $collaborator->mapsUrl,
            'notes' => $collaborator->notes,
            'active' => $collaborator->active,
            'openAssignments' => $collaborator->openAssignments,
            'createdAt' => ApiJson::dateTime($collaborator->createdAt),
            'updatedAt' => ApiJson::dateTime($collaborator->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function assignment(AssignmentView $assignment): array
    {
        return [
            'id' => $assignment->id,
            'workOrder' => [
                'id' => $assignment->workOrderId,
                'number' => $assignment->workOrderNumber,
                'status' => $assignment->workOrderStatus,
            ],
            'customerName' => $assignment->customerName,
            'vehicle' => [
                'make' => $assignment->vehicleMake,
                'model' => $assignment->vehicleModel,
                'year' => $assignment->vehicleYear,
                'plate' => $assignment->vehiclePlate,
            ],
            'collaborator' => [
                'id' => $assignment->collaboratorId,
                'contactName' => $assignment->collaboratorContactName,
                'workshopName' => $assignment->collaboratorWorkshopName,
                'specialty' => $assignment->collaboratorSpecialty,
                'phone' => $assignment->collaboratorPhone,
                'whatsapp' => $assignment->collaboratorWhatsapp,
            ],
            'scope' => $assignment->scope,
            'vehicleLocation' => $assignment->vehicleLocation,
            'status' => $assignment->status,
            'sentOn' => $assignment->sentOn,
            'expectedBackOn' => $assignment->expectedBackOn,
            'finishedOn' => $assignment->finishedOn,
            'agreedCost' => $assignment->agreedCost,
            'notes' => $assignment->notes,
            'cancelledAt' => $assignment->cancelledAt === null ? null : ApiJson::dateTime($assignment->cancelledAt),
            'cancellationReason' => $assignment->cancellationReason,
            'version' => $assignment->version,
            'createdAt' => ApiJson::dateTime($assignment->createdAt),
            'updatedAt' => ApiJson::dateTime($assignment->updatedAt),
        ];
    }
}
