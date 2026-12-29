<flux:modal name="panels.administrator.user-management.user.roles.modal" class="min-w-full min-h-full">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.roles') }}: {{ isset($user) ? $user->mobile : '' }}</flux:heading>
            <flux:text class="mt-2">{{ __('app.roles_description') }}</flux:text>
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div>
                <flux:field>
                    <flux:field>
                        <flux:label>{{ __('app.search') }}</flux:label>
                        <flux:input wire:model.live="search" type="text" />
                        <flux:error name="search" />
                    </flux:field>
                </flux:field>

                <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach($roles as $role)
                        <li class="pb-3 sm:pb-4">
                            <div class="flex items-center space-x-4 rtl:space-x-reverse">
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium text-gray-900 truncate dark:text-white">
                                        {{ $role->name }}
                                    </p>
                                    <p class="text-sm text-gray-500 truncate dark:text-gray-400">

                                    </p>
                                </div>
                                <div class="inline-flex items-center text-base font-semibold text-gray-900 dark:text-white">
                                    @can('administrator_user_management_roles')
                                        <flux:tooltip content="{{ __('app.add') }}">
                                            <flux:button size="xs" variant="primary" color="teal" icon="circle-plus" icon:variant="outline" wire:click="assign({{ $role->id }})" wire:confirm="{{ __('app.are_you_sure') }}" />
                                        </flux:tooltip>
                                    @endcan
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>


            </div>

            <div>
                <ul class="divide-y divide-gray-200 dark:divide-gray-700">
                    @foreach(isset($user) && isset($user->roles) ? $user->roles : [] as $role)
                        <li class="pb-3 sm:pb-4">
                            <div class="flex items-center space-x-4 rtl:space-x-reverse">
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium text-gray-900 truncate dark:text-white">
                                        {{ $role->name }}
                                    </p>
                                    <p class="text-sm text-gray-500 truncate dark:text-gray-400">

                                    </p>
                                </div>
                                <div class="inline-flex items-center text-base font-semibold text-gray-900 dark:text-white">
                                    @can('administrator_user_management_roles')
                                        <x-ui.action-delete wire:click="delete({{ $role->id }})" />
                                    @endcan
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

    </div>
</flux:modal>
