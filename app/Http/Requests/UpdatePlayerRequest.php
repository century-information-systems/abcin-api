<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PlayerCategory;
use App\Http\Requests\Concerns\UploadRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePlayerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // PlayerPolicy::update is checked in the controller
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:20'],
            'gender' => ['sometimes', 'nullable', Rule::in(['male', 'female'])],
            'date_of_birth' => ['sometimes', 'nullable', 'date', 'before:today'],
            'category' => ['sometimes', 'nullable', Rule::in(PlayerCategory::values())],
            // Optional passport photo; multipart as POST with _method=PATCH,
            // same convention as the club's logo.
            'photo' => ['sometimes', ...UploadRules::image()],
            // Never status, player_code, verified_at/by here — those only
            // move through PlayerService::verify()/suspend().
        ];
    }
}
