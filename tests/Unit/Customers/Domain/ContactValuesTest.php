<?php

declare(strict_types=1);

use Workshop\Customers\Domain\EmailAddress;
use Workshop\Customers\Domain\PhoneNumber;
use Workshop\Customers\Domain\TaxId;
use Workshop\Customers\Domain\TaxProfile;
use Workshop\Shared\Domain\InvalidValue;

describe('PhoneNumber', function () {
    it('guarda solo los 10 dígitos, como sea que se escriban', function (string $input) {
        expect(PhoneNumber::fromString($input)->toString())->toBe('2221234567');
    })->with([
        '2221234567',
        '222 123 4567',
        '(222) 123-4567',
        '222.123.4567',
        '+52 222 123 4567',
        '522221234567',
    ]);

    it('rechaza lo que no es un teléfono de 10 dígitos', function (string $input) {
        PhoneNumber::fromString($input);
    })->throws(InvalidValue::class, 'El teléfono debe tener 10 dígitos.')->with([
        '123 4567',
        '22212345670',
        '+1 222 123 4567',
        'teléfono',
        '',
    ]);

    it('arma el formato internacional que pide WhatsApp', function () {
        expect(PhoneNumber::fromString('222 123 4567')->international())->toBe('522221234567');
    });

    it('trata el texto vacío como ausente', function (?string $input) {
        expect(PhoneNumber::fromNullable($input))->toBeNull();
    })->with([null, '', '   ']);
});

describe('EmailAddress', function () {
    it('normaliza a minúsculas y sin espacios', function () {
        expect(EmailAddress::fromString('  Juan.Perez@Example.COM ')->toString())->toBe('juan.perez@example.com');
    });

    it('rechaza correos inválidos o demasiado largos', function (string $input) {
        EmailAddress::fromString($input);
    })->throws(InvalidValue::class, 'El correo no es válido.')->with([
        'juan@',
        'juan.example.com',
        'juan perez@example.com',
        str_repeat('a', 140).'@example.com',
    ]);
});

describe('TaxId (RFC)', function () {
    it('acepta persona física (13) y moral (12), en mayúsculas', function (string $input, string $expected, bool $company) {
        $taxId = TaxId::fromString($input);

        expect($taxId->toString())->toBe($expected)
            ->and($taxId->isCompany())->toBe($company);
    })->with([
        'persona física' => ['GODE561231GR8', 'GODE561231GR8', false],
        'persona moral' => ['ABC010101AB1', 'ABC010101AB1', true],
        'minúsculas y guiones' => [' gode-561231-gr8 ', 'GODE561231GR8', false],
        'con Ñ' => ['ñaño800101ab1', 'ÑAÑO800101AB1', false],
    ]);

    it('rechaza RFC con formato inválido', function (string $input) {
        TaxId::fromString($input);
    })->throws(InvalidValue::class)->with([
        'GODE561231',
        'G0DE561231GR8',
        'GODE5612311GR8',
        'XAXX-01-01',
    ]);
});

describe('TaxProfile', function () {
    it('normaliza las claves del SAT', function () {
        $profile = new TaxProfile(
            legalName: '  Juan Pérez  ',
            taxRegime: ' 612 ',
            taxZip: '72580',
            cfdiUse: 'g03',
        );

        expect($profile->legalName)->toBe('Juan Pérez')
            ->and($profile->taxRegime)->toBe('612')
            ->and($profile->taxZip)->toBe('72580')
            ->and($profile->cfdiUse)->toBe('G03');
    });

    it('trata los textos vacíos como ausentes', function () {
        $profile = new TaxProfile(legalName: ' ', taxRegime: '', taxZip: '', cfdiUse: '');

        expect($profile)->toEqual(TaxProfile::empty());
    });

    it('rechaza claves con formato inválido', function (array $fields, string $message) {
        expect(fn () => new TaxProfile(...$fields))->toThrow(InvalidValue::class, $message);
    })->with([
        'régimen de 2 dígitos' => [['taxRegime' => '61'], 'régimen'],
        'código postal corto' => [['taxZip' => '7258'], 'postal'],
        'uso de CFDI inválido' => [['cfdiUse' => 'G3'], 'CFDI'],
    ]);
});
