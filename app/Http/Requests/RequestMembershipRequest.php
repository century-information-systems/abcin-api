<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\MembershipType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A player asking to join a club — POST /players/{player}/memberships. */
class RequestMembershipRequest extends FormRequest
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
            'club_id' => ['required', 'integer', 'exists:clubs,id'],
            'type' => ['nullable', Rule::in(MembershipType::values())], // defaults to primary
        ];
    }
}
