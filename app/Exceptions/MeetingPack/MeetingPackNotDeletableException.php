<?php

declare(strict_types=1);

namespace App\Exceptions\MeetingPack;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class MeetingPackNotDeletableException extends ConflictHttpException
{
    public static function becausePublished(): self
    {
        return new self('公開中の面談パックは削除できません。');
    }

    public static function becausePurchased(): self
    {
        return new self('購入履歴がある面談パックは削除できません。');
    }

    private function __construct(string $message, ?\Throwable $previous = null)
    {
        parent::__construct($message, $previous);
    }
}
