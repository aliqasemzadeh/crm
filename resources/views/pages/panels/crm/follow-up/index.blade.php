<?php

use Livewire\Attributes\Layout;
use Livewire\Component;

return new #[Layout('layouts.panels.crm')] class extends Component
{
    // Temporarily disabled: SQL Server rejects whereNotIn with >2100 parameters.
};
?>

<div class="space-y-6">
    <div>
        <flux:heading size="xl">{{ __('app.follow_ups') }}</flux:heading>
        <flux:subheading>{{ __('app.crm_follow_up_description') }}</flux:subheading>
    </div>

    <flux:callout icon="triangle-alert" color="amber">
        <flux:callout.text>{{ __('app.crm_follow_up_temporarily_disabled') }}</flux:callout.text>
    </flux:callout>
</div>
