<?php

use App\Models\ServiceCenter\Repair;
use App\Support\QrCodeGenerator;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Morilog\Jalali\Jalalian;

new #[Layout('layouts.print')] class extends Component {
    public Repair $repair;

    public string $shortUrl = '';

    public string $qrDataUri = '';

    public function mount(Repair $repair): void
    {
        $this->authorize('service_center_repair_view');

        $this->repair = $repair;
        $this->shortUrl = $repair->ensureShortUrl();
        $this->qrDataUri = QrCodeGenerator::pngDataUri($this->shortUrl, 180);
    }
};
?>

<x-slot name="title">
    {{ __('app.print') }} #{{ $repair->admission_code }}
</x-slot>

<div class="mx-auto max-w-4xl p-4 sm:p-6">
    <div class="print-actions mb-4 flex flex-wrap items-center justify-between gap-2">
        <flux:tooltip content="{{ __('app.back') }}">
            <flux:button variant="ghost" icon="arrow-right" icon:variant="outline" href="{{ route('panels.service-center.repair.index') }}" wire:navigate />
        </flux:tooltip>
        <div class="flex flex-wrap items-center gap-2">
            <flux:tooltip content="{{ __('app.download_pdf') }}">
                <flux:button variant="primary" color="teal" icon="download" icon:variant="outline" href="{{ route('panels.service-center.repair.pdf', $repair) }}" />
            </flux:tooltip>
            <flux:tooltip content="{{ __('app.print') }}">
                <flux:button variant="primary" color="zinc" icon="printer" icon:variant="outline" x-on:click="window.print()" />
            </flux:tooltip>
        </div>
    </div>

    <div id="repair-print-area">
        @include('pdf.service-center.repair-content', [
            'repair' => $repair,
            'shortUrl' => $shortUrl,
            'qrDataUri' => $qrDataUri,
            'createdAt' => $repair->created_at
                ? Jalalian::fromCarbon($repair->created_at)->format('Y/m/d H:i')
                : '-',
            'statusLabel' => $repair->status_enum->label(),
            'forScreen' => true,
        ])
    </div>
</div>
