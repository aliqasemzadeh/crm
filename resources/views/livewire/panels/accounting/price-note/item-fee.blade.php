<div class="space-y-3">
    @can('accounting_price_note_edit')
        <form wire:submit="save" class="space-y-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700">
            <flux:field>
                <flux:label>{{ __('app.price_announcement') }}</flux:label>
                <flux:input.group>
                    <flux:input
                        required
                        wire:model="fee"
                        mask:dynamic="$money($input, '.', ',', 0)"
                        :icon-trailing="$feeSaved ? 'check' : ''"
                        :class="$feeSaved ? '!border-green-500' : ''"
                    />
                    <flux:input.group.suffix>{{ __('app.rial') }}</flux:input.group.suffix>
                </flux:input.group>
                <flux:error name="fee" />
            </flux:field>
            <flux:button type="submit" variant="primary" color="orange" class="w-full">
                {{ __('app.save') }}
            </flux:button>
        </form>
    @endcan

    @can('accounting_price_note_site_edit')
        @foreach ($prices as $index => $price)
            <form
                wire:submit="saveSite({{ $index }})"
                wire:key="price-note-item-fee-{{ $price['id'] }}"
                class="space-y-3 rounded-xl border border-zinc-200 p-3 dark:border-zinc-700"
            >
                <div class="flex items-center gap-2 text-sm font-bold">
                    @if ($price['color_code'])
                        <span class="size-3.5 shrink-0 rounded-full border border-zinc-200 dark:border-zinc-600" style="background-color: {{ $price['color_code'] }}"></span>
                    @endif
                    <span class="min-w-0 break-words">{{ $price['color'] ?: '—' }} — {{ $price['guarantee'] ?: '—' }}</span>
                </div>

                <flux:field>
                    <flux:label>{{ __('app.site_price') }}</flux:label>
                    <flux:description>{{ __('app.site_price_rial_hint') }}</flux:description>
                    <flux:input.group>
                        <flux:input
                            wire:model.live.debounce.400ms="prices.{{ $index }}.fee"
                            mask:dynamic="$money($input, '.', ',', 0)"
                            :icon-trailing="$price['saved'] ? 'check' : ''"
                            :class="$price['saved'] ? '!border-green-500' : ''"
                        />
                        <flux:input.group.suffix>{{ __('app.rial') }}</flux:input.group.suffix>
                    </flux:input.group>
                    @if ($this->sepidarItem)
                        <div class="mt-2 text-sm">
                            <x-item.price-vat
                                :amount="(float) str_replace(',', '', (string) $price['fee'])"
                                :item="$this->sepidarItem"
                                primary="base"
                            />
                        </div>
                    @endif
                    <flux:error name="prices.{{ $index }}.fee" />
                </flux:field>

                <flux:field>
                    <flux:label>{{ __('app.site_stock') }}</flux:label>
                    <flux:input wire:model="prices.{{ $index }}.stock" type="number" min="0" />
                    <flux:error name="prices.{{ $index }}.stock" />
                </flux:field>

                <flux:button type="submit" variant="primary" color="orange" class="w-full">
                    {{ __('app.save') }}
                </flux:button>
            </form>
        @endforeach
    @endcan
</div>
