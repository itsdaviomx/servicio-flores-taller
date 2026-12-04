<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Text;

/**
 * Datos fiscales del cliente, para la contadora. Todos son opcionales: la
 * mayoría de los clientes no pide factura y los datos se completan cuando
 * hacen falta.
 */
final readonly class TaxProfile
{
    public ?string $legalName;

    public ?string $taxRegime;

    public ?string $taxZip;

    public ?string $cfdiUse;

    public function __construct(
        public ?TaxId $taxId = null,
        ?string $legalName = null,
        ?string $taxRegime = null,
        ?string $taxZip = null,
        ?string $cfdiUse = null,
    ) {
        $this->legalName = self::legalName($legalName);
        $this->taxRegime = self::taxRegime($taxRegime);
        $this->taxZip = self::taxZip($taxZip);
        $this->cfdiUse = self::cfdiUse($cfdiUse);
    }

    public static function empty(): self
    {
        return new self;
    }

    /** Razón social o nombre como aparece en la constancia fiscal. */
    public static function legalName(?string $value): ?string
    {
        return Text::optional($value, 200, 'la razón social');
    }

    /** Clave de régimen fiscal del SAT: 3 dígitos (ej. 612, 626). */
    public static function taxRegime(?string $value): ?string
    {
        return self::code($value, '/^\d{3}$/', 'El régimen fiscal es una clave de 3 dígitos, como 612.');
    }

    /** Código postal del domicilio fiscal: 5 dígitos. */
    public static function taxZip(?string $value): ?string
    {
        return self::code($value, '/^\d{5}$/', 'El código postal fiscal tiene 5 dígitos.');
    }

    /** Clave de uso del CFDI (ej. G03, S01, CP01). */
    public static function cfdiUse(?string $value): ?string
    {
        return self::code(
            $value === null ? null : mb_strtoupper($value),
            '/^[A-Z]{1,2}\d{2}$/',
            'El uso de CFDI es una clave como G03 o S01.',
        );
    }

    private static function code(?string $value, string $pattern, string $message): ?string
    {
        $value = $value === null ? null : trim($value);

        if ($value === null || $value === '') {
            return null;
        }

        if (preg_match($pattern, $value) !== 1) {
            throw InvalidValue::because($message);
        }

        return $value;
    }
}
