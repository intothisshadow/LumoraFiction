<?php

/**
 * What came of an administrator's request to make an account.
 *
 * @package LumoraFiction
 * @subpackage Services
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.6.0
 */

declare(strict_types=1);

namespace LumoraFiction\Services;

use LumoraFiction\Models\User;

final readonly class AccountCreation
{
    /**
     * @param array<string, string> $errors field name => problem; empty when the account was made
     * @param bool|null $emailSent null when no email was due
     */
    private function __construct(
        public ?User $user,
        public array $errors,
        public ?bool $emailSent,
    ) {
    }

    public static function made(User $user, ?bool $emailSent): self
    {
        return new self($user, [], $emailSent);
    }

    /**
     * @param array<string, string> $errors
     */
    public static function refused(array $errors): self
    {
        return new self(null, $errors, null);
    }
}
