<?php

namespace App\Listeners;

use App\Services\SecurityEventLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Arr;

class LogFailedLogin
{
    public function __construct(
        protected SecurityEventLogger $logger,
    ) {
    }

    /**
     * Handle the event.
     */
    public function handle(Failed $event): void
    {
        $this->logger->log('LOGIN_FAILED', [
            'user' => $event->user,
            'status_code' => 401,
            'metadata' => [
                'guard' => $event->guard,
                'credentials' => Arr::except($event->credentials, ['password']),
            ],
        ]);
    }
}
