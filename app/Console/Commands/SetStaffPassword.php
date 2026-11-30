<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Emergency access: gives one staff account a known password, for when
 * Microsoft sign-in is switched off (SSO_ENABLED=false) and the email +
 * password form is the only way in. Otherwise accounts hold random passwords
 * nobody knows. The password is typed at a hidden prompt rather than passed
 * as an argument, so it never lands in the shell history.
 */
class SetStaffPassword extends Command
{
    private const MIN_LENGTH = 12;

    protected $signature = 'staff:set-password {email : The staff account\'s email address}';

    protected $description = 'Set a password on one staff account, for signing in while Microsoft sign-in is off';

    public function handle(): int
    {
        $user = User::where('email', strtolower(trim((string) $this->argument('email'))))->first();

        if (! $user || ! $user->is_active || ! $user->isStaffMember()) {
            $this->error('No active staff account has that email address.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('New password (at least '.self::MIN_LENGTH.' characters)');

        if (mb_strlen($password) < self::MIN_LENGTH) {
            $this->error('The password must be at least '.self::MIN_LENGTH.' characters. Nothing was changed.');

            return self::FAILURE;
        }

        if ($password !== (string) $this->secret('Type it again')) {
            $this->error('The two passwords do not match. Nothing was changed.');

            return self::FAILURE;
        }

        $user->forceFill(['password_hash' => Hash::make($password)])->save();

        Log::info('Staff password set from the command line', ['staff_id' => $user->staff_id]);
        $this->info('Password set for '.$user->email.'. It is only used while SSO_ENABLED=false.');

        return self::SUCCESS;
    }
}
