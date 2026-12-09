<?php

namespace App\Listeners;

use App\Models\ActivityLog;
use Illuminate\Auth\Events\Logout;

class LogSuccessfulLogout
{
    public function handle(Logout $event): void
    {
        if (! $event->user) {
            return;
        }

        ActivityLog::create([
            'user_id' => $event->user->getAuthIdentifier(),
            'activity' => 'logout',
            'description' => 'User logout',
        ]);
    }
}
