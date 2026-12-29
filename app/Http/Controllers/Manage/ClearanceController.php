<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Contracts\View\View;

class ClearanceController extends Controller
{
    public function __invoke(User $user): View
    {
        Loan::expireOverdue();

        return view('clearance', [
            'member' => $user,
            'loans' => $user->loans()->with('book:id,title')->whereIn('status', ['pending', 'aktif'])->whereNull('returned_at')->whereNull('lost_at')->get(),
            'fine' => $user->unpaidFineTotal(),
        ]);
    }
}
