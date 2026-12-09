<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();

        if ($user->role === 'user') {
            return redirect()->route('home');
        }

        Loan::expireOverdue();

        return $user->isAdmin() ? $this->admin() : $this->petugas($user);
    }

    private function admin()
    {
        $statusCounts = Loan::selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $months = collect(range(5, 0))->map(fn ($i) => now()->subMonths($i)->startOfMonth());
        $perMonth = Loan::where('requested_at', '>=', $months->first())
            ->get(['requested_at'])
            ->countBy(fn ($loan) => $loan->requested_at->translatedFormat('Y-m'));

        $chart = $months->map(fn ($month) => [
            'label' => $month->translatedFormat('M Y'),
            'total' => $perMonth[$month->translatedFormat('Y-m')] ?? 0,
        ]);

        return view('dashboard.admin', [
            'stats' => [
                'books' => Book::count(),
                'categories' => Category::count(),
                'members' => User::where('role', 'user')->count(),
                'staff' => User::whereIn('role', ['admin', 'petugas'])->count(),
                'loans' => $statusCounts->sum(),
                'pending' => $statusCounts['pending'] ?? 0,
                'active' => $statusCounts['aktif'] ?? 0,
                'expired' => $statusCounts['kadaluarsa'] ?? 0,
            ],
            'statusCounts' => $statusCounts,
            'chart' => $chart,
            'popularBooks' => Book::withCount('loans')->orderByDesc('loans_count')->limit(5)->get(),
            'activities' => ActivityLog::with('user:id,name')->latest()->limit(8)->get(),
        ]);
    }

    private function petugas(User $user)
    {
        $endingSoon = fn () => Loan::where('status', 'aktif')
            ->whereBetween('expires_at', [now(), now()->addDays(3)]);

        return view('dashboard.petugas', [
            'stats' => [
                'pending' => Loan::where('status', 'pending')->count(),
                'active' => Loan::where('status', 'aktif')->count(),
                'ending_soon' => $endingSoon()->count(),
                'approved_today' => Loan::where('approved_by', $user->id)->whereDate('approved_at', today())->count(),
            ],
            'queue' => Loan::with(['user:id,name', 'book:id,title'])
                ->where('status', 'pending')
                ->oldest('requested_at')
                ->limit(5)
                ->get(),
            'endingSoon' => $endingSoon()
                ->with(['user:id,name', 'book:id,title'])
                ->orderBy('expires_at')
                ->limit(5)
                ->get(),
        ]);
    }
}
