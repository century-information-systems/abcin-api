<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\EventEntry;
use App\Models\TournamentPayment;
use App\Services\TournamentPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;

class TournamentPaymentController extends Controller
{
    public function __construct(private readonly TournamentPaymentService $payments) {}

    public function initialize(Request $request, EventEntry $entry): JsonResponse
    {
        abort_unless($request->user()->hasRole(Role::Player->value), 403);
        $data = $request->validate(['callback_url' => ['required', 'url', 'max:2048']]);
        try {
            return $this->ok($this->payments->initialize($entry, $request->user()->player, (string) $request->user()->email, $data['callback_url']));
        } catch (\DomainException $e) {
            return $this->error($e->getMessage(), 422);
        }
    }

    public function verify(Request $request, TournamentPayment $payment): JsonResponse
    {
        abort_unless($request->user()->hasRole(Role::SuperAdmin->value) || $request->user()->player?->id === $payment->player_id, 403);

        return $this->ok($this->payments->verify($payment)->toArray());
    }

    public function webhook(Request $request): JsonResponse
    {
        $secret = (string) Config::get('services.paystack.secret_key');
        $signature = (string) $request->header('x-paystack-signature', '');
        abort_unless($signature !== '' && hash_equals(hash_hmac('sha512', $request->getContent(), $secret), $signature), 400);
        if ($request->input('event') === 'charge.success') {
            $payment = TournamentPayment::where('paystack_reference', $request->input('data.reference'))->first();
            if ($payment) {
                $this->payments->verify($payment);
            }
        }

        return $this->ok();
    }
}
