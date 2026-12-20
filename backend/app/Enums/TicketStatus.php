<?php

namespace App\Enums;

enum TicketStatus: string
{
    case Waiting = 'waiting';
    case Serving = 'serving';
    case Completed = 'completed';
    case Skipped = 'skipped';

    public function canTransitionTo(TicketStatus $to): bool
    {
        return match ($this) {
            self::Waiting => $to === self::Serving,
            self::Serving => in_array($to, [self::Completed, self::Skipped], true),
            self::Completed, self::Skipped => false,
        };
    }
}
