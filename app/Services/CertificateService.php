<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\PaymentType;
use App\Models\Payment;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * A club's registration/renewal fee gets a PDF certificate the moment the
 * payment completes — both viewable and downloadable (served the same way
 * ClubController already serves the private CAC document: base64 data URL
 * behind a policy check, never a public path).
 */
class CertificateService
{
    public function __construct(private readonly FileStorageService $files) {}

    public function generateForPayment(Payment $payment): string
    {
        $club = $payment->club;

        $html = Pdf::loadView('certificates.club-fee', [
            'club' => $club,
            'payment' => $payment,
            'feeLabel' => $this->feeLabel($payment->type),
            'amountNaira' => number_format($payment->amount / 100, 2),
            'period' => $this->period($payment),
            'crestPath' => public_path('images/abcin-logo.png'),
        ])->output();

        return $this->files->putPrivate(
            "clubs/{$club->id}/certificates/{$payment->id}.pdf",
            $html,
        );
    }

    private function feeLabel(PaymentType $type): string
    {
        return match ($type) {
            PaymentType::ClubRegistration => 'Annual Registration Fee',
            PaymentType::ClubRenewal => 'Annual Renewal',
            default => 'Payment',
        };
    }

    private function period(Payment $payment): string
    {
        return $payment->type === PaymentType::ClubRegistration
            ? $payment->completed_at?->format('Y') ?? ''
            : ($payment->slot_key ?? $payment->completed_at?->format('Y') ?? '');
    }
}
