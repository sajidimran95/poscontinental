<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CreditMemo;
use App\Models\InventoryReceiving;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\TobaccoStampInventory;
use App\Support\TobaccoItem;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use SimpleXMLElement;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Continental Wholesale MSA tobacco returns (Michigan Treasury Tobacco XML Guide):
 * 1. CigaretteSecondaryWholesalerReturn
 * 2. TobaccoSecondaryWholesalerReturn
 * 3. CigaretteUnclassifiedAcquirerReturn (+ stamp inventories R1–R6)
 * 4. TobaccoUnclassifiedAcquirerReturn
 */
class TobaccoXmlService
{
    /**
     * @param  Collection<int, InventoryReceiving>  $receivings
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, CreditMemo>  $creditMemos
     */
    public function build(
        ?Company $company,
        string $filerType,
        string $product,
        string $periodStart,
        string $periodEnd,
        Collection $receivings,
        Collection $invoices,
        Collection $creditMemos,
        ?TobaccoStampInventory $stamps = null,
        string $processType = 'T',
    ): string {
        $product = $product === 'otp' ? 'otp' : 'cigarettes';
        $filerType = $filerType === 'unclassified_acquirer' ? 'unclassified_acquirer' : 'secondary_wholesaler';
        $processType = strtoupper($processType) === 'P' ? 'P' : 'T';

        $issues = $this->readinessIssues($company, $filerType, $product, $stamps);
        if ($issues !== []) {
            throw new RuntimeException(implode(' ', $issues));
        }

        $fein = preg_replace('/\D+/', '', (string) $company->fein_no);
        $license = $company->msaLicenseNumber($product);
        $transmitter = preg_replace('/\D+/', '', (string) ($company->transmitter_account_number ?: $fein));
        $timestamp = now()->utc()->format('Y-m-d\TH:i:s\Z');
        $transmissionId = $fein.now()->format('YmdHis');

        $rootXml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Transmission xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"'
            .' xmlns="http://www.irs.gov/efile"'
            .' xsi:schemaLocation="http://www.irs.gov/efile ./ExtendedCommon/Transmission.xsd">'
            .'</Transmission>';
        $xml = new SimpleXMLElement($rootXml);

        $header = $xml->addChild('TransmissionHeader');
        // Portal schema (http://www.irs.gov/efile) requires this attribute on the header.
        $header->addAttribute('recordCount', '1');
        $header->addChild('Jurisdiction', 'MI');
        $header->addChild('TransmissionId', $transmissionId);
        $header->addChild('Timestamp', $timestamp);
        // Transmitter is a complex element: the portal expects <StateEIN> (or ETIN/EFIN) inside it, not text.
        $header->addChild('Transmitter')->addChild('StateEIN', $transmitter);
        $header->addChild('ProcessType', $processType);

        $filing = $xml->addChild('TobCigFiling');
        // SubmissionId is max 20 chars: keep the trailing 20 digits so the full YmdHis timestamp stays in it.
        $filing->addChild('SubmissionId', substr($transmissionId, -20));

        $returnHeader = $filing->addChild('TobaccoCigaretteHeader');
        $returnHeader->addChild('Jurisdiction', 'MI');
        $returnHeader->addChild('Timestamp', $timestamp);
        $returnHeader->addChild('TaxPeriodEndDate', $periodEnd);
        // AmendedReturnIndicator is an IRS CheckboxType (only "X" allowed); omit it on original returns.
        $returnHeader->addChild('TypeOfFiling', 'Original');
        $filer = $returnHeader->addChild('Filer');
        $filer->addChild('FEIN', $fein);

        $schedules = $this->buildScheduleRows($filerType, $product, $receivings, $invoices, $creditMemos);
        $returnNode = $filing->addChild($this->returnElementName($filerType, $product));
        // reportCurrency is a required attribute on the return, not a child element.
        $returnNode->addAttribute('reportCurrency', 'USD');
        $returnNode->addChild('StateLicenseNumber', $license);

        // Each schedule row is its own <CigSndWholeSchedule>/<TobSndWholeSchedule>/... element (no <Schedule> wrapper).
        $scheduleName = $this->scheduleParentName($filerType, $product);
        foreach ($schedules as $row) {
            $node = $returnNode->addChild($scheduleName);
            foreach ($row as $key => $value) {
                if ($key === 'Address') {
                    $addr = $node->addChild('Address');
                    $us = $addr->addChild('USAddress');
                    $us->addChild('AddressLine1', htmlspecialchars((string) ($value['AddressLine1'] ?? ''), ENT_XML1));
                    $us->addChild('City', htmlspecialchars((string) ($value['City'] ?? ''), ENT_XML1));
                    $us->addChild('State', htmlspecialchars((string) ($value['State'] ?? 'MI'), ENT_XML1));
                    $us->addChild('ZIPCode', htmlspecialchars((string) ($value['ZIPCode'] ?? ''), ENT_XML1));

                    continue;
                }
                $node->addChild($key, htmlspecialchars((string) $value, ENT_XML1));
            }
        }

        if ($filerType === 'unclassified_acquirer' && $product === 'cigarettes' && $stamps) {
            $this->appendStampInventory($returnNode, $stamps);
        }

        // Pretty-print like the accepted Michigan sample so portal errors point at a real line number.
        $dom = new \DOMDocument('1.0', 'utf-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;
        $dom->loadXML($xml->asXML() ?: '');

        return $dom->saveXML() ?: '';
    }

    /**
     * @return list<string>
     */
    public function readinessIssues(
        ?Company $company,
        string $filerType,
        string $product,
        ?TobaccoStampInventory $stamps = null,
    ): array {
        $issues = [];
        $product = $product === 'otp' ? 'otp' : 'cigarettes';
        $fein = preg_replace('/\D+/', '', (string) ($company?->fein_no ?? ''));
        $license = $company?->msaLicenseNumber($product) ?? '';
        $licenseLabel = $company?->msaLicenseLabel($product) ?? ($product === 'otp' ? 'Secondary Tob Number' : 'Secondary Cig Number');
        $transmitter = preg_replace('/\D+/', '', (string) ($company?->transmitter_account_number ?? ''));

        if (strlen($fein) !== 9) {
            $issues[] = 'Company FEIN must be 9 digits (File → Company Settings).';
        }
        if ($license === '') {
            $issues[] = $licenseLabel.' is required (File → Company Settings) for this MSA report.';
        }
        if ($transmitter === '' && strlen($fein) !== 9) {
            $issues[] = 'Transmitter (State Employer Account Number) is required.';
        }
        if ($filerType === 'unclassified_acquirer' && $product === 'cigarettes' && ! $stamps) {
            $issues[] = 'Stamp inventory for this period is required for Cigarette Unclassified Acquirer.';
        }

        return $issues;
    }

    public function returnElementName(string $filerType, string $product): string
    {
        return match (true) {
            $filerType === 'secondary_wholesaler' && $product === 'cigarettes' => 'CigaretteSecondaryWholesalerReturn',
            $filerType === 'secondary_wholesaler' && $product === 'otp' => 'TobaccoSecondaryWholesalerReturn',
            $filerType === 'unclassified_acquirer' && $product === 'cigarettes' => 'CigaretteUnclassifiedAcquirerReturn',
            default => 'TobaccoUnclassifiedAcquirerReturn',
        };
    }

    public function scheduleParentName(string $filerType, string $product): string
    {
        return match (true) {
            $filerType === 'secondary_wholesaler' && $product === 'cigarettes' => 'CigSndWholeSchedule',
            $filerType === 'secondary_wholesaler' && $product === 'otp' => 'TobSndWholeSchedule',
            $filerType === 'unclassified_acquirer' && $product === 'cigarettes' => 'CigUnAcqSchedule',
            default => 'TobUnAcqSchedule',
        };
    }

    /**
     * @return array{purchases: string, sales: string, returns: string}
     */
    public function scheduleCodes(string $filerType, string $product): array
    {
        if ($product === 'cigarettes') {
            return $filerType === 'unclassified_acquirer'
                ? ['purchases' => 'C101A', 'sales' => 'C108C', 'returns' => 'C101C']
                : ['purchases' => 'C101B', 'sales' => 'C108C', 'returns' => 'C101C'];
        }

        return $filerType === 'unclassified_acquirer'
            ? ['purchases' => 'T101A', 'sales' => 'T108C', 'returns' => 'T101C']
            : ['purchases' => 'T101B', 'sales' => 'T108C', 'returns' => 'T101C'];
    }

    /**
     * @param  Collection<int, InventoryReceiving>  $receivings
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, CreditMemo>  $creditMemos
     */
    public function buildTextReport(
        ?Company $company,
        string $filerType,
        string $product,
        string $periodStart,
        string $periodEnd,
        Collection $receivings,
        Collection $invoices,
        Collection $creditMemos,
        ?TobaccoStampInventory $stamps = null,
        string $processType = 'T',
    ): string {
        $product = $product === 'otp' ? 'otp' : 'cigarettes';
        $filerType = $filerType === 'unclassified_acquirer' ? 'unclassified_acquirer' : 'secondary_wholesaler';
        $processType = strtoupper($processType) === 'P' ? 'P' : 'T';
        $codes = $this->scheduleCodes($filerType, $product);
        $rows = $this->buildScheduleRows($filerType, $product, $receivings, $invoices, $creditMemos, false);
        $returnName = $this->returnElementName($filerType, $product);

        $lines = [];
        $lines[] = 'CONTINENTAL WHOLESALE — MSA TOBACCO REPORT';
        $lines[] = str_repeat('=', 72);
        $lines[] = 'Company: '.($company?->name ?? '');
        $lines[] = 'FEIN: '.($company?->fein_no ?? '');
        // OTP (tobacco) return → Secondary Tob Number; cigarette return → Secondary Cig Number.
        $lines[] = ($company?->msaLicenseLabel($product) ?? ($product === 'otp' ? 'Secondary Tob Number' : 'Secondary Cig Number'))
            .': '.($company?->msaLicenseNumber($product) ?? '');
        $lines[] = 'Return: '.$returnName;
        $lines[] = 'Filer Type: '.$filerType;
        $lines[] = 'Product: '.$product;
        $lines[] = 'Process Type: '.$processType.' ('.($processType === 'P' ? 'Production' : 'Test').')';
        $lines[] = 'Period: '.$periodStart.' to '.$periodEnd;
        $lines[] = 'Generated: '.now()->toDateTimeString();
        $lines[] = 'Schedule Codes: Purchases='.$codes['purchases'].' Sales='.$codes['sales'].' Returns='.$codes['returns'];
        $lines[] = str_repeat('-', 72);

        $sections = [
            $codes['purchases'] => 'PURCHASES',
            $codes['sales'] => 'SALES',
            $codes['returns'] => 'RETURNS',
        ];

        foreach ($sections as $code => $title) {
            $sectionRows = array_values(array_filter($rows, fn ($r) => ($r['ScheduleCode'] ?? '') === $code));
            $lines[] = '';
            $lines[] = $title.' ('.$code.') — '.count($sectionRows).' row(s)';
            $lines[] = str_repeat('-', 72);
            if ($sectionRows === []) {
                $lines[] = '(none)';

                continue;
            }
            $lines[] = sprintf(
                '%-10s %-12s %-14s %-12s %-22s %-8s %12s',
                'Date',
                'Invoice',
                'FEIN',
                'Brand',
                'Party',
                'Qty',
                $product === 'otp' ? 'Wholesale' : 'Packs'
            );
            foreach ($sectionRows as $row) {
                $qty = $row['PackCount'] ?? $row['StickCount'] ?? $row['TotalOz'] ?? '';
                $lines[] = sprintf(
                    '%-10s %-12s %-14s %-12s %-22s %-8s %12s',
                    $row['InvoiceDate'] ?? '',
                    mb_substr((string) ($row['InvoiceNumber'] ?? ''), 0, 12),
                    $row['PurchaserSellerFEIN'] ?? '',
                    $row['BrandCode'] ?? '',
                    mb_substr((string) ($row['PurchaserSellerName'] ?? ''), 0, 22),
                    $qty,
                    $product === 'otp' ? ($row['WholesalePrice'] ?? '0.00') : ($row['PackCount'] ?? '')
                );
            }
        }

        if ($filerType === 'unclassified_acquirer' && $product === 'cigarettes') {
            $lines[] = '';
            $lines[] = 'STAMP INVENTORY (AFFIXED / UNAFFIXED R1–R6)';
            $lines[] = str_repeat('-', 72);
            if (! $stamps) {
                $lines[] = '(no stamp inventory saved for this period)';
            } else {
                $matrix = $stamps->matrix();
                $lines[] = 'Period: '.optional($stamps->period_start)?->format('Y-m-d').' to '.optional($stamps->period_end)?->format('Y-m-d');
                $lines[] = sprintf('%-12s %8s %8s %8s %8s %8s %8s', 'Bucket', 'R1', 'R2', 'R3', 'R4', 'R5', 'R6');
                foreach ([
                    'Begin Unaff' => $matrix['beginning_unaffixed'],
                    'End Unaff' => $matrix['ending_unaffixed'],
                    'Begin Aff' => $matrix['beginning_affixed'],
                    'End Aff' => $matrix['ending_affixed'],
                ] as $label => $counts) {
                    $lines[] = sprintf(
                        '%-12s %8d %8d %8d %8d %8d %8d',
                        $label,
                        $counts['R1'] ?? 0,
                        $counts['R2'] ?? 0,
                        $counts['R3'] ?? 0,
                        $counts['R4'] ?? 0,
                        $counts['R5'] ?? 0,
                        $counts['R6'] ?? 0,
                    );
                }
            }
        }

        $lines[] = '';
        $lines[] = str_repeat('=', 72);
        $lines[] = 'End of MSA report';
        $lines[] = '';

        return implode(PHP_EOL, $lines);
    }

    private const XLSX_NAVY = '0F2942';

    private const XLSX_NAVY_SOFT = 'E8EEF6';

    private const XLSX_ACCENT = '1D4ED8';

    private const XLSX_BORDER = 'CBD5E1';

    private const XLSX_MUTED = '64748B';

    /**
     * Same State / MSA schedule data as XML, as a polished Excel (.xlsx) workbook.
     *
     * @param  Collection<int, InventoryReceiving>  $receivings
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, CreditMemo>  $creditMemos
     */
    public function downloadXlsx(
        ?Company $company,
        string $filerType,
        string $product,
        string $periodStart,
        string $periodEnd,
        Collection $receivings,
        Collection $invoices,
        Collection $creditMemos,
        ?TobaccoStampInventory $stamps = null,
        string $processType = 'T',
        string $filename = 'msa-state-report.xlsx',
    ): BinaryFileResponse {
        $product = $product === 'otp' ? 'otp' : 'cigarettes';
        $filerType = $filerType === 'unclassified_acquirer' ? 'unclassified_acquirer' : 'secondary_wholesaler';
        $processType = strtoupper($processType) === 'P' ? 'P' : 'T';
        $codes = $this->scheduleCodes($filerType, $product);
        $rows = $this->buildScheduleRows($filerType, $product, $receivings, $invoices, $creditMemos, false);
        $returnName = $this->returnElementName($filerType, $product);

        $purchaseRows = array_values(array_filter($rows, fn ($r) => ($r['ScheduleCode'] ?? '') === $codes['purchases']));
        $saleRows = array_values(array_filter($rows, fn ($r) => ($r['ScheduleCode'] ?? '') === $codes['sales']));
        $returnRows = array_values(array_filter($rows, fn ($r) => ($r['ScheduleCode'] ?? '') === $codes['returns']));

        $companyName = (string) ($company?->name ?? 'Continental Wholesale');
        $licenseLabel = (string) ($company?->msaLicenseLabel($product) ?? ($product === 'otp' ? 'Secondary Tob Number' : 'Secondary Cig Number'));
        $licenseNo = (string) ($company?->msaLicenseNumber($product) ?? '');
        $productLabel = $product === 'otp' ? 'OTP / Tobacco' : 'Cigarettes';
        $filerLabel = $filerType === 'unclassified_acquirer' ? 'Unclassified Acquirer' : 'Secondary Wholesaler';
        $processLabel = $processType === 'P' ? 'Production' : 'Test';

        $meta = [
            'company' => $companyName,
            'fein' => (string) ($company?->fein_no ?? ''),
            'license_label' => $licenseLabel,
            'license' => $licenseNo,
            'return' => $returnName,
            'filer' => $filerLabel,
            'product' => $productLabel,
            'process' => $processLabel,
            'period' => $periodStart.'  →  '.$periodEnd,
            'generated' => now()->format('M j, Y g:i A'),
            'purchases_code' => $codes['purchases'],
            'sales_code' => $codes['sales'],
            'returns_code' => $codes['returns'],
            'purchase_count' => count($purchaseRows),
            'sale_count' => count($saleRows),
            'return_count' => count($returnRows),
            'purchase_qty' => $this->sumScheduleQty($purchaseRows, $product),
            'sale_qty' => $this->sumScheduleQty($saleRows, $product),
            'return_qty' => $this->sumScheduleQty($returnRows, $product),
        ];

        $book = new Spreadsheet;
        $book->getProperties()
            ->setTitle('MSA State Report — '.$companyName)
            ->setCreator($companyName)
            ->setDescription('Michigan MSA tobacco state schedule export');
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        $this->buildXlsxSummarySheet($book->getActiveSheet(), $meta, $product);
        $columns = $this->xlsxScheduleColumns($product);

        foreach ([
            'Purchases' => [$purchaseRows, $codes['purchases'], '1E40AF'],
            'Sales' => [$saleRows, $codes['sales'], '166534'],
            'Returns' => [$returnRows, $codes['returns'], '9A3412'],
        ] as $title => [$sectionRows, $code, $accent]) {
            $sheet = $book->createSheet();
            $this->buildXlsxScheduleSheet(
                $sheet,
                $title,
                (string) $code,
                (string) $accent,
                $columns,
                $sectionRows,
                $meta,
                $product,
            );
        }

        if ($filerType === 'unclassified_acquirer' && $product === 'cigarettes') {
            $this->buildXlsxStampSheet($book->createSheet(), $stamps, $meta);
        }

        $book->setActiveSheetIndex(0);

        $filename = preg_replace('/[^A-Za-z0-9._-]+/', '_', $filename) ?: 'msa-state-report.xlsx';
        if (! str_ends_with(strtolower($filename), '.xlsx')) {
            $filename .= '.xlsx';
        }
        $tmp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'msa-xlsx-'.uniqid('', true).'.xlsx';
        $writer = new Xlsx($book);
        $writer->setPreCalculateFormulas(false);
        $writer->save($tmp);
        $book->disconnectWorksheets();
        unset($book);

        return response()->download($tmp, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function buildXlsxSummarySheet(Worksheet $sheet, array $meta, string $product): void
    {
        $sheet->setTitle('Summary');
        $sheet->getSheetView()->setZoomScale(110);
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_PORTRAIT)->setFitToPage(true)->setFitToWidth(1)->setFitToHeight(0);
        $sheet->getPageMargins()->setTop(0.4)->setBottom(0.4)->setLeft(0.4)->setRight(0.4);

        $sheet->mergeCells('A1:F1');
        $sheet->setCellValue('A1', 'Continental Wholesale — MSA State Report');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 20, 'color' => ['rgb' => 'FFFFFF'], 'name' => 'Calibri'],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::XLSX_NAVY]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(36);

        $sheet->mergeCells('A2:F2');
        $sheet->setCellValue('A2', $meta['product'].'  ·  '.$meta['filer'].'  ·  '.$meta['process'].'  ·  Period '.$meta['period']);
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['size' => 11, 'color' => ['rgb' => '1E293B']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::XLSX_NAVY_SOFT]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(22);

        $sheet->mergeCells('A3:F3');
        $sheet->setCellValue('A3', 'Generated '.$meta['generated'].'  ·  Michigan Treasury schedule (same data as XML e-file)');
        $sheet->getStyle('A3')->applyFromArray([
            'font' => ['size' => 9, 'color' => ['rgb' => self::XLSX_MUTED], 'italic' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::XLSX_NAVY_SOFT]],
            'alignment' => ['indent' => 1],
        ]);

