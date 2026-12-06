<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Persistence;

use Database\Factories\CollaboratorRecordFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Fila de `collaborators`. Solo persistencia: las reglas viven en el dominio.
 *
 * @property string $id
 * @property string $contact_name
 * @property string|null $workshop_name
 * @property string $specialty
 * @property string|null $phone
 * @property string|null $whatsapp
 * @property string|null $address
 * @property string|null $maps_url
 * @property string|null $notes
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 *
 * Columna de la subconsulta de EloquentCollaboratorQueries:
 * @property-read int|null $open_assignments
 */
#[Table('collaborators', keyType: 'string', incrementing: false)]
final class CollaboratorRecord extends Model
{
    /** @use HasFactory<CollaboratorRecordFactory> */
    use HasFactory;

    use SoftDeletes;

    protected static function newFactory(): CollaboratorRecordFactory
    {
        return CollaboratorRecordFactory::new();
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'open_assignments' => 'integer',
        ];
    }
}
