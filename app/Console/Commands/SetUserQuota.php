<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The only way to change a user's quota: ai_quota_monthly is not mass assignable.
 */
#[Signature('user:set-quota {email : Email of an existing user} {limit : Analyses per month (0 or more), or "default" to clear the override}')]
#[Description('Set the monthly analysis quota of one user, or go back to the default quota')]
class SetUserQuota extends Command
{
    /** Largest value of a PostgreSQL integer column. */
    private const MAX_LIMIT = 2_147_483_647;

    public function handle(): int
    {
        $email = $this->argument('email');
        $limit = $this->parseLimit($this->argument('limit'));

        if ($limit === false) {
            $this->components->error('The limit must be a whole number from 0 to '.self::MAX_LIMIT.', or the word "default".');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error("No user found with the email {$email}.");

            return self::FAILURE;
        }

        $user->ai_quota_monthly = $limit;
        $user->save();

        $this->components->info($limit === null
            ? "{$email} now has the default quota."
            : "{$email} now has a quota of {$limit} per month.");

        return self::SUCCESS;
    }

    /**
     * Null clears the override, false means invalid input.
     */
    private function parseLimit(string $limit): int|false|null
    {
        if ($limit === 'default') {
            return null;
        }

        return filter_var($limit, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => self::MAX_LIMIT],
        ]);
    }
}
