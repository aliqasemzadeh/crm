<?php

namespace App\Console\Commands\Crm;

use App\Jobs\Notification\BaleSendMessageJob;
use App\Models\Calender\Day;
use App\Models\Crm\OpportunityActivity;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class OpportunityActivityDueReminderCommand extends Command
{
    protected $signature = 'app:crm:opportunity-activity-due-reminder';

    protected $description = 'Send Bale reminders for opportunity activities due today, and day-before warnings for 07:00–11:00 due times';

    public function handle(): int
    {
        Log::info('Command app:crm:opportunity-activity-due-reminder started.');

        if (Day::isNonWorkingDay()) {
            $this->info('Today is a non-working day. Skipping command execution.');
            Log::info('Command app:crm:opportunity-activity-due-reminder skipped (non-working day).');

            return self::SUCCESS;
        }

        $todaySent = $this->remindDueToday();
        $tomorrowSent = $this->warnDueTomorrowMorning();

        $this->info("Dispatched {$todaySent} today reminder(s) and {$tomorrowSent} day-before warning(s).");
        Log::info('Command app:crm:opportunity-activity-due-reminder finished.', [
            'today' => $todaySent,
            'tomorrow_morning' => $tomorrowSent,
        ]);

        return self::SUCCESS;
    }

    private function remindDueToday(): int
    {
        $sent = 0;
        $date = today()->toDateString();

        $this->pendingActivities()
            ->whereDate('due_at', $date)
            ->each(function (OpportunityActivity $activity) use ($date, &$sent): void {
                if ($this->dispatchReminder($activity, 'today', $date, 'app.crm_opportunity_due_today_bale_message')) {
                    $sent++;
                }
            });

        return $sent;
    }

    private function warnDueTomorrowMorning(): int
    {
        $sent = 0;
        $tomorrow = today()->addDay()->toDateString();

        $this->pendingActivities()
            ->whereDate('due_at', $tomorrow)
            ->whereTime('due_at', '>=', '07:00:00')
            ->whereTime('due_at', '<=', '11:00:00')
            ->each(function (OpportunityActivity $activity) use ($tomorrow, &$sent): void {
                if ($this->dispatchReminder($activity, 'tomorrow_morning', $tomorrow, 'app.crm_opportunity_due_tomorrow_morning_bale_message')) {
                    $sent++;
                }
            });

        return $sent;
    }

    /**
     * @return Builder<OpportunityActivity>
     */
    private function pendingActivities(): Builder
    {
        return OpportunityActivity::query()
            ->pendingReminders()
            ->with([
                'creator:id,first_name,last_name,bale_code',
                'opportunity:id,customer_id',
                'opportunity.customer',
            ])
            ->whereHas('opportunity')
            ->orderBy('due_at');
    }

    private function dispatchReminder(
        OpportunityActivity $activity,
        string $kind,
        string $dueDate,
        string $translationKey,
    ): bool {
        $user = $activity->creator;

        if (! $user || blank($user->bale_code)) {
            return false;
        }

        $cacheKey = "crm.opportunity.activity.due.{$kind}.{$activity->id}.{$dueDate}";

        if (! Cache::add($cacheKey, true, now()->endOfDay())) {
            return false;
        }

        $message = __($translationKey, [
            'name' => $user->name,
            'customer' => $activity->opportunity?->customer?->displayTitle() ?: '—',
            'body' => filled($activity->body) ? $activity->body : '—',
            'due_at' => $activity->dueAtJalaliLabel(),
            'url' => route('panels.crm.opportunity.view', $activity->opportunity_id),
        ]);

        BaleSendMessageJob::dispatch($message, 'crm', (string) $user->bale_code);

        return true;
    }
}
