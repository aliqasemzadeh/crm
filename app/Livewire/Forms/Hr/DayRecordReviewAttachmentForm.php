<?php

namespace App\Livewire\Forms\Hr;

use Livewire\Form;

class DayRecordReviewAttachmentForm extends Form
{
    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $attachment = null;

    public function rules(): array
    {
        return [
            'attachment' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp,pdf',
                'max:5120',
            ],
        ];
    }

    public function validationAttributes(): array
    {
        return [
            'attachment' => __('app.hr_day_record_attachment'),
        ];
    }

    public function resetForm(): void
    {
        $this->attachment = null;
        $this->resetValidation();
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function store(int $userId, string $directory = 'hr/day-records'): array
    {
        $path = $this->attachment->store($directory.'/'.$userId, 'local');

        return [$path, $this->attachment->getClientOriginalName()];
    }
}
