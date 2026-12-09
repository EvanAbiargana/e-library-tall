<?php

namespace App\Http\Controllers\Admin;

use App\DataTables\ActivityLogsDataTable;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;

class ActivityLogController extends Controller
{
    public function index(ActivityLogsDataTable $dataTable)
    {
        return $dataTable->render('admin.activity-logs.index', [
            'activities' => ActivityLog::query()->distinct()->orderBy('activity')->pluck('activity'),
        ]);
    }
}
