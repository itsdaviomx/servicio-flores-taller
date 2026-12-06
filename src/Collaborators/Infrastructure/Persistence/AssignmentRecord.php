<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Persistence;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Fila de `assignments`. Solo persistencia: las reglas viven en el dominio.
 *
 * @property string $id
 * @property string $work_order_id
 * @property string $collaborator_id
 * @property string $scope
 * @property string $vehicle_location
 * @property string $status
 * @property string $sent_on
 * @property string|null $expected_back_on
 * @property string|null $finished_on
 * @property string|null $agreed_cost
 * @property string|null $notes
 * @property Carbon|null $cancelled_at
 * @property string|null $cancellation_reason
 * @property int $version
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * Columnas de los JOIN de EloquentAssignmentQueries:
 * @property-read string|null $work_order_number
 * @property-read string|null $work_order_status
 * @property-read string|null $customer_name
 * @property-read string|null $vehicle_make
 * @property-read string|null $vehicle_model
 * @property-read int|null $vehicle_year
 * @property-read string|null $vehicle_plate
 * @property-read string|null $collaborator_contact_name
 * @property-read string|null $collaborator_workshop_name
 * @property-read string|null $collaborator_specialty
 * @property-read string|null $collaborator_phone
 * @property-read string|null $collaborator_whatsapp
 */
#[Table('assignments', keyType: 'string', incrementing: false)]
final class AssignmentRecord extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'agreed_cost' => 'decimal:2',
            'cancelled_at' => 'datetime',
            'version' => 'integer',
            'vehicle_year' => 'integer',
        ];
    }
}
