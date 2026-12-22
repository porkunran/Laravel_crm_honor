<?php

use App\Domain\Support\PhoneNumber;

test('Indian numbers are stored as +91 whatever way they are typed', function (string $typed) {
    expect(PhoneNumber::toE164($typed))->toBe('+919840012345')
        ->and(PhoneNumber::isIndianMobile($typed))->toBeTrue();
})->with(['9840012345', '98400 12345', '+91 98400 12345', '919840012345', '09840012345', '98400-12345']);

test('wrong numbers are refused', function (?string $typed) {
    expect(PhoneNumber::isIndianMobile($typed))->toBeFalse();
})->with(['98400', '1234567890', '98400123456', 'abc', '', null, '+1 415 555 2671']);

test('foreign numbers keep their country code', function () {
    expect(PhoneNumber::toE164('+971 50 123 4567'))->toBe('+971501234567');
});

test('numbers are shown in two groups', function () {
    expect(PhoneNumber::display('+919840012345'))->toBe('+91 98400 12345')
        ->and(PhoneNumber::display(null))->toBe('');
});
