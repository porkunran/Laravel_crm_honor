<?php

use App\Domain\Support\Money;

test('short amounts use lakh and crore', function (int $rupees, string $shown) {
    expect(Money::short($rupees))->toBe($shown);
})->with([
    [0, '₹0'], [99_999, '₹99,999'], [100_000, '₹1 L'], [4_500_000, '₹45 L'], [4_560_000, '₹45.6 L'],
    [9_994_999, '₹99.9 L'], [9_999_999, '₹1 Cr'], [12_000_000, '₹1.2 Cr'], [12_500_000, '₹1.25 Cr'], [-4_500_000, '-₹45 L'],
    [1_000_000_000, '₹100 Cr'],
]);

test('full amounts use Indian grouping', function (int $rupees, string $shown) {
    expect(Money::full($rupees))->toBe($shown);
})->with([[500, '₹500'], [5_000, '₹5,000'], [4_500_000, '₹45,00,000'], [123_456_789, '₹12,34,56,789'], [-100_000, '-₹1,00,000']]);
