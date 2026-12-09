<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Player;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Super Admin editing the User account linked to a Player — see PlayerPolicy::manageAccount(). */
class UpdatePlayerAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manageAccount', Player::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $userId = $this->route('player')?->user_id;

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', Rule::unique('users', 'email')->ignore($userId)],
            'phone' => ['sometimes', 'nullable', 'string', Rule::unique('users', 'phone')->ignore($userId)],
            'password' => ['sometimes', 'confirmed', Password::min(8)->numbers()],
        ];
    }
}
