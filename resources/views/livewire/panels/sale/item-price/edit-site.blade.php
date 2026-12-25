<flux:modal name="panels.sale.item-price.edit-site.modal" class="md:w-96" flyout position="right">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.edit_irancode') }} : {{ $item_title ?? '' }}</flux:heading>
        </div>
        <form wire:submit="edit" method="post">
            <div class="space-y-4 pb-4">
                <flux:field>
                    <flux:label>{{ __('app.irancode') }}</flux:label>
                    <flux:input wire:model="iran_code" type="text" />
                    <flux:error name="iran_code" />
                </flux:field>
                <flux:checkbox wire:model.live="exclude_from_site" label="{{ __('app.item_should_not_go_to_site') }}" />
            </div>
            <flux:button type="submit" class="w-full" variant="primary" color="orange">
                {{ __('app.update') }}
            </flux:button>
        </form>
    </div>
</flux:modal>
