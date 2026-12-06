<?php

namespace App\Livewire\Forms\Crm;

use App\Enums\CrmOpportunitySourceEnum;
use App\Enums\CrmOpportunityStatusEnum;
use Livewire\Form;

class OpportunityForm extends Form
{
    public string $description = '';

    public string $source = 'phone';

    public ?string $setad_need_number = null;

    public string $status = 'new';

    public mixed $price = null;

    public mixed $profit_amount = null;

    public ?int $contact_id = null;

    public function normalizeAmounts(): void
    {
        $this->price = $this->toNullableInteger($this->price);
        $this->profit_amount = $this->toNullableInteger($this->profit_amount);
        $this->contact_id = $this->contact_id ? (int) $this->contact_id : null;
    }

    public function rules(): array
    {
        return [
            'description' => ['required', 'string', 'min:3'],
            'source' => ['required', 'string', 'in:'.implode(',', array_column(CrmOpportunitySourceEnum::cases(), 'value'))],
            'setad_need_number' => ['nullable', 'string', 'max:100'],
            'status' => ['required', 'string', 'in:'.implode(',', array_column(CrmOpportunityStatusEnum::cases(), 'value'))],
            'price' => ['nullable', 'integer', 'min:0'],
            'profit_amount' => ['nullable', 'integer', 'min:0'],
            'contact_id' => ['nullable', 'integer'],
        ];
    }

    public function validationAttributes(): array
    {
        return [
            'description' => __('app.description'),
            'source' => __('app.crm_opportunity_source'),
            'setad_need_number' => __('app.crm_setad_need_number'),
            'status' => __('app.status'),
            'price' => __('app.crm_opportunity_price'),
            'profit_amount' => __('app.crm_opportunity_profit'),
            'contact_id' => __('app.crm_contact'),
        ];
    }

    public function resetDefaults(): void
    {
        $this->description = '';
        $this->source = CrmOpportunitySourceEnum::Phone->value;
        $this->setad_need_number = null;
        $this->status = CrmOpportunityStatusEnum::New->value;
        $this->price = null;
        $this->profit_amount = null;
        $this->contact_id = null;
    }

    private function toNullableInteger(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) str_replace(',', '', (string) $value);
    }
}
