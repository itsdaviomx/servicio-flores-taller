<?php

declare(strict_types=1);

use Tests\Support\Ids;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Photos\Domain\Photo;
use Workshop\Photos\Domain\PhotoFile;
use Workshop\Photos\Domain\PhotoId;
use Workshop\Photos\Domain\PhotoKind;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\WorkOrders\Domain\WorkOrderId;

function photoFile(): PhotoFile
{
    return new PhotoFile('photos/a.jpg', 'photos/a-thumb.jpg', 2048, 1536, 400_000);
}

function orderPhoto(PhotoKind $kind = PhotoKind::Intake): Photo
{
    return Photo::ofOrder(
        PhotoId::fromString(Ids::PHOTO),
        VehicleId::fromString(Ids::VERSA),
        WorkOrderId::fromString(Ids::ORDER),
        $kind,
        photoFile(),
        false,
        new DateTimeImmutable('2026-12-05T10:00:00-06:00'),
    );
}

function quotePhoto(): Photo
{
    return Photo::ofQuote(
        PhotoId::fromString(Ids::OTHER_PHOTO),
        VehicleId::fromString(Ids::VERSA),
        QuoteId::fromString(Ids::QUOTE),
        photoFile(),
        false,
        new DateTimeImmutable('2026-12-05T10:00:00-06:00'),
    );
}

describe('PhotoKind', function () {
    it('en una orden es recepción, avance o entrega', function () {
        expect(PhotoKind::forOrder(' progress '))->toBe(PhotoKind::Progress)
            ->and(fn () => PhotoKind::forOrder(null))->toThrow(InvalidValue::class, 'Falta el tipo de foto.')
            ->and(fn () => PhotoKind::forOrder('quote'))->toThrow(InvalidValue::class, 'En una orden usa intake')
            ->and(fn () => PhotoKind::forOrder('selfie'))->toThrow(InvalidValue::class, 'En una orden usa intake');
    });

    it('en una cotización siempre es quote', function () {
        expect(PhotoKind::forQuote(null))->toBe(PhotoKind::Quote)
            ->and(PhotoKind::forQuote('quote'))->toBe(PhotoKind::Quote)
            ->and(fn () => PhotoKind::forQuote('delivery'))->toThrow(InvalidValue::class, 'Las fotos de una cotización son de tipo quote.');
    });
});

describe('Photo', function () {
    it('nace oculta para el cliente si así se pide, y se puede mostrar', function () {
        $photo = orderPhoto();
        expect($photo->isVisibleToCustomer())->toBeFalse();

        $photo->showToCustomer(true);
        expect($photo->isVisibleToCustomer())->toBeTrue();
    });

    it('una foto de orden no puede ser de cotización, ni al crearla ni al cambiarla', function () {
        expect(fn () => orderPhoto(PhotoKind::Quote))->toThrow(InvalidValue::class);

        $photo = orderPhoto();
        $photo->changeKind(PhotoKind::Delivery);
        expect($photo->kind())->toBe(PhotoKind::Delivery)
            ->and(fn () => $photo->changeKind(PhotoKind::Quote))->toThrow(InvalidValue::class);
    });

    it('una foto de cotización no cambia de tipo', function () {
        $photo = quotePhoto();

        expect($photo->kind())->toBe(PhotoKind::Quote)
            ->and($photo->workOrderId())->toBeNull()
            ->and(fn () => $photo->changeKind(PhotoKind::Intake))->toThrow(InvalidValue::class);
    });
});

describe('Photo::parseTakenAt', function () {
    $now = new DateTimeImmutable('2026-12-05T10:30:00-06:00');

    it('acepta ISO-8601 con zona, con o sin fracción; sin valor es ahora', function () use ($now) {
        expect(Photo::parseTakenAt(null, $now))->toBe($now)
            ->and(Photo::parseTakenAt('  ', $now))->toBe($now)
            ->and(Photo::parseTakenAt('2026-12-05T09:00:00-06:00', $now)->format(DATE_ATOM))->toBe('2026-12-05T09:00:00-06:00')
            ->and(Photo::parseTakenAt('2026-12-05T15:00:00Z', $now)->format(DATE_ATOM))->toBe('2026-12-05T15:00:00+00:00')
            ->and(Photo::parseTakenAt('2026-12-05T15:00:00.123Z', $now)->format(DATE_ATOM))->toBe('2026-12-05T15:00:00+00:00');
    });

    it('rechaza fechas sin zona, mal escritas o en el futuro (con una hora de margen)', function (string $value, string $message) use ($now) {
        expect(fn () => Photo::parseTakenAt($value, $now))->toThrow(InvalidValue::class, $message);
    })->with([
        'sin zona' => ['2026-12-05T10:00:00', 'Usa fecha y hora ISO-8601'],
        'solo fecha' => ['2026-12-05', 'Usa fecha y hora ISO-8601'],
        'mes 13' => ['2026-13-05T10:00:00-06:00', 'Usa fecha y hora ISO-8601'],
        'texto' => ['ayer', 'Usa fecha y hora ISO-8601'],
        'en el futuro' => ['2026-12-05T11:31:00-06:00', 'No puede ser en el futuro.'],
    ]);

    it('admite un reloj adelantado hasta una hora', function () use ($now) {
        expect(Photo::parseTakenAt('2026-12-05T11:30:00-06:00', $now)->format(DATE_ATOM))->toBe('2026-12-05T11:30:00-06:00');
    });
});
