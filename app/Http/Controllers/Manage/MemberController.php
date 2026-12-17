<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Models\Loan;
use App\Models\User;
use App\Support\MemberProfile;
use Illuminate\Contracts\View\View;

/**
 * Detail satu anggota dari halaman analitik. Rentang tanggal mengikuti filter analitik
 * (period, from, to), supaya angkanya sama dengan yang dilihat petugas di halaman asalnya.
 */
class MemberController extends Controller
{
    public function __invoke(AnalyticsRequest $request, int $member): View
    {
        Loan::expireOverdue();

        // Anggota yang sudah dihapus tetap bisa dilihat riwayatnya. Admin dan petugas bukan anggota.
        $user = User::withTrashed()->where('role', 'user')->findOrFail($member);
        $analytics = $request->analytics();
        $profile = new MemberProfile($user, $analytics->from, $analytics->to);

        return view('manage.members.show', [
            'member' => $user,
            'period' => $request->period(),
            'analytics' => $analytics,
            'query' => $request->only(['period', 'from', 'to']),
            'borrowing' => $profile->borrowing(),
            'monthly' => $profile->monthly(),
            'activity' => $profile->activity(),
            'fines' => $profile->fines(),
            'categories' => $profile->topCategories(),
            'loans' => Loan::query()
                ->where('loans.user_id', $user->id)
                ->with(['book' => fn ($book) => $book->withTrashed()->select('id', 'title'), 'bookItem:id,code'])
                ->latest('loans.requested_at')->latest('loans.id')
                ->paginate(15)
                ->withQueryString(),
        ]);
    }
}
