<?php

declare(strict_types=1);

namespace App\Http\Requests\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Announcement::class) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'target_type' => ['required', Rule::enum(AnnouncementTargetType::class)],
            'target_certification_id' => [
                'nullable',
                'required_if:target_type,'.AnnouncementTargetType::Certification->value,
                'prohibited_unless:target_type,'.AnnouncementTargetType::Certification->value,
                Rule::exists('certifications', 'id'),
            ],
            'target_user_id' => [
                'nullable',
                'required_if:target_type,'.AnnouncementTargetType::User->value,
                'prohibited_unless:target_type,'.AnnouncementTargetType::User->value,
                Rule::exists('users', 'id')->where(function (Builder $query): void {
                    $query
                        ->where('role', UserRole::Student->value)
                        ->where('status', UserStatus::InProgress->value)
                        ->whereNull('deleted_at')
                        ->whereExists(function (Builder $enrollments): void {
                            $enrollments
                                ->selectRaw('1')
                                ->from('enrollments')
                                ->whereColumn('enrollments.user_id', 'users.id')
                                ->where('enrollments.status', EnrollmentStatus::Learning->value)
                                ->whereNull('enrollments.deleted_at');
                        });
                }),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'target_certification_id.required_if' => '対象資格を選択してください。',
            'target_certification_id.prohibited_unless' => '資格指定以外では、対象資格を指定できません。',
            'target_certification_id.exists' => '選択された対象資格は利用できません。',
            'target_user_id.required_if' => '対象受講生を選択してください。',
            'target_user_id.prohibited_unless' => 'ユーザー指定以外では、対象受講生を指定できません。',
            'target_user_id.exists' => '選択された対象受講生は配信対象外です。',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'title' => 'タイトル',
            'body' => '本文',
            'target_type' => '配信対象',
            'target_certification_id' => '対象資格',
            'target_user_id' => '対象受講生',
        ];
    }
}
