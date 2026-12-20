<?php

namespace App\Models;

use App\Enums\TicketStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Ticket extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_name',
    ];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
        ];
    }

    public function transitionTo(TicketStatus $to): bool
    {
        if ($this->status === null || ! $this->status->canTransitionTo($to)) {
            return false;
        }

        $this->status = $to;
        $this->save();

        return true;
    }
}
