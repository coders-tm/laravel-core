<?php

namespace Coderstm\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NotificationTriggered
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $notification;

    public $notifiable;

    public function __construct($notification, $notifiable)
    {
        $this->notification = $notification;
        $this->notifiable = $notifiable;
    }
}
