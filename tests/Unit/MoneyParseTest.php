<?php

use App\Domain\Support\Money;

test('typed amounts become rupees', function (string $typed, ?int $rupees) {
    expect(Money::parse($typed))->toBe($rupees);
})->with([
    ['45', 4_500_000], ['45 L', 4_500_000], ['45lakh', 4_500_000], ['62.5 Lakhs', 6_250_000], ['1.2 Cr', 12_000_000], ['1.2 crore', 12_000_000],
    ['4500000', 4_500_000], ['₹45,00,000', 4_500_000], ['', null], ['forty', null], ['45 k', null], ['-5', null],
]);
