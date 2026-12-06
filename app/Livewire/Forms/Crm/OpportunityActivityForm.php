<?php

namespace App\Livewire\Forms\Crm;

use Carbon\CarbonInterface;
use Livewire\Form;
use Morilog\Jalali\Jalalian;

class OpportunityActivityForm extends Form
{
    public string $body = '';

    public string $due_at = '';

    public string $due_time = '';

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'min:3'],
            'due_at' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || trim((string) $value) === '') {
                        return;
                    }

                    if (! preg_match('/^\d{4}\/\d{2}\/\d{2}$/', (string) $value)) {
                        $fail(__('validation.date', ['attribute' => __('app.crm_activity_due_at')]));

                        return;
                    }

                    try {
                        Jalalian::fromFormat('Y/m/d', (string) $value);
                    } catch (\Throwable) {
                        $fail(__('validation.date', ['attribute' => __('app.crm_activity_due_at')]));
                    }
                },
            ],
            'due_time' => [
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $time = trim((string) $value);

                    if ($time === '') {
                        return;
                    }

                    if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $time, $matches) !== 1) {
                        $fail(__('validation.date', ['attribute' => __('app.crm_activity_due_time')]));

                        return;
                    }

                    $minutes = ((int) $matches[1] * 60) + (int) $matches[2];

                    if ($minutes < 7 * 60 || $minutes > 22 * 60) {
                        $fail(__('app.crm_activity_due_time_range'));

                        return;
                    }

                    if (trim($this->due_at) === '') {
                        $fail(__('app.crm_activity_time_requires_date'));
                    }
                },
            ],
        ];
    }

    public function validationAttributes(): array
    {
        return [
            'body' => __('app.crm_activity_body'),
            'due_at' => __('app.crm_activity_due_at'),
            'due_time' => __('app.crm_activity_due_time'),
        ];
    }

    public function resetDefaults(): void
    {
        $this->body = '';
        $this->due_at = '';
        $this->due_time = '';
    }

    public function dueAtCarbon(): ?CarbonInterface
    {
        $date = trim($this->due_at);

        if ($date === '') {
            return null;
        }

        $carbon = Jalalian::fromFormat('Y/m/d', $date)->toCarbon()->startOfDay();
        $time = trim($this->due_time);

        if ($time !== '' && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $time, $matches) === 1) {
            $carbon->setTime((int) $matches[1], (int) $matches[2], 0);
        }

        return $carbon;
    }
}
