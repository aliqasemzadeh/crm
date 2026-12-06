<?php

namespace App\Livewire\Forms\Crm;

use Carbon\CarbonInterface;
use Livewire\Form;
use Morilog\Jalali\Jalalian;

class OpportunityActivityForm extends Form
{
    public string $body = '';

    public string $due_at = '';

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
        ];
    }

    public function validationAttributes(): array
    {
        return [
            'body' => __('app.crm_activity_body'),
            'due_at' => __('app.crm_activity_due_at'),
        ];
    }

    public function resetDefaults(): void
    {
        $this->body = '';
        $this->due_at = '';
    }

    public function dueAtCarbon(): ?CarbonInterface
    {
        $value = trim($this->due_at);

        if ($value === '') {
            return null;
        }

        return Jalalian::fromFormat('Y/m/d', $value)->toCarbon()->startOfDay();
    }
}
