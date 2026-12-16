<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Zone;
use App\Rules\NigerianPhone;
use App\Support\NigerianStates;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCoordinatorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // CoordinatorPolicy is checked in the controller
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('phone')) {
            $this->merge(['phone' => NigerianPhone::normalize((string) $this->input('phone'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', 'string', 'max:255'],
            'zone' => ['required', Rule::in(Zone::values())],
            'state' => ['nullable', Rule::in(NigerianStates::ALL)],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', new NigerianPhone],
            'bio' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
