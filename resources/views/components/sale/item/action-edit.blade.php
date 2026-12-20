<?php

use App\Livewire\Forms\Sale\ItemActionForm;
use App\Models\Sepidar\Local\INV\ItemAction;
use Flux\Flux;
use Livewire\Attributes\On;
use Livewire\Component;
use Morilog\Jalali\Jalalian;

new class extends Component
{
    public ItemActionForm $form;

    public ?int $actionId = null;

    public ?int $itemId = null;

    #[On('panels.sale.item.action-edit.assign-data')]
    public function assignData(int $id, int $itemId): void
    {
        $this->authorize('sales_item_action_edit');

        $action = ItemAction::query()
            ->where('item_ref', $itemId)
            ->findOrFail($id);

        $this->actionId = $action->id;
        $this->itemId = $itemId;
        $this->form->title = $action->title;
        $this->form->action_date = $action->action_date
            ? Jalalian::fromDateTime($action->action_date)->format('Y/m/d')
            : '';
        $this->form->link = $action->link ?? '';
        $this->form->sales_quantity = $action->sales_quantity;
        $this->resetValidation();

        Flux::modal('panels.sale.item.action-edit.modal')->show();
    }

    public function save(): void
    {
        $this->authorize('sales_item_action_edit');

        if (! $this->actionId || ! $this->itemId) {
            return;
        }

        $this->form->validate();

        ItemAction::query()
            ->where('item_ref', $this->itemId)
            ->findOrFail($this->actionId)
            ->update([
                'title' => trim($this->form->title),
                'action_date' => $this->form->actionDateCarbon()->toDateString(),
                'link' => $this->form->normalizedLink(),
                'sales_quantity' => (int) $this->form->sales_quantity,
            ]);

        $this->dispatch('panels.sale.item.stats.actions-updated');
        Flux::modal('panels.sale.item.action-edit.modal')->close();
        Flux::toast(__('app.saved_successfully', ['name' => __('app.item_sales_action')]));
    }
};
?>

<flux:modal name="panels.sale.item.action-edit.modal" flyout position="right" class="md:w-[28rem]">
    <form wire:submit="save" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.item_sales_action_edit') }}</flux:heading>
            <flux:subheading>{{ __('app.item_sales_action_edit_description') }}</flux:subheading>
        </div>

        <flux:input
            wire:model="form.title"
            label="{{ __('app.item_sales_action_title') }}"
            required
        />

        <x-date-select
            wire:model="form.action_date"
            :label="__('app.item_sales_action_date')"
            :required="true"
        />
        <flux:error name="form.action_date" />

        <flux:input
            type="url"
            wire:model="form.link"
            label="{{ __('app.item_sales_action_link') }}"
            description="{{ __('app.item_sales_action_link_optional') }}"
            placeholder="https://"
        />

        <flux:input
            type="number"
            min="0"
            wire:model="form.sales_quantity"
            label="{{ __('app.item_sales_action_quantity') }}"
            required
        />

        <flux:button type="submit" variant="primary" color="orange" class="w-full">
            {{ __('app.save') }}
        </flux:button>
    </form>
</flux:modal>
