<?php

namespace App\Livewire\Forms\Crm;

use App\Enums\CrmCustomerTypeEnum;
use Livewire\Form;

class CustomerForm extends Form
{
    public ?string $title = null;

    public string $type = 'individual';

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:'.implode(',', array_column(CrmCustomerTypeEnum::cases(), 'value'))],
        ];
    }

    public function validationAttributes(): array
    {
        return [
            'title' => __('app.title'),
            'type' => __('app.type'),
        ];
    }

    public function resetDefaults(): void
    {
        $this->title = null;
        $this->type = CrmCustomerTypeEnum::Individual->value;
    }
}
