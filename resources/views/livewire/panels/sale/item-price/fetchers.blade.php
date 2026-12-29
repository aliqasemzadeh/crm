<flux:modal name="panels.sale.item-price.fetchers.modal" class="min-w-[80%]" flyout position="right">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.fetchers') }}</flux:heading>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <flux:field>
                <flux:label>{{ __('app.fetcher') }}</flux:label>
                <flux:select wire:model="fetcher" placeholder="{{ __('app.select_fetcher') }}">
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
            <flux:select wire:model="unit" label="واحد خروجی دریافت‌کننده">
                <flux:select.option value="auto">تشخیص خودکار در صورت وجود شاهد</flux:select.option>
                <flux:select.option value="rial">ریال</flux:select.option>
                <flux:select.option value="toman">تومان</flux:select.option>
            </flux:select>
            <div class="flex items-end gap-2">
                <flux:button wire:click="add" variant="primary">{{ $editingId ? 'ذخیرهٔ تنظیمات' : __('app.add_fetcher') }}</flux:button>
                @if ($editingId) <flux:button wire:click="resetForm">انصراف</flux:button> @endif
            </div>
        </div>

        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('app.fetcher') }}</flux:table.column>
                <flux:table.column>{{ __('app.base_domain') }}</flux:table.column>
                <flux:table.column>{{ __('app.link') }}</flux:table.column>
                <flux:table.column>{{ __('app.last_fetched_price') }}</flux:table.column>
                <flux:table.column>کف و آخرین تست</flux:table.column>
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
                                <div>خروجی: {{ $check['amount'] === null ? '—' : number_format($check['amount']) }} {{ ['rial' => 'ریال', 'toman' => 'تومان'][$check['unit'] ?? ''] ?? 'واحد نامشخص' }} ({{ $check['basis'] }})</div>
                                @if ($check['toman'] !== null) <div>{{ __('app.fetcher_rial_equivalent') }}: {{ number_format(\App\Support\Money::tomanToRial($check['toman']), fmod((float) $check['toman'], 1) ? 1 : 0) }} {{ __('app.rial') }}</div> @endif
                                @if (($check['receipt_toman'] ?? null) !== null)
                                    <div>ورودی انبار: {{ number_format(\App\Support\Money::tomanToRial($check['receipt_toman']), fmod((float) $check['receipt_toman'], 1) ? 1 : 0) }} {{ __('app.rial') }}</div>
                                    @if (($check['diff_percent'] ?? null) !== null)
                                        <div>اختلاف: {{ $check['diff_percent'] }}%</div>
                                    @endif
                                @endif
                            @else
                                <div>تست نشده</div>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            @if($itemFetcher->message)
                                <span class="text-red-500 text-xs">{{ $itemFetcher->message }}</span>
                            @endif
                                @if($itemFetcher->updated_at)
                                    <span
                                        class="text-xs">{{ \Morilog\Jalali\Jalalian::fromDateTime($itemFetcher->updated_at)->format('Y/m/d H:i:s') }}</span>
                                @endif
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex gap-2">
                                <flux:button size="xs" href="{{ $itemFetcher->link }}" target="_blank" rel="nofollow noopener noreferrer">
                                    <flux:icon.link class="w-4 h-4" />
                                </flux:button>
                                <flux:button size="xs" wire:click="edit({{ $itemFetcher->id }})">تنظیمات</flux:button>
                                <flux:button size="xs" wire:click="testPrice({{ $itemFetcher->id }})" wire:loading.attr="disabled">تست قیمت</flux:button>
                                <flux:button size="xs" title="دریافت و ذخیرهٔ قیمت" wire:click="run({{ $itemFetcher->id }})" variant="primary" color="green" wire:loading.attr="disabled">
                                    <flux:icon.play class="w-4 h-4" />
                                </flux:button>
                                <flux:button size="xs" wire:click="delete({{ $itemFetcher->id }})" variant="danger" wire:confirm="{{ __('app.are_you_sure') }}">
                                    <flux:icon.trash class="w-4 h-4" />
                                </flux:button>

                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </div>
</flux:modal>
