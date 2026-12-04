<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MembershipType;
use App\Enums\PlayerCategory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ClubPolicy::manageMembers is checked in the controller
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'gender' => ['sometimes', 'nullable', Rule::in(['male', 'female'])],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'category' => ['sometimes', 'nullable', Rule::in(PlayerCategory::values())],
            'type' => ['sometimes', 'required', Rule::in(MembershipType::values())],
        ];
    }
}
