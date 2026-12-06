<?php

namespace App\Enums;

enum CrmOpportunitySourceEnum: string
{
    case Phone = 'phone';
    case Setad = 'setad';
    case Referral = 'referral';
    case Other = 'other';

    public function translationKey(): string
    {
        return match ($this) {
            self::Phone => 'crm_opportunity_source_phone',
            self::Setad => 'crm_opportunity_source_setad',
            self::Referral => 'crm_opportunity_source_referral',
            self::Other => 'crm_opportunity_source_other',
        };
    }

    public function label(): string
    {
        return __('app.'.$this->translationKey());
    }

    public function color(): string
    {
        return match ($this) {
            self::Phone => 'teal',
            self::Setad => 'indigo',
            self::Referral => 'amber',
            self::Other => 'zinc',
        };
    }

    /**
     * @return array<int, array{value: string, label: string, color: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $source) => [
                'value' => $source->value,
                'label' => $source->label(),
                'color' => $source->color(),
            ],
            self::cases()
        );
    }
}
