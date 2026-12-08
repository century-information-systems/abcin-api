<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MatchOutcome;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMatchResultRequest extends FormRequest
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
            'player_id' => ['required', 'integer', Rule::exists('players', 'id')],
            // Either a registered opponent (opponent_id) or a free-text name
            // (opponent_name) — see the opponent_name.required_without rule.
            'opponent_id' => ['nullable', 'integer', Rule::exists('players', 'id'), 'different:player_id'],
            'opponent_name' => ['required_without:opponent_id', 'nullable', 'string', 'max:255'],
            'result' => ['required', Rule::in(MatchOutcome::values())],
            'points' => ['required', 'integer', 'min:0'],
            // Only used when opponent_id is set — the mirrored row's own points.
            'opponent_points' => ['nullable', 'integer', 'min:0'],
            'tournament_name' => ['nullable', 'string', 'max:255'],
            'played_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
