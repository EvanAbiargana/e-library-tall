<?php

namespace App\DataTables;

use App\Models\Loan;
use App\Support\DataTableLang;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class MyLoansDataTable extends DataTable
{
    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->editColumn('status', fn (Loan $l) => view('manage.loans._status', ['status' => $l->status])->render().view('manage.loans._stage', ['loan' => $l])->render())
            ->editColumn('duration_days', fn (Loan $l) => $l->duration_days ? $l->duration_days.' hari' : '—')
            ->editColumn('requested_at', fn (Loan $l) => $l->requested_at?->translatedFormat('d M Y, H:i') ?? '—')
            ->editColumn('expires_at', fn (Loan $l) => $l->expires_at?->translatedFormat('d M Y, H:i') ?? '—')
            ->editColumn('pickup_deadline', fn (Loan $l) => $l->isReserved() ? ($l->pickup_deadline?->translatedFormat('d M Y, H:i') ?? '—') : '—')
            ->addColumn('fine', fn (Loan $l) => view('user.loans.fine', ['loan' => $l])->render())
            ->addColumn('action', fn (Loan $l) => view('user.loans._actions', ['loan' => $l])->render())
            ->rawColumns(['status', 'fine', 'action'])
            ->setRowId('id');
    }

    public function query(Loan $model): QueryBuilder
    {
        return $model->newQuery()
            ->where('loans.user_id', auth()->id())
            ->with('book:id,title,type')
            ->select('loans.*')
            ->when(request('status'), fn ($q, $status) => $q->where('loans.status', $status));
    }

    public function html(): HtmlBuilder
    {
        return $this->builder()
            ->setTableId('my-loans-table')
            ->columns($this->getColumns())
            ->ajax([
                'url' => route('my-loans.index'),
                'data' => 'function (d) { d.status = document.getElementById("status-filter")?.value || ""; }',
            ])
            ->orderBy(4, 'desc')
            ->parameters(['language' => DataTableLang::get()]);
    }

    public function getColumns(): array
    {
        return [
            Column::make('DT_RowIndex')->title('#')->searchable(false)->orderable(false)->width(40),
            Column::make('book.title')->title(__('Buku')),
            Column::make('format')->title(__('Format')),
            Column::make('status')->title(__('status')),
            Column::make('duration_days')->title(__('Durasi')),
            Column::make('requested_at')->title(__('Diajukan')),
            Column::make('expires_at')->title(__('Berakhir')),
            Column::make('pickup_deadline')->title(__('Batas ambil'))->searchable(false),
            Column::computed('fine')->title(__('Denda'))->exportable(false)->printable(false),
            Column::computed('action')->title('')->exportable(false)->printable(false)->addClass('text-right'),
        ];
    }

    protected function filename(): string
    {
        return 'MyLoans_'.date('YmdHis');
    }
}
