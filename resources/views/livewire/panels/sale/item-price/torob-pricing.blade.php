<?php

use App\Models\Sale\ItemTorobPriceRule;
use App\Models\Sepidar\INV\Item;
use App\Rules\ItemPriceNoteFeeRule;
use App\Services\Sale\TorobPricingService;
use App\Support\Money;
use App\Support\TorobChallengeGuard;
use Flux\Flux;
use Morilog\Jalali\Jalalian;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public int $itemId;

    public string $minPrice = '0';

    public string $stepAmount = '0';

    public string $maxPrice = '';

    public string $ownShopNames = '';

    public string $torobUrl = '';

    public function mount(int $itemId): void
    {
        $this->authorize('sales_item_fetchers');
        $this->itemId = $itemId;
        $this->fillFromRule();
    }

    public function saveRule(TorobPricingService $pricing): void
    {
        $this->authorize('sales_item_fetchers');
        $this->validate([
            'minPrice' => ['required'],
            'stepAmount' => ['required'],
            'torobUrl' => ['nullable', 'string', 'max:500'],
        ]);

        $rule = $pricing->ruleFor($this->itemId);

        try {
            $pricing->assignTorobUrl($rule, $this->torobUrl);
        } catch (\RuntimeException) {
            $this->addError('torobUrl', __('app.torob_url_invalid'));

            return;
        }

        $rule->forceFill([
            'min_price_rial' => $this->toRial($this->minPrice),
            'step_amount_rial' => $this->toRial($this->stepAmount),
            'max_price_rial' => $this->maxPrice === '' ? null : $this->toRial($this->maxPrice),
            'own_shop_names' => $this->parsedShopNames(),
        ])->save();

        $pricing->recalculate($rule);
        unset($this->rule);
        Flux::toast(__('app.saved_successfully', ['name' => __('app.torob_pricing')]));
    }

    public function refreshCompetitors(TorobPricingService $pricing): void
    {
        $this->authorize('sales_item_fetchers');
        $item = Item::query()->find($this->itemId);
        abort_unless($item, 404);

        $rule = $pricing->ruleFor($this->itemId);

        try {
            $rule = $pricing->assignTorobUrl($rule, $this->torobUrl);
        } catch (\RuntimeException) {
            $this->addError('torobUrl', __('app.torob_url_invalid'));
            Flux::toast(__('app.torob_url_invalid'), variant: 'danger');

            return;
        }

        if (! filled($rule->torob_product_key)) {
            Flux::toast(__('app.torob_url_required'), variant: 'danger');

            return;
        }

        $rule->forceFill([
            'min_price_rial' => $this->toRial($this->minPrice),
            'step_amount_rial' => $this->toRial($this->stepAmount),
            'max_price_rial' => $this->maxPrice === '' ? null : $this->toRial($this->maxPrice),
            'own_shop_names' => $this->parsedShopNames(),
        ])->save();

        $pricing->refresh($rule, $item);
        unset($this->rule);
        $this->fillFromRule();

        $status = $this->rule?->status;
        Flux::toast(
            $status === ItemTorobPriceRule::STATUS_CHALLENGE
                ? __('app.torob_challenge_paused')
                : ($status === ItemTorobPriceRule::STATUS_NO_MATCH
                    ? __('app.torob_no_exact_match')
                    : __('app.torob_competitors_updated')),
            variant: in_array($status, [ItemTorobPriceRule::STATUS_CHALLENGE, ItemTorobPriceRule::STATUS_FETCH_FAILED, ItemTorobPriceRule::STATUS_NO_MATCH], true) ? 'danger' : 'success',
        );
    }

    public function applySuggestedPrice(): void
    {
        $this->authorize('sales_item_site_edit');

        $target = (int) ($this->rule?->last_target_price_rial ?? 0);

        if ($target <= 0) {
            Flux::toast(__('app.torob_no_suggested_price'), variant: 'danger');

            return;
        }

        validator(
            ['fee' => $target],
            ['fee' => ['required', new ItemPriceNoteFeeRule($this->itemId)]],
        )->validate();

        $item = Item::query()->find($this->itemId);
        $product = $item?->product;

        if (! $product) {
            Flux::toast(__('app.torob_site_product_missing'), variant: 'danger');

            return;
        }

        $siteToman = (int) Money::rialToToman($target);
        $updated = 0;

        foreach ($product->prices()->where('Quantity', '>', 0)->get() as $productPrice) {
            $productPrice->update([
                'Price' => $siteToman,
                'PriceChangeDate' => now(),
            ]);
            $updated++;
        }

        if ($updated === 0) {
            Flux::toast(__('app.torob_no_site_price'), variant: 'danger');

            return;
        }

        $minPrice = $product->prices()->where('Quantity', '>', 0)->min('Price');
        $product->update(['MinPrice' => $minPrice]);

        $this->rule?->forceFill(['status' => ItemTorobPriceRule::STATUS_APPLIED])->save();
        unset($this->rule);
        $this->dispatch('panels.sale.item.view.site-price-updated');
        Flux::toast(__('app.torob_price_applied', ['count' => $updated]));
    }

    #[Computed]
    public function rule(): ?ItemTorobPriceRule
    {
        return ItemTorobPriceRule::query()->where('item_id', $this->itemId)->first();
    }

    #[Computed]
    public function challengeBlockedUntil(): ?int
    {
        return app(TorobChallengeGuard::class)->blockedUntil();
    }

    private function fillFromRule(): void
    {
        $rule = app(TorobPricingService::class)->ruleFor($this->itemId);
        $this->minPrice = (string) $rule->min_price_rial;
        $this->stepAmount = (string) $rule->step_amount_rial;
        $this->maxPrice = $rule->max_price_rial !== null ? (string) $rule->max_price_rial : '';
        $this->ownShopNames = implode('، ', $rule->ownShopNames());
        $this->torobUrl = (string) ($rule->torob_url ?? '');
        unset($this->rule);
    }

    private function toRial(string $value): int
    {
        return max(0, (int) str_replace([',', '،', ' '], '', $value));
    }

    /**
     * @return list<string>
     */
    private function parsedShopNames(): array
    {
        return collect(preg_split('/[,،]+/u', $this->ownShopNames) ?: [])
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->values()
            ->all();
    }
};
?>

