<?php

namespace App\Services\Users;

use App\Models\User;
use App\Services\Settings\SettingsService;
use InvalidArgumentException;

/**
 * Dark mode (owner-approved 2026-11-29). The business picks a default look
 * for the staff app at onboarding (expresspos:new-client --appearance) or in
 * Business profile; each person can switch it for themselves from their own
 * menu, and their choice follows them on every device (users.appearance;
 * empty means the business's default). Receipts, printouts, PDFs, the
 * customer website and the sign-in page are always light.
 */
class AppearanceService
{
    public const LIGHT = 'light';

    public const DARK = 'dark';

    public const APPEARANCES = [
        self::LIGHT => 'Light',
        self::DARK => 'Dark',
    ];

    public function __construct(private readonly SettingsService $settings) {}

    public function businessDefault(): string
    {
        return $this->settings->get(SettingsService::APPEARANCE) === self::DARK ? self::DARK : self::LIGHT;
    }

    public function setBusinessDefault(string $appearance): void
    {
        $this->settings->set(SettingsService::APPEARANCE, $this->valid($appearance));
    }

    /** The look this person sees: their own choice, else the business's. */
    public function for(?User $user): string
    {
        $own = $user?->appearance;

        return in_array($own, [self::LIGHT, self::DARK], true) ? $own : $this->businessDefault();
    }

    public function isDark(?User $user): bool
    {
        return $this->for($user) === self::DARK;
    }

    /**
     * Their own choice. Choosing what the business already uses clears it,
     * so they follow the business if the owner changes the default later.
     */
    public function setFor(User $user, string $appearance): void
    {
        $appearance = $this->valid($appearance);
        $user->forceFill(['appearance' => $appearance === $this->businessDefault() ? null : $appearance])->save();
    }

    private function valid(string $appearance): string
    {
        if (! array_key_exists($appearance, self::APPEARANCES)) {
            throw new InvalidArgumentException(__('The look must be light or dark.'));
        }

        return $appearance;
    }
}
