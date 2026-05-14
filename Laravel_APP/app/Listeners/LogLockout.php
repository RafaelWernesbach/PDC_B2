<?php

namespace App\Listeners;

use App\Services\SecurityEventLogger;
use Illuminate\Auth\Events\Lockout;

class LogLockout
{
    public function __construct(
        protected SecurityEventLogger $logger,
    ) {
    }

    /**
     * Handle the event.
     */
    public function handle(Lockout $event): void
    {
        $this->logger->log('RATE_LIMIT', [
            'request' => $event->request,
            'status_code' => 429,
            'metadata' => [
                'reason' => 'authentication_lockout',
            ],
        ]);
    }
}
