<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Models\Certificate;

interface CertificatePdfGeneratorContract
{
    public function generate(Certificate $certificate): string;
}
