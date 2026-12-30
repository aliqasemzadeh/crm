<div>
    <flux:modal name="panels.sale.item-price.fetchers.modal" class="min-w-[80%]" flyout position="right">
        <div class="space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <flux:heading size="lg">{{ __('app.fetcher_manage_item') }}</flux:heading>
                    @if ($this->item)
                        <flux:text>{{ $this->item->Code }} · {{ $this->item->Title }}</flux:text>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-1">
                    @if ($this->item?->siteUrl())
                        <flux:tooltip content="{{ __('app.open_setaregan_site') }}">
                            <flux:button size="xs" variant="primary" color="rose" icon="external-link" icon:variant="outline" href="{{ $this->item->siteUrl() }}" target="_blank" rel="noopener noreferrer" />
                        </flux:tooltip>
                    @endif
                    @can('sales_item_site_edit')
                        @if ($this->itemId)
                            <flux:tooltip content="{{ __('app.website_edit') }}">
                                <flux:button size="xs" variant="primary" color="fuchsia" icon="globe" icon:variant="outline" wire:click="$dispatch('panels.sale.item-price.edit-site.assign-data', { id: {{ (int) $this->itemId }} })" />
                            </flux:tooltip>
                        @endif
                    @endcan
                </div>
            </div>

            @if ($this->item?->isSiteExcluded())
                <flux:callout variant="warning" icon="ban">{{ __('app.item_should_not_go_to_site') }}</flux:callout>
            @elseif ($this->item && ! $this->item->hasSiteCode())
                <flux:callout variant="warning" icon="triangle-alert">{{ __('app.irancode_not_set') }}</flux:callout>
            @endif

            @if ($this->itemId)
                <flux:accordion>
                    @canany(['sales_item_site_edit', 'sales_item_fee'])
                        <flux:accordion.item>
                            <flux:accordion.heading>{{ __('app.price_announcement') }}</flux:accordion.heading>
                            <flux:accordion.content>
                                <livewire:panels.sale.item-price.item-fee :itemId="$this->itemId" :key="'fetcher-item-fee-'.$this->itemId" />
                            </flux:accordion.content>
                        </flux:accordion.item>
                    @endcanany
                    @can('sales_item_fetchers')
                        <flux:accordion.item>
                            <flux:accordion.heading>{{ __('app.torob_pricing') }}</flux:accordion.heading>
                            <flux:accordion.content>
                                <livewire:panels.sale.item-price.torob-pricing :itemId="$this->itemId" :key="'fetcher-torob-'.$this->itemId" />
                            </flux:accordion.content>
                        </flux:accordion.item>
                    @endcan
                </flux:accordion>
            @endif

            <div class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading size="sm">{{ __('app.fetchers') }}</flux:heading>
                    <flux:text>{{ __('app.fetcher_count', ['count' => $this->fetchers->count()]) }}</flux:text>
                </div>

                @forelse ($this->fetchers as $itemFetcher)
                    <div
                        class="space-y-3 rounded-xl border p-3 {{ $itemFetcher->isOutOfStock() ? 'border-rose-300 bg-rose-50/50 dark:border-rose-800 dark:bg-rose-950/20' : 'border-zinc-200 bg-zinc-50/70 dark:border-zinc-700 dark:bg-zinc-800/40' }}"
                        wire:key="fetcher-manage-{{ $itemFetcher->id }}-{{ $itemFetcher->updated_at?->timestamp }}"
                    >
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium">{{ $itemFetcher->fetcher }}</span>
                                    @if ($itemFetcher->base_domain)
                                        <flux:badge color="zinc" size="sm">{{ $itemFetcher->base_domain }}</flux:badge>
                                    @endif
                                    <span class="text-sm font-bold tabular-nums">
                                        {{ $itemFetcher->crmPriceRial() !== null ? number_format($itemFetcher->crmPriceRial()).' '.__('app.rial') : '—' }}
                                    </span>
                                </div>
                                <a href="{{ $itemFetcher->link }}" target="_blank" rel="nofollow noopener noreferrer" class="block truncate text-xs text-sky-600 hover:underline dark:text-sky-400" title="{{ $itemFetcher->link }}">
                                    {{ $itemFetcher->link }}
                                </a>
                                <x-sale.fetcher.status :fetcher="$itemFetcher" />
                            </div>
                            <div class="flex shrink-0 flex-wrap items-center gap-1">
                                <flux:tooltip content="{{ __('app.fetcher_open_source') }}">
                                    <flux:button size="xs" variant="primary" color="zinc" icon="link" icon:variant="outline" href="{{ $itemFetcher->link }}" target="_blank" rel="nofollow noopener noreferrer" />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.edit') }}">
                                    <flux:button size="xs" variant="primary" color="orange" icon="pencil" icon:variant="outline" wire:click="edit({{ $itemFetcher->id }})" />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.fetcher_last_test') }}">
                                    <flux:button size="xs" variant="primary" color="sky" icon="scan-search" icon:variant="outline" wire:click="testPrice({{ $itemFetcher->id }})" wire:loading.attr="disabled" />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.fetcher_retry') }}">
                                    <flux:button size="xs" variant="primary" color="green" icon="play" icon:variant="outline" wire:click="run({{ $itemFetcher->id }})" wire:loading.attr="disabled" />
                                </flux:tooltip>
                                <x-ui.action-delete wire:click="delete({{ $itemFetcher->id }})" />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-2 text-xs text-zinc-600 dark:text-zinc-300 md:grid-cols-2">
                            <div>{{ __('app.fetcher_floor_rial') }}: {{ number_format($itemFetcher->floorRial()) }} {{ __('app.rial') }}</div>
                            <div>{{ __('app.fetcher_output_unit') }}: {{ ['rial' => __('app.fetcher_unit_rial'), 'toman' => __('app.fetcher_unit_toman'), 'auto' => __('app.fetcher_output_unit_auto')][$itemFetcher->output_unit] ?? __('app.fetcher_unit_unknown') }}</div>
                            @if ($itemFetcher->last_attempt_at)
                                <div>{{ __('app.fetcher_last_attempt') }}: {{ \Morilog\Jalali\Jalalian::fromDateTime($itemFetcher->last_attempt_at)->format('Y/m/d H:i') }}</div>
                            @endif
                            @if ($check = $itemFetcher->last_test)
                                <div>
                                    {{ __('app.fetcher_last_test') }}:
                                    {{ $check['status'] }}
                                    @if (! empty($check['at']))
                                        · {{ \Morilog\Jalali\Jalalian::fromDateTime($check['at'])->format('Y/m/d H:i') }}
                                    @endif
                                </div>
                                <div>{{ __('app.fetcher_raw_output') }}: {{ $check['amount'] === null ? '—' : number_format($check['amount']) }} {{ ['rial' => __('app.fetcher_unit_rial'), 'toman' => __('app.fetcher_unit_toman')][$check['unit'] ?? ''] ?? __('app.fetcher_unit_unknown') }}@if (! empty($check['basis'])) ({{ $check['basis'] }})@endif</div>
                                @if (($check['toman'] ?? null) !== null)
                                    <div>{{ __('app.fetcher_rial_equivalent') }}: {{ number_format(\App\Support\Money::tomanToRial($check['toman']), fmod((float) $check['toman'], 1) ? 1 : 0) }} {{ __('app.rial') }}</div>
                                @endif
                                @if (($check['receipt_toman'] ?? null) !== null)
                                    <div>{{ __('app.fetcher_warehouse_toman') }}: {{ number_format(\App\Support\Money::tomanToRial($check['receipt_toman']), fmod((float) $check['receipt_toman'], 1) ? 1 : 0) }} {{ __('app.rial') }}</div>
                                    @if (($check['diff_percent'] ?? null) !== null)
                                        <div>{{ __('app.fetcher_price_diff') }}: {{ $check['diff_percent'] }}%</div>
                                    @endif
                                @endif
                            @else
                                <div>{{ __('app.fetcher_not_tested') }}</div>
                            @endif
                        </div>
                    </div>
                @empty
                    <flux:callout icon="list">{{ __('app.fetchers_empty') }}</flux:callout>
                @endforelse

                <flux:button wire:click="create" variant="primary" color="orange" icon="plus" class="w-full">
                    {{ __('app.add_fetcher') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="panels.sale.item-price.fetchers.form.modal" flyout position="right" class="md:w-[28rem]">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $editingId ? __('app.fetcher_edit') : __('app.add_fetcher') }}</flux:heading>
                <flux:subheading>{{ $editingId ? __('app.fetcher_edit_description') : __('app.fetcher_create_description') }}</flux:subheading>
            </div>

            <flux:select wire:model="form.fetcher" :label="__('app.fetcher')" placeholder="{{ __('app.select_fetcher') }}" searchable>
                <flux:select.option value="">{{ __('app.select_fetcher') }}</flux:select.option>
                @foreach ($supportedFetchers as $name => $class)
                    <flux:select.option :value="$name">{{ $name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:error name="form.fetcher" />

            <flux:field>
                <flux:label>{{ __('app.link') }}</flux:label>
                <flux:input wire:model="form.link" type="url" />
                <flux:error name="form.link" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('app.fetcher_floor_rial') }}</flux:label>
                <flux:input.group>
                    <flux:input wire:model="form.floor" type="number" min="0" />
                    <flux:input.group.suffix>{{ __('app.rial') }}</flux:input.group.suffix>
                </flux:input.group>
                <flux:error name="form.floor" />
            </flux:field>

            <flux:select wire:model="form.unit" :label="__('app.fetcher_output_unit')" searchable>
                <flux:select.option value="auto">{{ __('app.fetcher_output_unit_auto') }}</flux:select.option>
                <flux:select.option value="rial">{{ __('app.fetcher_unit_rial') }}</flux:select.option>
                <flux:select.option value="toman">{{ __('app.fetcher_unit_toman') }}</flux:select.option>
            </flux:select>
            <flux:error name="form.unit" />
            <flux:text size="sm">{{ __('app.fetcher_unit_shared_hint') }}</flux:text>

            <flux:button type="submit" variant="primary" color="orange" class="w-full">
                {{ __('app.save') }}
            </flux:button>
        </form>
    </flux:modal>
</div>
