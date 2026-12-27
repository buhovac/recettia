<?php

namespace App\Console\Commands;

use App\Enums\Tier;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Same effect as the admin users page. A quota set with user:set-quota still wins.
 */
#[Signature('user:set-tier {email : Email of an existing user} {tier : free or pro}')]
#[Description('Set the tier of one user')]
class SetUserTier extends Command
{
    public function handle(): int
    {
        $email = $this->argument('email');
        $tier = Tier::tryFrom($this->argument('tier'));

        if ($tier === null) {
            $this->components->error('The tier must be one of: '.implode(', ', array_column(Tier::cases(), 'value')).'.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error("No user found with the email {$email}.");

            return self::FAILURE;
        }

        $user->tier = $tier;
        $user->save();

        $this->components->info("{$email} now has the {$tier->label()} tier.");

        if ($user->ai_quota_monthly !== null) {
            $this->components->warn("A custom quota of {$user->ai_quota_monthly} per month still applies. Clear it with: user:set-quota {$email} default");
        }

        return self::SUCCESS;
    }
}
