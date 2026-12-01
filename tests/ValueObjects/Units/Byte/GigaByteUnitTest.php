<?php

declare(strict_types=1);

use IBroStudio\DataObjects\ValueObjects\Units\Byte\GigaByteUnit;

it('can instantiate GigaByteUnit', function () {
    expect(GigaByteUnit::from(10))
        ->toBeInstanceOf(GigaByteUnit::class);
});

it('can return GigaByteUnit with unit', function () {
    expect(
        GigaByteUnit::from(10.00)->withUnit()
    )->toEqual('10GB')
        ->and(
            GigaByteUnit::from(10.58)->withUnit()
        )->toEqual('10.58GB')
        ->and(
            GigaByteUnit::from(10.50)->withUnit()
        )->toEqual('10.5GB');
});

it('can return GigaByteUnit unit', function () {
    expect(GigaByteUnit::unit())->toEqual('GB');
});

it('formats GigaByteUnit independently of LC_NUMERIC', function () {
    $previous = setlocale(LC_NUMERIC, 0);

    if (setlocale(LC_NUMERIC, 'fr_FR.UTF-8', 'fr_FR') === false) {
        $this->markTestSkipped('No French locale available.');
    }

    try {
        expect(GigaByteUnit::from(10)->withUnit())->toBe('10GB')
            ->and(GigaByteUnit::from(10.5)->withUnit())->toBe('10.5GB')
            ->and(GigaByteUnit::from(1.5)->value)->toBe(1.5);
    } finally {
        setlocale(LC_NUMERIC, $previous);
    }
});
