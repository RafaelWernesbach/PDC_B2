<?php

namespace App\Listeners;

use App\Services\SecurityEventLogger;
use Illuminate\Auth\Events\PasswordReset;

class LogPasswordReset
{
    public function __construct(
        protected SecurityEventLogger $logger,
    ) {
    }

    /**
     * Handle the event.
     */
    public function handle(PasswordReset $event): void
    {
        $this->logger->log('PASSWORD_RESET', [
            'user' => $event->user,
            'status_code' => 200,
        ]);
    }
}
