<?php

use App\Support\Phone;

test('formats brazilian mobile and landline numbers cleanly', function () {
    expect(Phone::format('11999998888'))->toBe('(11) 99999-8888')
        ->and(Phone::format('5511999998888'))->toBe('(11) 99999-8888')
        ->and(Phone::format('(11) 99999-8888'))->toBe('(11) 99999-8888')
        ->and(Phone::format('1133334444'))->toBe('(11) 3333-4444')
        ->and(Phone::format(''))->toBe('')
        ->and(Phone::format(null))->toBe('');
});
