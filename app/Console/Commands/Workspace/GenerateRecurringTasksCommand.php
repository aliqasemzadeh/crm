<?php

namespace App\Console\Commands\Workspace;

use App\Jobs\Notification\BaleSendMessageJob;
use App\Models\Calender\Day;
use App\Models\Workspace\Task;
use App\Models\Workspace\TaskChecklist;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Morilog\Jalali\Jalalian;

class GenerateRecurringTasksCommand extends Command
{
    protected $signature = 'app:workspace:generate-recurring-tasks';

    protected $description = 'Generate recurring workspace tasks and notify assignees';

    public function handle(): int
    {
        Log::info('Command app:workspace:generate-recurring-tasks started.');
        if (Day::isNonWorkingDay()) {
            $this->info('Today is a non-working day (Friday or holiday). Skipping command execution.');

            return self::SUCCESS;
        }

        $now = now();

        $templates = Task::query()
            ->whereIn('repeat_type', ['daily', 'weekly', 'monthly'])
            ->with(['users', 'checklists'])
            ->get();

        foreach ($templates as $template) {
            $nextDay = $this->resolveNextRepeatAt($template, $now);
            if (! $nextDay) {
                continue;
            }

            $nextScheduled = $this->resolveNextRepeatAt($template, $nextDay);

            $dayStart = $nextDay->copy()->startOfDay();
            $startsAt = $dayStart->copy()->setTime(8, 0);
            $dueAt = $dayStart->copy()->setTime(23, 55);

            // Update title with Jalali date and remove old dates
            $jalaliDate = Jalalian::fromDateTime($nextDay)->format('Y/m/d');
            $newTitle = $template->title;
            // Remove pattern: "تاریخ:YYYY/MM/DD" or "تاریخ: YYYY/MM/DD"
            $newTitle = preg_replace('/تاریخ:\s*\d{4}\/\d{2}\/\d{2}/u', '', $newTitle);
            $newTitle = trim($newTitle).' '."تاریخ:$jalaliDate";

            $task = Task::create([
                'title' => $newTitle,
                'description' => $template->description,
                'status' => 'planning',
                'order' => 0,
                'approval_status' => 'none',
                'approved_by' => null,
                'approved_at' => null,
                'review_note' => null,
                'priority' => $template->priority,
                'starts_at' => $startsAt,
                'due_at' => $dueAt,
                'done_at' => null,
                'created_by' => $template->created_by,
                'source' => 'system',
                'repeat_type' => $template->repeat_type,
                'repeat_weekday' => $template->repeat_weekday,
                'repeat_monthday' => $template->repeat_monthday,
                'generated_from_task_id' => $template->id,
                'next_repeat_at' => $nextScheduled,
                'is_locked' => false,
                'locked_by' => null,
                'locked_at' => null,
            ]);

            if ($template->users->isNotEmpty()) {
                $syncData = [];
                foreach ($template->users as $user) {
                    $syncData[$user->id] = [
                        'role' => $user->pivot->role,
                        'assigned_at' => now(),
                        'assigned_by' => $template->created_by,
                    ];
                }
                $task->users()->sync($syncData);
            }

            if ($template->checklists->isNotEmpty()) {
                $ts = now();
                $rows = [];
                foreach ($template->checklists as $checklist) {
                    $rows[] = [
                        'task_id' => $task->id,
                        'title' => $checklist->title,
                        'order' => (int) ($checklist->order ?? 0),
                        'is_done' => false,
                        'done_at' => null,
                        'done_by' => null,
                        'deleted_at' => null,
                        'created_at' => $ts,
                        'updated_at' => $ts,
                    ];
                }

                TaskChecklist::query()->insert($rows);
            }

            $workspaceUrl = route('panels.workspace.dashboard.index');

            foreach ($task->assignees as $assignee) {
                if (blank($assignee->bale_code)) {
                    continue;
                }

                BaleSendMessageJob::dispatch(
                    __('app.task.notifications.recurring_created_bale', [
                        'name' => $assignee->name,
                        'title' => $task->title,
                        'url' => $workspaceUrl,
                    ]),
                    'crm',
                    (string) $assignee->bale_code,
                );
            }

            $template->update([
                'last_repeated_at' => $now,
                'next_repeat_at' => null,
                'repeat_type' => 'none',
            ]);
        }

        Log::info('Command app:workspace:generate-recurring-tasks finished.');

        return self::SUCCESS;
    }

    /**
     * Next calendar occurrence (start of day). Daily/weekly skip Friday unless monthly.
     */
    private function resolveNextRepeatAt(Task $task, Carbon $from): ?Carbon
    {
        if ($task->repeat_type === 'daily') {
            $next = $from->copy()->addDay()->startOfDay();

            return $this->skipNonWorkingDay($next);
        }

        if ($task->repeat_type === 'weekly') {
            $weekdayMap = [0 => 6, 1 => 0, 2 => 1, 3 => 2, 4 => 3, 5 => 4, 6 => 5];
            $weekday = $weekdayMap[(int) ($task->repeat_weekday ?? 0)] ?? 6;
            $daysUntil = ($weekday - (int) $from->dayOfWeek + 7) % 7;
            $daysUntil = $daysUntil === 0 ? 7 : $daysUntil;

            $next = $from->copy()->addDays($daysUntil)->startOfDay();

            return $this->skipNonWorkingDay($next);
        }

        if ($task->repeat_type === 'monthly') {
            $monthDay = (int) ($task->repeat_monthday ?? 1);
            $target = $from->copy()->addMonthNoOverflow()->startOfMonth();
            $safeDay = min($monthDay, $target->daysInMonth);

            $next = $target->copy()->day($safeDay)->startOfDay();

            return $this->skipNonWorkingDay($next);
        }

        return null;
    }

    private function skipNonWorkingDay(Carbon $date): Carbon
    {
        $d = $date->copy()->startOfDay();

        while (Day::isNonWorkingDay($d)) {
            $d->addDay();
        }

        return $d;
    }
}
