@once
    @push('styles')
        <link rel="stylesheet" href="https://cdn.datatables.net/2.1.8/css/dataTables.dataTables.min.css">
        <style>
            /* Angka/tanggal tetap rata kiri, kecuali kolom yang memang diberi text-right */
            table[data-datatable] :is(th, td):is(.dt-type-numeric, .dt-type-date):not(.text-right) { text-align: left; }
        </style>
    @endpush
    @push('scripts')
        <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
        <script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script>
        <script>
            // Aktifkan DataTables pada tabel Blade biasa yang diberi atribut data-datatable
            window.initDataTables = function (root = document, stateSave = true) {
                root.querySelectorAll('table[data-datatable]').forEach((table) => {
                    if (DataTable.isDataTable(table)) return;

                    const language = @js(\App\Support\DataTableLang::get());

                    // Baris "data kosong" (colspan) diganti pesan bawaan DataTables
                    const empty = table.querySelector('tbody td[colspan]');
                    if (empty) {
                        language.emptyTable = empty.textContent.trim();
                        empty.parentElement.remove();
                    }

                    new DataTable(table, {
                        order: [],
                        paging: table.dataset.paging === 'true',
                        searching: table.dataset.searching === 'true',
                        info: table.dataset.paging === 'true',
                        autoWidth: false,
                        stateSave: stateSave,
                        language: language,
                    });
                });
            };
            window.initDataTables();
        </script>
    @endpush
@endonce
