<?php

namespace App\Exports;

use App\Models\Loan;
use Illuminate\Database\Eloquent\Builder;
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

    private const LAST_COLUMN = 'J';   // kolom terakhir tabel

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

                    // Kolom No, Status, Durasi rata tengah
                    foreach (['A', 'E', 'F', 'I'] as $column) {
                        $sheet->getStyle("{$column}{$first}:{$column}{$lastRow}")
                            ->getAlignment()
                            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    }
                }

                // Baris judul tetap terlihat saat digulir
                $sheet->freezePane('A'.($header + 1));
            },
        ];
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
