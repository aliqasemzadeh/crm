<?php

use App\Enums\StatusEnum;
use App\Models\ServiceCenter\Repair;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts.panels.service-center')] class extends Component {
    use WithPagination;

    public string $search = '';

    public string $statusFilter = 'new';

    public string $sortBy = 'created_at';

    public string $sortDirection = 'desc';

    protected $queryString = [
        'search' => ['except' => ''],
        'statusFilter' => ['except' => ''],
        'page' => ['except' => 1],
    ];

    public function mount(): void
    {
        $this->authorize('service_center_repair_index');
    }

    public function sort(string $column): void
    {
        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }
        $this->resetPage();
    }

    #[Computed]
    public function stats(): Collection
    {
        $counts = Repair::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $allCount = $counts->sum();

        $stats = collect(StatusEnum::cases())->map(fn (StatusEnum $status) => [
            'label' => $status->label(),
            'value' => $counts->get($status->value, 0),
            'color' => $status->color(),
            'status' => $status->value,
        ]);

        $stats->prepend([
            'label' => __('app.all'),
            'value' => $allCount,
            'color' => 'zinc',
            'status' => '',
        ]);

        return $stats;
    }

    #[Computed]
    public function repairs()
    {
        return Repair::query()
            ->when($this->search, function ($query) {
                $search = '%'.$this->search.'%';
                $query->where(function ($q) use ($search) {
                    $q->where('id', 'like', $search)
                        ->orWhere('owner_name', 'like', $search)
                        ->orWhere('owner_mobile', 'like', $search)
                        ->orWhere('status', 'like', $search)
                        ->orWhere('device_type', 'like', $search)
                        ->orWhere('owner_organization', 'like', $search)
                        ->orWhere('device_serial_number', 'like', $search);
                });
            })
            ->when($this->statusFilter, function ($query) {
                $query->where('status', $this->statusFilter);
            })
            ->tap(function ($query) {
                if ($this->sortBy !== '') {
                    $query->orderBy($this->sortBy, $this->sortDirection);
                }
            })
            ->paginate(10);
    }

    #[Computed]
    public function statusOptions()
    {
        return StatusEnum::options();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function clearStatusFilter(): void
    {
        $this->statusFilter = '';
        $this->resetPage();
    }

    #[On('panels.service-center.repair.index.render')]
    public function render()
    {
        return view('pages.panels.service-center.repair.index');
    }
};
?>

<x-slot name="title">
    {{ __('app.repairs') }}
