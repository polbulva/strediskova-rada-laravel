<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;

class Pdf
{
    /** Vykreslí HTML tělo do PDF (A4 na výšku, vlastní písmo, číslování stran) jako odpověď pro prohlížeč. */
    public static function response(string $html, string $filename, bool $inline = false): Response
    {
        return new Response(self::render($html), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.addcslashes($filename, '"\\').'"',
        ]);
    }

    public static function render(string $body): string
    {
        $fontsDir = public_path('fonts');
        $variants = [
            ['normal', 'normal', 'font-regular.ttf'],
            ['bold', 'normal', 'font-bold.ttf'],
            ['normal', 'italic', 'font-italic.ttf'],
            ['bold', 'italic', 'font-bolditalic.ttf'],
        ];
        $fontCss = '';
        if (is_file($fontsDir.'/skaut-bold.ttf')) {
            $fontCss .= '@font-face { font-family: "SkautHeading"; font-weight: bold; font-style: normal; src: url("file://'
                .str_replace('\\', '/', $fontsDir.'/skaut-bold.ttf').'") format("truetype"); }'."\n";
        }
        if (is_file($fontsDir.'/font-regular.ttf')) {
            foreach ($variants as [$weight, $style, $file]) {
                $path = $fontsDir.'/'.$file;
                if (is_file($path)) {
                    $fontCss .= '@font-face { font-family: "SkautFont"; font-weight: '.$weight.'; font-style: '.$style
                        .'; src: url("file://'.str_replace('\\', '/', $path).'") format("truetype"); }'."\n";
                }
            }
        }

        $workDir = storage_path('app/dompdf');
        if (! is_dir($workDir)) {
            @mkdir($workDir, 0775, true);
        }

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('chroot', [public_path(), resource_path()]);
        $options->set('fontDir', $workDir);
        $options->set('fontCache', $workDir);
        $options->set('tempDir', $workDir);
        $options->set('defaultFont', 'DejaVu Sans');

        $html = '<!DOCTYPE html><html lang="cs"><head><meta charset="utf-8"><style>'
            .$fontCss.file_get_contents(resource_path('pdf.css'))
            .'</style></head><body>'.$body.'</body></html>';

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('SkautFont', 'normal') ?: $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas->page_text($canvas->get_width() - 80, $canvas->get_height() - 28, 'Strana {PAGE_NUM}/{PAGE_COUNT}', $font, 8, [0.35, 0.4, 0.37]);

        return $dompdf->output();
    }
}
