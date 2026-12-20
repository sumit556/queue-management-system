<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QueueRulesTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsStaff(): void
    {
        Sanctum::actingAs(User::factory()->create());
    }

    public function test_ticket_numbers_are_sequential_and_ahead_is_calculated(): void
    {
        $first = $this->postJson('/api/tickets', ['customer_name' => 'Ali'])->assertCreated();
        $second = $this->postJson('/api/tickets', ['customer_name' => 'Sara'])->assertCreated();
        $third = $this->postJson('/api/tickets', ['customer_name' => 'Omar'])->assertCreated();

        $this->assertSame(1, $first->json('data.number'));
        $this->assertSame(2, $second->json('data.number'));
        $this->assertSame(3, $third->json('data.number'));
        $this->assertSame(0, $first->json('data.ahead'));
        $this->assertSame(1, $second->json('data.ahead'));
        $this->assertSame(2, $third->json('data.ahead'));

        $this->actingAsStaff();
        $this->postJson('/api/staff/tickets/call-next')->assertOk();

        $this->getJson('/api/tickets/'.$second->json('data.id'))
            ->assertOk()
            ->assertJsonPath('data.ahead', 1);
    }

    public function test_customer_name_validation(): void
    {
        $this->postJson('/api/tickets', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('customer_name');

        $this->postJson('/api/tickets', ['customer_name' => '   '])
            ->assertStatus(422)
            ->assertJsonValidationErrors('customer_name');

        $this->postJson('/api/tickets', ['customer_name' => str_repeat('a', 101)])
            ->assertStatus(422)
            ->assertJsonValidationErrors('customer_name');

        foreach ([['a'], ['x' => 1], 123, true] as $invalid) {
            $this->postJson('/api/tickets', ['customer_name' => $invalid])
                ->assertStatus(422)
                ->assertJsonValidationErrors('customer_name');
        }
    }

    public function test_customer_name_is_trimmed(): void
    {
        $this->postJson('/api/tickets', ['customer_name' => '  Ali  '])
            ->assertCreated()
            ->assertJsonPath('data.customer_name', 'Ali');
    }

    public function test_staff_endpoints_require_a_token(): void
    {
        $this->getJson('/api/staff/tickets')->assertUnauthorized();
        $this->postJson('/api/staff/tickets/call-next')->assertUnauthorized();
        $this->postJson('/api/logout')->assertUnauthorized();
    }

    public function test_login_and_logout_flow(): void
    {
        $user = User::factory()->create(['password' => 'secret']);

        $token = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'secret',
        ])->assertOk()->json('data.token');

        $this->withToken($token)->getJson('/api/staff/tickets')->assertOk();

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/staff/tickets')->assertUnauthorized();
    }

    public function test_call_next_is_fifo_and_only_one_ticket_can_be_serving(): void
    {
        $first = $this->postJson('/api/tickets', ['customer_name' => 'Ali'])->json('data');
        $second = $this->postJson('/api/tickets', ['customer_name' => 'Sara'])->json('data');

        $this->actingAsStaff();

        $this->postJson('/api/staff/tickets/call-next')
            ->assertOk()
            ->assertJsonPath('data.id', $first['id'])
            ->assertJsonPath('data.status', 'serving');

        $this->assertDatabaseHas('tickets', ['id' => $first['id'], 'status' => 'serving']);
        $this->assertDatabaseHas('tickets', ['id' => $second['id'], 'status' => 'waiting']);

        $this->postJson('/api/staff/tickets/call-next')->assertStatus(409);

        $this->assertDatabaseHas('tickets', ['id' => $second['id'], 'status' => 'waiting']);
    }

    public function test_call_next_with_empty_queue_returns_422(): void
    {
        $this->actingAsStaff();

        $this->postJson('/api/staff/tickets/call-next')->assertStatus(422);
    }

    public function test_complete_and_skip_follow_the_state_machine(): void
    {
        $first = $this->postJson('/api/tickets', ['customer_name' => 'Ali'])->json('data');
        $second = $this->postJson('/api/tickets', ['customer_name' => 'Sara'])->json('data');

        $this->actingAsStaff();

        $this->postJson("/api/staff/tickets/{$first['id']}/complete")->assertStatus(422);
        $this->postJson("/api/staff/tickets/{$first['id']}/skip")->assertStatus(422);

        $this->postJson('/api/staff/tickets/call-next')
            ->assertOk()
            ->assertJsonPath('data.id', $first['id']);

        $this->postJson("/api/staff/tickets/{$first['id']}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->postJson("/api/staff/tickets/{$first['id']}/complete")->assertStatus(422);
        $this->postJson("/api/staff/tickets/{$first['id']}/skip")->assertStatus(422);

        $this->postJson('/api/staff/tickets/call-next')
            ->assertOk()
            ->assertJsonPath('data.id', $second['id']);

        $this->postJson("/api/staff/tickets/{$second['id']}/skip")
            ->assertOk()
            ->assertJsonPath('data.status', 'skipped');

        $this->postJson("/api/staff/tickets/{$second['id']}/complete")->assertStatus(422);
        $this->postJson('/api/staff/tickets/call-next')->assertStatus(422);
    }

    public function test_staff_index_groups_tickets_by_status(): void
    {
        $first = $this->postJson('/api/tickets', ['customer_name' => 'Ali'])->json('data');
        $second = $this->postJson('/api/tickets', ['customer_name' => 'Sara'])->json('data');

        $this->actingAsStaff();
        $this->postJson('/api/staff/tickets/call-next')->assertOk();

        $this->getJson('/api/staff/tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data.serving')
            ->assertJsonCount(1, 'data.waiting')
            ->assertJsonCount(0, 'data.completed')
            ->assertJsonCount(0, 'data.skipped')
            ->assertJsonPath('data.serving.0.id', $first['id'])
            ->assertJsonPath('data.waiting.0.id', $second['id']);
    }

    public function test_unknown_invalid_or_oversized_ticket_ids_return_404(): void
    {
        $this->actingAsStaff();

        $oversized = str_repeat('9', 20);

        $this->getJson('/api/tickets/999999')->assertNotFound();
        $this->getJson('/api/tickets/abc')->assertNotFound();
        $this->getJson("/api/tickets/{$oversized}")->assertNotFound();
        $this->postJson('/api/staff/tickets/999999/complete')->assertNotFound();
        $this->postJson('/api/staff/tickets/abc/complete')->assertNotFound();
        $this->postJson("/api/staff/tickets/{$oversized}/complete")->assertNotFound();
        $this->postJson("/api/staff/tickets/{$oversized}/skip")->assertNotFound();
    }

    public function test_database_prevents_two_serving_tickets(): void
    {
        $first = Ticket::create(['customer_name' => 'Ali']);
        $second = Ticket::create(['customer_name' => 'Sara']);

        Ticket::whereKey($first->id)->update(['status' => 'serving']);

        $this->expectException(QueryException::class);
        Ticket::whereKey($second->id)->update(['status' => 'serving']);
    }
}
