<?php

use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts.panels.crm')] class extends Component
{
    public function mount(): void
    {
        $this->authorize('crm_access_dashboard_index');
    }
};
?>

<div>
    <flux:heading size="xl">{{ __('app.dashboard') }}</flux:heading>
</div>
