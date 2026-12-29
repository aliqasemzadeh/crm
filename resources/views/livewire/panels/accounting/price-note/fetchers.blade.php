<flux:modal name="panels.accounting.price-note.fetchers.modal" class="min-w-[80%]" flyout position="right">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.fetchers') }}</flux:heading>
        </div>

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

            <div class="flex items-end">
                <flux:button wire:click="add" variant="primary" color="orange" class="w-full">{{ __('app.add_fetcher') }}</flux:button>
            </div>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('app.fetcher') }}</flux:table.column>
                <flux:table.column>{{ __('app.base_domain') }}</flux:table.column>
                <flux:table.column>{{ __('app.link') }}</flux:table.column>
                <flux:table.column>{{ __('app.last_fetched_price') }}</flux:table.column>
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
                            <x-sale.fetcher.status :fetcher="$itemFetcher" />
                                @if($itemFetcher->updated_at)
                                    <span
                                        class="text-xs">{{ \Morilog\Jalali\Jalalian::fromDateTime($itemFetcher->updated_at)->format('Y/m/d H:i:s') }}</span>
                                @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex gap-2">
                                <flux:tooltip content="{{ __('app.fetcher_open_source') }}">
                                    <flux:button size="xs" variant="primary" color="zinc" icon="link" icon:variant="outline" href="{{ $itemFetcher->link }}" target="_blank" rel="nofollow noopener noreferrer" />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.fetcher_retry') }}">
                                    <flux:button size="xs" variant="primary" color="green" icon="play" icon:variant="outline" wire:click="run({{ $itemFetcher->id }})" wire:loading.attr="disabled" />
                                </flux:tooltip>
                                <x-ui.action-delete wire:click="delete({{ $itemFetcher->id }})" />
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </div>
</flux:modal>
