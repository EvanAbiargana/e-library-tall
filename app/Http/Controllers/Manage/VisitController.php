<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VisitController extends Controller
{
    public function index(): View
    {
        return view('manage.visits', [
            'today' => Visit::with('user')->whereDate('visited_at', today())->latest('visited_at')->get(),
            'monthCount' => Visit::where('visited_at', '>=', now()->startOfMonth())->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['member_code' => ['required', 'string', 'max:50']]);
        $member = User::findByCardCode($data['member_code']);

        if (! $member || ! $member->is_active) {
            return back()->with('error', __('Kartu anggota tidak dikenali.'));
        }

        // Satu kunjungan per anggota per hari, supaya pindaian ganda tidak menggelembungkan statistik
        if (Visit::where('user_id', $member->id)->whereDate('visited_at', today())->exists()) {
            return back()->with('success', __(':name sudah tercatat hari ini.', ['name' => $member->name]));
        }

        Visit::create(['user_id' => $member->id, 'visited_at' => now()]);

        return back()->with('success', __('Selamat datang, :name.', ['name' => $member->name]));
    }
}
