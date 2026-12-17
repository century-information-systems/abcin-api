<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Club;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'amount' => $this->amount, // kobo — frontend formats with CurrencyPipe
            'method' => $this->method->value,
            'status' => $this->status->value,
            'paystack_reference' => $this->paystack_reference,
            // Which slot this payment occupies — 'once' for a registration,
            // a year for a renewal/yearly dues, 'YYYY-MM'/'YYYY-Qn' for
            // monthly/quarterly dues. The frontend formats this for display.
            'period' => $this->slot_key,
            'club' => [
                'id' => $this->club?->id,
                'name' => $this->club?->name,
            ],
            'payable' => [
                'type' => $this->payable_type === Club::class ? 'club' : 'player',
                'id' => $this->payable?->id,
                'name' => $this->payable?->name,
                'email' => $this->payable?->email,
                'phone' => $this->payable?->phone,
            ],
            'has_certificate' => $this->certificate_path !== null,
            'confirmed_by' => $this->confirmedBy?->name,
            'completed_at' => $this->completed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
