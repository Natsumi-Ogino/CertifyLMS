<?php

declare(strict_types=1);

namespace App\Services\Certificate;

use App\Models\Certificate;
use App\Services\Contracts\CertificatePdfGeneratorContract;
use Illuminate\Support\Facades\File;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

final class MpdfCertificatePdfGenerator implements CertificatePdfGeneratorContract
{
    public function generate(Certificate $certificate): string
    {
        $temporaryDirectory = storage_path('framework/cache/mpdf');
        File::ensureDirectoryExists($temporaryDirectory);

        $pdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'tempDir' => $temporaryDirectory,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
        ]);

        $pdf->WriteHTML(view('certificates.pdf', [
            'certificate' => $certificate->loadMissing(['user', 'certification']),
        ])->render());

        return $pdf->Output('', Destination::STRING_RETURN);
    }
}
