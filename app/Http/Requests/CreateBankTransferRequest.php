<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PaymentType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateBankTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // PaymentPolicy::create is checked in the controller
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(PaymentType::values())],
            'club_id' => ['required_if:type,player_dues', 'integer', 'exists:clubs,id'],
        ];
    }
}
