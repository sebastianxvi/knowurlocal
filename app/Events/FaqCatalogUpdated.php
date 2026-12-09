<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Publicly signals that the FAQ catalogue was changed. */
class FaqCatalogUpdated implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(public string $action)
    {
    }

    public function broadcastOn(): array
    {
        return [new Channel('faq-catalog')];
    }

    public function broadcastAs(): string
    {
        return 'faq.catalog.updated';
    }

    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'updated_at' => now()->toIso8601String(),
        ];
    }
}
