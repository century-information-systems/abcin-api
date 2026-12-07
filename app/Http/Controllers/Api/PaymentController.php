<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PaymentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\CreateBankTransferRequest;
use App\Http\Requests\InitializePaystackPaymentRequest;
use App\Http\Requests\ListPaymentsRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Club;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * M7 — Payments. A payer (Club: registration/renewal; Player: dues) creates
 * and initializes their own payment; Super Admin/Financial Secretary view
 * the ledger and confirm bank transfers. Access rules live in
 * App\Policies\PaymentPolicy.
 */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService) {}

    /** GET /payments */
    public function index(ListPaymentsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Payment::class);

        $payments = $this->paymentService->ledger($request->validated());

        return $this->paginated($payments, PaymentResource::collection($payments->items()));
    }

    /** GET /payments/summary */
    public function summary(): JsonResponse
    {
        Gate::authorize('viewAny', Payment::class);

        return $this->ok($this->paymentService->summary());
    }

    /** GET /payments/{payment} — polled by the frontend after a Paystack redirect. */
    public function show(Payment $payment): JsonResponse
    {
        Gate::authorize('view', $payment);

        return $this->ok(new PaymentResource($payment));
    }

    /** POST /payments — bank-transfer path. */
    public function store(CreateBankTransferRequest $request): JsonResponse
    {
        Gate::authorize('create', Payment::class);

        $type = PaymentType::from($request->string('type')->value());

        try {
            $club = $this->resolveClub($request, $type);
            $payable = $this->resolvePayable($request, $type);

            return $this->created(
                new PaymentResource($this->paymentService->createBankTransfer($payable, $club, $type)),
                'Payment recorded — pending confirmation.',
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 400);
        }
    }

    /** POST /payments/paystack/initialize */
    public function initializePaystack(InitializePaystackPaymentRequest $request): JsonResponse
    {
        Gate::authorize('create', Payment::class);

        $type = PaymentType::from($request->string('type')->value());

        try {
            $club = $this->resolveClub($request, $type);
            $payable = $this->resolvePayable($request, $type);

            $result = $this->paymentService->initializePaystack(
                $payable,
                $club,
                $type,
                $request->user()->email,
                $request->string('callback_url')->value(),
            );

            return $this->ok(['authorization_url' => $result['authorization_url'], 'payment_id' => $result['payment']->id]);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 400);
        }
    }

    /** POST /payments/paystack/webhook — public, no auth:sanctum; signature verified before anything is trusted. */
    public function webhook(Request $request): JsonResponse
    {
        $signature = $request->header('x-paystack-signature', '');
        $expected = hash_hmac('sha512', $request->getContent(), (string) Config::get('services.paystack.secret_key'));

        if ($signature === '' || ! hash_equals($expected, $signature)) {
            Log::info('Paystack webhook signature mismatch.');

            return response()->json(['success' => false], 400);
        }

        $this->paymentService->handlePaystackWebhook($request->all());

        return response()->json(['success' => true]);
    }

    /** PATCH /payments/{payment}/confirm — bank-transfer reconciliation. */
    public function confirm(Payment $payment, Request $request): JsonResponse
    {
        Gate::authorize('confirm', $payment);

        try {
            return $this->ok(
                new PaymentResource($this->paymentService->confirmBankTransfer($payment, $request->user())),
                'Payment confirmed.',
            );
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 400);
        }
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function resolveClub(Request $request, PaymentType $type): Club
    {
        $user = $request->user();

        return match ($type) {
            PaymentType::ClubRegistration, PaymentType::ClubRenewal => $user->club
                ?? throw new \InvalidArgumentException('Only a club account can pay this fee.'),
            PaymentType::PlayerDues => Club::findOrFail($request->integer('club_id')),
            PaymentType::EventFee => throw new \InvalidArgumentException('Event fees are not available yet.'),
        };
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function resolvePayable(Request $request, PaymentType $type): Model
    {
        $user = $request->user();

        if ($type === PaymentType::PlayerDues) {
            return $user->player ?? throw new \InvalidArgumentException('Only a player account can pay dues.');
        }

        return $user->club ?? throw new \InvalidArgumentException('Only a club account can pay this fee.');
    }
}
