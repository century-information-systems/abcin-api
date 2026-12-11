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

/**
 * The club dashboard's "Add Member" modal. Field list is provisional —
 * confirm against the Figma modal / Requirements doc.
 */
class StoreMemberRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', new NigerianPhone],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'category' => ['nullable', Rule::in(PlayerCategory::values())],
            'type' => ['nullable', Rule::in(MembershipType::values())], // defaults to primary
            // Optional passport photo; sent as multipart with the rest of the
            // form (see ClubEndpoint.addMember on the web side).
            'photo' => ['nullable', ...UploadRules::image()],
        ];
    }
}
