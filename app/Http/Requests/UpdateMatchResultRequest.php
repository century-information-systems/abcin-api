<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MatchOutcome;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMatchResultRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // MatchResultPolicy is checked in the controller
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Corrections only — not re-pointing the row at a different
            // player/opponent, which would orphan the mirrored row it may
            // have created. Delete and re-record instead for that.
            'result' => ['sometimes', Rule::in(MatchOutcome::values())],
            'points' => ['sometimes', 'integer', 'min:0'],
            'tournament_name' => ['nullable', 'string', 'max:255'],
            'played_on' => ['sometimes', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
