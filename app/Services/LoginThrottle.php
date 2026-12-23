<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Temporary, escalating locks after repeated wrong passwords or reset codes.
 *
 * This never touches `is_blocked`: a lock expires on its own, and a successful
 * sign-in or password reset clears it.
 */
class LoginThrottle
{
    private const TABLE = 'login_throttles';

    /**
     * Call BEFORE checking a password or code. The attempt is counted first, so
     * many simultaneous guesses cannot slip past the limit.
     *
     * @return int seconds still locked, or 0 when this attempt may be checked
     */
    public function attempt(string $key): int
    {
        return $this->guard(function () use ($key) {
            DB::table(self::TABLE)->insertOrIgnore(['throttle_key' => $key, 'updated_at' => now()]);

            return DB::transaction(function () use ($key) {
                $row = DB::table(self::TABLE)->where('throttle_key', $key)->lockForUpdate()->first();

                if ($wait = $this->secondsLeft($row)) {
                    return $wait;
                }

                $attempts = (int) ($row->attempts ?? 0) + 1;
                $changes = ['attempts' => $attempts, 'updated_at' => now()];

                if ($attempts >= config('lockout.max_attempts')) {
                    $durations = config('lockout.lock_minutes');
                    $level = min((int) $row->level + 1, count($durations));
                    $changes = [
                        'attempts'     => 0,
                        'level'        => $level,
                        'locked_until' => now()->addMinutes($durations[$level - 1]),
                        'updated_at'   => now(),
                    ];
                }

                DB::table(self::TABLE)->where('throttle_key', $key)->update($changes);

                return 0;
            }, 5);
        });
    }

    public function lockedFor(string $key): int
    {
        return $this->guard(fn () => $this->secondsLeft(DB::table(self::TABLE)->where('throttle_key', $key)->first()));
    }

    /** After a correct password or a completed reset: forget failures and lock level. */
    public function clear(string $key): void
    {
        $this->guard(function () use ($key) {
            DB::table(self::TABLE)->where('throttle_key', $key)->delete();

            return 0;
        });
    }

    public static function humanize(int $seconds): string
    {
        $minutes = (int) ceil($seconds / 60);

        if ($minutes < 60) {
            return $minutes . ($minutes === 1 ? ' minute' : ' minutes');
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return $hours . ($hours === 1 ? ' hour' : ' hours') . ($rest ? " {$rest} min" : '');
    }

    private function secondsLeft(?object $row): int
    {
        if (!$row || !$row->locked_until) {
            return 0;
        }

        return max(0, Carbon::parse($row->locked_until)->getTimestamp() - now()->getTimestamp());
    }

    /** If the table has not been created yet, sign-in keeps working and it is logged loudly. */
    private function guard(callable $work): int
    {
        try {
            return $work();
        } catch (QueryException $e) {
            if (Schema::hasTable(self::TABLE)) {
                throw $e;
            }

            Log::critical('login_throttles table is missing: accounts are NOT being protected. Run database/sql/login_throttles.sql');

            return 0;
        }
    }
}
