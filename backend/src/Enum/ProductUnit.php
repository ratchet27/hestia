<?php

declare(strict_types = 1);

namespace App\Enum;

/**
 * The unit a product is counted in. The codes are neutral (stored and sent as is);
 * the SPA translates them for display.
 */
enum ProductUnit: string
{
    case PIECE = 'piece';
    case KG = 'kg';
    case G = 'g';
    case L = 'l';
    case ML = 'ml';
    case PACK = 'pack';

    /**
     * The codes, for `Assert\Choice(callback: …)` on request DTOs (nelmio reads the
     * callback too, so the spec carries the enum).
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn(self $unit): string => $unit->value, self::cases());
    }
}
