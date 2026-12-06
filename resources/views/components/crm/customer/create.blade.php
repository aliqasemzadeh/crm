<?php

use App\Enums\CrmCustomerTypeEnum;
use App\Livewire\Forms\Crm\CustomerForm;
use App\Models\Crm\Customer;
use Flux\Flux;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public CustomerForm $form;

    public function mount(): void
    {
        $this->form->resetDefaults();
    }

    #[Computed]
    public function typeOptions(): array
    {
        return CrmCustomerTypeEnum::options();
    }

    public function save(): void
    {
        $this->authorize('crm_customer_create');

        $validated = $this->form->validate();

        Customer::query()->create([
            'title' => filled($validated['title'] ?? null) ? trim($validated['title']) : null,
            'type' => $validated['type'],
        ]);

        Cache::forget('crm.dashboard.customer_stats');
        $this->form->resetDefaults();

        $this->dispatch('panels.crm.customer.index.render');
        Flux::modal('panels.crm.customer.create.modal')->close();
        Flux::toast(__('app.saved_successfully', ['name' => __('app.customer')]));
    }
};
?>

<flux:modal name="panels.crm.customer.create.modal" flyout position="right" class="md:w-[28rem]">
    <form wire:submit="save" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.create_crm_customer') }}</flux:heading>
            <flux:subheading>{{ __('app.create_crm_customer_description') }}</flux:subheading>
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
