<?php

namespace App\Console\Commands;

use App\Models\AppUser;
use App\Services\SystemCriticalOwnerService;
use Illuminate\Console\Command;
use LogicException;
use RuntimeException;

class AssignSystemCriticalOwnerCommand extends Command
{
    protected $signature = 'system:assign-critical-owner
                            {user_id : UUID of an active SUPER_ADMIN account}
                            {--reason= : Required reason for assigning or recovering the owner}
                            {--replace : Replace the current owner for authorized recovery only}';

    protected $description = 'Assign or recover the single critical system owner from the trusted server console';

    public function handle(SystemCriticalOwnerService $ownerService): int
    {
        $target = AppUser::with('roles')->where('user_id', $this->argument('user_id'))->first();
        if (! $target) {
            $this->error('No user account matches the supplied UUID.');

            return self::FAILURE;
        }

        try {
            $ownerService->assignFromConsole(
                $target,
                (string) $this->option('reason'),
                (bool) $this->option('replace')
            );
        } catch (LogicException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Critical system owner assigned to [{$target->username}].");

        return self::SUCCESS;
    }
}
