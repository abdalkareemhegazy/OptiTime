<?php

namespace App\Observers;

use App\Models\Room;
use App\Services\SystemNotifier;

class RoomNotificationObserver
{
    public function updated(Room $room): void
    {
        if (! SystemNotifier::observersEnabled() || ! $room->wasChanged('status')) {
            return;
        }
        // Only the transition out of "available" affects timetables.
        $was = strtolower((string) $room->getOriginal('status'));
        $now = strtolower((string) $room->status);
        if ($was === 'available' && $now !== 'available') {
            app(SystemNotifier::class)->roomUnavailable($room);
        }
    }
}