<div class="space-y-4 rounded-xl border border-rose-200 bg-rose-50/40 p-4 dark:border-rose-900/70 dark:bg-rose-950/15">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading size="sm">{{ __('app.torob_pricing') }}</flux:heading>
            <flux:text>{{ __('app.torob_pricing_help') }}</flux:text>
        </div>
        <div class="flex items-center gap-1">
            <flux:tooltip content="{{ __('app.torob_refresh') }}">
                <flux:button size="xs" variant="primary" color="rose" icon="refresh-cw" icon:variant="outline" wire:click="refreshCompetitors" wire:loading.attr="disabled" />
            </flux:tooltip>
            @if ($this->rule?->torob_url)
                <flux:tooltip content="{{ __('app.torob_open_product') }}">
                    <flux:button size="xs" variant="primary" color="zinc" icon="external-link" icon:variant="outline" href="{{ $this->rule->torob_url }}" target="_blank" rel="noopener noreferrer" />
                </flux:tooltip>
            @endif
        </div>
    </div>

    @if ($this->challengeBlockedUntil)
        <flux:callout variant="warning" icon="shield-alert">{{ __('app.torob_challenge_paused') }}</flux:callout>
    @endif

    <flux:field>
        <flux:label>{{ __('app.torob_url') }}</flux:label>
        <flux:input wire:model="torobUrl" type="text" placeholder="https://torob.com/p/..." />
        <flux:description>{{ __('app.torob_url_help') }}</flux:description>
        <flux:error name="torobUrl" />
    </flux:field>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        <flux:field>
            <flux:label>{{ __('app.torob_min_price') }}</flux:label>
            <flux:input.group>
                <flux:input wire:model="minPrice" mask:dynamic="$money($input, '.', ',', 0)" />
                <flux:input.group.suffix>{{ __('app.rial') }}</flux:input.group.suffix>
            </flux:input.group>
            <flux:error name="minPrice" />
        </flux:field>
        <flux:field>
            <flux:label>{{ __('app.torob_step_amount') }}</flux:label>
            <flux:input.group>
                <flux:input wire:model="stepAmount" mask:dynamic="$money($input, '.', ',', 0)" />
                <flux:input.group.suffix>{{ __('app.rial') }}</flux:input.group.suffix>
            </flux:input.group>
            <flux:error name="stepAmount" />
        </flux:field>
        <flux:field>
            <flux:label>{{ __('app.torob_max_price') }}</flux:label>
            <flux:input.group>
                <flux:input wire:model="maxPrice" mask:dynamic="$money($input, '.', ',', 0)" />
                <flux:input.group.suffix>{{ __('app.rial') }}</flux:input.group.suffix>
            </flux:input.group>
        </flux:field>
    </div>

    <flux:field>
        <flux:label>{{ __('app.torob_own_shop_names') }}</flux:label>
        <flux:input wire:model="ownShopNames" />
        <flux:description>{{ __('app.torob_own_shop_names_help') }}</flux:description>
    </flux:field>

    <flux:button wire:click="saveRule" variant="primary" color="orange" class="w-full">{{ __('app.save') }}</flux:button>

    @if ($this->rule?->last_checked_at)
        <div class="text-sm text-zinc-500">
            {{ __('app.torob_last_checked') }}:
            {{ Jalalian::fromDateTime($this->rule->last_checked_at)->format('Y/m/d H:i') }}
        </div>
    @endif

    @if ($this->rule?->torob_title)
        <div class="text-sm">
            <span class="font-medium">{{ __('app.torob_matched_product') }}:</span>
            {{ $this->rule->torob_title }}
        </div>
    @elseif ($this->rule?->status === 'no_match')
        <flux:callout variant="warning" icon="search">{{ __('app.torob_no_exact_match') }}</flux:callout>
    @endif

    @if ($this->rule?->last_competitor_shop)
        <div class="grid grid-cols-1 gap-2 text-sm md:grid-cols-3">
            <div>{{ __('app.torob_competitor') }}: {{ $this->rule->last_competitor_shop }}</div>
            <div>{{ __('app.torob_competitor_price') }}: {{ number_format((int) $this->rule->last_competitor_price_rial) }} {{ __('app.rial') }}</div>
            <div>{{ __('app.torob_suggested_price') }}: {{ $this->rule->last_target_price_rial !== null ? number_format((int) $this->rule->last_target_price_rial).' '.__('app.rial') : '—' }}</div>
        </div>
    @endif

    @if ($this->rule?->status === 'floor_reached')
        <flux:callout variant="warning" icon="triangle-alert">{{ __('app.torob_floor_reached') }}</flux:callout>
    @endif

    @if (! empty($this->rule?->last_offers))
        <div x-data="{ q: '' }" class="space-y-2">
            <flux:input x-model="q" placeholder="{{ __('app.search') }}" />
            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('app.torob_shop') }}</flux:table.column>
                    <flux:table.column>{{ __('app.price') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->rule->last_offers as $offer)
                        <flux:table.row
                            wire:key="torob-offer-{{ $loop->index }}"
                            x-show="q === '' || $el.innerText.toLowerCase().includes(q.toLowerCase())"
                        >
                            <flux:table.cell>{{ $offer['shop_name'] ?? '—' }}</flux:table.cell>
                            <flux:table.cell>{{ isset($offer['price_rial']) ? number_format((int) $offer['price_rial']).' '.__('app.rial') : '—' }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>
    @endif

    @if (! empty($this->rule?->last_reference_prices))
        <div class="space-y-1 text-sm">
            <flux:heading size="sm">{{ __('app.torob_reference_prices') }}</flux:heading>
            @foreach ($this->rule->last_reference_prices as $reference)
                <div>
                    {{ $reference['source'] ?? '' }} ·
                    {{ $reference['title'] ?? '' }} ·
                    @if (($reference['status'] ?? '') === 'ok')
                        {{ number_format((int) ($reference['price_rial'] ?? 0)) }} {{ __('app.rial') }}
                    @elseif (($reference['status'] ?? '') === 'out_of_stock')
                        {{ __('app.out_of_stock') }}
                    @else
                        {{ __('app.torob_reference_failed') }}
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    @can('sales_item_site_edit')
        <flux:button
            wire:click="applySuggestedPrice"
            wire:confirm="{{ __('app.are_you_sure') }}"
            variant="primary"
            color="orange"
            class="w-full"
            :disabled="! $this->rule?->last_target_price_rial"
        >
            {{ __('app.torob_apply_price') }}
        </flux:button>
    @endcan
</div>
