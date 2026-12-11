<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\OfficialRole;
use App\Http\Requests\Concerns\UploadRules;
use App\Rules\NigerianPhone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreClubOfficialRequest extends FormRequest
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
            'role' => ['required', Rule::in(array_values(array_diff(OfficialRole::values(), [OfficialRole::Chairman->value])))],
            'title' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', new NigerianPhone],
            'address' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'show_publicly' => ['nullable', 'boolean'],
            'photo' => ['nullable', ...UploadRules::image()],
            'id_document' => ['nullable', ...UploadRules::document()],
        ];
    }
}
