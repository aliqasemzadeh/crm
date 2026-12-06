<?php

namespace App\Enums;

enum CrmCustomerTypeEnum: string
{
    case Individual = 'individual';
    case Legal = 'legal';

    public function translationKey(): string
    {
        return match ($this) {
            self::Individual => 'crm_customer_type_individual',
            self::Legal => 'crm_customer_type_legal',
        };
    }

    public function label(): string
    {
        return __('app.'.$this->translationKey());
    }

    public function color(): string
    {
        return match ($this) {
            self::Individual => 'sky',
            self::Legal => 'violet',
        };
    }

    /**
     * @return array<int, array{value: string, label: string, color: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $type) => [
                'value' => $type->value,
                'label' => $type->label(),
                'color' => $type->color(),
            ],
            self::cases()
        );
    }

    public static function tryFromSafe(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Individual;
    }
}
