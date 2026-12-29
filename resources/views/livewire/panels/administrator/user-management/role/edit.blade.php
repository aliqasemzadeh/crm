<flux:modal name="panels.administrator.user-management.role.edit.modal" flyout position="right" class="md:w-96">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.edit_role') }} : {{ $role->name }}</flux:heading>
            <flux:text class="mt-2">{{ __('app.edit_role_description') }}</flux:text>
        </div>
        <!-- Modal body -->
        <form wire:submit="edit" method="post">
            <div class="pb-2">
                <flux:field>
                    <flux:label>{{ __('app.name') }}</flux:label>

                    <flux:input wire:model="name" type="text" />

                    <flux:error name="name" />
                </flux:field>
                <flux:field>
                    <flux:label>{{ __('app.guard_name') }}</flux:label>

                    <flux:input wire:model="guard_name" type="text" />

                    <flux:error name="guard_name" />
                </flux:field>
            </div>
            <flux:button type="submit" class="w-full" variant="primary" color="orange">
                {{ __('app.update') }}
            </flux:button>
        </form>
    </div>
</flux:modal>
