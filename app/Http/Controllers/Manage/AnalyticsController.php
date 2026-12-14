<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Models\Loan;
use App\Support\AnalyticsReport;
use Illuminate\Contracts\View\View;

class AnalyticsController extends Controller
{
    public function __invoke(AnalyticsRequest $request): View
    {
        Loan::expireOverdue();

        return view('manage.analytics.index', [
            'period' => $request->period(),
        ] + AnalyticsReport::build($request->analytics(), (bool) $request->user()?->isAdmin()));
    }
}
