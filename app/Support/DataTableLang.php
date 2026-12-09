<?php

namespace App\Support;

class DataTableLang
{
    public static function get(): array
    {
        return [
            'search' => __('Cari:'),
            'lengthMenu' => __('Tampilkan _MENU_ data'),
            'info' => __('_START_–_END_ dari _TOTAL_'),
            'emptyTable' => __('Belum ada data'),
            'zeroRecords' => __('Data tidak ditemukan'),
            'paginate' => ['previous' => '‹', 'next' => '›'],
        ];
    }
}
