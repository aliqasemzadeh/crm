<?php

use App\Enums\CrmCustomerTypeEnum;
use App\Livewire\Forms\Crm\CustomerForm;
use App\Models\Crm\Customer;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public CustomerForm $form;

    public ?int $customerId = null;

    #[On('panels.crm.customer.edit.assign-data')]
    public function assignData(int $id): void
    {
        $customer = Customer::query()->findOrFail($id);

        $this->customerId = $customer->id;
        $this->form->title = $customer->title;
        $this->form->type = $customer->type->value;

        Flux::modal('panels.crm.customer.edit.modal')->show();
    }

    #[Computed]
    public function typeOptions(): array
    {
        return CrmCustomerTypeEnum::options();
    }

    public function save(): void
    {
        $this->authorize('crm_customer_edit');

        if (! $this->customerId) {
            return;
        }

        $validated = $this->form->validate();

        Customer::query()->findOrFail($this->customerId)->update([
            'title' => filled($validated['title'] ?? null) ? trim($validated['title']) : null,
            'type' => $validated['type'],
        ]);

        Cache::forget('crm.dashboard.customer_stats');
        $this->dispatch('panels.crm.customer.index.render');
        Flux::modal('panels.crm.customer.edit.modal')->close();
        Flux::toast(__('app.saved_successfully', ['name' => __('app.customer')]));
    }
};
?>

<flux:modal name="panels.crm.customer.edit.modal" flyout position="right" class="md:w-[28rem]">
    <form wire:submit="save" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.edit_crm_customer') }}</flux:heading>
            <flux:subheading>{{ __('app.edit_crm_customer_description') }}</flux:subheading>
        </div>

        <flux:input
            wire:model="form.title"
            label="{{ __('app.title') }}"
            description="{{ __('app.crm_customer_title_optional') }}"
        />
        <flux:error name="form.title" />

        <flux:select wire:model="form.type" searchable label="{{ __('app.type') }}">
            @foreach ($this->typeOptions as $option)
                <flux:select.option value="{{ $option['value'] }}">{{ $option['label'] }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:error name="form.type" />

        <flux:button type="submit" variant="primary" color="orange" class="w-full">
            {{ __('app.save') }}
        </flux:button>
    </form>
</flux:modal>
