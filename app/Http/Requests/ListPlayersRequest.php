<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PlayerCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListPlayersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // PlayerPolicy::viewAny is checked in the controller
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['pending', 'active', 'suspended'])],
            'category' => ['nullable', Rule::in(PlayerCategory::values())],
            'club_id' => ['nullable', 'integer', 'exists:clubs,id'],
            'club_state' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
