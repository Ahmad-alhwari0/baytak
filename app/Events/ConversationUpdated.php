<?php

namespace App\Events;

use App\Models\Conversation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class ConversationUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    public function __construct(private Conversation $conversation) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('inbox.'.$this->conversation->participant_one_id),
            new PrivateChannel('inbox.'.$this->conversation->participant_two_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'conversation.updated';
    }

    public function broadcastWith(): array
    {
        // The REST API still checks authorization before returning message contents.
        return ['conversation_id' => $this->conversation->id];
    }
}
