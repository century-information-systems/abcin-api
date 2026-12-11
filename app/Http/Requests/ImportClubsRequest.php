<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\UploadRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/** `POST /clubs/import` — a club-only file (name, state, address, chairman_name). */
class ImportClubsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // ClubPolicy::import is checked in the controller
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
