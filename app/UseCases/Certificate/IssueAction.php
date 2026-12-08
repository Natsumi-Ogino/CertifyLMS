<?php

declare(strict_types=1);

namespace App\UseCases\Certificate;

use App\Enums\EnrollmentStatus;
use App\Exceptions\Certification\CertificateAlreadyIssuedException;
use App\Exceptions\Certification\CertificatePdfGenerationException;
use App\Exceptions\Certification\EnrollmentNotPassedException;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Services\Certificate\CertificatePdfStorageService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * 修了証を発行するユースケース。受講生自己発火型の修了処理 `\App\UseCases\Enrollment\ReceiveCertificateAction` から呼び出される。
 *
 * 業務分岐:
 * - Enrollment が `status=passed` + `passed_at != null` でない: EnrollmentNotPassedException（409）
 * - 同一 Enrollment に対する二重呼出: CertificateAlreadyIssuedException（409、事前 lockForUpdate + exists で検出）
 *
 * 修了証レコードの INSERT と PDF の非公開保存は `DB::transaction()` 内で実行する。
 * PDF 生成・保存または DB 処理が失敗した場合はレコードをロールバックし、書き込み済みファイルも削除する。
 */
final class IssueAction
{
    public function __construct(
        private readonly CertificatePdfStorageService $pdfStorage,
    ) {}

    /**
     * @throws EnrollmentNotPassedException 受講登録が修了状態ではない
     * @throws CertificateAlreadyIssuedException 同一 Enrollment で修了証が既発行
     * @throws CertificatePdfGenerationException PDF の生成または保存に失敗
     */
    public function __invoke(Enrollment $enrollment): Certificate
    {
        if ($enrollment->status !== EnrollmentStatus::Passed || $enrollment->passed_at === null) {
            throw new EnrollmentNotPassedException;
        }

        $cleanupPath = null;

        try {
            return DB::transaction(function () use ($enrollment, &$cleanupPath) {
                $lockedEnrollment = Enrollment::query()
                    ->lockForUpdate()
                    ->findOrFail($enrollment->id);

                if ($lockedEnrollment->status !== EnrollmentStatus::Passed || $lockedEnrollment->passed_at === null) {
                    throw new EnrollmentNotPassedException;
                }

                if (Certificate::query()->where('enrollment_id', $lockedEnrollment->id)->exists()) {
                    throw new CertificateAlreadyIssuedException;
                }

                $certificate = Certificate::create([
                    'user_id' => $lockedEnrollment->user_id,
                    'enrollment_id' => $lockedEnrollment->id,
                    'certification_id' => $lockedEnrollment->certification_id,
                    'pdf_path' => 'certificates/'.Str::ulid().'.pdf',
                    'issued_at' => $lockedEnrollment->passed_at,
                ]);
                $cleanupPath = $certificate->pdf_path;

                $this->pdfStorage->store($certificate);

                return $certificate;
            });
        } catch (Throwable $exception) {
            if ($cleanupPath !== null) {
                Storage::disk('private')->delete($cleanupPath);
            }

            throw $exception;
        }
    }
}
