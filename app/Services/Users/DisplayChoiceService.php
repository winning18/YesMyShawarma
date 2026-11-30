<?php

namespace App\Services\Users;

use App\Models\User;
use App\Services\Settings\BusinessType;
use InvalidArgumentException;

/**
 * Display choices (owner-approved 2026-11-30): each person picks how
 * products show on a screen (large tiles, small tiles or a list), and the
 * choice follows them to every device (users.display_choices). Until they
 * pick, each screen shows what it always has.
 */
class DisplayChoiceService
{
    public const LARGE = 'large';

    public const SMALL = 'small';

    public const LIST = 'list';

    public const FORMATS = [
        self::LARGE => 'Large tiles',
        self::SMALL => 'Small tiles',
        self::LIST => 'List',
    ];

    /** Item availability, the Menu Editor or Products list, and a restaurant's till. */
    public const SCREENS = ['availability', 'products', 'till'];

    public function __construct(private readonly BusinessType $type) {}

    /** Today's display: a shop's or pharmacy's product table is its list; everything else, large tiles. */
    public function default(string $screen): string
    {
        return $screen === 'products' && ! $this->type->isRestaurant() ? self::LIST : self::LARGE;
    }

    public function for(?User $user, string $screen): string
    {
        $chosen = ($user?->display_choices ?? [])[$screen] ?? null;

        return array_key_exists((string) $chosen, self::FORMATS) ? $chosen : $this->default($screen);
    }

    /** Choosing a screen's usual display clears the record for it. */
    public function set(User $user, string $screen, string $format): void
    {
        if (! in_array($screen, self::SCREENS, true) || ! array_key_exists($format, self::FORMATS)) {
            throw new InvalidArgumentException(__('Unknown display.'));
        }

        $choices = $user->display_choices ?? [];
        if ($format === $this->default($screen)) {
            unset($choices[$screen]);
        } else {
            $choices[$screen] = $format;
        }

        $user->forceFill(['display_choices' => $choices ?: null])->save();
    }
}
