<?php

namespace App\Livewire\Forms\Sale;

use Carbon\CarbonInterface;
use Livewire\Form;
use Morilog\Jalali\Jalalian;

class ItemActionForm extends Form
{
    public string $title = '';

    public string $action_date = '';

    public string $link = '';

    public mixed $sales_quantity = 0;

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'action_date' => [
                'required',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! preg_match('/^\d{4}\/\d{2}\/\d{2}$/', (string) $value)) {
                        $fail(__('validation.date', ['attribute' => __('app.item_sales_action_date')]));

                        return;
                    }

                    try {
                        Jalalian::fromFormat('Y/m/d', (string) $value);
                    } catch (\Throwable) {
                        $fail(__('validation.date', ['attribute' => __('app.item_sales_action_date')]));
                    }
                },
            ],
            'link' => [
                'nullable',
                'string',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $link = trim((string) $value);

                    if ($link === '') {
                        return;
                    }

                    if (filter_var($link, FILTER_VALIDATE_URL) === false) {
                        $fail(__('validation.url', ['attribute' => __('app.item_sales_action_link')]));
                    }
                },
            ],
            'sales_quantity' => ['required', 'integer', 'min:0'],
        ];
    }

    public function validationAttributes(): array
    {
        return [
            'title' => __('app.item_sales_action_title'),
            'action_date' => __('app.item_sales_action_date'),
            'link' => __('app.item_sales_action_link'),
            'sales_quantity' => __('app.item_sales_action_quantity'),
        ];
    }

    public function resetDefaults(): void
    {
        $this->title = '';
        $this->action_date = Jalalian::now()->format('Y/m/d');
        $this->link = '';
        $this->sales_quantity = 0;
    }

    public function actionDateCarbon(): CarbonInterface
    {
        return Jalalian::fromFormat('Y/m/d', trim($this->action_date))->toCarbon()->startOfDay();
    }

    public function normalizedLink(): ?string
    {
        $link = trim($this->link);

        return $link !== '' ? $link : null;
    }
}
