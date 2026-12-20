<?php

namespace App\Http\Controllers\Api;

use App\Enums\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class StaffTicketController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => [
                'waiting' => $this->listByStatus(TicketStatus::Waiting, false),
                'serving' => $this->listByStatus(TicketStatus::Serving, false),
                'completed' => $this->listByStatus(TicketStatus::Completed, true),
                'skipped' => $this->listByStatus(TicketStatus::Skipped, true),
            ],
        ]);
    }

    public function callNext(): JsonResponse
    {
        if (Ticket::where('status', TicketStatus::Serving)->exists()) {
            return response()->json(['message' => 'A customer is already being served.'], 409);
        }

        try {
            $ticket = DB::transaction(function () {
                $next = Ticket::where('status', TicketStatus::Waiting)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->first();

                if ($next === null) {
                    return null;
                }

                $next->transitionTo(TicketStatus::Serving);

                return $next;
            });
        } catch (QueryException $e) {
            if ($e->getCode() === '23505') {
                return response()->json(['message' => 'A customer is already being served.'], 409);
            }

            throw $e;
        }

        if ($ticket === null) {
            return response()->json(['message' => 'There are no waiting customers.'], 422);
        }

        return response()->json(['data' => $this->ticketData($ticket)]);
    }

    public function complete(Ticket $ticket): JsonResponse
    {
        return $this->transition($ticket, TicketStatus::Completed);
    }

    public function skip(Ticket $ticket): JsonResponse
    {
        return $this->transition($ticket, TicketStatus::Skipped);
    }

    private function transition(Ticket $ticket, TicketStatus $to): JsonResponse
    {
        $updated = DB::transaction(function () use ($ticket, $to) {
            $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            return $locked->transitionTo($to) ? $locked : null;
        });

        if ($updated === null) {
            $ticket->refresh();

            return response()->json([
                'message' => "Cannot change ticket from {$ticket->status->value} to {$to->value}.",
            ], 422);
        }

        return response()->json(['data' => $this->ticketData($updated)]);
    }

    private function listByStatus(TicketStatus $status, bool $newestFirst)
    {
        return Ticket::where('status', $status)
            ->orderBy('id', $newestFirst ? 'desc' : 'asc')
            ->get()
            ->map(fn (Ticket $ticket) => $this->ticketData($ticket))
            ->values();
    }

    private function ticketData(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id,
            'number' => $ticket->id,
            'customer_name' => $ticket->customer_name,
            'status' => $ticket->status->value,
            'created_at' => $ticket->created_at,
        ];
    }
}
