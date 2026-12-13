<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;

/**
 * Wrong-password / wrong-PIN limits for a sign-in form.
 *
 * Two counters, so a stranger cannot lock someone else out but a brute-force
 * attack on one account is still stopped:
 *  - account + IP: 5 failures per 15 minutes. Someone guessing from one place
 *    is blocked there; the owner signing in from their own phone is not.
 *  - account alone: 20 failures per hour, from any number of places. Stops an
 *    attack spread over many addresses (a 6-digit PIN has only 10^6 values):
 *    once reached, an address that guessed wrong is blocked and a new
 *    address gets one guess. An address with no wrong guesses is never
 *    blocked by it, so the owner is not locked out.
 * The route's own `throttle:10,1` still limits each IP across all accounts.
 */
class LoginLimiter
{
    public const PER_IP_MAX       = 5;
    public const PER_IP_DECAY     = 900;   // 15 minutes
    public const PER_ACCOUNT_MAX  = 20;
    public const PER_ACCOUNT_DECAY = 3600; // 1 hour

    public function __construct(
        private readonly string $prefix,   // e.g. 'pin-login', 'staff-login'
        private readonly string $account,  // normalized phone or lower-case email
        private readonly string $ip,
    ) {
    }

    private function ipKey(): string
    {
        return "{$this->prefix}:{$this->account}|{$this->ip}";
    }

    private function accountKey(): string
    {
        return "{$this->prefix}-account:{$this->account}";
    }

    /** Seconds until the next try is allowed, or null when not blocked. */
    public function blockedFor(): ?int
    {
        $seconds = null;
        if (RateLimiter::tooManyAttempts($this->ipKey(), self::PER_IP_MAX)) {
            $seconds = RateLimiter::availableIn($this->ipKey());
        }
        // The account-wide cap only stops addresses that have already guessed
        // wrong for this account. Otherwise one person could reach the cap
        // (5 tries every 15 minutes is 20 an hour) and lock the owner out
        // everywhere; the owner on a clean phone or computer still gets in.
        if (RateLimiter::attempts($this->ipKey()) > 0
            && RateLimiter::tooManyAttempts($this->accountKey(), self::PER_ACCOUNT_MAX)) {
            $seconds = max($seconds ?? 0, RateLimiter::availableIn($this->accountKey()));
        }

        return $seconds === null ? null : max(1, $seconds);
    }

    public function failed(): void
    {
        RateLimiter::hit($this->ipKey(), self::PER_IP_DECAY);
        RateLimiter::hit($this->accountKey(), self::PER_ACCOUNT_DECAY);
    }

    /**
     * After a correct password / PIN, or a PIN reset: clears this address
     * only. The account-wide count runs out by itself, so the owner signing
     * in does not give a spread-out attack a fresh 20 guesses.
     */
    public function clear(): void
    {
        RateLimiter::clear($this->ipKey());
    }
}
