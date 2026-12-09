<?php

namespace App\DataTables;

use App\Models\ActivityLog;
use App\Support\DataTableLang;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Illuminate\Support\Facades\Blade;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class ActivityLogsDataTable extends DataTable
{
    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->editColumn('created_at', fn (ActivityLog $log) => $log->created_at?->translatedFormat('d M Y, H:i:s'))
            ->editColumn('activity', function (ActivityLog $log) {
                $color = match (true) {
                    str_starts_with($log->activity, 'create'),
                    str_starts_with($log->activity, 'approve'),
                    str_starts_with($log->activity, 'activate') => 'green',
                    str_starts_with($log->activity, 'update'),
                    str_starts_with($log->activity, 'request') => 'blue',
                    str_starts_with($log->activity, 'delete'),
                    str_starts_with($log->activity, 'reject'),
                    str_starts_with($log->activity, 'deactivate') => 'red',
                    str_starts_with($log->activity, 'override') => 'amber',
                    default => 'zinc',
                };

                return Blade::render(
                    '<flux:badge size="sm" :color="$color">{{ $activity }}</flux:badge>',
                    ['color' => $color, 'activity' => $log->activity]
                );
            })
            ->rawColumns(['activity'])
            ->setRowId('id');
    }

    public function query(ActivityLog $model): QueryBuilder
    {
        return $model->newQuery()
            ->with('user:id,name')
            ->select('activity_logs.*')
            ->when(request('activity'), fn ($q, $activity) => $q->where('activity_logs.activity', $activity));
    }

    public function html(): HtmlBuilder
    {
        return $this->builder()
            ->setTableId('activity-logs-table')
            ->columns($this->getColumns())
            ->ajax([
                'url' => route('admin.activity-logs.index'),
                'data' => 'function (d) { d.activity = document.getElementById("activity-filter")?.value || ""; }',
            ])
            ->orderBy(1, 'desc')
            ->parameters(['language' => DataTableLang::get()]);
    }

    public function getColumns(): array
    {
        return [
            Column::make('DT_RowIndex')->title('#')->searchable(false)->orderable(false)->width(40),
            Column::make('created_at')->title(__('Waktu')),
            Column::make('user.name')->title(__('Pengguna'))->defaultContent('—'),
            Column::make('activity')->title(__('Aktivitas')),
            Column::make('description')->title(__('Deskripsi')),
        ];
    }

    protected function filename(): string
    {
        return 'ActivityLogs_'.date('YmdHis');
    }
}
