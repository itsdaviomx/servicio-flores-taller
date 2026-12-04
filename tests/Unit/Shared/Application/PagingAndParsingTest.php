<?php

declare(strict_types=1);

use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Domain\InvalidValue;

describe('FieldParser', function () {
    it('reúne los errores de todos los campos antes de fallar', function () {
        $fields = new FieldParser;

        $ok = $fields->parse('name', fn (): string => 'Juan');
        $phone = $fields->parse('phone', fn () => throw InvalidValue::because('Teléfono inválido.'));
        $fields->parse('email', fn () => throw InvalidValue::because('Correo inválido.'));

        expect($ok)->toBe('Juan')
            ->and($phone)->toBeNull();

        try {
            $fields->throwIfInvalid();
            $this->fail('Debió lanzar InvalidInput.');
        } catch (InvalidInput $error) {
            expect($error->errors())->toBe([
                'phone' => ['Teléfono inválido.'],
                'email' => ['Correo inválido.'],
            ]);
        }
    });

    it('no falla si todo es válido', function () {
        $fields = new FieldParser;
        $fields->parse('name', fn (): string => 'Juan');

        $fields->throwIfInvalid();

        expect(true)->toBeTrue();
    });

    it('no oculta errores que no son de validación', function () {
        (new FieldParser)->parse('name', fn () => throw new LogicException('bug'));
    })->throws(LogicException::class, 'bug');
});

describe('PageRequest y Page', function () {
    it('calcula el desplazamiento de la página', function () {
        expect((new PageRequest(3, 20))->offset())->toBe(40);
    });

    it('rechaza páginas y tamaños fuera de rango', function (int $page, int $perPage) {
        new PageRequest($page, $perPage);
    })->throws(InvalidValue::class)->with([
        [0, 20],
        [1, 0],
        [1, 101],
    ]);

    it('calcula la última página (al menos 1, aunque no haya resultados)', function (int $total, int $expected) {
        expect((new Page([], $total, new PageRequest(1, 20)))->lastPage())->toBe($expected);
    })->with([
        [0, 1],
        [20, 1],
        [21, 2],
        [41, 3],
    ]);
});
