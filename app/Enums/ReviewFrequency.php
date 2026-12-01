<?php

namespace App\Enums;

/**
 * How often an agent reviews a project's ads or outreach. Each review is a
 * full model call, so the user picks.
 */
enum ReviewFrequency: string
{
    case Off = 'off';
    case Daily = 'daily';
    case Weekly = 'weekly';
    case Biweekly = 'biweekly';
    case Monthly = 'monthly';

    /**
     * Days until the next review is due. `Off` never asks.
     */
    public function days(): int
    {
        return match ($this) {
            self::Off => 0,
            self::Daily => 1,
            self::Weekly => 7,
            self::Biweekly => 14,
            self::Monthly => 30,
        };
    }

    /**
     * Outreach earns a few interested replies a week: a daily review would pay
     * to read the same numbers again.
     *
     * @return list<self>
     */
    public static function forOutreach(): array
    {
        return [self::Off, self::Weekly, self::Biweekly, self::Monthly];
    }
}
