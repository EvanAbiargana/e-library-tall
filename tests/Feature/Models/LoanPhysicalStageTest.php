<?php

use App\Models\BookItem;
use App\Models\Loan;

test('the physical stage follows the life of a physical loan', function (string $state, ?string $expected) {
    $item = BookItem::factory()->create();

    $loan = match ($state) {
        'reserved' => Loan::factory()->active()->forItem($item)->create(),
        'borrowed' => Loan::factory()->active()->handedOver()->forItem($item)->create(),
        'overdue' => Loan::factory()->overdue()->handedOver(now()->subDays(8))->forItem($item)->create(),
        'returned' => Loan::factory()->active()->handedOver()->returned()->forItem($item)->create(),
        'lapsed' => Loan::factory()->overdue()->forItem($item)->create(),
        'digital' => Loan::factory()->active()->create(),
    };

    expect($loan->physicalStage())->toBe($expected);
})->with([
    'reserved' => ['reserved', 'reserved'],
    'borrowed' => ['borrowed', 'borrowed'],
    'overdue' => ['overdue', 'overdue'],
    'returned' => ['returned', 'returned'],
    'lapsed reservation' => ['lapsed', null],
    'digital loan' => ['digital', null],
]);

test('days late counts whole days and rounds up', function () {
    $this->freezeSecond();
    $loan = Loan::factory()->overdue()->handedOver(now()->subDays(8))->forItem(BookItem::factory()->create())->create();
    $loan->update(['expires_at' => now()->subHours(30)]);

    expect($loan->daysLate())->toBe(2);

    $loan->update(['expires_at' => now()->addDay()]);

    expect($loan->daysLate())->toBe(0);
});

test('the loan list shows the physical stage', function () {
    $loan = Loan::factory()->overdue()->handedOver(now()->subDays(8))->forItem(BookItem::factory()->create())->create();

    expect(view('manage.loans._stage', ['loan' => $loan])->render())
        ->toContain(__('Terlambat :days hari', ['days' => $loan->daysLate()]));
});
