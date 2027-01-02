<?php

namespace App\Console\Commands;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Support\TwoFactor;
use Illuminate\Console\Command;

class TwoFactorCommand extends Command
{
    protected $signature = 'two-factor {action : list or reset} {email? : the account to reset}';
    protected $description = 'Show who has set up two-step login, or let one person set it up again';

    public function handle(): int
    {
        if ($this->argument('action') === 'list') {
            $users = User::whereHas('roles', fn ($q) => $q->where('name', '!=', RoleEnum::CONSUMER))->orderBy('id')->get();
            $this->table(['id', 'email', 'role', 'two-step login'], $users->map(fn ($u) => [
                $u->id, $u->email, $u->getRoleNames()->implode(', '), TwoFactor::enrolled($u) ? 'yes' : 'NOT YET',
            ])->all());

            return self::SUCCESS;
        }

        $user = $this->argument('action') === 'reset' ? User::whereRaw('lower(email) = ?', [strtolower((string) $this->argument('email'))])->first() : null;
        if (!$user) {
            $this->error('Use: two-factor list, or: two-factor reset name@example.com');

            return self::FAILURE;
        }
        TwoFactor::reset($user);
        $user->tokens()->whereIn('name', ['auth_token', 'admin_auth'])->delete();
        $this->info("{$user->email} can set up two-step login again at the next sign-in.");

        return self::SUCCESS;
    }
}
