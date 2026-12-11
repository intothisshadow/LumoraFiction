<?php

/**
 * The "Keep me signed in" cookie: issues, rotates and revokes the long-lived tokens that sign a member back in.
 *
 * @package LumoraFiction
 * @subpackage Security
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later
 * @link https://coding.unloved-heart.net/scripts/lumorafiction
 * @source https://github.com/intothisshadow/LumoraFiction
 * @since 1.8.0
 */

declare(strict_types=1);

namespace LumoraFiction\Core\Security;

use Closure;
use LumoraFiction\Core\Configuration;
use LumoraFiction\Core\Database\Database;
use PDOException;

/**
 * Deliberately separate from the PHP session, which is swept on its own schedule and cannot be listed or revoked.
 */
final class RememberMe
{
    public const COOKIE = 'lumora_fiction_remember';

    public const DEFAULT_DAYS = 30;

    public const MAX_DAYS = 365;

    /** Tabs reopened together all send the same cookie; the one just replaced stays good this long. */
    private const ROTATION_GRACE_SECONDS = 60;

    private const SECONDS_PER_DAY = 86400;

    /** The cookie this request set, which the request's own cookies do not know about yet. */
    private ?string $issued = null;

    /**
     * @param (Closure(string, int): void)|null $send receives the value and expiry time; sends a real cookie when omitted
     */
    public function __construct(
        private readonly Database $database,
        private readonly Configuration $config,
        private readonly bool $secureCookies,
        private readonly ?Closure $send = null,
    ) {
    }

    public function enabled(): bool
    {
        return $this->config->setting('security.remember_enabled') !== false;
    }

    public function days(): int
    {
        $days = $this->config->setting('security.remember_days');

        return is_int($days) ? max(1, min(self::MAX_DAYS, $days)) : self::DEFAULT_DAYS;
    }

    public function issue(int $userId, string $userAgent): void
    {
        if (!$this->enabled()) {
            return;
        }

        $selector = bin2hex(random_bytes(12));
        $token = bin2hex(random_bytes(32));
        $now = time();
        $expires = $now + $this->days() * self::SECONDS_PER_DAY;

        try {
            $this->database->execute('DELETE FROM {prefix}remember_tokens WHERE expires_at < :now', ['now' => $this->date($now)]);
            $this->database->execute(
                'INSERT INTO {prefix}remember_tokens (user_id, selector, token_hash, device, created_at, last_used_at, expires_at)
                 VALUES (:user, :selector, :hash, :device, :created, :used, :expires)',
                [
                    'user' => $userId,
                    'selector' => $selector,
                    'hash' => hash('sha256', $token),
                    'device' => self::deviceLabel($userAgent),
                    'created' => $this->date($now),
                    'used' => $this->date($now),
                    'expires' => $this->date($expires),
                ],
            );
        } catch (PDOException $exception) {
            // Signing in must still work if the token cannot be kept.
            $this->logFailure($exception);

            return;
        }

        $this->sendCookie($selector . '.' . $token, $expires);
    }

    /**
     * Checks the cookie and replaces its secret.
     *
     * @param array<string, mixed> $cookies
     * @return int|null the account the cookie belongs to
     */
    public function restore(array $cookies): ?int
    {
        // While switched off the cookie is ignored, not removed, so switching it on again does not sign everyone out.
        if (!$this->enabled() || !isset($cookies[self::COOKIE])) {
            return null;
        }

        $parts = $this->parts($cookies[self::COOKIE]);

        if ($parts === null) {
            $this->clearCookie();

            return null;
        }

        [$selector, $token] = $parts;

        try {
            $row = $this->row($selector);

            if ($row === null || $this->expired($row)) {
                $this->deleteSelector($selector);
                $this->clearCookie();

                return null;
            }

            $userId = (int) $row['user_id'];
            $hash = hash('sha256', $token);

            if (hash_equals((string) $row['token_hash'], $hash)) {
                if ($this->rotate($selector, $hash, $row)) {
                    return $userId;
                }

                // Another request replaced it first; look again and treat this one as the older copy.
                $row = $this->row($selector);
            }

            if ($row !== null && $this->justReplaced($row, $hash)) {
                return $userId;
            }

            // A known selector with a secret that is no longer good means somebody else has used a copy of the cookie.
            $this->revokeEverything($userId);
            $this->clearCookie();

            return null;
        } catch (PDOException $exception) {
            $this->logFailure($exception);

            return null;
        }
    }

    /**
     * Removes this browser's token and cookie, as on sign-out.
     *
     * @param array<string, mixed> $cookies
     */
    public function forget(array $cookies): void
    {
        $values = array_filter([$cookies[self::COOKIE] ?? null, $this->issued]);

        if ($values === []) {
            return;
        }

        foreach ($values as $value) {
            $parts = $this->parts($value);

            if ($parts !== null) {
                try {
                    $this->deleteSelector($parts[0]);
                } catch (PDOException $exception) {
                    $this->logFailure($exception);
                }
            }
        }

        $this->issued = null;
        $this->clearCookie();
    }

