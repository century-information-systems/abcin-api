<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\OfficialRole;
use App\Enums\PlayerCategory;
use App\Http\Requests\Concerns\UploadRules;
use App\Rules\NigerianPhone;
use App\Support\NigerianStates;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // open to anyone — registration has no existing user to check an ability against
    }

    /**
     * Normalizes every phone number to +234 form before validation, so a
     * club's stored phone and a later login-by-phone always compare equal
     * regardless of which form the person typed it in.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['phone' => $this->phoneOrNull('phone')]);

        if ($this->filled('chairman_phone')) {
            $this->merge(['chairman_phone' => $this->phoneOrNull('chairman_phone')]);
        }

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

    private function phoneOrNull(string $field): ?string
    {
        $value = $this->input($field);

        return is_string($value) && $value !== '' ? NigerianPhone::normalize($value) : $value;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Mandatory for a club — it becomes the club account's own
            // login/receipt address, never a personal one (see
            // ClubService::createForUser). Players stay optional: phone
            // (required below) is always on file, so every account still
            // has at least one identifier to log in with, and no email
            // means no OTP — AuthService::register() activates a
            // no-email account immediately instead of leaving it pending.
            'email' => ['required_if:type,club', 'nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['required', 'string', new NigerianPhone],
            'password' => ['required', 'confirmed', Password::min(8)->numbers()],
            'type' => ['required', Rule::in(['club', 'player'])],

            // M3 — Club registration (multipart/form-data). Required only
            // when type=club; ignored for players. M4 adds the player fields.
            // Claiming an imported-but-unclaimed club (ClubService::claimExisting)
            // is admin-only — see RegisterExistingClubRequest — not offered here.
            'club_name' => ['required_if:type,club', 'nullable', 'string', 'max:255'],
            'club_address' => ['required_if:type,club', 'nullable', 'string', 'max:500'],
            'club_state' => ['nullable', Rule::in(NigerianStates::ALL)],
            'logo' => ['required_if:type,club', ...UploadRules::image()],
            // CAC is optional — some clubs register before incorporating.
            'cac_document' => ['nullable', ...UploadRules::document()],
            'chairman_name' => ['required_if:type,club', 'nullable', 'string', 'max:255'],
            'chairman_phone' => ['nullable', 'string', new NigerianPhone],
            'chairman_address' => ['nullable', 'string', 'max:500'],
            'chairman_id_document' => ['nullable', ...UploadRules::document()],

            // Optional extra officials (Chairman is captured above).
            'officials' => ['nullable', 'array', 'max:10'],
            'officials.*.name' => ['required', 'string', 'max:255'],
            'officials.*.role' => ['required', Rule::in(array_values(array_diff(OfficialRole::values(), [OfficialRole::Chairman->value])))],
            'officials.*.phone' => ['nullable', 'string', new NigerianPhone],
            'officials.*.address' => ['nullable', 'string', 'max:500'],
            'officials.*.id_document' => ['nullable', ...UploadRules::document()],

            // M4 — Player registration. Required only when type=player.
            'nin' => ['required_if:type,player', 'nullable', 'string', 'digits:11', Rule::unique('players', 'nin')],
            'gender' => ['nullable', Rule::in(['male', 'female'])],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'category' => ['nullable', Rule::in(PlayerCategory::values())],
            // Optional passport photo. A player registration that includes
            // one is posted as multipart instead of JSON (see
            // AuthEndpoint.register on the web side); clubs ignore it — the
            // club's own image is the logo above.
            'photo' => ['nullable', ...UploadRules::image()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'An account with this email already exists.',
            'email.required_if' => 'A club email address is required.',
            'password.numbers' => 'Password must contain at least one number.',
            'logo.required_if' => 'A club logo is required.',
            'logo.max' => 'The logo must not be larger than 2 MB.',
            'cac_document.max' => 'The CAC certificate must not be larger than 5 MB.',
            'cac_document.mimes' => 'The CAC certificate must be a PDF, JPG or PNG file.',
            'logo.mimes' => 'The logo must be a JPG, PNG or WebP image.',
            'photo.mimes' => 'The passport photo must be a JPG, PNG or WebP image.',
            'photo.max' => 'The passport photo must not be larger than 2 MB.',
        ];
    }
}
