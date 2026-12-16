<?php

use App\Rules\Isbn;

test('valid isbns pass the checksum', function (string $isbn) {
    expect(Isbn::isValid($isbn))->toBeTrue();
})->with(['9783161484100', '9780306406157', '0306406152', '080442957X']);

test('wrong isbns fail', function (string $isbn) {
    expect(Isbn::isValid($isbn))->toBeFalse();
})->with(['9783161484101', '0306406153', '12345', 'abcdefghij', '97831614841000', '']);

test('normalize removes hyphens and spaces and uppercases the x', function () {
    expect(Isbn::normalize(' 978-3-16 148410-0 '))->toBe('9783161484100')
        ->and(Isbn::normalize('0-8044-2957-x'))->toBe('080442957X')
        ->and(Isbn::normalize('   '))->toBeNull()
        ->and(Isbn::normalize(null))->toBeNull();
});
