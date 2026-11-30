<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The only way to change the admin flag: is_admin is not mass assignable.
 */
#[Signature('user:make-admin {email : Email of an existing user} {--revoke : Remove the admin role instead}')]
#[Description('Give the admin role to an existing user, or remove it with --revoke')]
class MakeUserAdmin extends Command
{
    public function handle(): int
    {
        $email = $this->argument('email');
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->components->error("No user found with the email {$email}. Create the account first, then run this command again.");

            return self::FAILURE;
        }

        $user->is_admin = ! $this->option('revoke');
        $user->save();

        $this->components->info($user->is_admin
            ? "{$email} is now an admin."
            : "{$email} is no longer an admin.");

        return self::SUCCESS;
    }
}
