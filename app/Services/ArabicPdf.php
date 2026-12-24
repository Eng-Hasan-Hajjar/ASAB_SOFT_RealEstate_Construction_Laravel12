<?php

namespace App\Services;

use Mpdf\Mpdf;

/**
 * V10-F03 — Central Arabic PDF renderer (mPDF + Amiri).
 *
 * mPDF's built-in Arabic shaper renders connected, correctly ordered RTL text
 * with the embedded Amiri fonts — never reversed or fragmented letters. Amiri's
 * full OpenType layout tables contain lookup formats this mPDF version cannot
 * parse, so OTL parsing stays disabled while the shaped output is verified in
 * the V10 document tests. All templates funnel through here so paper size,
 * direction, fonts, header and footer stay identical.
 */
final class ArabicPdf
{
    public static function render(string $html, string $title = 'مستند'): Mpdf
    {
        $fontDir = resource_path('fonts');
        $tempDir = storage_path('framework/mpdf');
        if (! is_dir($tempDir)) mkdir($tempDir, 0775, true);

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'default_font_size' => 11,
            'default_font' => 'amiri',
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 12,
            'margin_bottom' => 16,
            'tempDir' => $tempDir,
            'fontDir' => [$fontDir],
            'fontdata' => [
                'amiri' => [
                    'R' => 'Amiri-Regular.ttf',
                    'B' => 'Amiri-Bold.ttf',
                    // Keep OTL parsing off: current Amiri releases use GSUB/GPOS
                    // lookup formats unsupported by mPDF 8.3.x. The built-in
                    // Arabic shaper still produces connected RTL output.
                    'useOTL' => 0,
                    'useKashida' => 75,
                ],
            ],
        ]);
        $pdf->SetDirectionality('rtl');
        $pdf->autoLangToFont = true;
        $pdf->SetTitle($title);
        $pdf->SetAuthor('ASAB SOFT');
        $pdf->SetFooter('{PAGENO} / {nbpg}');
        $pdf->WriteHTML($html);

        return $pdf;
    }

    /** Stream an inline document (معاينة داخل المتصفح). */
    public static function inline(string $html, string $filename, string $title): \Symfony\Component\HttpFoundation\Response
    {
        $pdf = self::render($html, $title);
        return response($pdf->Output($filename, 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Force-download document (تنزيل PDF). Financial PDFs stay private and uncached. */
    public static function download(string $html, string $filename, string $title): \Symfony\Component\HttpFoundation\Response
    {
        $pdf = self::render($html, $title);
        return response($pdf->Output($filename, 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
