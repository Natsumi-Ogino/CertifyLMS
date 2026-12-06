<?php

declare(strict_types=1);

namespace App\Http\Requests\AiChat;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreConversationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Student
            && $this->user()?->status === UserStatus::InProgress;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'source' => ['required', 'string', Rule::in(['widget', 'full-screen'])],
            'section_id' => ['nullable', 'ulid', 'prohibited_unless:source,widget'],
            'force_new' => ['sometimes', 'boolean', 'prohibited_unless:source,widget'],
            'message' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
