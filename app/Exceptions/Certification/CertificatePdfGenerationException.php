<?php

declare(strict_types=1);

namespace App\Exceptions\Certification;

use RuntimeException;
use Throwable;

final class CertificatePdfGenerationException extends RuntimeException
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct('修了証PDFの生成または保存に失敗しました。', 0, $previous);
    }
}
