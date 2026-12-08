<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\UploadRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A roster upload — `POST /clubs/{club}/members/import` (a club importing
 * its own roster, ignoring the sheet's club columns) and `POST
 * /players/import` (admin, any club, using the sheet's own PRIMARY CLUB /
 * SECONDARY CLUB columns). Both share this one request; the policy check
 * happens in the controller.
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
        ];
    }
}
