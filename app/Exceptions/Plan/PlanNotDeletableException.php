<?php

declare(strict_types=1);

namespace App\Exceptions\Plan;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class PlanNotDeletableException extends ConflictHttpException
{
    public static function becauseNotDraft(): self
    {
        return new self('下書き状態のプランのみ削除できます。');
    }

    public static function becauseUsedByUser(): self
    {
        return new self('受講生が紐づいているプランは削除できません。');
    }

    public static function becauseHasHistory(): self
    {
        return new self('プラン履歴があるプランは削除できません。');
    }

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, $previous);
    }
}
