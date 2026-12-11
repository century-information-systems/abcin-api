<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MembershipType;
use App\Enums\PlayerCategory;
use App\Http\Requests\Concerns\UploadRules;
use App\Rules\NigerianPhone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ClubPolicy::manageMembers is checked in the controller
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge(['phone' => NigerianPhone::normalize((string) $this->input('phone'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', new NigerianPhone],
            'gender' => ['sometimes', 'nullable', Rule::in(['male', 'female'])],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'category' => ['sometimes', 'nullable', Rule::in(PlayerCategory::values())],
            'type' => ['sometimes', 'required', Rule::in(MembershipType::values())],
            // Optional passport photo; multipart as POST with _method=PATCH,
            // same convention as the club's logo (PHP only parses multipart
            // bodies on POST).
            'photo' => ['sometimes', ...UploadRules::image()],
        ];
    }
}
