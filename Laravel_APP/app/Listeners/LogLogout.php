<?php

namespace App\Listeners;

use App\Services\SecurityEventLogger;
use Illuminate\Auth\Events\Logout;

class LogLogout
{
    public function __construct(
        protected SecurityEventLogger $logger,
    ) {
    }

    /**
     * Handle the event.
     */
    public function handle(Logout $event): void
    {
        $this->logger->log('LOGOUT', [
            'user' => $event->user,
            'status_code' => 200,
            'metadata' => [
                'guard' => $event->guard,
            ],
        ]);
    }
}
