<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\PaymentType;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\InitializePaystackPaymentRequest;
use App\Http\Requests\ListPaymentsRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Club;
use App\Models\Payment;
use App\Services\FileStorageService;
use App\Services\PaymentService;
use App\Services\PlatformSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Payments. A payer (Club: registration/renewal; Player: dues) creates and
 * initializes their own payment via Paystack (the only method); the same
 * payer, or Super Admin/Financial Secretary, can verify it. Access rules
 * live in App\Policies\PaymentPolicy.
 */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $paymentService) {}

    public function fees(PlatformSettings $settings): JsonResponse
    {
        return $this->ok(['club_registration_kobo' => $settings->amount('club_registration_fee'), 'club_renewal_kobo' => $settings->amount('club_renewal_fee')]);
    }

    /** GET /payments */
    public function index(ListPaymentsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Payment::class);

        try {
            $filters = $this->scopedFilters($request);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 400);
        }

        $payments = $this->paymentService->ledger($filters);

        return $this->paginated($payments, PaymentResource::collection($payments->items()));
    }

    /** GET /payments/summary — honors the same filters as the ledger (search, club_id, type, date range). */
    public function summary(ListPaymentsRequest $request): JsonResponse
    {
        Gate::authorize('viewAny', Payment::class);

        try {
            $filters = $this->scopedFilters($request);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 400);
        }

        return $this->ok($this->paymentService->summary($filters));
    }

    /** GET /payments/export — the same filtered rows as the ledger, as a CSV download. */
    public function export(ListPaymentsRequest $request): StreamedResponse|JsonResponse
    {
        Gate::authorize('viewAny', Payment::class);

        try {
            $filters = $this->scopedFilters($request);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), 400);
        }

        $rows = $this->paymentService->exportRows($filters);

        return response()->streamDownload(function () use ($rows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Date', 'Type', 'Period', 'Payer', 'Club', 'Amount (NGN)', 'Method', 'Status', 'Reference']);

            foreach ($rows as $payment) {
                fputcsv($handle, [
                    $payment->created_at?->toDateString(),
                    $payment->type->value,
                    $payment->slot_key,
                    $payment->payable?->name,
                    $payment->club?->name,
                    number_format($payment->amount / 100, 2),
                    $payment->method->value,
                    $payment->status->value,
                    $payment->paystack_reference,
                ]);
            }

            fclose($handle);
        }, 'payments-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    /**
     * Validated filters with club_id forced to the caller's own club for a
     * Club-role user — never trusts any client-supplied club_id, so a club
     * can't see another club's payments/breakdown/export by passing a
     * different one in the query string.
     *
     * @return array<string, mixed>
     *
     * @throws \InvalidArgumentException
     */
    private function scopedFilters(ListPaymentsRequest $request): array
    {
        $filters = $request->validated();

        if ($request->user()->hasRole(Role::Club->value)) {
            $filters['club_id'] = $this->ownClubId($request);
        }

        return $filters;
    }

    /**
     * A club user's own club id — never trusts any client-supplied club_id,
     * so a club can't view another club's payments by passing a different
     * one in the query string.
     *
     * @throws \InvalidArgumentException
     */
    private function ownClubId(Request $request): int
    {
        return $request->user()->club->id
            ?? throw new \InvalidArgumentException('No club is linked to this account.');
    }

    /** GET /payments/{payment} */
    public function show(Payment $payment): JsonResponse
    {
        Gate::authorize('view', $payment);

        return $this->ok(new PaymentResource($payment));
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

    /**
     * POST /payments/{payment}/verify — called by the frontend's callback
     * page the moment Paystack redirects back, rather than only ever
     * relying on the webhook arriving.
     */
    public function verify(Payment $payment): JsonResponse
    {
        Gate::authorize('verify', $payment);

        return $this->ok(new PaymentResource($this->paymentService->verify($payment)), 'Payment checked.');
    }

    /** GET /payments/{payment}/certificate/base64 — private; same pattern as the club's CAC document. */
    public function certificate(Payment $payment): JsonResponse
    {
        Gate::authorize('view', $payment);

        $dataUrl = app(FileStorageService::class)->privateDataUrl($payment->certificate_path);

        if (! $dataUrl) {
            return $this->notFound('No certificate is available for this payment yet.');
        }

        return response()->json(['success' => true, 'message' => 'OK', 'data' => $dataUrl]);
    }

    /**
     * GET /payments/{payment}/certificate — the real file, streamed inline
     * instead of base64 JSON; see FileStorageService::privateStreamResponse().
     */
    public function certificateFile(Payment $payment): StreamedResponse|JsonResponse
    {
        Gate::authorize('view', $payment);

        $response = app(FileStorageService::class)->privateStreamResponse(
            $payment->certificate_path,
            "abcin-certificate-{$payment->id}.pdf",
        );

        if (! $response) {
            return $this->notFound('No certificate is available for this payment yet.');
        }

        return $response;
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
