<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\OfficialRole;
use App\Http\Requests\Concerns\UploadRules;
use App\Models\Club;
use App\Rules\NigerianPhone;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * An admin filling in a paper-registry club's details and creating its
 * login on its behalf — same club-side fields as RegisterRequest, minus
 * `type`/`name` (the chairman's own name doubles as both, see
 * ClubController::registerExisting) and `existing_club_id` (the route's
 * {club} param already says which one).
 */
class RegisterExistingClubRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('registerOnBehalf', Club::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge(['phone' => NigerianPhone::normalize((string) $this->input('phone'))]);
        }

        if ($this->filled('chairman_phone')) {
            $this->merge(['chairman_phone' => NigerianPhone::normalize((string) $this->input('chairman_phone'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['required', 'string', new NigerianPhone],
            'password' => ['required', 'confirmed', Password::min(8)->numbers()],
            'club_address' => ['required', 'string', 'max:500'],
            'club_state' => ['nullable', 'string', 'max:100'],
            'logo' => ['required', ...UploadRules::image()],
            'cac_document' => ['nullable', ...UploadRules::document()],
            'chairman_name' => ['required', 'string', 'max:255'],
            'chairman_phone' => ['nullable', 'string', new NigerianPhone],
            'chairman_address' => ['nullable', 'string', 'max:500'],

            'officials' => ['nullable', 'array', 'max:10'],
            'officials.*.name' => ['required', 'string', 'max:255'],
            'officials.*.role' => ['required', Rule::in(array_values(array_diff(OfficialRole::values(), [OfficialRole::Chairman->value])))],
            'officials.*.phone' => ['nullable', 'string', new NigerianPhone],
            'officials.*.address' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'An account with this email already exists.',
            'logo.required' => 'A club logo is required.',
        ];
    }
}
