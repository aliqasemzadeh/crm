<flux:modal name="panels.sale.item-price.fetchers.modal" class="min-w-[80%]" flyout position="right">
    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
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

        @canany(['sales_item_site_edit', 'sales_item_fee'])
            @if ($this->itemId)
                <livewire:panels.sale.item-price.item-fee :itemId="$this->itemId" :key="'fetcher-item-fee-'.$this->itemId" />
            @endif
        @endcanany

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <flux:field>
                <flux:label>{{ __('app.fetcher') }}</flux:label>
                <flux:select wire:model="fetcher" placeholder="{{ __('app.select_fetcher') }}" searchable>
                    <flux:select.option></flux:select.option>
                    @foreach($supportedFetchers as $name => $class)
                        <flux:select.option :value="$name">{{ $name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:error name="fetcher" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('app.link') }}</flux:label>
                <flux:input wire:model="link" type="text" />
                <flux:error name="link" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('app.fetcher_floor_rial') }}</flux:label>
                <flux:input.group>
                    <flux:input wire:model="floor" type="number" min="0" />
                    <flux:input.group.suffix>{{ __('app.rial') }}</flux:input.group.suffix>
                </flux:input.group>
                <flux:error name="floor" />
            </flux:field>
            <flux:select wire:model="unit" :label="__('app.fetcher_output_unit')" searchable>
                <flux:select.option value="auto">{{ __('app.fetcher_output_unit_auto') }}</flux:select.option>
                <flux:select.option value="rial">{{ __('app.fetcher_unit_rial') }}</flux:select.option>
                <flux:select.option value="toman">{{ __('app.fetcher_unit_toman') }}</flux:select.option>
            </flux:select>
            <div class="flex items-end gap-2">
                <flux:button wire:click="add" variant="primary" color="orange" class="w-full">{{ $editingId ? __('app.save') : __('app.add_fetcher') }}</flux:button>
                @if ($editingId)
                    <flux:button wire:click="resetForm" class="w-full">{{ __('app.cancel') }}</flux:button>
                @endif
            </div>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('app.fetcher') }}</flux:table.column>
                <flux:table.column>{{ __('app.base_domain') }}</flux:table.column>
                <flux:table.column>{{ __('app.link') }}</flux:table.column>
                <flux:table.column>{{ __('app.last_fetched_price') }}</flux:table.column>
                <flux:table.column>{{ __('app.fetcher_last_test') }}</flux:table.column>
                <flux:table.column>{{ __('app.message') }}</flux:table.column>
                <flux:table.column>{{ __('app.action') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach($this->fetchers as $itemFetcher)
                    <flux:table.row wire:key="fetcher-row-{{ $itemFetcher->id }}">
                        <flux:table.cell>{{ $itemFetcher->fetcher }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">{{ $itemFetcher->base_domain ?: '—' }}</flux:table.cell>
                        <flux:table.cell class="max-w-xs truncate" title="{{ $itemFetcher->link }}">{{ $itemFetcher->link }}</flux:table.cell>
                        <flux:table.cell>{{ $itemFetcher->crmPriceRial() !== null ? number_format($itemFetcher->crmPriceRial()).' '.__('app.rial') : '-' }}</flux:table.cell>
                        <flux:table.cell>
                            <div>{{ __('app.fetcher_floor_rial') }}: {{ number_format($itemFetcher->floorRial()) }} {{ __('app.rial') }}</div>
                            @if ($check = $itemFetcher->last_test)
                                <div>{{ $check['status'] }} · {{ $check['at'] }}</div>
                                <div>{{ __('app.fetcher_raw_output') }}: {{ $check['amount'] === null ? '—' : number_format($check['amount']) }} {{ ['rial' => __('app.fetcher_unit_rial'), 'toman' => __('app.fetcher_unit_toman')][$check['unit'] ?? ''] ?? __('app.fetcher_unit_unknown') }} ({{ $check['basis'] }})</div>
                                @if ($check['toman'] !== null) <div>{{ __('app.fetcher_rial_equivalent') }}: {{ number_format(\App\Support\Money::tomanToRial($check['toman']), fmod((float) $check['toman'], 1) ? 1 : 0) }} {{ __('app.rial') }}</div> @endif
                                @if (($check['receipt_toman'] ?? null) !== null)
                                    <div>{{ __('app.fetcher_warehouse_toman') }}: {{ number_format(\App\Support\Money::tomanToRial($check['receipt_toman']), fmod((float) $check['receipt_toman'], 1) ? 1 : 0) }} {{ __('app.rial') }}</div>
                                    @if (($check['diff_percent'] ?? null) !== null)
                                        <div>{{ __('app.fetcher_price_diff') }}: {{ $check['diff_percent'] }}%</div>
                                    @endif
                                @endif
                            @else
                                <div>{{ __('app.fetcher_not_tested') }}</div>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <x-sale.fetcher.status :fetcher="$itemFetcher" />
                            @if($itemFetcher->updated_at)
                                <span class="text-xs">{{ \Morilog\Jalali\Jalalian::fromDateTime($itemFetcher->updated_at)->format('Y/m/d H:i:s') }}</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex gap-2">
                                <flux:tooltip content="{{ __('app.fetcher_open_source') }}">
                                    <flux:button size="xs" variant="primary" color="zinc" icon="link" icon:variant="outline" href="{{ $itemFetcher->link }}" target="_blank" rel="nofollow noopener noreferrer" />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.fetcher_set_unit') }}">
                                    <flux:button size="xs" variant="primary" color="orange" icon="settings" icon:variant="outline" wire:click="edit({{ $itemFetcher->id }})" />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.fetcher_last_test') }}">
                                    <flux:button size="xs" variant="primary" color="sky" icon="scan-search" icon:variant="outline" wire:click="testPrice({{ $itemFetcher->id }})" wire:loading.attr="disabled" />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.fetcher_retry') }}">
                                    <flux:button size="xs" variant="primary" color="green" icon="play" icon:variant="outline" wire:click="run({{ $itemFetcher->id }})" wire:loading.attr="disabled" />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.delete') }}">
                                    <flux:button size="xs" variant="primary" color="red" icon="trash" icon:variant="outline" wire:click="delete({{ $itemFetcher->id }})" wire:confirm="{{ __('app.are_you_sure') }}" />
                                </flux:tooltip>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </div>
</flux:modal>
