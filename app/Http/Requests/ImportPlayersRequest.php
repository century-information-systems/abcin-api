<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\UploadRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A roster upload — `POST /clubs/{club}/members/import` (a club importing
 * its own roster, ignoring the sheet's club columns), `POST
 * /players/import` (admin, any club, using the sheet's own PRIMARY CLUB /
 * SECONDARY CLUB columns), and `POST /players/import/preview` (same file,
 * dry run). All three share this one request; the policy check happens in
 * the controller. `mode`/`exclude_clubs` only matter for the admin path —
 * `mode=player` never creates a club (an unmatched name just skips that
 * membership); `mode=combined` (the default) can create clubs, except any
 * name the admin excluded after reviewing the preview's new-club list.
 */
class ImportPlayersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', ...UploadRules::spreadsheet()],
            'mode' => ['nullable', Rule::in(['player', 'combined'])],
            'exclude_clubs' => ['nullable', 'array'],
            'exclude_clubs.*' => ['string', 'max:255'],
        ];
    }
}
