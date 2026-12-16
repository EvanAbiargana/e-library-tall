<?php

namespace App\DataTables;

use App\Models\User;
use App\Support\DataTableLang;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Illuminate\Support\Facades\Blade;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class UsersDataTable extends DataTable
{
    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->editColumn('role', fn (User $u) => Blade::render(
                '<flux:badge size="sm" :color="$color">{{ ucfirst($role) }}</flux:badge>',
                [
                    'role' => $u->role,
                    'color' => ['admin' => 'red', 'petugas' => 'blue', 'user' => 'zinc'][$u->role] ?? 'zinc',
                ]
            ))
            ->editColumn('is_active', fn (User $u) => Blade::render(
                '<flux:badge size="sm" :color="$color">{{ $text }}</flux:badge>',
                [
                    'color' => $u->is_active ? 'green' : 'red',
                    'text' => $u->is_active ? 'Aktif' : 'Nonaktif',
                ]
            ))
            ->editColumn('created_at', fn (User $u) => $u->created_at?->translatedFormat('d M Y, H:i'))
            ->addColumn('action', fn (User $u) => view('admin.users._actions', ['user' => $u])->render())
            ->rawColumns(['role', 'is_active', 'action'])
            ->setRowId('id');
    }

    public function query(User $model): QueryBuilder
    {
        return $model->newQuery()
            ->when(request('trashed') === '1', fn ($q) => $q->onlyTrashed())
            ->when(request('role'), fn ($q, $role) => $q->where('role', $role));
    }

    public function html(): HtmlBuilder
    {
        return $this->builder()
            ->setTableId('users-table')
            ->columns($this->getColumns())
            ->ajax([
                'url' => route('admin.users.index'),
                'data' => 'function (d) { d.role = document.getElementById("role-filter")?.value || ""; d.trashed = document.getElementById("trashed-filter")?.value || ""; }',
            ])
            ->orderBy(6, 'desc')
            ->parameters(['language' => DataTableLang::get()]);
    }

    public function getColumns(): array
    {
        return [
            Column::make('DT_RowIndex')->title('#')->searchable(false)->orderable(false)->width(40),
            Column::make('name')->title(__('Nama')),
            Column::make('email'),
            Column::make('role')->title(__('role')),
            Column::make('phone')->title(__('Telepon')),
            Column::make('is_active')->title(__('Status')),
            Column::make('created_at')->title(__('Terdaftar')),
            Column::computed('action')->title('')->exportable(false)->printable(false)->addClass('text-right'),
        ];
    }

    protected function filename(): string
    {
        return 'Users_'.date('YmdHis');
    }
}
