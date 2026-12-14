<?php

use App\Services\FoodCost\IncompatibleUnits;
use App\Services\FoodCost\UnitConverter;

test('mass and volume units convert to each other', function (string $quantity, string $from, string $to, string $expected) {
    $converted = (new UnitConverter)->convert($quantity, $from, $to);

    expect($converted->isEqualTo($expected))->toBeTrue();
})->with([
    'g to kg' => ['250', 'g', 'kg', '0.25'],
    'kg to g' => ['1.5', 'kg', 'g', '1500'],
    'cl to l' => ['15', 'cl', 'l', '0.15'],
    'l to ml' => ['0.75', 'l', 'ml', '750'],
    'ml to cl' => ['5', 'ml', 'cl', '0.5'],
    'piece to piece' => ['3', 'piece', 'piece', '3'],
]);

test('grams and millilitres are never converted: no density is assumed', function () {
    $converter = new UnitConverter;

    expect($converter->canConvert('g', 'ml'))->toBeFalse()
        ->and($converter->canConvert('kg', 'piece'))->toBeFalse()
        ->and($converter->canConvert('l', 'g'))->toBeFalse()
        ->and(fn () => $converter->convert('100', 'g', 'ml'))->toThrow(IncompatibleUnits::class);
});

test('an unknown unit cannot be converted', function () {
    expect((new UnitConverter)->canConvert('cup', 'ml'))->toBeFalse();
});
