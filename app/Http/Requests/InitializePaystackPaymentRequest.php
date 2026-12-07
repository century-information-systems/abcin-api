<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\PaymentType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InitializePaystackPaymentRequest extends FormRequest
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
            // Required for player_dues (which club's due); ignored for the
            // club-paid types, where the controller resolves the payer's own club.
            'club_id' => ['required_if:type,player_dues', 'integer', 'exists:clubs,id'],
            'callback_url' => ['required', 'url'],
        ];
    }
}
