<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomStartCell;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class AnalyticsSheet extends DefaultValueBinder implements FromArray, WithCustomStartCell, WithCustomValueBinder, WithEvents, WithHeadings, WithTitle
{
    private const HEADER_ROW = 5;      // baris 1-3 banner, baris 4 kosong

    private const COLOR_BANNER = 'E46C27';  // oranye

    private const COLOR_HEADER = '92D050';  // hijau

    private const COLOR_BODY = 'E2EFDA';    // hijau muda

    /**
     * @param  list<string>  $headings
     * @param  list<list<int|float|string|null>>  $rows
     */
    public function __construct(
        private string $title,
        private string $periode,
        private array $headings,
        private array $rows,
    ) {}

    public function array(): array
    {
        return $this->rows;
    }

    public function startCell(): string
    {
        return 'A'.self::HEADER_ROW;
    }

    public function headings(): array
    {
        return array_map('mb_strtoupper', $this->headings);
    }

    // Excel membatasi nama sheet maksimal 31 huruf dan melarang \ / ? * : [ ]
    public function title(): string
    {
        return mb_substr((string) preg_replace('/[\\\\\/?*:\[\]]/', ' ', $this->title), 0, 31);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $columns = count($this->headings);
                $last = Coordinate::stringFromColumnIndex($columns);
                $header = self::HEADER_ROW;
                $lastRow = $sheet->getHighestRow();

                $solid = fn (string $rgb) => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]];
                $thin = ['allBorders' => ['borderStyle' => Border::BORDER_THIN]];

                // Banner oranye (baris 1-3). Teks dibiarkan meluber ke kanan, tidak digabung.
                $banner = [1 => config('app.name'), 2 => $this->title, 3 => __('Periode').': '.$this->periode];
                foreach ($banner as $row => $text) {
                    $sheet->setCellValue("A{$row}", mb_strtoupper((string) $text));
                }
                $sheet->getStyle("A1:{$last}3")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 13],
                    'fill' => $solid(self::COLOR_BANNER),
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

                // Isi tabel hijau muda
                if ($lastRow > $header) {
                    $first = $header + 1;

                    $sheet->getStyle("A{$first}:{$last}{$lastRow}")->applyFromArray([
                        'fill' => $solid(self::COLOR_BODY),
                        'borders' => $thin,
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                    ]);
                }

                // Lebar kolom mengikuti isi (banner tidak ikut dihitung)
                foreach (range(1, $columns) as $index) {
                    $longest = mb_strlen($this->headings[$index - 1]);

                    foreach ($this->rows as $row) {
                        $longest = max($longest, mb_strlen((string) ($row[$index - 1] ?? '')));
                    }

                    $sheet->getColumnDimensionByColumn($index)->setWidth(min(60, max(12, $longest + 3)));
                }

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
