<?php

declare(strict_types=1);

use Tests\Support\Ids;
use Workshop\Collaborators\Domain\Collaborator;
use Workshop\Collaborators\Domain\CollaboratorDetails;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\Specialty;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\PhoneNumber;

describe('CollaboratorDetails', function () {
    it('recorta el texto y deja vacío lo opcional', function () {
        $details = new CollaboratorDetails('  Pedro Ramírez ', Specialty::Paint, workshopName: ' ', address: '', notes: '  ');

        expect($details->contactName)->toBe('Pedro Ramírez')
            ->and($details->workshopName)->toBeNull()
            ->and($details->address)->toBeNull()
            ->and($details->notes)->toBeNull();
    });

    it('exige el nombre del maestro y limita las longitudes', function () {
        expect(fn () => CollaboratorDetails::contactName('  '))->toThrow(InvalidValue::class, 'Falta el nombre del maestro.')
            ->and(fn () => CollaboratorDetails::workshopName(str_repeat('a', 151)))->toThrow(InvalidValue::class, 'Máximo 150 caracteres en el nombre del taller.')
            ->and(fn () => CollaboratorDetails::address(str_repeat('a', 256)))->toThrow(InvalidValue::class, 'Máximo 255 caracteres en la dirección.');
    });

    it('acepta links http(s) del mapa y rechaza otros esquemas', function (string $url) {
        expect(CollaboratorDetails::mapsUrl($url))->toBe($url);
    })->with(['https://maps.app.goo.gl/AbC123', 'https://www.google.com/maps/place/19.04,-98.20', 'http://maps.example.test/x']);

    it('rechaza un link del mapa que no es http(s)', function (string $url) {
        expect(fn () => CollaboratorDetails::mapsUrl($url))
            ->toThrow(InvalidValue::class, 'El link del mapa debe empezar con https://, como el que copia Google Maps.');
    })->with(['javascript:alert(1)', 'maps.app.goo.gl/AbC123', 'ftp://example.test/mapa', 'https://']);

    it('valida la especialidad', function () {
        expect(Specialty::fromInput('glass'))->toBe(Specialty::Glass)
            ->and(fn () => Specialty::fromInput(''))->toThrow(InvalidValue::class, 'Falta la especialidad.')
            ->and(fn () => Specialty::fromInput('pintura'))->toThrow(InvalidValue::class, 'Usa bodywork, paint, mechanical, upholstery, glass u other.');
    });

    it('manda WhatsApp al de WhatsApp o, si no hay, al teléfono', function () {
        $phone = PhoneNumber::fromString('222 123 4567');
        $whatsapp = PhoneNumber::fromString('2229876543');

        expect((new CollaboratorDetails('Pedro', Specialty::Paint, phone: $phone))->whatsappContact())->toBe($phone)
            ->and((new CollaboratorDetails('Pedro', Specialty::Paint, phone: $phone, whatsapp: $whatsapp))->whatsappContact())->toBe($whatsapp);
    });
});

describe('Collaborator', function () {
    it('nace activo y se nombra por su taller si tiene', function () {
        $alone = Collaborator::register(CollaboratorId::fromString(Ids::PAINTER), new CollaboratorDetails('Pedro Ramírez', Specialty::Paint));
        $withShop = Collaborator::register(
            CollaboratorId::fromString(Ids::UPHOLSTERER),
            new CollaboratorDetails('Luis Gómez', Specialty::Upholstery, workshopName: 'Tapicería Gómez'),
        );

        expect($alone->isActive())->toBeTrue()
            ->and($alone->displayName())->toBe('Pedro Ramírez')
            ->and($withShop->displayName())->toBe('Tapicería Gómez (Luis Gómez)');

        $alone->deactivate();
        expect($alone->isActive())->toBeFalse();
    });
});
