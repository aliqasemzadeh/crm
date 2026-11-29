<div
    class="inline-flex"
    x-data="{
        pick() {
            this.$refs.input.click();
        },
        async onChange(event) {
            const files = Array.from(event.target.files || []);
            event.target.value = '';
            if (! files.length) {
                return;
            }

            await new Promise((resolve, reject) => {
                this.$wire.uploadMultiple(
                    'attachments',
                    files,
                    () => resolve(),
                    () => reject(),
                    () => {}
                );
            });
        },
    }"
>
    <input
        type="file"
        class="sr-only"
        x-ref="input"
        multiple
        accept="image/*,audio/*,.pdf,.doc,.docx,.zip"
        @change="onChange($event)"
    >

    <flux:tooltip content="{{ __('app.repair_attach_files') }}">
        <flux:button
            type="button"
            size="sm"
            variant="subtle"
            icon="paper-clip"
            :loading="false"
            @click="pick()"
        />
    </flux:tooltip>
</div>
