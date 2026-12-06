<?php

namespace App\Enums;

enum CrmOpportunityStatusEnum: string
{
    case New = 'new';
    case InProgress = 'in_progress';
    case Won = 'won';
    case Lost = 'lost';
    case Cancelled = 'cancelled';

    public function translationKey(): string
    {
        return match ($this) {
            self::New => 'crm_opportunity_status_new',
            self::InProgress => 'crm_opportunity_status_in_progress',
            self::Won => 'crm_opportunity_status_won',
            self::Lost => 'crm_opportunity_status_lost',
            self::Cancelled => 'crm_opportunity_status_cancelled',
        };
    }

    public function label(): string
    {
        return __('app.'.$this->translationKey());
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'sky',
            self::InProgress => 'amber',
            self::Won => 'emerald',
            self::Lost => 'red',
            self::Cancelled => 'zinc',
        };
    }

    /**
     * @return array<int, array{value: string, label: string, color: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $status) => [
                'value' => $status->value,
                'label' => $status->label(),
                'color' => $status->color(),
            ],
            self::cases()
        );
    }
}
