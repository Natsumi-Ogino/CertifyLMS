<?php

declare(strict_types=1);

namespace App\Services\Certificate;

use App\Exceptions\Certification\CertificatePdfGenerationException;
use App\Models\Certificate;
use App\Services\Contracts\CertificatePdfGeneratorContract;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class CertificatePdfStorageService
{
    public function __construct(
        private readonly CertificatePdfGeneratorContract $pdfGenerator,
    ) {}

    public function store(Certificate $certificate): void
    {
        $disk = Storage::disk('private');

        try {
            $contents = $this->pdfGenerator->generate($certificate);
            $stored = $disk->put($certificate->pdf_path, $contents);
        } catch (Throwable $exception) {
            $disk->delete($certificate->pdf_path);

            throw new CertificatePdfGenerationException($exception);
        }

        if (! $stored) {
            $disk->delete($certificate->pdf_path);

            throw new CertificatePdfGenerationException;
        }
    }
}
