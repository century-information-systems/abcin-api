<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\ClubStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListClubsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ClubPolicy::viewAny is checked in the controller
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(ClubStatus::values())],
            'state' => ['nullable', 'string', 'max:100'],
            // CR-9 — filters the "existing club" badge in Clubs Management.
            'is_existing' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
