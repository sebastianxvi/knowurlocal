<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Signals public clients to reload the authoritative agency catalog.
 * The event intentionally contains no contact or profile details.
 */
class AgencyCatalogUpdated implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public int $agencyId,
        public string $agencyName,
        public string $action,
    ) {
    }

    public function broadcastOn(): array
    {
        return [new Channel('agency-catalog')];
    }

    public function broadcastAs(): string
    {
        return 'agency.catalog.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'agency_id' => $this->agencyId,
            'agency_name' => $this->agencyName,
            'action' => $this->action,
        ];
    }
}
