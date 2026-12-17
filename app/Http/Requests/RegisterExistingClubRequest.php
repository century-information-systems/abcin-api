<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\OfficialRole;
use App\Http\Requests\Concerns\UploadRules;
use App\Models\Club;
use App\Rules\NigerianPhone;
use App\Support\NigerianStates;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * An admin filling in a paper-registry club's details and creating its
 * login on its behalf — same club-side fields as RegisterRequest, minus
 * `type`/`name` (the chairman's own name doubles as both, see
 * ClubController::registerExisting) and `existing_club_id` (the route's
 * {club} param already says which one).
 *
 * The chairman's own phone number (already being captured as contact info)
 * doubles as the login too — same pattern as an imported player's account
 * (see PlayerImportService::createLoginForImportedPlayer): password starts
 * out as that phone number, forced to change it on first login. This
 * avoids the admin having to separately invent login credentials that may
 * not even match who the account is actually for.
 */
class RegisterExistingClubRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('registerOnBehalf', Club::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('chairman_phone')) {
            $this->merge(['chairman_phone' => NigerianPhone::normalize((string) $this->input('chairman_phone'))]);
        }

        // The officials' numbers need the same treatment as the chairman's —
        // `new NigerianPhone` accepts the local `0`-prefixed form, so without
        // this an official's phone is stored as `08012345678` while the
        // chairman's on the same club is stored as `+2348012345678`. Same
        // block as RegisterRequest::prepareForValidation().
        if (is_array($this->input('officials'))) {
            $officials = array_map(function (array $official) {
                if (! empty($official['phone'])) {
                    $official['phone'] = NigerianPhone::normalize((string) $official['phone']);
                }

                return $official;
            }, $this->input('officials'));

            $this->merge(['officials' => $officials]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'club_address' => ['required', 'string', 'max:500'],
            'club_state' => ['nullable', Rule::in(NigerianStates::ALL)],
            'logo' => ['required', ...UploadRules::image()],
            'cac_document' => ['nullable', ...UploadRules::document()],
            'chairman_name' => ['required', 'string', 'max:255'],
            'chairman_phone' => ['required', 'string', new NigerianPhone, Rule::unique('users', 'phone')],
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
            'chairman_phone.unique' => 'An account with this phone number already exists.',
            'logo.required' => 'A club logo is required.',
        ];
    }
}
