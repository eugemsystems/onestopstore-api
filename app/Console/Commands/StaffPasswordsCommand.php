<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\AccessGuard;
use App\Support\StaffPassword;
use Illuminate\Console\Command;

class StaffPasswordsCommand extends Command
{
    protected $signature = 'staff:new-passwords {who : everyone, staff, admins, sellers, waiting, or one email address}
        {--phone-codes : also make them set up two-step login again} {--yes : do not ask first}';
    protected $description = 'Cancel the passwords of staff, administrators or sellers, and print a temporary one for each person';

    public function handle(): int
    {
        $who = strtolower(trim($this->argument('who')));
        $team = StaffPassword::people('everyone')->concat(StaffPassword::people('sellers'));

        if ($who === 'waiting') {
            $waiting = $team->filter(fn ($u) => StaffPassword::pending($u));
            $waiting->isEmpty() ? $this->info('Everyone has chosen a new password.') : $this->table(['still has a temporary password'], $waiting->map(fn ($u) => [$u->email])->all());

            return self::SUCCESS;
        }

        $users = isset(StaffPassword::GROUPS[$who]) ? StaffPassword::people($who) : $team->filter(fn (User $u) => strtolower($u->email) === $who);
        if ($users->isEmpty()) {
            $this->error('Nobody found. Use everyone, staff, admins, sellers, waiting, or the email of one active staff member or seller.');

            return self::FAILURE;
        }
        if (!$this->option('yes') && !$this->confirm("Cancel the passwords of {$users->count()} people now? They are signed out everywhere.")) {
            $this->line('Nothing was changed.');

            return self::SUCCESS;
        }

        $list = StaffPassword::reset($users, (bool) $this->option('phone-codes'));
        $this->table(['name', 'email', 'role', 'temporary password'], array_map('array_values', $list));
        $this->warn('Shown only once. Give each person only their own line. They work for ' . StaffPassword::DAYS . ' days, at ' . route('admin.login'));

        return self::SUCCESS;
    }
}
