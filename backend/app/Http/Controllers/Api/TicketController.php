<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTicketRequest;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;

class TicketController extends Controller
{
    public function store(StoreTicketRequest $request): JsonResponse
    {
        $ticket = Ticket::create([
            'customer_name' => $request->validated('customer_name'),
        ]);

        $ticket->refresh();

        return response()->json([
            'data' => $this->ticketPayload($ticket),
        ], 201);
    }

    public function show(Ticket $ticket): JsonResponse
    {
        return response()->json([
            'data' => $this->ticketPayload($ticket),
        ]);
    }

    private function ticketPayload(Ticket $ticket): array
    {
        $ahead = 0;

        if ($ticket->status === TicketStatus::Waiting) {
            $ahead = Ticket::query()
                ->whereIn('status', [TicketStatus::Waiting, TicketStatus::Serving])
                ->where('id', '<', $ticket->id)
                ->count();
        }

        return [
            'id' => $ticket->id,
            'number' => $ticket->id,
            'customer_name' => $ticket->customer_name,
            'status' => $ticket->status->value,
            'ahead' => $ahead,
            'created_at' => $ticket->created_at,
        ];
    }
}
