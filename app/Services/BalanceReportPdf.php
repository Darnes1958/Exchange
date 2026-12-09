<?php

namespace App\Services;

use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class BalanceReportPdf
{
    public static function binary(bool $includeZeroBalances = false): string
    {
        $sections = BalanceReport::sections($includeZeroBalances);
        $html = view('pdf.balance-report', [
            'sections' => $sections,
            'totals' => BalanceReport::totals($sections),
            'capital' => BalanceReport::capital($sections),
            'printedAt' => now()->format('Y-m-d H:i'),
            'includeZeroBalances' => $includeZeroBalances,
        ])->render();

        $directory = storage_path('framework/cache/mpdf');

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'default_font' => 'dejavusans',
            'tempDir' => $directory,
            'margin_top' => 12,
            'margin_bottom' => 12,
            'margin_left' => 8,
            'margin_right' => 8,
        ]);
        $pdf->autoScriptToLang = true;
        $pdf->autoLangToFont = true;
        $pdf->SetDirectionality('rtl');
        $pdf->WriteHTML($html);

        return $pdf->Output('', Destination::STRING_RETURN);
    }
}
