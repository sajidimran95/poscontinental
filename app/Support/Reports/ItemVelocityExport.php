<?php

namespace App\Support\Reports;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV + designed Excel (.xlsx) export for the Item Velocity Report.
 */
class ItemVelocityExport
{
    /** Brand colours (match the POS report palette). */
    private const NAVY = '1E3A5F';

    private const NAVY_SOFT = 'E8EEF7';

    private const BORDER = 'B6C2D2';

    private const CLASS_FILL = [
        'A' => ['bg' => 'DCFCE7', 'fg' => '166534'],
        'B' => ['bg' => 'FEF3C7', 'fg' => '92400E'],
        'C' => ['bg' => 'FFE4E6', 'fg' => '9F1239'],
        'N' => ['bg' => 'E5E7EB', 'fg' => '374151'],
    ];

    /**
     * Column spec: [header, key, type, width]
     * type: text | int | qty | money | pct | date | days | class
     *
     * @return list<array{0: string, 1: string, 2: string, 3: float}>
     */
    public static function columns(): array
    {
        return [
            ['Rank', 'rank', 'int', 7],
            ['Item Code', 'item_code', 'text', 14],
            ['Description', 'description', 'text', 38],
            ['Category', 'category', 'text', 16],
            ['Manufacturer', 'manufacturer', 'text', 16],
            ['U/M', 'uom', 'text', 7],
            ['Invoices', 'orders', 'int', 9],
            ['Customers', 'customers', 'int', 10],
            ['Invoice Qty', 'qty', 'qty', 11],
            ['Qty Shipped', 'qty_shipped', 'qty', 11],
            ['Invoice $', 'sales', 'money', 13],
            ['Sales Order Qty (not invoiced)', 'open_qty', 'qty', 14],
            ['Sales Order Amount (not invoiced)', 'open_sales', 'money', 14],
            ['Sales Orders (not invoiced)', 'open_orders', 'int', 12],
            ['Avg Price', 'avg_price', 'money', 11],
            ['Avg / Day', 'avg_day', 'qty', 10],
            ['Avg / Week', 'avg_week', 'qty', 11],
            ['Avg / Month', 'avg_month', 'qty', 11],
            ['On Hand', 'on_hand', 'qty', 10],
            ['On Order', 'on_order', 'qty', 10],
            ['Days of Supply', 'days_supply', 'days', 12],
            ['Last Sold', 'last_sold', 'date', 12],
            ['% of Total', 'share', 'pct', 10],
            ['Velocity', 'class', 'class', 11],
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public static function csv(string $basename, Collection $rows): StreamedResponse
    {
        $cols = self::columns();

        return response()->streamDownload(function () use ($rows, $cols) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel opens it cleanly
            fputcsv($out, array_map(fn ($c) => $c[0], $cols));
            foreach ($rows as $r) {
                $line = [];
                foreach ($cols as [, $key, $type]) {
                    $line[] = self::plain($r[$key] ?? null, $type);
                }
                fputcsv($out, $line);
            }
            fclose($out);
        }, $basename.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>  $summary
     * @param  array{company?: string, period?: string, filters?: string, generated?: string, days?: int}  $meta
     */
    public static function xlsx(string $basename, Collection $rows, array $summary, array $meta): StreamedResponse
    {
        $book = new Spreadsheet;
        $book->getProperties()
            ->setTitle('Item Velocity Report')
            ->setCreator((string) ($meta['company'] ?? 'POS'));
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        self::buildDetailSheet($book->getActiveSheet(), $rows, $summary, $meta);
        self::buildSummarySheet($book->createSheet(), $summary, $meta);
        $book->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($book) {
            $writer = new Xlsx($book);
            $writer->save('php://output');
            $book->disconnectWorksheets();
        }, $basename.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    // ------------------------------------------------------------------

    private static function buildDetailSheet(Worksheet $sheet, Collection $rows, array $summary, array $meta): void
    {
        $sheet->setTitle('Velocity');
        $cols = self::columns();
        $n = count($cols);
        $last = Coordinate::stringFromColumnIndex($n);

        // ---- Title block ----
        $sheet->mergeCells("A1:{$last}1");
        $sheet->setCellValue('A1', 'Item Velocity Report');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 18, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::NAVY]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(32);

        $sub = trim(implode('   •   ', array_filter([
            $meta['company'] ?? '',
            isset($meta['period']) ? 'Period: '.$meta['period'].(isset($meta['days']) ? ' ('.$meta['days'].' days)' : '') : '',
            isset($meta['generated']) ? 'Generated: '.$meta['generated'] : '',
        ])));
        $sheet->mergeCells("A2:{$last}2");
        $sheet->setCellValue('A2', $sub);
        $sheet->mergeCells("A3:{$last}3");
        $sheet->setCellValue('A3', 'Filters: '.($meta['filters'] ?? 'All'));
        $sheet->getStyle("A2:{$last}3")->applyFromArray([
            'font' => ['color' => ['rgb' => '334155']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::NAVY_SOFT]],
            'alignment' => ['indent' => 1],
        ]);

        // ---- KPI cards (row 5 label, row 6 value) ----
        $kpis = [
            ['Items', (int) $summary['items'], '#,##0'],
            ['Invoice Qty', (float) $summary['qty'], '#,##0.00'],
            ['Invoice $', (float) $summary['sales'], '"$"#,##0.00'],
            ['Invoices', (int) $summary['orders'], '#,##0'],
            ['Sales Order Qty', (float) ($summary['open_qty'] ?? 0), '#,##0.00'],
            ['Avg Qty / Day', (float) $summary['avg_day'], '#,##0.00'],
            ['Fast (A) Items', (int) ($summary['by_class']['A']['items'] ?? 0), '#,##0'],
            ['Low Supply (<14d)', (int) $summary['low_supply'], '#,##0'],
        ];
        $kpiSpan = 3; // each KPI spans 3 columns
        foreach ($kpis as $i => [$label, $value, $fmt]) {
            $c1 = Coordinate::stringFromColumnIndex($i * $kpiSpan + 1);
            $c2 = Coordinate::stringFromColumnIndex(min($n, $i * $kpiSpan + $kpiSpan));
            $sheet->mergeCells("{$c1}5:{$c2}5");
            $sheet->mergeCells("{$c1}6:{$c2}6");
            $sheet->setCellValue("{$c1}5", strtoupper($label));
            $sheet->setCellValue("{$c1}6", $value);
            $sheet->getStyle("{$c1}6")->getNumberFormat()->setFormatCode($fmt);
            $sheet->getStyle("{$c1}5:{$c2}6")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['outline' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::BORDER]]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8FAFC']],
            ]);
            $sheet->getStyle("{$c1}5")->getFont()->setSize(8)->setBold(true)->getColor()->setRGB('64748B');
            $sheet->getStyle("{$c1}6")->getFont()->setSize(14)->setBold(true)->getColor()->setRGB(self::NAVY);
        }
        $sheet->getRowDimension(5)->setRowHeight(16);
        $sheet->getRowDimension(6)->setRowHeight(24);