    public function revokeAll(int $userId): void
    {
        $this->database->execute('DELETE FROM {prefix}remember_tokens WHERE user_id = :user', ['user' => $userId]);
    }

    /**
     * Ends the remembered logins and the live sessions alike.
     */
    public function revokeEverything(int $userId): void
    {
        $this->revokeAll($userId);
        $this->database->execute(
            'UPDATE {prefix}users SET sessions_revoked_at = :now WHERE id = :id',
            ['now' => $this->date(time()), 'id' => $userId],
        );
    }

    /**
     * @return list<array{device: string, created_at: string, last_used_at: string}> newest use first
     */
    public function devices(int $userId): array
    {
        try {
            $rows = $this->database->fetchAll(
                'SELECT device, created_at, last_used_at FROM {prefix}remember_tokens WHERE user_id = :user AND expires_at >= :now ORDER BY last_used_at DESC, id DESC',
                ['user' => $userId, 'now' => $this->date(time())],
            );
        } catch (PDOException $exception) {
            $this->logFailure($exception);

            return [];
        }

        return array_map(
            static fn (array $row): array => ['device' => (string) $row['device'], 'created_at' => (string) $row['created_at'], 'last_used_at' => (string) $row['last_used_at']],
            $rows,
        );
    }

    /**
     * Only the browser and system family: enough to recognise a device, too little to fingerprint one.
     */
    public static function deviceLabel(string $userAgent): string
    {
        $find = static function (array $families) use ($userAgent): string {
            foreach ($families as $needle => $name) {
                if (str_contains($userAgent, $needle)) {
                    return $name;
                }
            }

            return '';
        };

        // Order matters: most browsers also claim to be the ones listed after them.
        $browser = $find(['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome' => 'Chrome', 'Safari' => 'Safari']);
        $system = $find(['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux']);

        if ($browser === '') {
            return $system === '' ? 'Unknown browser' : 'A browser on ' . $system;
        }

        return $system === '' ? $browser : $browser . ' on ' . $system;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function rotate(string $selector, string $oldHash, array $row): bool
    {
        $token = bin2hex(random_bytes(32));
        $now = $this->date(time());

        // The old hash in the condition makes this succeed for only one of two simultaneous requests.
        $changed = $this->database->execute(
            'UPDATE {prefix}remember_tokens SET token_hash = :hash, previous_hash = :previous, rotated_at = :rotated, last_used_at = :used
             WHERE selector = :selector AND token_hash = :old',
            ['hash' => hash('sha256', $token), 'previous' => $oldHash, 'rotated' => $now, 'used' => $now, 'selector' => $selector, 'old' => $oldHash],
        );

        if ($changed !== 1) {
            return false;
        }

        $this->sendCookie($selector . '.' . $token, (int) strtotime((string) $row['expires_at']));

        return true;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function justReplaced(array $row, string $hash): bool
    {
        return is_string($row['previous_hash'] ?? null)
            && hash_equals($row['previous_hash'], $hash)
            && strtotime((string) $row['rotated_at']) >= time() - self::ROTATION_GRACE_SECONDS;
    }

    /**
     * The current duration also applies to tokens already out, so shortening it takes effect at once.
     *
     * @param array<string, mixed> $row
     */
    private function expired(array $row): bool
    {
        $end = min(
            (int) strtotime((string) $row['expires_at']),
            (int) strtotime((string) $row['created_at']) + $this->days() * self::SECONDS_PER_DAY,
        );

        return $end <= time();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function row(string $selector): ?array
    {
        return $this->database->fetchOne('SELECT * FROM {prefix}remember_tokens WHERE selector = :selector', ['selector' => $selector]);
    }

    private function deleteSelector(string $selector): void
    {
        $this->database->execute('DELETE FROM {prefix}remember_tokens WHERE selector = :selector', ['selector' => $selector]);
    }

    /**
     * @return array{string, string}|null
     */
    private function parts(mixed $value): ?array
    {
        return is_string($value) && preg_match('/^([0-9a-f]{24})\.([0-9a-f]{64})\z/', $value, $match) === 1
            ? [$match[1], $match[2]]
            : null;
    }

    private function clearCookie(): void
    {
        $this->sendCookie('', time() - 42000);
    }

    private function sendCookie(string $value, int $expires): void
    {
        $this->issued = $value === '' ? null : $value;

        // The value is a server-made token, or a selector that parse() already limited to 24 hex characters, so it cannot carry header injection.
        /** @psalm-taint-escape cookie */
        $cookieValue = $value;

        if ($this->send !== null) {
            ($this->send)($value, $expires);

            return;
        }

        if (headers_sent()) {
            return;
        }

        setcookie(self::COOKIE, $cookieValue, [
            'expires' => $expires,
            'path' => '/',
            'domain' => '',
            'secure' => $this->secureCookies,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private function date(int $time): string
    {
        return date('Y-m-d H:i:s', $time);
    }

    private function logFailure(PDOException $exception): void
    {
        error_log('[RememberMe] ' . $exception->getMessage());
    }
}
