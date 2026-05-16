<?php

namespace App\Listeners;

use App\Services\SecurityEventLogger;
use Illuminate\Auth\Events\Login;

class LogSuccessfulLogin
{
    public function __construct(
        protected SecurityEventLogger $logger,
    ) {
    }

    /**
     * Handle the event.
     */
    public function handle(Login $event): void
    {
        $this->logger->log('LOGIN_SUCCESS', [
            'user' => $event->user,
            'status_code' => 200,
            'metadata' => [
                'guard' => $event->guard,
                'remember' => $event->remember,
            ],
        ]);
    }
}
