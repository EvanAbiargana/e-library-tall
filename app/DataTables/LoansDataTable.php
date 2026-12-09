<?php

namespace App\DataTables;

use App\Models\Loan;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Button;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Html\Editor\Editor;
use Yajra\DataTables\Html\Editor\Fields;
use Yajra\DataTables\Services\DataTable;

class LoansDataTable extends DataTable
{
    /**
     * Build the DataTable class.
     *
     * @param QueryBuilder<Loan> $query Results from query() method.
     */
    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addColumn('checkbox', fn (Loan $l) => $l->status === 'pending'
                ? '<input type="checkbox" class="row-check" value="'.(int) $l->id.'">' : '')
            ->editColumn('status', fn (Loan $l) => view('manage.loans._status', ['status' => $l->status])->render())
            ->editColumn('requested_at', fn (Loan $l) => $l->requested_at?->translatedFormat('d M Y, H:i') ?? '—')
            ->editColumn('expires_at', fn (Loan $l) => $l->expires_at?->translatedFormat('d M Y, H:i') ?? '—')
            ->addColumn('action', fn (Loan $l) => view('manage.loans._actions', ['loan' => $l])->render())
            ->rawColumns(['checkbox', 'status', 'action'])
            ->setRowId('id');
    }

    /**
     * Get the query source of dataTable.
     *
     * @return QueryBuilder<Loan>
     */
    public function query(Loan $model): QueryBuilder
    {
        return $model->newQuery()
            ->with(['user:id,name,email', 'book:id,title', 'approver:id,name'])
            ->select('loans.*')
            ->when(request('status'), fn ($q, $status) => $q->where('loans.status', $status));
    }

    /**
     * Optional method if you want to use the html builder.
     */
    public function html(): HtmlBuilder
    {
        return $this->builder()
            ->setTableId('loans-table')
            ->columns($this->getColumns())
            ->ajax(['url' => route('manage.loans.index'), 'data' => 'function (d) { d.status = window.loanStatus || ""; }'])
            ->orderBy(6, 'desc');
    }


    /**
     * Get the dataTable columns definition.
     */
    public function getColumns(): array
    {
        return [
            Column::computed('checkbox')->title('')->orderable(false)->searchable(false)->width(30),
            Column::make('user.name')->title(__('Peminjam')),
            Column::make('book.title')->title(__('Buku')),
            Column::make('status')->title(__('status')),
            Column::make('duration_days')->title(__('Durasi (hari)')),
            Column::make('approver.name')->title(__('Disetujui oleh'))->defaultContent('—'),
            Column::make('requested_at')->title(__('Diajukan')),
            Column::make('expires_at')->title(__('Berakhir')),
            Column::computed('action')->title('')->exportable(false)->printable(false)->addClass('text-right'),
        ];
    }

    /**
     * Get the filename for export.
     */
    protected function filename(): string
    {
        return 'Loans_' . date('YmdHis');
    }
}
