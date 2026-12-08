<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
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
            // Email or phone — a user who registered with no email (it's
            // optional) has only phone to sign in with. One account = one
            // role (Spatie), so there's no "type" to disambiguate: the
            // Figma login is a single generic form, not a Club/Player
            // toggle (that split only exists on Register, where it picks
            // which kind of account to create).
            'identifier' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'identifier.required' => 'Enter your email address or phone number.',
        ];
    }
}
