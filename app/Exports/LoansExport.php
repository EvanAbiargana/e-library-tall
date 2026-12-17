<?php

namespace App\Exports;

use App\Models\Loan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class LoansExport extends DefaultValueBinder implements FromQuery, WithColumnWidths, WithCustomStartCell, WithCustomValueBinder, WithEvents, WithHeadings, WithMapping, WithTitle
{
    private const HEADER_ROW = 5;      // baris judul kolom (baris 1-3 banner, baris 4 kosong)

    private const LAST_COLUMN = 'L';   // kolom terakhir tabel

    // Warna (kode hex tanpa #). Ubah di sini kalau ingin warna lain.
    private const COLOR_BANNER = 'E46C27';  // oranye

    private const COLOR_HEADER = '92D050';  // hijau

    private const COLOR_BODY = 'E2EFDA';    // hijau muda

    private int $no = 0;

    public function __construct(
        private ?string $status = null,
        private ?string $from = null,
        private ?string $to = null,
        private string $periode = '',
        private string $statusLabel = '',
    ) {}

    public function query(): Builder
    {
        return Loan::query()
            ->with(['user:id,name,email', 'book:id,title', 'bookItem:id,code', 'approver:id,name'])
            ->filterReport($this->status, $this->from, $this->to)
            ->orderBy('loans.requested_at')
            ->orderBy('loans.id');
    }

    public function startCell(): string
    {
        return 'A'.self::HEADER_ROW;
    }

    public function headings(): array
    {
        return array_map('mb_strtoupper', [
            __('No'),
            __('Peminjam'),
            'Email',
            __('Buku'),
            __('Kode item'),
            __('Status'),
            __('Diajukan'),
            __('Disetujui oleh'),
            __('Durasi (hari)'),
            __('Berakhir'),
            __('Denda (Rp)'),
            __('Status denda'),
        ]);
    }

    public function map($loan): array
    {
        return [
            ++$this->no,
            $loan->user->name,
            $loan->user->email,
            $loan->book->title,
            $loan->bookItem?->code,
            __(ucfirst($loan->status)),
            $loan->requested_at?->format('d/m/Y H:i'),
            $loan->approver?->name,
            $loan->duration_days,
            $loan->expires_at?->format('d/m/Y H:i'),
            $loan->totalFine(),
            $this->fineStatus($loan),
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 6,
            'B' => 24,
            'C' => 30,
            'D' => 38,
            'E' => 16,
            'F' => 14,
            'G' => 18,
            'H' => 22,
            'I' => 14,
            'J' => 18,
            'K' => 16,
            'L' => 16,
        ];
    }

    public function title(): string
    {
        return __('Laporan Peminjaman');
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $last = self::LAST_COLUMN;
                $header = self::HEADER_ROW;
                $lastRow = $sheet->getHighestRow();

                $solid = fn (string $rgb) => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]];
                $thin = ['allBorders' => ['borderStyle' => Border::BORDER_THIN]];

                // Banner oranye (baris 1-3), setiap baris digabung selebar tabel
                $banner = [
                    1 => config('app.name'),
                    2 => __('Laporan Peminjaman Buku'),
                    3 => __('Periode').': '.$this->periode.'  ·  '.__('Status').': '.$this->statusLabel,
                ];

                foreach ($banner as $row => $text) {
                    $sheet->mergeCells("A{$row}:{$last}{$row}");
                    $sheet->setCellValue("A{$row}", mb_strtoupper($text));
                    $sheet->getRowDimension($row)->setRowHeight(24);
                }

                $sheet->getStyle("A1:{$last}3")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14],
                    'fill' => $solid(self::COLOR_BANNER),
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);

                // Judul kolom hijau
                $sheet->getStyle("A{$header}:{$last}{$header}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => $solid(self::COLOR_HEADER),
                    'borders' => $thin,
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                ]);
                $sheet->getRowDimension($header)->setRowHeight(30);

                // Isi tabel hijau muda
                if ($lastRow > $header) {
                    $first = $header + 1;

                    $sheet->getStyle("A{$first}:{$last}{$lastRow}")->applyFromArray([
                        'fill' => $solid(self::COLOR_BODY),
                        'borders' => $thin,
                        'alignment' => [
                            'vertical' => Alignment::VERTICAL_CENTER,
                            'wrapText' => true,
                        ],
                    ]);

                    // Kolom No, Kode item, Status, Durasi, Status denda rata tengah
                    foreach (['A', 'E', 'F', 'I', 'L'] as $column) {
                        $sheet->getStyle("{$column}{$first}:{$column}{$lastRow}")
                            ->getAlignment()
                            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    }

                    // Denda berupa angka (bisa dijumlah di Excel), ditampilkan dengan pemisah ribuan
                    $sheet->getStyle("K{$first}:K{$lastRow}")->getNumberFormat()->setFormatCode('#,##0');

                    // Baris total denda untuk filter yang sedang dipakai
                    $totalRow = $lastRow + 1;
                    $sheet->mergeCells("A{$totalRow}:J{$totalRow}");
                    $sheet->setCellValue("A{$totalRow}", mb_strtoupper(__('Total denda')));
                    $sheet->setCellValue("K{$totalRow}", $this->totalFines());
                    $sheet->getStyle("A{$totalRow}:{$last}{$totalRow}")->applyFromArray([
                        'font' => ['bold' => true],
                        'fill' => $solid(self::COLOR_HEADER),
                        'borders' => $thin,
                    ]);
                    $sheet->getStyle("A{$totalRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    $sheet->getStyle("K{$totalRow}")->getNumberFormat()->setFormatCode('#,##0');
                }

                // Baris judul tetap terlihat saat digulir
                $sheet->freezePane('A'.($header + 1));
            },
        ];
    }

    private function fineStatus(Loan $loan): string
    {
        if ($loan->totalFine() === 0) {
            return '-';
        }

        return $loan->fine_paid_at ? __('Lunas') : __('Belum lunas');
    }

    // Jumlah seluruh denda (terlambat + rusak) pada filter laporan ini
    private function totalFines(): int
    {
        return (int) Loan::query()
            ->filterReport($this->status, $this->from, $this->to)
            ->sum(DB::raw(Loan::FINE_SQL));
    }

    // Teks yang diawali = + - @ dipaksa menjadi teks biasa, bukan rumus Excel
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value) && preg_match('/^[=+\-@\t\r]/', $value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }
}
