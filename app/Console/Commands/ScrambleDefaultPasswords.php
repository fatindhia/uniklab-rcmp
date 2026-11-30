<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * One-off clean-up after the fixed default staff password was removed. That
 * password sat in this public repository, so anyone could read it; every
 * account still using it gets a random one nobody knows. Microsoft sign-in
 * is unaffected. Accounts with any other password are left alone, so it is
 * safe to run more than once.
 */
class ScrambleDefaultPasswords extends Command
{
    /** The old default, kept only so accounts still using it can be found. */
    private const LEAKED_DEFAULT = 'Rcmp@1234';

    protected $signature = 'staff:scramble-default-passwords
        {--dry-run : List the accounts that would change, and change nothing}';

    protected $description = 'Give every account still on the old default password a random one';

    public function handle(): int
    {
        $affected = User::query()->orderBy('staff_id')->get()
            ->filter(fn (User $user) => $this->usesLeakedDefault($user))
            ->values();

        if ($affected->isEmpty()) {
            $this->info('No account uses the old default password.');

            return self::SUCCESS;
        }

        $this->table(['Staff ID', 'Email', 'Active'], $affected->map(fn (User $user) => [
            $user->staff_id, $user->email, $user->is_active ? 'yes' : 'no',
        ]));

        if ($this->option('dry-run')) {
            $this->info($affected->count().' account(s) would get a random password. Nothing was changed (--dry-run).');

            return self::SUCCESS;
        }

        foreach ($affected as $user) {
            $user->forceFill(['password_hash' => Hash::make(Str::password(32))])->save();
        }

        Log::info('Old default password replaced with random ones', ['staff_ids' => $affected->pluck('staff_id')->all()]);
        $this->info($affected->count().' account(s) now have a random password. Microsoft sign-in is unaffected.');

        return self::SUCCESS;
    }

    private function usesLeakedDefault(User $user): bool
    {
        if (! $user->password_hash) {
            return false;
        }

        try {
            return Hash::check(self::LEAKED_DEFAULT, $user->password_hash);
        } catch (Throwable) {
            // Not a bcrypt hash, so it can't be the old default.
            return false;
        }
    }
}
