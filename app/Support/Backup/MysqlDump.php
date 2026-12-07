<?php

declare(strict_types=1);

namespace App\Support\Backup;

use Closure;
use Generator;
use Illuminate\Database\Connection;
use PDO;
use RuntimeException;

/**
 * Volcado de MySQL en PHP: el hosting no tiene SSH y no se puede contar
 * con `mysqldump`. Escribe un .sql.gz que se restaura con `mysql` o con
 * phpMyAdmin: por tabla, DROP + CREATE y los datos en INSERT de varias
 * filas.
 *
 * Lee todo en una misma foto de la base (transacción con snapshot) y en
 * UTC, para que los TIMESTAMP vuelvan exactamente iguales. De cada tabla
 * guarda filas y huella (sha256 de sus filas como SQL, en orden de llave
 * primaria): `fingerprint()` la recalcula sobre una base restaurada.
 */
final readonly class MysqlDump
{
    private const ROWS_PER_INSERT = 200;

    public function __construct(private Connection $connection) {}

    /**
     * @param  list<string>  $structureOnly  tablas sin datos
     * @return array<string, array{rows: int, sha256: string}|null> null: solo la estructura
     */
    public function write(string $path, array $structureOnly): array
    {
        $file = gzopen($path, 'wb6');

        if ($file === false) {
            throw new RuntimeException("No se pudo crear {$path}.");
        }

        try {
            return $this->inSnapshot(function (PDO $pdo) use ($file, $structureOnly): array {
                $this->put($file, implode("\n", [
                    '-- Respaldo del taller: '.gmdate('Y-m-d H:i:s').' UTC',
                    'SET NAMES utf8mb4;',
                    "SET time_zone = '+00:00';",
                    "SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';",
                    'SET FOREIGN_KEY_CHECKS = 0;',
                    'SET UNIQUE_CHECKS = 0;',
                    '',
                    '',
                ]));

                $tables = [];

                foreach ($this->tables() as $table) {
                    $create = (array) $this->connection->selectOne("SHOW CREATE TABLE `{$table}`", [], false);
                    $this->put($file, "DROP TABLE IF EXISTS `{$table}`;\n".self::text($create['Create Table'] ?? '').";\n\n");
                    $tables[$table] = in_array($table, $structureOnly, true) ? null : $this->dumpRows($file, $pdo, $table);
                }

                $this->put($file, "SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n");

                return $tables;
            });
        } finally {
            gzclose($file);
        }
    }

    /**
     * Filas y huella de cada tabla, igual que en `write()`.
     *
     * @return array<string, array{rows: int, sha256: string}>
     */
    public function fingerprint(): array
    {
        return $this->inSnapshot(function (PDO $pdo): array {
            $tables = [];

            foreach ($this->tables() as $table) {
                $hash = hash_init('sha256');
                $rows = 0;

                foreach ($this->rows($pdo, $table) as $row) {
                    hash_update($hash, $row."\n");
                    $rows++;
                }

                $tables[$table] = ['rows' => $rows, 'sha256' => hash_final($hash)];
            }

            return $tables;
        });
    }

    /**
     * El valor como literal de SQL. Binarios en hexadecimal para que no
     * pasen por el juego de caracteres; flotantes con todos sus dígitos.
     */
    public static function literal(mixed $value, bool $binary, PDO $pdo): string
    {
        return match (true) {
            $value === null => 'NULL',
            $binary => $value === '' ? "''" : '0x'.bin2hex(self::text($value)),
            is_int($value) => (string) $value,
            is_float($value) => var_export($value, true),
            is_bool($value) => $value ? '1' : '0',
            default => $pdo->quote(self::text($value)),
        };
    }

    /**
     * @template T
     *
     * @param  Closure(PDO): T  $read
     * @return T
     */
    private function inSnapshot(Closure $read): mixed
    {
        $pdo = $this->connection->getPdo();
        $zone = $this->connection->scalar('select @@session.time_zone', [], false);
        $previousZone = is_string($zone) ? $zone : 'SYSTEM';
        $pdo->exec("SET time_zone = '+00:00'");
        // En el cron no hay transacción abierta; en las pruebas sí, y se lee en ella.
        $ownTransaction = $this->connection->transactionLevel() === 0;

        if ($ownTransaction) {
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        }

        try {
            return $read($pdo);
        } finally {
            if ($ownTransaction) {
                $pdo->exec('COMMIT');
            }

            $pdo->exec('SET time_zone = '.$pdo->quote($previousZone));
        }
    }

    /** @return list<string> */
    private function tables(): array
    {
        $tables = [];

        foreach ($this->connection->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'", [], false) as $row) {
            $name = array_values((array) $row)[0] ?? null;

            if (is_string($name)) {
                $tables[] = $name;
            }
        }

        sort($tables);

        return $tables;
    }

    /**
     * @param  resource  $file
     * @return array{rows: int, sha256: string}
     */
    private function dumpRows($file, PDO $pdo, string $table): array
    {
        $names = implode(', ', array_map(fn (string $name): string => "`{$name}`", array_keys($this->columns($table))));
        $hash = hash_init('sha256');
        $rows = 0;
        $batch = [];

        foreach ($this->rows($pdo, $table) as $row) {
            hash_update($hash, $row."\n");
            $batch[] = $row;
            $rows++;

            if (count($batch) === self::ROWS_PER_INSERT) {
                $this->put($file, "INSERT INTO `{$table}` ({$names}) VALUES\n".implode(",\n", $batch).";\n");
                $batch = [];
            }
        }

        if ($batch !== []) {
            $this->put($file, "INSERT INTO `{$table}` ({$names}) VALUES\n".implode(",\n", $batch).";\n");
        }

        $this->put($file, "\n");

        return ['rows' => $rows, 'sha256' => hash_final($hash)];
    }

    /**
     * Cada fila como `(v1, v2, …)`, en orden de llave primaria.
     *
     * @return Generator<int, string>
     */
    private function rows(PDO $pdo, string $table): Generator
    {
        $columns = $this->columns($table);
        $names = implode(', ', array_map(fn (string $name): string => "`{$name}`", array_keys($columns)));
        $keys = [];

        foreach ($this->connection->select("SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'", [], false) as $key) {
            $keys[] = '`'.self::text(((array) $key)['Column_name'] ?? '').'`';
        }

        $order = $keys === [] ? '' : ' ORDER BY '.implode(', ', $keys);

        // Con la conexión de escritura: la de la transacción y la zona UTC.
        foreach ($this->connection->cursor("SELECT {$names} FROM `{$table}`{$order}", [], false) as $row) {
            $row = (array) $row;
            $values = [];

            foreach ($columns as $name => $binary) {
                $values[] = self::literal($row[$name] ?? null, $binary, $pdo);
            }

            yield '('.implode(', ', $values).')';
        }
    }

    /**
     * Las columnas que se insertan (las generadas las calcula MySQL) y si
     * son binarias.
     *
     * @return array<string, bool>
     */
    private function columns(string $table): array
    {
        $columns = [];

        foreach ($this->connection->select("SHOW COLUMNS FROM `{$table}`", [], false) as $column) {
            $column = (array) $column;

            if (! str_contains(strtolower(self::text($column['Extra'] ?? '')), 'generated')) {
                $columns[self::text($column['Field'] ?? '')] = (bool) preg_match('/binary|blob/i', self::text($column['Type'] ?? ''));
            }
        }

        return $columns;
    }

    /** @param  resource  $file */
    private function put($file, string $text): void
    {
        if (gzwrite($file, $text) === false) {
            throw new RuntimeException('No se pudo escribir el respaldo.');
        }
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
