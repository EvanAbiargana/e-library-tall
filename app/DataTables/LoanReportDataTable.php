<?php

namespace App\DataTables;

use App\Models\BookBatch;
use App\Models\Loan;
use App\Support\DataTableLang;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class LoanReportDataTable extends DataTable
{
    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->addColumn('item_code', fn (Loan $l) => $l->bookItem->code ?? '—')
            ->filterColumn('item_code', fn ($query, string $keyword) => $query->whereHas(
                'bookItem', fn ($item) => $item->where('code', 'like', "%{$keyword}%")
            ))
            ->editColumn('status', fn (Loan $l) => view('manage.loans._status', ['status' => $l->status])->render())
            ->editColumn('duration_days', fn (Loan $l) => $l->duration_days ? $l->duration_days.' hari' : '—')
            ->editColumn('requested_at', fn (Loan $l) => $l->requested_at?->translatedFormat('d M Y, H:i') ?? '—')
            ->editColumn('expires_at', fn (Loan $l) => $l->expires_at?->translatedFormat('d M Y, H:i') ?? '—')
            ->addColumn('fine', function (Loan $l) {
                if ($l->totalFine() === 0) {
                    return '—';
                }

                return BookBatch::formatRupiah($l->totalFine()).' ('.($l->fine_paid_at ? __('Lunas') : __('Belum lunas')).')';
            })
            ->rawColumns(['status'])
            ->setRowId('id');
    }

    public function query(Loan $model): QueryBuilder
    {
        return $model->newQuery()
            ->with(['user:id,name', 'book:id,title', 'bookItem:id,code', 'approver:id,name'])
            ->select('loans.*')
            ->filterReport(request('status'), request('from'), request('to'));
    }

    public function html(): HtmlBuilder
    {
        return $this->builder()
            ->setTableId('loan-report-table')
            ->columns($this->getColumns())
            ->ajax([
                'url' => route('manage.reports.index'),
                'data' => 'function (d) {
                    d.status = document.getElementById("f-status").value;
                    d.from = document.getElementById("f-from").value;
                    d.to = document.getElementById("f-to").value;
                }',
            ])
            ->orderBy(5, 'desc')
            ->parameters(['language' => DataTableLang::get()]);
    }

    public function getColumns(): array
    {
        return [
            Column::make('DT_RowIndex')->title('#')->searchable(false)->orderable(false)->width(40),
            Column::make('user.name')->title(__('Peminjam')),
            Column::make('book.title')->title(__('Buku')),
            Column::make('item_code')->title(__('Kode item'))->orderable(false),
            Column::make('status')->title(__('status')),
            Column::make('requested_at')->title(__('Diajukan')),
            Column::make('approver.name')->title(__('Disetujui oleh'))->defaultContent('—'),
            Column::make('duration_days')->title(__('Durasi')),
            Column::make('expires_at')->title(__('Berakhir')),
            Column::computed('fine')->title(__('Denda'))->exportable(false)->printable(false),
        ];
    }

    protected function filename(): string
    {
        return 'LaporanPeminjaman_'.date('YmdHis');
    }
}
