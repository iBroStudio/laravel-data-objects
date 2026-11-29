<?php

declare(strict_types=1);

use IBroStudio\DataObjects\Enums\CountryEnum;

it('can return CountriesEnum from name', function () {
    expect(
        CountryEnum::fromName('FR')
    )->toBe(CountryEnum::FR);
});

it('can return CountriesEnum from lower case name', function () {
    expect(
        CountryEnum::fromName('fr')
    )->toBe(CountryEnum::FR);
});

it('names countries in the french locale', function () {
    app()->setLocale('fr');

    expect(CountryEnum::BE->getLabel())->toBe('Belgique')
        ->and(CountryEnum::CH->getLabel())->toBe('Suisse')
        ->and(CountryEnum::GB->getLabel())->toBe('Royaume-Uni');
});

it('names countries in the english locale', function () {
    app()->setLocale('en');

    expect(CountryEnum::BE->getLabel())->toBe('Belgium');
});

it('gives every country a french label distinct from its code', function () {
    app()->setLocale('fr');

    foreach (CountryEnum::cases() as $country) {
        expect($country->getLabel())->not->toBeEmpty()->not->toBe($country->value);
    }
});
