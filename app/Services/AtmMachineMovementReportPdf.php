<?php

namespace App\Services;

use App\Models\User;
use InvalidArgumentException;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

class AtmMachineMovementReportPdf
{
    public static function binary(?int $machineId, mixed $from = null, mixed $to = null, ?User $user = null): string
    {
        $report = AtmMachineMovementReport::make($machineId, $from, $to, $user);

        if ($report === null) {
            throw new InvalidArgumentException('اختر الماكينة لتصدير التقرير.');
        }

        $html = view('pdf.atm-machine-movement-report', [
            'report' => $report,
            'printedAt' => now()->format('Y-m-d H:i'),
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
