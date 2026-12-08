<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Certificate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CertificateDownloadController extends Controller
{
    public function __invoke(Certificate $certificate): StreamedResponse
    {
        $this->authorize('download', $certificate);

        if (! preg_match('/\Acertificates\/[0-9A-HJKMNP-TV-Z]{26}\.pdf\z/i', $certificate->pdf_path)) {
            abort(404);
        }

        $disk = Storage::disk('private');

        if (! $disk->exists($certificate->pdf_path)) {
            abort(404);
        }

        return $disk->download(
            $certificate->pdf_path,
            'certificate-'.$certificate->id.'.pdf',
            ['Content-Type' => 'application/pdf'],
        );
    }
}
