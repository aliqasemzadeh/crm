<flux:modal name="panels.administrator.user-management.user.edit.modal" class="md:max-w-lg w-full" flyout position="right">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.edit_user') }} : {{ isset($mobile) ? $mobile : '' }}</flux:heading>
            <flux:text class="mt-2">{{ __('app.edit_user_description') }}</flux:text>
        </div>
        <form wire:submit="edit" method="post" class="space-y-4">
        <div class="pb-2 space-y-4">
            <div class="flex items-center justify-center mb-6">
                <flux:file-upload wire:model="photo">
                    <!-- Custom avatar uploader -->
                    <div class="
                        relative flex items-center justify-center size-20 rounded-full transition-colors cursor-pointer
                        border border-zinc-200 dark:border-white/10 hover:border-zinc-300 dark:hover:border-white/10
                        bg-zinc-100 hover:bg-zinc-200 dark:bg-white/10 hover:dark:bg-white/15 in-data-dragging:dark:bg-white/15
                    ">
                        <!-- Show the uploaded file if it exists -->
                        @if ($photo)
                            <img src="{{ $photo?->temporaryUrl() }}" class="size-full object-cover rounded-full" />
                        @elseif ($user?->avatar)
                            <img src="{{ $user->getAvatarUrl() }}" class="size-full object-cover rounded-full" />
                        @else
                            <!-- Show the default icon if no file is uploaded -->
                            <flux:icon name="user" variant="solid" class="text-zinc-500 dark:text-zinc-400" />
                        @endif

                        <!-- Corner upload icon -->
                        <div class="absolute bottom-0 right-0 bg-white dark:bg-zinc-800 rounded-full">
                            <flux:icon name="arrow-up-circle" variant="solid" class="text-zinc-500 dark:text-zinc-400" />
                        </div>

                        @if ($photo || $user?->avatar)
                            <div class="absolute -top-2 -right-2">
                                <flux:button icon="x" size="xs" variant="danger" class="rounded-full !size-6" wire:click.prevent="removeAvatar" />
                            </div>
                        @endif
                    </div>
                </flux:file-upload>
            </div>
            <flux:field>
                    <flux:label>{{ __('app.first_name') }}</flux:label>

                    <flux:input wire:model="first_name" type="text" />

                    <flux:error name="first_name" />
            </flux:field>
            <flux:field>
                <flux:label>{{ __('app.last_name') }}</flux:label>

                <flux:input wire:model="last_name" type="text" />

                <flux:error name="last_name" />
            </flux:field>
            <flux:field>
                <flux:label>{{ __('app.mobile') }}</flux:label>

                <flux:input wire:model="mobile" type="text" />

                <flux:error name="mobile" />
            </flux:field>
            <flux:field>
                <flux:label>{{ __('app.email') }}</flux:label>

                <flux:input wire:model="email" type="email" />

                <flux:error name="email" />
            </flux:field>
            <flux:field>
                <flux:label>{{ __('app.password') }}</flux:label>

                <flux:input wire:model="password" type="password" />

                <flux:error name="password" />
            </flux:field>
            <flux:field>
                <flux:label>{{ __('app.password_confirmation') }}</flux:label>

                <flux:input wire:model="password_confirmation" type="password" />

                <flux:error name="password_confirmation" />
            </flux:field>

            <flux:field>
                <flux:checkbox wire:model="requires_local_network" label="{{ __('app.requires_local_network') }}" />
                <flux:description>{{ __('app.requires_local_network_description') }}</flux:description>
                <flux:error name="requires_local_network" />
            </flux:field>

            <flux:fieldset>
                <flux:legend>{{ __('app.staff_flags_section') }}</flux:legend>
                <flux:description class="mb-3">{{ __('app.staff_flags_section_description') }}</flux:description>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <flux:field>
                        <flux:checkbox wire:model.live="is_salesperson" label="{{ __('app.staff_flag_salesperson') }}" />
                        <flux:error name="is_salesperson" />
                    </flux:field>
                    <flux:field>
                        <flux:checkbox wire:model="is_accountant" label="{{ __('app.staff_flag_accountant') }}" />
                        <flux:error name="is_accountant" />
                    </flux:field>
                    <flux:field>
                        <flux:checkbox wire:model.live="is_warehouse_staff" label="{{ __('app.staff_flag_warehouse') }}" />
                        <flux:error name="is_warehouse_staff" />
                    </flux:field>
                    <flux:field>
                        <flux:checkbox wire:model="is_services_staff" label="{{ __('app.staff_flag_services') }}" />
                        <flux:error name="is_services_staff" />
                    </flux:field>
                </div>
                @if ($is_salesperson)
                    <flux:field class="mt-3">
                        <flux:label>{{ __('app.crm_follow_up_quota') }}</flux:label>
                        <flux:input wire:model="crm_follow_up_quota" type="number" min="1" max="500" placeholder="{{ config('main.defaults.crm_follow_up_quota', 10) }}" />
                        <flux:description>{{ __('app.crm_follow_up_quota_description') }}</flux:description>
                        <flux:error name="crm_follow_up_quota" />
                    </flux:field>
                @endif
                @if ($is_warehouse_staff)
                    <flux:field class="mt-3">
                        <flux:label>{{ __('app.warehouse_check_quota') }}</flux:label>
                        <flux:input wire:model="warehouse_check_quota" type="number" min="1" max="500" placeholder="{{ config('main.defaults.warehouse_check_quota', 15) }}" />
                        <flux:description>{{ __('app.warehouse_check_quota_description') }}</flux:description>
                        <flux:error name="warehouse_check_quota" />
                    </flux:field>
                @endif
            </flux:fieldset>

            <flux:accordion transition>
                <flux:accordion.item
                    :heading="__('app.user_hr_extra_section')"
                    :expanded="count($internal_phone_ids) > 0 || filled($bale_code) || filled($personnel_code) || filled($timex_code) || filled($sepidar_user_id)"
                >
                    <div class="space-y-4 pt-2">
                        <flux:field>
                            <flux:label>{{ __('app.internal_phones') }}</flux:label>
                            <flux:pillbox
                                wire:model="internal_phone_ids"
                                variant="combobox"
                                multiple
                                :filter="false"
                                placeholder="{{ __('app.internal_phone_placeholder') }}"
                            >
                                <x-slot name="input">
                                    <flux:pillbox.input
                                        wire:model.live.debounce.300ms="internal_phone_search"
                                        placeholder="{{ __('app.search_internal_phone') }}"
                                    />
                                </x-slot>
                                @foreach ($this->internalPhoneDevices as $device)
                                    <flux:pillbox.option value="{{ $device->id }}" wire:key="device-{{ $device->id }}">
                                        {{ trim((string) $device->user) }}
                                        @if(filled($device->description))
                                            — {{ $device->description }}
                                        @endif
                                    </flux:pillbox.option>
                                @endforeach
                            </flux:pillbox>
                            <flux:error name="internal_phone_ids" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('app.sepidar_user') }}</flux:label>
                            <flux:select
                                wire:model="sepidar_user_id"
                                variant="combobox"
                                :filter="false"
                                clearable
                                placeholder="{{ __('app.sepidar_user_placeholder') }}"
                            >
                                <x-slot name="input">
                                    <flux:select.input
                                        wire:model.live.debounce.300ms="sepidar_user_search"
                                        placeholder="{{ __('app.search_sepidar_user') }}"
                                    />
                                </x-slot>
                                @foreach ($this->sepidarUsers as $sepidarUser)
                                    <flux:select.option value="{{ $sepidarUser->UserID }}" wire:key="sepidar-user-{{ $sepidarUser->UserID }}">
                                        {{ $sepidarUser->Name }}
                                        @if(filled($sepidarUser->UserName))
                                            ({{ $sepidarUser->UserName }})
                                        @endif
                                    </flux:select.option>
                                @endforeach
                            </flux:select>
                            <flux:error name="sepidar_user_id" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('app.bale_code') }}</flux:label>
                            <flux:input wire:model="bale_code" type="text" />
                            <flux:error name="bale_code" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('app.personnel_code') }}</flux:label>
                            <flux:input wire:model="personnel_code" type="text" />
                            <flux:error name="personnel_code" />
                        </flux:field>

                        <flux:field>
                            <flux:label>{{ __('app.timex_code') }}</flux:label>
                            <flux:input wire:model="timex_code" type="text" />
                            <flux:error name="timex_code" />
                        </flux:field>
                    </div>
                </flux:accordion.item>
            </flux:accordion>

            <flux:field class="mt-4">
                <flux:label>{{ __('app.signature') }}</flux:label>
                <flux:file-upload wire:model="photos" multiple label="{{ __('app.upload_files') }}">
                    <flux:file-upload.dropzone
                        heading="{{ __('app.drop_files_or_click_to_browse') }}"
                        text="{{ __('app.file_upload_limit_text') }}"
                        inline
                    />
                </flux:file-upload>

                <div class="mt-3 flex flex-col gap-2">
                    @foreach ($photos as $index => $uploadedFile)
                        <flux:file-item :heading="$uploadedFile->getClientOriginalName()">
                            <x-slot name="actions">
                                <flux:file-item.remove wire:click="removeUpload('photos', '{{ $uploadedFile->getFilename() }}')" />
                            </x-slot>
                        </flux:file-item>
                    @endforeach

                    @if ($user?->signature)
                        @foreach (json_decode($user->signature, true) ?? [] as $sigPath)
                            <div class="relative group">
                                <img src="{{ asset('storage/' . $sigPath) }}" class="w-full h-auto rounded border border-zinc-200 dark:border-white/10" />
                                <flux:file-item :heading="basename($sigPath)">
                                    <x-slot name="actions">
                                        <flux:file-item.remove wire:click="removeSignature('{{ $sigPath }}')" />
                                    </x-slot>
                                </flux:file-item>
                            </div>
                        @endforeach
                    @endif
                </div>
            </flux:field>
        </div>
        <flux:button type="submit" class="w-full" variant="primary" color="orange">
            {{ __('app.update') }}
        </flux:button>
    </form>
    </div>
</flux:modal>