        $details = [
            ['Company', $meta['company']],
            ['FEIN', $meta['fein']],
            [$meta['license_label'], $meta['license']],
            ['Return type', $meta['return']],
            ['Schedule codes', 'Purchases '.$meta['purchases_code'].'  ·  Sales '.$meta['sales_code'].'  ·  Returns '.$meta['returns_code']],
        ];
        $r = 5;
        $sheet->setCellValue('A'.$r, 'REPORT DETAILS');
        $sheet->mergeCells('A'.$r.':B'.$r);
        $sheet->getStyle('A'.$r)->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => self::XLSX_ACCENT]],
        ]);
        $r = 6;
        foreach ($details as [$label, $value]) {
            $sheet->setCellValueExplicit('A'.$r, (string) $label, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('B'.$r, (string) $value, DataType::TYPE_STRING);
            $sheet->getStyle('A'.$r)->getFont()->setBold(true)->getColor()->setRGB('334155');
            $sheet->getStyle('B'.$r)->getFont()->getColor()->setRGB('0F172A');
            $sheet->getStyle('A'.$r.':B'.$r)->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $r % 2 === 0 ? 'F8FAFC' : 'FFFFFF']],
                'borders' => ['bottom' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => self::XLSX_BORDER]]],
            ]);
            $r++;
        }

        $kpiRow = $r + 1;
        $sheet->setCellValue('A'.$kpiRow, 'PERIOD TOTALS');
        $sheet->mergeCells('A'.$kpiRow.':F'.$kpiRow);
        $sheet->getStyle('A'.$kpiRow)->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => self::XLSX_ACCENT]],
        ]);

        $qtyLabel = $product === 'otp' ? 'Wholesale $' : 'Packs';
        $kpis = [
            ['Purchases', (int) $meta['purchase_count'], (float) $meta['purchase_qty'], '1E40AF', 'DBEAFE'],
            ['Sales', (int) $meta['sale_count'], (float) $meta['sale_qty'], '166534', 'DCFCE7'],
            ['Returns', (int) $meta['return_count'], (float) $meta['return_qty'], '9A3412', 'FFEDD5'],
        ];
        $labelRow = $kpiRow + 1;
        $valueRow = $kpiRow + 2;
        $subRow = $kpiRow + 3;
        foreach ($kpis as $i => [$title, $count, $qty, $fg, $bg]) {
            $c1 = Coordinate::stringFromColumnIndex($i * 2 + 1);
            $c2 = Coordinate::stringFromColumnIndex($i * 2 + 2);
            $sheet->mergeCells("{$c1}{$labelRow}:{$c2}{$labelRow}");
            $sheet->mergeCells("{$c1}{$valueRow}:{$c2}{$valueRow}");
            $sheet->mergeCells("{$c1}{$subRow}:{$c2}{$subRow}");
            $sheet->setCellValue("{$c1}{$labelRow}", strtoupper((string) $title));
            $sheet->setCellValue("{$c1}{$valueRow}", $count.' rows');
            $qtyText = $product === 'otp'
                ? '$'.number_format($qty, 2)
                : number_format($qty, 0).' '.$qtyLabel;
            $sheet->setCellValue("{$c1}{$subRow}", $qtyText);
            $sheet->getStyle("{$c1}{$labelRow}:{$c2}{$subRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]],
                'borders' => ['outline' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => $fg]]],
            ]);
            $sheet->getStyle("{$c1}{$labelRow}")->getFont()->setBold(true)->setSize(9)->getColor()->setRGB($fg);
            $sheet->getStyle("{$c1}{$valueRow}")->getFont()->setBold(true)->setSize(16)->getColor()->setRGB(self::XLSX_NAVY);
            $sheet->getStyle("{$c1}{$subRow}")->getFont()->setSize(10)->getColor()->setRGB(self::XLSX_MUTED);
        }
        $sheet->getRowDimension($labelRow)->setRowHeight(18);
        $sheet->getRowDimension($valueRow)->setRowHeight(28);
        $sheet->getRowDimension($subRow)->setRowHeight(20);

        $noteRow = $subRow + 2;
        $sheet->mergeCells('A'.$noteRow.':F'.$noteRow);
        $sheet->setCellValue('A'.$noteRow, 'Tip: Use the Purchases / Sales / Returns sheets for line detail. Download XML from the MSA Report page when filing with Michigan Treasury.');
        $sheet->getStyle('A'.$noteRow)->applyFromArray([
            'font' => ['size' => 9, 'italic' => true, 'color' => ['rgb' => self::XLSX_MUTED]],
            'alignment' => ['wrapText' => true, 'indent' => 1],
        ]);
        $sheet->getRowDimension($noteRow)->setRowHeight(32);

        foreach (range(1, 6) as $c) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth($c <= 2 ? 28 : 16);
        }
        $sheet->getColumnDimension('B')->setWidth(42);
    }

    /**
     * @return list<array{0: string, 1: string, 2: string, 3: float}>
     */
    protected function xlsxScheduleColumns(string $product): array
    {
        if ($product === 'cigarettes') {
            return [
                ['Code', 'ScheduleCode', 'text', 10],
                ['Date received', 'DateReceived', 'text', 13],
                ['Invoice date', 'InvoiceDate', 'text', 12],
                ['Invoice #', 'InvoiceNumber', 'text', 14],
                ['FEIN', 'PurchaserSellerFEIN', 'text', 12],
                ['Party name', 'PurchaserSellerName', 'text', 28],
                ['Brand', 'BrandCode', 'text', 10],
                ['Pack size', 'CigPackSize', 'int', 10],
                ['Pack count', 'PackCount', 'int', 11],
                ['Address', 'AddressLine1', 'text', 28],
                ['City', 'City', 'text', 16],
                ['St', 'State', 'text', 5],
                ['ZIP', 'ZIPCode', 'text', 10],
            ];
        }

        return [
            ['Code', 'ScheduleCode', 'text', 10],
            ['Date', 'DateReceivedOrSold', 'text', 12],
            ['Invoice date', 'InvoiceDate', 'text', 12],
            ['Invoice #', 'InvoiceNumber', 'text', 14],
            ['FEIN', 'PurchaserSellerFEIN', 'text', 12],
            ['Party name', 'PurchaserSellerName', 'text', 28],
            ['Brand', 'BrandCode', 'text', 10],
            ['Wholesale $', 'WholesalePrice', 'money', 12],
            ['Total oz', 'TotalOz', 'decimal', 10],
            ['Sticks', 'StickCount', 'int', 10],
            ['Address', 'AddressLine1', 'text', 28],
            ['City', 'City', 'text', 16],
            ['St', 'State', 'text', 5],
            ['ZIP', 'ZIPCode', 'text', 10],
        ];
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: float}>  $columns
     * @param  list<array<string, mixed>>  $sectionRows
     * @param  array<string, mixed>  $meta
     */
    protected function buildXlsxScheduleSheet(
        Worksheet $sheet,
        string $title,
        string $code,
        string $accent,
        array $columns,
        array $sectionRows,
        array $meta,
        string $product,
    ): void {
        $sheet->setTitle(mb_substr($title, 0, 31));
        $n = count($columns);
        $last = Coordinate::stringFromColumnIndex($n);
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToPage(true)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageMargins()->setTop(0.35)->setBottom(0.35)->setLeft(0.35)->setRight(0.35);
        $sheet->getHeaderFooter()->setOddFooter('&L'.$meta['company'].'&CPage &P of &N&R'.$meta['period']);

        $sheet->mergeCells("A1:{$last}1");
        $sheet->setCellValue('A1', $title.'  ·  Schedule '.$code);
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $accent]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $sheet->mergeCells("A2:{$last}2");
        $sheet->setCellValue('A2', $meta['company'].'  ·  '.$meta['product'].'  ·  '.$meta['period'].'  ·  '.count($sectionRows).' row(s)');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['size' => 10, 'color' => ['rgb' => '1E293B']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::XLSX_NAVY_SOFT]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(20);

        $hr = 4;
        foreach ($columns as $i => [$label, , $type, $width]) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValueExplicit("{$col}{$hr}", $label, DataType::TYPE_STRING);
            $sheet->getColumnDimension($col)->setWidth($width);
            $sheet->getStyle("{$col}{$hr}")->getAlignment()->setHorizontal(
                in_array($type, ['int', 'money', 'decimal'], true)
                    ? Alignment::HORIZONTAL_RIGHT
                    : Alignment::HORIZONTAL_LEFT
            );
        }
        $sheet->getStyle("A{$hr}:{$last}{$hr}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::XLSX_NAVY]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '94A3B8']]],
        ]);
        $sheet->getRowDimension($hr)->setRowHeight(24);

        $r = $hr + 1;
        $first = $r;
        if ($sectionRows === []) {
            $sheet->mergeCells("A{$r}:{$last}{$r}");
            $sheet->setCellValue("A{$r}", 'No '.$title.' rows in this period.');
            $sheet->getStyle("A{$r}")->applyFromArray([
                'font' => ['italic' => true, 'color' => ['rgb' => self::XLSX_MUTED]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $sheet->getRowDimension($r)->setRowHeight(28);
            $sheet->freezePane('A5');

            return;
        }

        foreach ($sectionRows as $row) {
            $flat = $this->flattenScheduleRowForXlsx($row, $product);
            foreach ($columns as $i => [, $key, $type]) {
                $col = Coordinate::stringFromColumnIndex($i + 1);
                $coord = "{$col}{$r}";
                $val = $flat[$key] ?? '';
                if ($type === 'int' && $val !== '' && is_numeric($val)) {
                    $sheet->setCellValue($coord, (int) $val);
                    $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0');
                    $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                } elseif ($type === 'money' && $val !== '' && is_numeric($val)) {
                    $sheet->setCellValue($coord, (float) $val);
                    $sheet->getStyle($coord)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_CURRENCY_USD);
                    $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                } elseif ($type === 'decimal' && $val !== '' && is_numeric($val)) {
                    $sheet->setCellValue($coord, (float) $val);
                    $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0.00');
                    $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                } else {
                    $sheet->setCellValueExplicit($coord, (string) $val, DataType::TYPE_STRING);
                }
            }
            if ($r % 2 === 1) {
                $sheet->getStyle("A{$r}:{$last}{$r}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setRGB('F1F5F9');
            }
            $r++;
        }
        $lastData = $r - 1;

        $sheet->getStyle("A{$first}:{$last}{$lastData}")->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_HAIR, 'color' => ['rgb' => self::XLSX_BORDER]]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // Totals row
        $sheet->setCellValue("A{$r}", 'TOTAL');
        $sheet->getStyle("A{$r}")->getFont()->setBold(true);
        if ($product === 'cigarettes') {
            $packCol = Coordinate::stringFromColumnIndex(9); // Pack count
            $sheet->setCellValue("{$packCol}{$r}", '=SUM('.$packCol.$first.':'.$packCol.$lastData.')');
            $sheet->getStyle("{$packCol}{$r}")->getNumberFormat()->setFormatCode('#,##0');
            $sheet->getStyle("{$packCol}{$r}")->getFont()->setBold(true);
        } else {
            $moneyCol = Coordinate::stringFromColumnIndex(8);
            $sheet->setCellValue("{$moneyCol}{$r}", '=SUM('.$moneyCol.$first.':'.$moneyCol.$lastData.')');
            $sheet->getStyle("{$moneyCol}{$r}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_CURRENCY_USD);
            $sheet->getStyle("{$moneyCol}{$r}")->getFont()->setBold(true);
        }
        $sheet->getStyle("A{$r}:{$last}{$r}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FEF3C7']],
            'borders' => ['outline' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => 'D97706']]],
            'font' => ['bold' => true],
        ]);
        $sheet->getRowDimension($r)->setRowHeight(22);

        $sheet->setAutoFilter("A{$hr}:{$last}{$lastData}");
        $sheet->freezePane('A5');
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function buildXlsxStampSheet(Worksheet $sheet, ?TobaccoStampInventory $stamps, array $meta): void
    {
        $sheet->setTitle('Stamp Inventory');
        $sheet->mergeCells('A1:G1');
        $sheet->setCellValue('A1', 'Stamp Inventory (Affixed / Unaffixed R1–R6)');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '7C3AED']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'indent' => 1],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);

        $sheet->mergeCells('A2:G2');
        $sheet->setCellValue('A2', $meta['company'].'  ·  '.$meta['period']);
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EDE9FE']],
            'alignment' => ['indent' => 1],
        ]);

        $headers = ['Bucket', 'R1', 'R2', 'R3', 'R4', 'R5', 'R6'];
        foreach ($headers as $c => $label) {
            $col = Coordinate::stringFromColumnIndex($c + 1);
            $sheet->setCellValueExplicit($col.'4', $label, DataType::TYPE_STRING);
            $sheet->getColumnDimension($col)->setWidth($c === 0 ? 22 : 10);
        }
        $sheet->getStyle('A4:G4')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::XLSX_NAVY]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        if (! $stamps) {
            $sheet->mergeCells('A5:G5');
            $sheet->setCellValue('A5', 'No stamp inventory saved for this period.');
            $sheet->getStyle('A5')->getFont()->setItalic(true)->getColor()->setRGB(self::XLSX_MUTED);

            return;
        }

        $matrix = $stamps->matrix();
        $r = 5;
        foreach ([
            'Beginning Unaffixed' => $matrix['beginning_unaffixed'] ?? [],
            'Ending Unaffixed' => $matrix['ending_unaffixed'] ?? [],
            'Beginning Affixed' => $matrix['beginning_affixed'] ?? [],
            'Ending Affixed' => $matrix['ending_affixed'] ?? [],
        ] as $label => $counts) {
            $sheet->setCellValueExplicit('A'.$r, $label, DataType::TYPE_STRING);
            foreach (['R1', 'R2', 'R3', 'R4', 'R5', 'R6'] as $i => $rk) {
                $coord = Coordinate::stringFromColumnIndex($i + 2).$r;
                $sheet->setCellValue($coord, (int) ($counts[$rk] ?? 0));
                $sheet->getStyle($coord)->getNumberFormat()->setFormatCode('#,##0');
                $sheet->getStyle($coord)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            }
            if ($r % 2 === 1) {
                $sheet->getStyle('A'.$r.':G'.$r)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()
                    ->setRGB('F5F3FF');
            }
            $r++;
        }
        $sheet->getStyle('A5:G'.($r - 1))->applyFromArray([
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => self::XLSX_BORDER]]],
        ]);
        $sheet->freezePane('A5');
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    protected function sumScheduleQty(array $rows, string $product): float
    {
        $sum = 0.0;
        foreach ($rows as $row) {
            if ($product === 'otp') {
                $sum += (float) ($row['WholesalePrice'] ?? 0);
            } else {
                $sum += (float) ($row['PackCount'] ?? 0);
            }
        }

        return $sum;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string>
     */
    protected function flattenScheduleRowForXlsx(array $row, string $product): array
    {
        $addr = is_array($row['Address'] ?? null) ? $row['Address'] : [];

        if ($product === 'cigarettes') {
            return [
                'ScheduleCode' => (string) ($row['ScheduleCode'] ?? ''),
                'DateReceived' => (string) ($row['DateReceived'] ?? ''),
                'InvoiceDate' => (string) ($row['InvoiceDate'] ?? ''),
                'InvoiceNumber' => (string) ($row['InvoiceNumber'] ?? ''),
                'PurchaserSellerFEIN' => (string) ($row['PurchaserSellerFEIN'] ?? ''),
                'PurchaserSellerName' => (string) ($row['PurchaserSellerName'] ?? ''),
                'BrandCode' => (string) ($row['BrandCode'] ?? ''),
                'CigPackSize' => (string) ($row['CigPackSize'] ?? ''),
                'PackCount' => (string) ($row['PackCount'] ?? ''),
                'AddressLine1' => (string) ($addr['AddressLine1'] ?? ''),
                'City' => (string) ($addr['City'] ?? ''),
                'State' => (string) ($addr['State'] ?? ''),
                'ZIPCode' => (string) ($addr['ZIPCode'] ?? ''),
            ];
        }

        return [
            'ScheduleCode' => (string) ($row['ScheduleCode'] ?? ''),
            'DateReceivedOrSold' => (string) ($row['DateReceivedOrSold'] ?? ''),
            'InvoiceDate' => (string) ($row['InvoiceDate'] ?? ''),
            'InvoiceNumber' => (string) ($row['InvoiceNumber'] ?? ''),
            'PurchaserSellerFEIN' => (string) ($row['PurchaserSellerFEIN'] ?? ''),
            'PurchaserSellerName' => (string) ($row['PurchaserSellerName'] ?? ''),
            'BrandCode' => (string) ($row['BrandCode'] ?? ''),
            'WholesalePrice' => (string) ($row['WholesalePrice'] ?? ''),
            'TotalOz' => (string) ($row['TotalOz'] ?? ''),
            'StickCount' => (string) ($row['StickCount'] ?? ''),
            'AddressLine1' => (string) ($addr['AddressLine1'] ?? ''),
            'City' => (string) ($addr['City'] ?? ''),
            'State' => (string) ($addr['State'] ?? ''),
            'ZIPCode' => (string) ($addr['ZIPCode'] ?? ''),
        ];
    }

    /**
     * @param  Collection<int, InventoryReceiving>  $receivings
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, CreditMemo>  $creditMemos
     * @return list<array<string, mixed>>
     */
    public function buildScheduleRows(
        string $filerType,
        string $product,
        Collection $receivings,
        Collection $invoices,
        Collection $creditMemos,
        bool $strictFein = true,
    ): array {
        $codes = $this->scheduleCodes($filerType, $product);
        $rows = [];
        $missingFeinNames = [];

        foreach ($receivings as $receiving) {
            $supplier = $receiving->supplier;
            foreach ($receiving->lines as $line) {
                $item = $line->item;
                if (! $this->itemMatchesProduct($item, $product)) {
                    continue;
                }
                $qty = (float) ($line->qty_received ?: $line->qty_ordered);
                if ($qty <= 0) {
                    continue;
                }
                $row = $this->scheduleRow(
                    $codes['purchases'],
                    optional($receiving->receipt_date)?->format('Y-m-d') ?: '',
                    optional($receiving->receipt_date)?->format('Y-m-d') ?: '',
                    (string) ($receiving->receipt_number ?: $receiving->id),
                    $supplier?->fein_no,
                    $supplier?->name,
                    $supplier?->address,
                    $supplier?->city,
                    $supplier?->state,
                    $supplier?->zip_code,
                    $item,
                    $qty,
                    (float) ($line->unit_cost ?? 0),
                    $product,
                    $strictFein,
                    $missingFeinNames,
                );
                if ($row !== null) {
                    $rows[] = $row;
                }
            }
        }

        foreach ($invoices as $invoice) {
            $customer = $invoice->customer;
            $invoiceDate = optional($invoice->invoice_date)?->format('Y-m-d') ?: '';
            foreach ($invoice->salesOrder?->lines ?? [] as $line) {
                $item = $line->item;
                if (! $this->itemMatchesProduct($item, $product)) {
                    continue;
                }
                $qty = (float) $line->qty_ordered;
                if ($qty <= 0) {
                    continue;
                }
                $row = $this->scheduleRow(
                    $codes['sales'],
                    $invoiceDate,
                    $invoiceDate,
                    (string) $invoice->invoice_number,
                    $customer?->fein_no,
                    $customer?->company_name ?: $customer?->contact,
                    $customer?->address,
                    $customer?->city,
                    $customer?->state,
                    $customer?->zip_code,
                    $item,
                    $qty,
                    (float) $line->price,
                    $product,
                    $strictFein,
                    $missingFeinNames,
                );
                if ($row !== null) {
                    $rows[] = $row;
                }
            }
        }

        foreach ($creditMemos as $memo) {
            $customer = $memo->customer;
            $memoDate = optional($memo->memo_date)?->format('Y-m-d') ?: '';
            foreach ($memo->lines as $line) {
                $item = $line->item;
                if (! $this->itemMatchesProduct($item, $product)) {
                    continue;
                }
                $qty = (float) $line->qty;
                if ($qty <= 0) {
                    continue;
                }
                $row = $this->scheduleRow(
                    $codes['returns'],
                    $memoDate,
                    $memoDate,
                    (string) $memo->memo_number,
                    $customer?->fein_no,
                    $customer?->company_name ?: $customer?->contact,
                    $customer?->address,
                    $customer?->city,
                    $customer?->state,
                    $customer?->zip_code,
                    $item,
                    $qty,
                    (float) $line->price,
                    $product,
                    $strictFein,
                    $missingFeinNames,
                );
                if ($row !== null) {
                    $rows[] = $row;
                }
            }
        }

        if ($strictFein && $missingFeinNames !== []) {
            $names = array_values(array_unique($missingFeinNames));
            throw new RuntimeException(
                'A 9-digit FEIN is required for every supplier and customer on this MSA report. Add FEIN on Sales → Customers (or Purchasing → Suppliers) for: '.implode(', ', $names).'.'
            );
        }

        return $this->mergeDuplicateRows($rows);
    }

    /**
     * Michigan rejects a return when two schedule rows share Invoice + Brand Code + FEIN (+ Pack Size for cigarettes)
     * ("combination matches prior schedule"), so lines of one invoice with the same brand are summed into one row.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    protected function mergeDuplicateRows(array $rows): array
    {
        $merged = [];

        foreach ($rows as $row) {
            $key = implode('|', [
                $row['ScheduleCode'] ?? '',
                strtoupper((string) ($row['InvoiceNumber'] ?? '')),
                $row['BrandCode'] ?? '',
                $row['PurchaserSellerFEIN'] ?? '',
                $row['CigPackSize'] ?? '',
            ]);

            if (! isset($merged[$key])) {
                $merged[$key] = $row;

                continue;
            }

            $existing = $merged[$key];
            $address = $existing['Address'] ?? null;
            unset($existing['Address']);

            if (isset($row['PackCount'])) {
                $existing['PackCount'] = (string) ((int) ($existing['PackCount'] ?? 0) + (int) $row['PackCount']);
            }
            if (isset($row['WholesalePrice'])) {
                $existing['WholesalePrice'] = number_format((float) ($existing['WholesalePrice'] ?? 0) + (float) $row['WholesalePrice'], 2, '.', '');
            }
            if (isset($row['TotalOz']) || isset($existing['TotalOz'])) {
                $existing['TotalOz'] = number_format((float) ($existing['TotalOz'] ?? 0) + (float) ($row['TotalOz'] ?? 0), 2, '.', '');
            }
            if (isset($row['StickCount']) || isset($existing['StickCount'])) {
                $existing['StickCount'] = (string) ((int) ($existing['StickCount'] ?? 0) + (int) ($row['StickCount'] ?? 0));
            }

            // Keep XSD element order: TotalOz before StickCount, Address last.
            foreach (['TotalOz', 'StickCount'] as $field) {
                if (isset($existing[$field])) {
                    $value = $existing[$field];
                    unset($existing[$field]);
                    $existing[$field] = $value;
                }
            }
            if ($address !== null) {
                $existing['Address'] = $address;
            }

            $merged[$key] = $existing;
        }

        return array_values($merged);
    }

    protected function itemMatchesProduct(?Item $item, string $product): bool
    {
        return TobaccoItem::matchesProduct($item, $product);
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function scheduleRow(
        string $scheduleCode,
        string $dateReceivedOrSold,
        string $invoiceDate,
        string $invoiceNumber,
        ?string $fein,
        ?string $name,
        ?string $address,
        ?string $city,
        ?string $state,
        ?string $zip,
        ?Item $item,
        float $qty,
        float $unitPrice,
        string $product,
        bool $strictFein = true,
        array &$missingFeinNames = [],
    ): ?array {
        $dateReceivedOrSold = $dateReceivedOrSold ?: ($invoiceDate ?: now()->toDateString());
        $invoiceDate = $invoiceDate ?: $dateReceivedOrSold;
        $partyFein = preg_replace('/\D+/', '', (string) $fein);
        if (strlen($partyFein) !== 9) {
            if ($strictFein) {
                $missingFeinNames[] = trim((string) ($name ?: 'UNKNOWN')) ?: 'UNKNOWN';
            }

            return null;
        }

        $brand = $this->brandCode($item, $product);
        $partyName = mb_substr((string) ($name ?: 'UNKNOWN'), 0, 50);
        $invoiceNo = mb_substr($invoiceNumber, 0, 30);
        $addr = [
            'AddressLine1' => $this->streetAddress($address),
            'City' => $this->city($city),
            'State' => strtoupper(mb_substr(trim((string) ($state ?: 'MI')), 0, 2)),
            'ZIPCode' => $this->zipCode($zip),
        ];

        if ($product === 'cigarettes') {
            return [
                'ScheduleCode' => $scheduleCode,
                'DateReceived' => $dateReceivedOrSold,
                'InvoiceDate' => $invoiceDate,
                'InvoiceNumber' => $invoiceNo,
                'PurchaserSellerFEIN' => $partyFein,
                'PurchaserSellerName' => $partyName,
                'BrandCode' => mb_substr($brand, 0, 16),
                'CigPackSize' => (string) $this->cigarettePackSize($item),
                'PackCount' => (string) max(1, (int) round($qty)),
                'Address' => $addr,
            ];
        }

        $row = [
            'ScheduleCode' => $scheduleCode,
            'DateReceivedOrSold' => $dateReceivedOrSold,
            'InvoiceDate' => $invoiceDate,
            'InvoiceNumber' => $invoiceNo,
            'PurchaserSellerFEIN' => $partyFein,
            'PurchaserSellerName' => $partyName,
            'BrandCode' => mb_substr($brand, 0, 16),
            'WholesalePrice' => number_format(round($qty * $unitPrice, 2), 2, '.', ''),
        ];

        $type = strtolower((string) ($item?->tobacco_product_type ?? ''));
        if (in_array($type, ['ryo'], true) || (float) ($item?->tobacco_total_oz ?? 0) > 0) {
            $row['TotalOz'] = number_format(max(0, (float) ($item?->tobacco_total_oz ?: 0) * $qty), 2, '.', '');
        }
        // Stick Count on other cigar items is for the MSA file (sticks per box), so the
        // Michigan return keeps sending StickCount only for premium cigars and OTP, as before.
        if (in_array($type, ['pc1', 'premium_cigar'], true)
            || ((int) ($item?->tobacco_stick_count ?? 0) > 0 && $type === 'otp')) {
            $row['StickCount'] = (string) max(0, (int) (($item?->tobacco_stick_count ?: 0) * $qty));
        }
        $row['Address'] = $addr;

        return $row;
    }

    /**
     * BrandCode is a closed list in MI_TobCigEnumerations.xsd (TobCigBrandCode); anything else rejects the whole file,
     * so unknown codes fall back to the generic CIG / OTP code.
     */
    protected function brandCode(?Item $item, string $product): string
    {
        $default = $product === 'cigarettes' ? 'CIG' : 'OTP';
        $code = strtoupper(trim((string) ($item?->tobacco_brand_code ?? '')));
        if (preg_match('/^\d{1,2}$/', $code)) {
            $code = str_pad($code, 3, '0', STR_PAD_LEFT);
        }

        return preg_match('/^(034|058|075|092|093|095|096|097|098|100|101|102|106|CIG|OTP|PC1)(M1|M2)?$/', $code) ? $code : $default;
    }

    /**
     * TobCigStreetAddressType only allows letters, digits, "-", "/" and single spaces (no commas, leading/trailing spaces),
     * so "1234 W. 8 Mile Rd., Suite #5" becomes "1234 W 8 Mile Rd Suite 5".
     */
    protected function streetAddress(?string $address): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Za-z0-9\-\/ ]+/', ' ', (string) $address)));
        $clean = trim((string) preg_replace('/^[^A-Za-z0-9]+/', '', mb_substr($clean, 0, 255)));

        return $clean !== '' ? $clean : 'UNKNOWN';
    }

    /**
     * TobCigCityType: letters with single spaces, max 22 chars, must end in a letter ("St. Clair Shores" is kept as "St Clair Shores").
     */
    protected function city(?string $city): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Za-z ]+/', ' ', (string) $city)));
        $clean = trim(mb_substr($clean, 0, 22));

        return $clean !== '' ? $clean : 'UNKNOWN';
    }

    /**
     * ZIPCodeType: 5 or 9 digits ("48080-1234" → "480801234").
     */
    protected function zipCode(?string $zip): string
    {
        $digits = preg_replace('/\D+/', '', (string) $zip) ?: '';

        return match (true) {
            strlen($digits) >= 9 => substr($digits, 0, 9),
            strlen($digits) >= 5 => substr($digits, 0, 5),
            default => '00000',
        };
    }

    protected function cigarettePackSize(?Item $item): int
    {
        $packSize = (int) ($item?->cigarette_pack_size ?: 20);

        return in_array($packSize, [20, 25], true) ? $packSize : 20;
    }

    protected function appendStampInventory(SimpleXMLElement $returnNode, TobaccoStampInventory $stamps): void
    {
        $matrix = $stamps->matrix();

        foreach ([
            'BeginningUnaffixedInventory' => 'beginning_unaffixed',
            'EndingUnaffixedInventory' => 'ending_unaffixed',
            'BeginningAffixedInventory' => 'beginning_affixed',
            'EndingAffixedInventory' => 'ending_affixed',
        ] as $tag => $bucket) {
            $node = $returnNode->addChild($tag);
            foreach ($matrix[$bucket] as $code => $qty) {
                $node->addChild($code, (string) $qty);
            }
        }
    }
}