</x-slot>
<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between">
            <div>
                <flux:heading size="xl" level="1">{{ __('app.repairs') }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('app.repairs_description') }}</flux:subheading>
            </div>
            @can('service_center_repair_create')
            <div class="flex flex-wrap items-center gap-2">
                <flux:button
                    variant="primary"
                    color="violet"
                    icon="sparkles"
                    wire:click="$dispatch('panels.service-center.repair.admission.open-ai')"
                >
                    {{ __('app.repair_ai_admission') }}
                </flux:button>
                <flux:button
                    variant="primary"
                    color="emerald"
                    icon="plus"
                    wire:click="$dispatch('panels.service-center.repair.admission.open-manual')"
                >
                    {{ __('app.admission') }}
                </flux:button>
            </div>
            @endcan
        </div>

        <flux:separator variant="subtle" />
    </div>

    @can('service_center_repair_create')
    <livewire:panels.service-center.repair.create />
    @endcan
    @can('service_center_repair_view')
    <livewire:panels.service-center.repair.problem />
    <livewire:panels.service-center.repair.view />
    @endcan
    @can('service_center_repair_services')
    <livewire:panels.service-center.repair.services />
    @endcan
    @can('service_center_repair_logs')
    <livewire:panels.service-center.repair.logs />
    @endcan
    @can('service_center_repair_edit')
        <livewire:panels.service-center.repair.edit />
    @endcan

    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4 mb-6">
        @foreach ($this->stats as $stat)
            <div
                wire:click="$set('statusFilter', '{{ $stat['status'] }}')"
                class="relative cursor-pointer rounded-xl border border-zinc-200 dark:border-zinc-700 p-4 bg-white dark:bg-zinc-800 shadow-sm hover:border-{{ $stat['color'] }}-500 transition-colors {{ $statusFilter === $stat['status'] ? 'ring-2 ring-'.$stat['color'].'-500' : '' }}"
            >
                <flux:subheading size="sm" class="uppercase tracking-wider">{{ $stat['label'] }}</flux:subheading>
                <div class="flex items-end justify-between mt-2">
                    <flux:heading size="xl" class="leading-none">{{ $stat['value'] }}</flux:heading>
                    <div class="p-2 rounded-lg bg-{{ $stat['color'] }}-100 dark:bg-{{ $stat['color'] }}-900/30">
                        <flux:icon icon="wrench-screwdriver" variant="micro" class="text-{{ $stat['color'] }}-600 dark:text-{{ $stat['color'] }}-400" />
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="relative">
        <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center bg-white/50 dark:bg-zinc-900/50 backdrop-blur-sm rounded-xl">
            <flux:skeleton.group animate="shimmer" class="w-full h-full p-4">
                <flux:table>
                    <flux:table.columns>
                        <flux:table.column>{{ __('app.id') }}</flux:table.column>
                        <flux:table.column>{{ __('app.owner_name') }}</flux:table.column>
                        <flux:table.column>{{ __('app.owner_mobile') }}</flux:table.column>
                        <flux:table.column>{{ __('app.status') }}</flux:table.column>
                        <flux:table.column>{{ __('app.device_type') }}</flux:table.column>
                        <flux:table.column>{{ __('app.device_serial_number') }}</flux:table.column>
                        <flux:table.column>{{ __('app.date') }}</flux:table.column>
                        <flux:table.column>{{ __('app.options') }}</flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows>
                        @foreach (range(1, 3) as $i)
                            <flux:table.row>
                                <flux:table.cell><flux:skeleton.line /></flux:table.cell>
                                <flux:table.cell><flux:skeleton.line /></flux:table.cell>
                                <flux:table.cell><flux:skeleton.line /></flux:table.cell>
                                <flux:table.cell><flux:skeleton.line /></flux:table.cell>
                                <flux:table.cell><flux:skeleton.line /></flux:table.cell>
                                <flux:table.cell><flux:skeleton.line /></flux:table.cell>
                                <flux:table.cell><flux:skeleton.line /></flux:table.cell>
                                <flux:table.cell><flux:skeleton.line /></flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            </flux:skeleton.group>
        </div>

        <flux:table :paginate="$this->repairs">
            <flux:table.columns sticky class="bg-white dark:bg-zinc-900">
                <flux:table.column colspan="8" class="bg-white dark:bg-zinc-900">
                    <div class="flex flex-col gap-2 pe-2 items-end">
                        <div class="flex gap-2 w-full">
                            <div class="flex-1">
                                <flux:input
                                    size="sm"
                                    placeholder="{{ __('app.search_placeholder') }}"
                                    wire:model.live="search"
                                />
                            </div>
                            <div class="w-48">
                                <flux:select
                                    size="sm"
                                    placeholder="{{ __('app.filter_status') }}"
                                    wire:model.live="statusFilter"
                                >
                                    <option value="">{{ __('app.all_statuses') }}</option>
                                    @foreach($this->statusOptions as $status)
                                        <option value="{{ $status['value'] }}">{{ $status['label'] }}</option>
                                    @endforeach
                                </flux:select>
                            </div>
                            @if($statusFilter)
                                <flux:button
                                    size="sm"
                                    variant="ghost"
                                    wire:click="clearStatusFilter"
                                >
                                    {{ __('app.clear') }}
                                </flux:button>
                            @endif
                        </div>
                    </div>
                </flux:table.column>
            </flux:table.columns>
            <flux:table.columns sticky class="bg-white dark:bg-zinc-900">
                <flux:table.column class="bg-white dark:bg-zinc-900">
                        <span>{{ __('app.id') }}</span>
                </flux:table.column>
                <flux:table.column class="bg-white dark:bg-zinc-900">
                    <span>{{ __('app.owner_name') }}</span>
                </flux:table.column>
                <flux:table.column class="bg-white dark:bg-zinc-900">
                    <span>{{ __('app.owner_mobile') }}</span>
                </flux:table.column>
                <flux:table.column class="bg-white dark:bg-zinc-900">
                    <span>{{ __('app.status') }}</span>
                </flux:table.column>
                <flux:table.column class="bg-white dark:bg-zinc-900">
                    <span>{{ __('app.device_type') }}</span>
                </flux:table.column>
                <flux:table.column class="bg-white dark:bg-zinc-900">
                    <span>{{ __('app.device_serial_number') }}</span>
                </flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'created_at'" :direction="$sortDirection" wire:click="sort('created_at')">{{ __('app.date') }}</flux:table.column>
                <flux:table.column class="bg-white dark:bg-zinc-900">
                    <span>{{ __('app.options') }}</span>
                </flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->repairs as $repair)
                    <flux:table.row :key="$repair->id">
                        <flux:table.cell class="whitespace-nowrap">
                            {{ $repair->admission_code }}
                        </flux:table.cell>
                        <flux:table.cell class="flex flex-col">
                            {{ $repair->owner_name }}
                            @if($repair->owner_organization)
                                <br />
                                {{ $repair->owner_organization }}
                            @endif


                        </flux:table.cell>
                        <flux:table.cell>
                            {{ $repair->owner_mobile }}
                        </flux:table.cell>
                        <flux:table.cell>
                            @php
                                $statusEnum = \App\Enums\StatusEnum::tryFromSafe($repair->status);
                            @endphp
                            <flux:badge variant="solid" color="{{ $statusEnum->color() }}">
                                {{ $statusEnum->label() }}
                            </flux:badge>
                        </flux:table.cell>
                        <flux:table.cell>
                            {{ $repair->device_type }}
                        </flux:table.cell>
                        <flux:table.cell>
                            {{ $repair->device_serial_number }}
                        </flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">
                            {{ \Morilog\Jalali\Jalalian::fromCarbon($repair->created_at)->format('%Y-%m-%d %H:%M') }}
                        </flux:table.cell>
                        <flux:table.cell>
                            <div class="flex flex-wrap items-center gap-1">
                                @can('service_center_repair_view')
                                <flux:tooltip content="{{ __('app.view') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="sky"
                                        icon="eye"
                                        icon:variant="outline"
                                        wire:click="$dispatch('panels.service-center.repair.view.assign-data', { id: {{ $repair->id }} })"
                                    />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.print') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="zinc"
                                        icon="printer"
                                        icon:variant="outline"
                                        href="{{ route('panels.service-center.repair.print', $repair) }}"
                                        wire:navigate
                                    />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.download_pdf') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="teal"
                                        icon="download"
                                        icon:variant="outline"
                                        href="{{ route('panels.service-center.repair.pdf', $repair) }}"
                                    />
                                </flux:tooltip>
                                <flux:tooltip content="{{ __('app.problem') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="red"
                                        icon="triangle-alert"
                                        icon:variant="outline"
                                        wire:click="$dispatch('panels.service-center.repair.problem.assign-data', { id: {{ $repair->id }} })"
                                    />
                                </flux:tooltip>
                                @endcan
                                @can('service_center_repair_services')
                                <flux:tooltip content="{{ __('app.services') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="orange"
                                        icon="wrench"
                                        icon:variant="outline"
                                        wire:click="$dispatch('panels.service-center.repair.services.assign-data', { id: {{ $repair->id }} })"
                                    />
                                </flux:tooltip>
                                @endcan
                                @can('service_center_repair_logs')
                                <flux:tooltip content="{{ __('app.logs') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="lime"
                                        icon="history"
                                        icon:variant="outline"
                                        wire:click="$dispatch('panels.service-center.repair.logs.assign-data', { id: {{ $repair->id }} })"
                                    />
                                </flux:tooltip>
                                @endcan
                                @can('service_center_repair_edit')
                                <flux:tooltip content="{{ __('app.edit') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="amber"
                                        icon="pencil"
                                        icon:variant="outline"
                                        wire:click="$dispatch('panels.service-center.repair.edit.assign-data', { id: {{ $repair->id }} })"
                                    />
                                </flux:tooltip>
                                @endcan
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </div>
</div>