<?php

namespace App\Livewire\Forms\Sale;

use App\Services\PriceFetcher\FetcherUpdater;
use Illuminate\Validation\Rule;
use Livewire\Form;

class ItemPriceFetcherForm extends Form
{
    public string $fetcher = '';

    public string $link = '';

    public string $unit = 'auto';

    public mixed $floor = 0;

    public function rules(): array
    {
        return [
            'fetcher' => ['required', Rule::in(array_keys(FetcherUpdater::SUPPORTED_FETCHERS))],
            'link' => ['required', 'url:http,https', 'max:2048'],
            'unit' => ['required', 'in:auto,rial,toman'],
            'floor' => ['required', 'integer', 'min:0', 'max:99999999999999'],
        ];
    }

    public function validationAttributes(): array
    {
        return [
            'fetcher' => __('app.fetcher'),
            'link' => __('app.link'),
            'unit' => __('app.fetcher_output_unit'),
            'floor' => __('app.fetcher_floor_rial'),
        ];
    }

    public function resetDefaults(): void
    {
        $this->reset();
        $this->unit = 'auto';
        $this->floor = 0;
    }

    public function floorRial(): int
    {
        return (int) $this->floor;
    }
}
