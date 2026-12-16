<?php

namespace App\DataTables;

use App\Models\Book;
use App\Support\DataTableLang;
use Illuminate\Database\Eloquent\Builder as QueryBuilder;
use Illuminate\Support\Facades\Blade;
use Yajra\DataTables\EloquentDataTable;
use Yajra\DataTables\Html\Builder as HtmlBuilder;
use Yajra\DataTables\Html\Column;
use Yajra\DataTables\Services\DataTable;

class BooksDataTable extends DataTable
{
    public function dataTable(QueryBuilder $query): EloquentDataTable
    {
        return (new EloquentDataTable($query))
            ->addIndexColumn()
            ->addColumn('cover_img', fn (Book $b) => $b->cover
                ? Blade::render(
                    '<img src="{{ $src }}" alt="" class="h-14 w-10 rounded object-cover">',
                    ['src' => asset('storage/'.$b->cover)]
                )
                : '—')
            ->editColumn('year', fn (Book $b) => $b->year ?? '—')
            ->editColumn('isbn', fn (Book $b) => $b->isbn ?? '—')
            ->editColumn('type', fn (Book $b) => Book::typeLabel($b->type))
            ->editColumn('file_type', fn (Book $b) => $b->hasDigital()
                ? Blade::render(
                    '<flux:badge size="sm">{{ strtoupper($type) }}</flux:badge>',
                    ['type' => $b->file_type]
                )
                : '—')
            ->addColumn('action', fn (Book $b) => view('admin.books._actions', ['book' => $b])->render())
            ->rawColumns(['cover_img', 'file_type', 'action'])
            ->setRowId('id');
    }

    public function query(Book $model): QueryBuilder
    {
        return $model->newQuery()
            ->with('category:id,name')
            ->select('books.*')
            ->withCount('items')
            ->when(request('trashed') === '1', fn ($q) => $q->onlyTrashed())
            ->when(request('category_id'), fn ($q, $id) => $q->where('books.category_id', $id));
    }

    public function html(): HtmlBuilder
    {
        return $this->builder()
            ->setTableId('books-table')
            ->columns($this->getColumns())
            ->ajax([
                'url' => route('admin.books.index'),
                'data' => 'function (d) { d.category_id = document.getElementById("category-filter")?.value || ""; d.trashed = document.getElementById("trashed-filter")?.value || ""; }',
            ])
            ->orderBy(2)
            ->parameters(['language' => DataTableLang::get()]);
    }

    public function getColumns(): array
    {
        return [
            Column::make('DT_RowIndex')->title('#')->searchable(false)->orderable(false)->width(40),
            Column::make('cover_img')->title(__('Cover'))->searchable(false)->orderable(false),
            Column::make('title')->title(__('Judul')),
            Column::make('author')->title(__('Penulis')),
            Column::make('isbn')->title('ISBN'),
            Column::make('category.name')->title(__('Kategori')),
            Column::make('year')->title(__('Tahun')),
            Column::make('type')->title(__('Jenis')),
            Column::make('file_type')->title(__('Format')),
            Column::make('items_count')->title(__('Eksemplar'))->searchable(false),
            Column::computed('action')->title('')->exportable(false)->printable(false)->width(90)->addClass('text-right'),
        ];
    }

    protected function filename(): string
    {
        return 'Books_'.date('YmdHis');
    }
}
