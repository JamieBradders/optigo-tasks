<?php

namespace App\Enums;

/**
 * The fixed palette a Category's colour is chosen from, in palette order.
 */
enum CategoryColor: string
{
    case Red = 'red';
    case Orange = 'orange';
    case Amber = 'amber';
    case Green = 'green';
    case Teal = 'teal';
    case Sky = 'sky';
    case Blue = 'blue';
    case Violet = 'violet';
    case Pink = 'pink';
    case Gray = 'gray';

    /**
     * Get the human-readable name of the colour, in British spelling.
     */
    public function label(): string
    {
        return $this === self::Gray ? 'Grey' : ucfirst($this->value);
    }

    /**
     * Get the colour after this one in the palette, wrapping round to the first after the last.
     */
    public function next(): self
    {
        $cases = self::cases();

        return $cases[(array_search($this, $cases, true) + 1) % count($cases)];
    }

    /**
     * Get every colour in palette order, shaped for the frontend.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $color): array => ['value' => $color->value, 'label' => $color->label()],
            self::cases(),
        );
    }
}
