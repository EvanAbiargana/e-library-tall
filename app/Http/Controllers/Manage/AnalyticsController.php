<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Support\AnalyticsReport;
use Illuminate\Contracts\View\View;

class AnalyticsController extends Controller
{
    public function __invoke(AnalyticsRequest $request): View
    {
        return view('manage.analytics.index', [
            'period' => $request->period(),
        ] + AnalyticsReport::build($request->analytics(), (bool) $request->user()?->isAdmin()));
    }
}
