<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Notifications\DeletionWarningNotification;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class PurgeInactiveUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'users:purge-inactive';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Warn about and delete accounts that made no API requests for 24 hours';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $warningThreshold = now()->subHours(23);
        $deletionThreshold = now()->subHours(24);

        /*
         * Warn users once when their inactivity reaches 23 hours.
         */
        $this->queryAffectedUsers($warningThreshold)
            ->whereNull('deletion_warned_at')
            ->eachById(function (User $user): void {
                $user->notify(new DeletionWarningNotification);
                $user->forceFill(['deletion_warned_at' => now()])->save();
                $this->info("Warned user {$user->id} about pending deletion.");
            });

        /*
         * Hard delete users at 24 hours of inactivity.
         */
        $this->queryAffectedUsers($deletionThreshold)
            ->eachById(function (User $user): void {
                $user->delete();
                $this->info("Deleted inactive user {$user->id}.");
            });

        return self::SUCCESS;
    }

    /**
     * Users affected by the inactivity rule: no active paid period, and no
     * API request (or registration) within the threshold.
     */
    private function queryAffectedUsers(Carbon $threshold): Builder
    {
        return User::query()
            ->whereDoesntHave('grants', fn (Builder $query) => $query->where('expires_at', '>', now()))
            ->where($this->inactiveSince($threshold));
    }

    private function inactiveSince(Carbon $threshold): Closure
    {
        return function (Builder $query) use ($threshold): void {
            $query->where(function (Builder $query) use ($threshold): void {
                $query->where('last_api_request_at', '<', $threshold)
                    ->orWhere(function (Builder $query) use ($threshold): void {
                        $query->whereNull('last_api_request_at')
                            ->where('created_at', '<', $threshold);
                    });
            });
        };
    }
}
