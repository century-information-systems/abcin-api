<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\DuesCadence;
use App\Http\Requests\Concerns\UploadRules;
use App\Support\NigerianStates;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Partial update — send only the fields that change. When uploading a new
 * logo/CAC, send multipart/form-data as POST with `_method=PATCH` (PHP does
 * not parse files on a real PATCH request).
 */
class UpdateClubRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ClubPolicy::update is checked in the controller
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'address' => ['sometimes', 'required', 'string', 'max:500'],
            'state' => ['sometimes', 'nullable', Rule::in(NigerianStates::ALL)],
            'chairman_name' => ['sometimes', 'required', 'string', 'max:255'],
            'logo' => ['sometimes', ...UploadRules::image()],
            'cac_document' => ['sometimes', ...UploadRules::document()],
            // M7 — kobo; 0 turns dues off for this club's players.
            'dues_amount_kobo' => ['sometimes', 'integer', 'min:0'],
            'dues_cadence' => ['sometimes', 'string', Rule::in(DuesCadence::values())],
        ];
    }
}
