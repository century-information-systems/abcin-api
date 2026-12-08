<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\LeaderGroup;
use App\Http\Requests\Concerns\UploadRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateLeaderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // LeaderPolicy::manage is checked in the controller
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'group' => ['sometimes', Rule::in(LeaderGroup::values())],
            'position' => ['nullable', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'term_start' => ['nullable', 'date'],
            'term_end' => ['nullable', 'date', 'after_or_equal:term_start'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'photo' => ['sometimes', ...UploadRules::image()],
        ];
    }
}
