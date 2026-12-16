<?php

use App\Models\BookItem;
use App\Models\Loan;
use Carbon\CarbonImmutable;

function fulfilledRange(): array
{
    return [CarbonImmutable::parse('2026-03-01')->startOfDay(), CarbonImmutable::parse('2026-03-31')->endOfDay()];
}

test('fulfilled() keeps approved digital loans and handed-over physical loans only', function () {
    $item = fn () => BookItem::factory()->create();

    $digital = Loan::factory()->create(['status' => 'aktif', 'approved_at' => '2026-03-05 10:00:00']);
    $handed = Loan::factory()->forItem($item())->create(['status' => 'aktif', 'approved_at' => '2026-03-05 10:00:00', 'handed_over_at' => '2026-03-06 10:00:00']);
    $returned = Loan::factory()->forItem($item())->create(['status' => 'kadaluarsa', 'approved_at' => '2026-03-05 10:00:00', 'handed_over_at' => '2026-03-06 10:00:00', 'returned_at' => '2026-03-09 10:00:00']);

    Loan::factory()->forItem($item())->create(['status' => 'aktif', 'approved_at' => '2026-03-05 10:00:00']); // disiapkan, belum diambil
    Loan::factory()->forItem($item())->create(['status' => 'kadaluarsa', 'approved_at' => '2026-03-05 10:00:00']); // tidak pernah diambil
    Loan::factory()->create(['status' => 'pending']);
    Loan::factory()->create(['status' => 'ditolak']);
    Loan::factory()->create(['status' => 'dibatalkan']);

    expect(Loan::fulfilled()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$digital, $handed, $returned])->pluck('id')->sort()->values()->all());
});

test('fulfilledBetween() uses the handover date for physical loans and the approval date for digital ones', function () {
    [$from, $to] = fulfilledRange();

    // Disetujui Februari, diserahkan Maret: masuk Maret
    $lateHandover = Loan::factory()->forItem(BookItem::factory()->create())->create([
        'status' => 'aktif', 'approved_at' => '2026-02-27 10:00:00', 'handed_over_at' => '2026-03-02 10:00:00',
    ]);
    // Disetujui Maret, diserahkan April: bukan Maret
    Loan::factory()->forItem(BookItem::factory()->create())->create([
        'status' => 'aktif', 'approved_at' => '2026-03-30 10:00:00', 'handed_over_at' => '2026-04-02 10:00:00',
    ]);
    $digital = Loan::factory()->create(['status' => 'aktif', 'approved_at' => '2026-03-10 10:00:00']);
    Loan::factory()->create(['status' => 'aktif', 'approved_at' => '2026-02-10 10:00:00']); // digital, Februari

    expect(Loan::fulfilledBetween($from, $to)->pluck('id')->sort()->values()->all())
        ->toBe(collect([$lateHandover, $digital])->pluck('id')->sort()->values()->all());
});