        // ---- Table header (row 8) ----
        $hr = 8;
        foreach ($cols as $i => [$label, , $type, $width]) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValueExplicit("{$col}{$hr}", $label, DataType::TYPE_STRING);
            $sheet->getColumnDimension($col)->setWidth($width);
            $sheet->getStyle("{$col}{$hr}")->getAlignment()->setHorizontal(
                in_array($type, ['text'], true) ? Alignment::HORIZONTAL_LEFT : Alignment::HORIZONTAL_CENTER
            );
        }
        $sheet->getStyle("A{$hr}:{$last}{$hr}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::NAVY]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']]],
        ]);
        $sheet->getRowDimension($hr)->setRowHeight(30);

        // ---- Data ----
        $r = $hr + 1;
        $first = $r;
        $classCol = null;
        $supplyCol = null;
        foreach ($rows as $row) {
            foreach ($cols as $i => [, $key, $type]) {
                $col = Coordinate::stringFromColumnIndex($i + 1);
                $coord = "{$col}{$r}";
                $val = $row[$key] ?? null;
                self::writeCell($sheet, $coord, $val, $type);
                if ($type === 'class') {
                    $classCol = $col;
                    $fill = self::CLASS_FILL[$val] ?? self::CLASS_FILL['N'];
                    $sheet->getStyle($coord)->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => $fill['fg']]],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fill['bg']]],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                    ]);
                }
                if ($key === 'days_supply') {
                    $supplyCol = $col;
                    if ($val !== null && $val < 7) {
                        $sheet->getStyle($coord)->getFont()->setBold(true)->getColor()->setRGB('B91C1C');
                    } elseif ($val !== null && $val < 14) {
                        $sheet->getStyle($coord)->getFont()->setBold(true)->getColor()->setRGB('B45309');
                    }
                }
            }
            if (($r - $first) % 2 === 1) {
                // zebra everything except the velocity badge
                $zebraEnd = Coordinate::stringFromColumnIndex($n - 1);
                $sheet->getStyle("A{$r}:{$zebraEnd}{$r}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F4F7FB');
            }
            $r++;
        }
        $lastData = $r - 1;

        if ($lastData >= $first) {
            $sheet->getStyle("A{$first}:{$last}{$lastData}")->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => self::BORDER]]],
                'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            ]);

            // ---- Totals row with live formulas ----
            $sheet->setCellValue("A{$r}", 'TOTALS');
            $sheet->mergeCells("A{$r}:F{$r}");
            foreach ($cols as $i => [, $key, $type]) {
                $col = Coordinate::stringFromColumnIndex($i + 1);
                if (in_array($key, ['orders', 'customers'], true)) {
                    continue; // distinct counts don't add up across items
                }
                if (in_array($key, ['qty', 'qty_shipped', 'sales', 'open_qty', 'open_sales', 'avg_day', 'avg_week', 'avg_month', 'share'], true)) {
                    $sheet->setCellValue("{$col}{$r}", "=SUBTOTAL(9,{$col}{$first}:{$col}{$lastData})");
                    $sheet->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode(self::format($type));
                }
            }
            $sheet->getStyle("A{$r}:{$last}{$r}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => self::NAVY]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DBE4F0']],
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => self::NAVY]],
                    'bottom' => ['borderStyle' => Border::BORDER_DOUBLE, 'color' => ['rgb' => self::NAVY]],
                ],
            ]);
            $sheet->getRowDimension($r)->setRowHeight(20);

            $sheet->setAutoFilter("A{$hr}:{$last}{$lastData}");
        } else {
            $sheet->setCellValue("A{$first}", 'No items found for the selected criteria.');
            $sheet->mergeCells("A{$first}:{$last}{$first}");
        }

        // Legend under the table
        $lg = $r + 2;
        $sheet->setCellValue("A{$lg}", 'Velocity classes:');
        $sheet->getStyle("A{$lg}")->getFont()->setBold(true);
        $legend = [
            'A' => 'Fast — top 80% of volume',
            'B' => 'Medium — next 15%',
            'C' => 'Slow — last 5%',
            'N' => 'No Sale in period',
        ];
        $lc = 2;
        foreach ($legend as $cls => $text) {
            $c1 = Coordinate::stringFromColumnIndex($lc);
            $c2 = Coordinate::stringFromColumnIndex($lc + 1);
            $sheet->mergeCells("{$c1}{$lg}:{$c2}{$lg}");
            $sheet->setCellValue("{$c1}{$lg}", "{$cls} = {$text}");
            $fill = self::CLASS_FILL[$cls];
            $sheet->getStyle("{$c1}{$lg}:{$c2}{$lg}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => $fill['fg']]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fill['bg']]],
            ]);
            $lc += 3;
        }

        // ---- Sheet setup ----
        $sheet->freezePane('D'.($hr + 1)); // keep rank/code/description + header visible
        $sheet->setShowGridlines(false);
        $setup = $sheet->getPageSetup();
        $setup->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $setup->setPaperSize(PageSetup::PAPERSIZE_LETTER);
        $setup->setFitToWidth(1);
        $setup->setFitToHeight(0);
        $setup->setRowsToRepeatAtTopByStartAndEnd($hr, $hr);
        $sheet->getPageMargins()->setLeft(0.3)->setRight(0.3)->setTop(0.4)->setBottom(0.5);
        $sheet->getHeaderFooter()->setOddFooter('&L&8Item Velocity Report&R&8Page &P of &N');
    }

    private static function buildSummarySheet(Worksheet $sheet, array $summary, array $meta): void
    {
        $sheet->setTitle('Summary');
        $sheet->setShowGridlines(false);

        $sheet->mergeCells('A1:F1');
        $sheet->setCellValue('A1', 'Velocity Summary by Class');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::NAVY]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->mergeCells('A2:F2');
        $sheet->setCellValue('A2', trim(($meta['company'] ?? '').'   •   Period: '.($meta['period'] ?? '').'   •   Ranked by '.(($summary['basis'] ?? 'qty') === 'sales' ? 'Invoice $' : 'Invoice Qty')));
        $sheet->getStyle('A2:F2')->applyFromArray([
            'font' => ['color' => ['rgb' => '334155']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::NAVY_SOFT]],
            'alignment' => ['indent' => 1],
        ]);

        $headers = ['Class', 'Meaning', 'Items', 'Invoice Qty', 'Invoice $', '% of Sales'];
        foreach ($headers as $i => $h) {
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($i + 1).'4', $h);
        }
        $sheet->getStyle('A4:F4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $meaning = [
            'A' => 'Fast mover — top 80% of volume',
            'B' => 'Medium — next 15% of volume',
            'C' => 'Slow — last 5% of volume',
            'N' => 'No sales in the period',
        ];
        $r = 5;
        $totalSales = max(0.0001, (float) $summary['sales']);
        foreach (($summary['by_class'] ?? []) as $cls => $c) {
            $fill = self::CLASS_FILL[$cls] ?? self::CLASS_FILL['N'];
            $sheet->setCellValue("A{$r}", $cls.' — '.$c['label']);
            $sheet->setCellValue("B{$r}", $meaning[$cls] ?? '');
            $sheet->setCellValue("C{$r}", (int) $c['items']);
            $sheet->setCellValue("D{$r}", (float) $c['qty']);
            $sheet->setCellValue("E{$r}", (float) $c['sales']);
            $sheet->setCellValue("F{$r}", (float) $c['sales'] / $totalSales);
            $sheet->getStyle("A{$r}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => $fill['fg']]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fill['bg']]],
            ]);
            $r++;
        }
        $end = $r - 1;
        $sheet->setCellValue("A{$r}", 'TOTAL');
        $sheet->setCellValue("C{$r}", "=SUM(C5:C{$end})");
        $sheet->setCellValue("D{$r}", "=SUM(D5:D{$end})");
        $sheet->setCellValue("E{$r}", "=SUM(E5:E{$end})");
        $sheet->setCellValue("F{$r}", "=SUM(F5:F{$end})");
        $sheet->getStyle("A{$r}:F{$r}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => self::NAVY]],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DBE4F0']],
            'borders' => ['top' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => self::NAVY]]],
        ]);

        $sheet->getStyle("C5:C{$r}")->getNumberFormat()->setFormatCode('#,##0');
        $sheet->getStyle("D5:D{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
        $sheet->getStyle("E5:E{$r}")->getNumberFormat()->setFormatCode('"$"#,##0.00');
        $sheet->getStyle("F5:F{$r}")->getNumberFormat()->setFormatCode('0.0%');
        $sheet->getStyle("A4:F{$r}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::BORDER);

        foreach (['A' => 18, 'B' => 34, 'C' => 10, 'D' => 14, 'E' => 16, 'F' => 12] as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }

    private static function writeCell(Worksheet $sheet, string $coord, mixed $val, string $type): void
    {
        if ($val === null || $val === '') {
            $sheet->setCellValueExplicit($coord, $type === 'days' ? '—' : '', DataType::TYPE_STRING);
            if ($type === 'days') {
                $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                $sheet->getStyle($coord)->getFont()->getColor()->setRGB('94A3B8');
            }

            return;
        }

        switch ($type) {
            case 'text':
                $sheet->setCellValueExplicit($coord, (string) $val, DataType::TYPE_STRING);
                break;
            case 'class':
                $sheet->setCellValueExplicit($coord, $val.' · '.(ItemVelocityReport::CLASS_LABELS[$val] ?? ''), DataType::TYPE_STRING);
                break;
            case 'date':
                $sheet->setCellValue($coord, \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel($val->copy()->startOfDay()));
                $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('m/d/yyyy');
                $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                break;
            default:
                $sheet->setCellValueExplicit($coord, (float) $val, DataType::TYPE_NUMERIC);
                $sheet->getStyle($coord)->getNumberFormat()->setFormatCode(self::format($type));
        }
    }

    private static function format(string $type): string
    {
        return match ($type) {
            'int' => '#,##0',
            'money' => '"$"#,##0.00',
            'pct' => '0.0%',
            'days' => '#,##0.0',
            default => '#,##0.00',
        };
    }

    /** Plain value for CSV. */
    private static function plain(mixed $val, string $type): string
    {
        if ($val === null) {
            return '';
        }

        return match ($type) {
            'text' => (string) $val,
            'class' => $val.' - '.(ItemVelocityReport::CLASS_LABELS[$val] ?? ''),
            'date' => $val->format('Y-m-d'),
            'int' => (string) (int) $val,
            'pct' => number_format((float) $val * 100, 2, '.', ''),
            'days' => number_format((float) $val, 1, '.', ''),
            default => number_format((float) $val, 2, '.', ''),
        };
    }
}
