<?php

declare(strict_types=1);

namespace App\Observers;

use App\Enums\ClubStatus;
use App\Enums\MembershipStatus;
use App\Enums\NewsStatus;
use App\Enums\PaymentStatus;
use App\Models\Club;
use App\Models\Leader;
use App\Models\Membership;
use App\Models\NewsArticle;
use App\Models\Payment;
use App\Models\Player;
use App\Models\TournamentPayment;
use App\Services\AuditTrail;
use Illuminate\Database\Eloquent\Model;

class SensitiveActionObserver
{
    public function updated(Model $model): void
    {
        $audit = app(AuditTrail::class);
        if ($model instanceof Payment && $model->wasChanged('status') && $model->status === PaymentStatus::Completed) {
            $audit->record('payment.confirmed', 'payment', $model->id, 'Payment '.$model->id.' confirmed', ['amount_kobo' => $model->amount], sourceKey: 'payment:'.$model->id.':confirmed');
        } elseif ($model instanceof TournamentPayment && $model->wasChanged('status') && $model->status === 'completed') {
            $audit->record('payment.confirmed', 'tournament_payment', $model->id, 'Tournament payment '.$model->id.' confirmed', ['amount_kobo' => $model->amount_kobo], sourceKey: 'tournament-payment:'.$model->id.':confirmed');
        } elseif ($model instanceof Club && $model->wasChanged('status')) {
            $action = $model->status === ClubStatus::Active ? 'club.approved' : ($model->status === ClubStatus::Suspended ? 'club.suspended' : null);
            if ($action) {
                $audit->record($action, 'club', $model->id, $model->name, ['new' => $model->status->value]);
            }
        } elseif ($model instanceof Player && $model->wasChanged('status') && $model->status === 'active') {
            $audit->record('player.approved', 'player', $model->id, $model->name, ['new' => 'active']);
        } elseif ($model instanceof Membership && $model->wasChanged('status') && in_array($model->status, [MembershipStatus::Approved, MembershipStatus::Rejected], true)) {
            $audit->record($model->status === MembershipStatus::Approved ? 'membership.approved' : 'membership.rejected', 'membership', $model->id, 'Membership '.$model->id, ['reason' => $model->rejection_reason]);
        } elseif ($model instanceof NewsArticle && $model->wasChanged('status') && $model->status === NewsStatus::Published) {
            $audit->record('news.published', 'news', $model->id, $model->title);
        } elseif ($model instanceof Leader && $model->wasChanged('is_published') && $model->is_published) {
            $audit->record('leader.published', 'leader', $model->id, $model->name);
        }
    }
}
