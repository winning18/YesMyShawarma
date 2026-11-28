<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class OrderDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branchA;

    private Branch $branchB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->branchA = Branch::create([
            'name' => 'Osu', 'slug' => 'osu', 'phone' => '+233200000001', 'address' => 'A',
            'lat' => 5.5, 'lng' => -0.1, 'opens_at' => '10:00', 'closes_at' => '22:00',
        ]);

        $this->branchB = Branch::create([
            'name' => 'East Legon', 'slug' => 'east-legon', 'phone' => '+233200000002', 'address' => 'B',
            'lat' => 5.6, 'lng' => -0.2, 'opens_at' => '10:00', 'closes_at' => '22:00',
        ]);
    }

    private function assignRoleAt(User $user, string $role, Branch $branch): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($branch->id);
        $user->assignRole($role);
    }

    private function makeOrder(Branch $branch, string $status = 'paid'): Order
    {
        $customer = Customer::create(['phone' => '+2332'.random_int(10000000, 99999999)]);

        $order = Order::create([
            'reference' => 'ORD-'.uniqid(),
            'track_token' => bin2hex(random_bytes(16)),
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'fulfilment_type' => 'pickup',
            'subtotal' => 3500,
            'total' => 3500,
            'payment_method' => 'cash',
            'payment_status' => $status === 'pending_payment' ? 'pending' : 'paid',
        ]);
        $order->status = $status;
        $order->placed_at = now();
        $order->save();

        return $order;
    }

    public function test_a_multi_branch_staff_member_with_no_shift_is_sent_to_pick_a_branch(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);
        $this->assignRoleAt($staff, 'staff', $this->branchB);

        // Already resolved to branch A this session (current_branch_id
        // persists across logins/requests) — without the fix, an already-
        // resolved branch alone satisfies ResolveCurrentBranch and the
        // dashboard renders its own branch-less forced start-shift modal
        // instead of ever offering a choice of branch for today's new shift.
        $staff->update(['current_branch_id' => $this->branchA->id]);

        $this->actingAs($staff)
            ->withSession(['current_branch_id' => $this->branchA->id])
            ->get(route('dashboard'))
            ->assertRedirect(route('branches.select'));
    }

    public function test_a_single_branch_staff_member_with_no_shift_still_sees_the_dashboard(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);

        $this->actingAs($staff)->get(route('dashboard'))
            ->assertOk();
    }

    public function test_a_multi_branch_staff_member_already_on_shift_sees_the_dashboard(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);
        $this->assignRoleAt($staff, 'staff', $this->branchB);
        $staff->update(['current_branch_id' => $this->branchA->id]);

        Shift::create(['user_id' => $staff->id, 'branch_id' => $this->branchA->id, 'started_at' => now()]);

        $this->actingAs($staff)
            ->withSession(['current_branch_id' => $this->branchA->id])
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_staff_sees_only_their_own_branchs_orders(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);

        $ownOrder = $this->makeOrder($this->branchA);
        $otherBranchOrder = $this->makeOrder($this->branchB);

        $response = $this->actingAs($staff)->getJson(route('dashboard.orders.data'));

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($ownOrder->id));
        $this->assertFalse($ids->contains($otherBranchOrder->id));
    }

    public function test_staff_sees_customer_name_phone_and_delivery_location_but_not_coordinates(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);

        $customer = Customer::create(['phone' => '+233241111111', 'name' => 'Ama Owusu']);
        $order = Order::create([
            'reference' => 'ORD-'.uniqid(),
            'track_token' => bin2hex(random_bytes(16)),
            'customer_id' => $customer->id,
            'branch_id' => $this->branchA->id,
            'fulfilment_type' => 'delivery',
            'subtotal' => 3500,
            'total' => 3500,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'delivery_address_snapshot' => [
                'area_name' => 'Osu', 'landmark' => 'Near the blue gate',
                'ghanapost_code' => 'GA-123-4567', 'lat' => 5.55, 'lng' => -0.19,
            ],
        ]);
        $order->status = 'paid';
        $order->placed_at = now();
        $order->save();

        $response = $this->actingAs($staff)->getJson(route('dashboard.orders.data'));
        $data = collect($response->json('data'))->firstWhere('id', $order->id);

        $this->assertSame('Ama Owusu', $data['customer_name']);
        $this->assertSame('+233241111111', $data['customer_phone']);
        $this->assertSame('Osu', $data['delivery_address']['area_name']);
        $this->assertSame('Near the blue gate', $data['delivery_address']['landmark']);
        $this->assertNull($data['delivery_address']['lat']);
        $this->assertNull($data['delivery_address']['lng']);
    }

    public function test_manager_sees_customer_info_but_not_coordinates(): void
    {
        $manager = User::factory()->create();
        $this->assignRoleAt($manager, 'manager', $this->branchA);

        $customer = Customer::create(['phone' => '+233241111111', 'name' => 'Ama Owusu']);
        $order = Order::create([
            'reference' => 'ORD-'.uniqid(),
            'track_token' => bin2hex(random_bytes(16)),
            'customer_id' => $customer->id,
            'branch_id' => $this->branchA->id,
            'fulfilment_type' => 'delivery',
            'subtotal' => 3500,
            'total' => 3500,
            'payment_method' => 'cash',
            'payment_status' => 'paid',
            'delivery_address_snapshot' => ['area_name' => 'Osu', 'landmark' => 'Near the blue gate', 'lat' => 5.55, 'lng' => -0.19],
        ]);
        $order->status = 'paid';
        $order->placed_at = now();
        $order->save();

        $response = $this->actingAs($manager)->getJson(route('dashboard.orders.data'));
        $data = collect($response->json('data'))->firstWhere('id', $order->id);

        $this->assertSame('Ama Owusu', $data['customer_name']);
        $this->assertSame('+233241111111', $data['customer_phone']);
        $this->assertNull($data['delivery_address']['lat']);
        $this->assertNull($data['delivery_address']['lng']);
    }

    public function test_staff_can_accept_and_reject_orders(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);
        Shift::create(['user_id' => $staff->id, 'branch_id' => $this->branchA->id, 'started_at' => now()]);

        $order = $this->makeOrder($this->branchA);

        $this->actingAs($staff)
            ->postJson(route('orders.accept', $order))
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');

        $rejectOrder = $this->makeOrder($this->branchA);

        $this->actingAs($staff)
            ->postJson(route('orders.reject', $rejectOrder))
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
    }

    public function test_staff_cannot_accept_an_order_without_an_active_shift(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);

        $order = $this->makeOrder($this->branchA);

        $this->actingAs($staff)
            ->postJson(route('orders.accept', $order))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Start your shift before accepting orders.');

        $this->assertSame('paid', $order->fresh()->status);
    }

    public function test_staff_with_a_shift_at_a_different_branch_cannot_accept(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);
        Shift::create(['user_id' => $staff->id, 'branch_id' => $this->branchB->id, 'started_at' => now()]);

        $order = $this->makeOrder($this->branchA);

        $this->actingAs($staff)
            ->postJson(route('orders.accept', $order))
            ->assertUnprocessable();
    }

    public function test_staff_cannot_cancel_an_order(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);

        $order = $this->makeOrder($this->branchA, 'accepted');

        $this->actingAs($staff)
            ->postJson(route('orders.cancel', $order), ['reason' => 'Out of stock'])
            ->assertForbidden();
    }

    public function test_manager_can_cancel_an_order_with_a_reason(): void
    {
        $manager = User::factory()->create();
        $this->assignRoleAt($manager, 'manager', $this->branchA);

        $order = $this->makeOrder($this->branchA, 'accepted');

        $this->actingAs($manager)
            ->postJson(route('orders.cancel', $order), ['reason' => 'Kitchen closed early'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }

    public function test_cancel_without_a_reason_is_rejected(): void
    {
        $manager = User::factory()->create();
        $this->assignRoleAt($manager, 'manager', $this->branchA);

        $order = $this->makeOrder($this->branchA, 'accepted');

        $this->actingAs($manager)
            ->postJson(route('orders.cancel', $order), [])
            ->assertUnprocessable();
    }

    public function test_staff_from_another_branch_is_forbidden(): void
    {
        // Order::resolveRouteBinding() deliberately bypasses BranchScope
        // (see its own docblock) — access is decided by OrderPolicy's
        // per-order-branch check, not by whether this order happens to
        // match whatever branch is current in session, hence 403 rather
        // than a scope-driven 404.
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);

        $otherBranchOrder = $this->makeOrder($this->branchB);

        $this->actingAs($staff)
            ->postJson(route('orders.accept', $otherBranchOrder))
            ->assertForbidden();
    }

    public function test_rider_cannot_accept_orders(): void
    {
        $rider = User::factory()->create();
        $this->assignRoleAt($rider, 'rider', $this->branchA);

        $order = $this->makeOrder($this->branchA);

        $this->actingAs($rider)
            ->postJson(route('orders.accept', $order))
            ->assertForbidden();
    }

    public function test_owner_can_act_on_orders_at_any_branch_without_selecting_one(): void
    {
        $owner = User::factory()->create();
        $this->assignRoleAt($owner, 'owner', $this->branchA);

        $orderAtOtherBranch = $this->makeOrder($this->branchB);

        $this->actingAs($owner)
            ->postJson(route('orders.accept', $orderAtOtherBranch))
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');
    }

    /**
     * Regression test for a "No query results for model [Order]" 404 seen
     * on staging: a general_manager can hold that role at more than one
     * branch (permissions.md), so their session's current_branch_id can
     * legitimately point somewhere other than an order they're trying to
     * act on. OrderStateMachine::transition()'s own lock re-fetch used to
     * re-apply BranchScope to a query it built fresh, 404ing before the
     * (correct) per-order-branch policy check ever ran.
     */
    public function test_general_manager_can_accept_an_order_at_a_branch_other_than_their_current_session_one(): void
    {
        $manager = User::factory()->create();
        $this->assignRoleAt($manager, 'general_manager', $this->branchA);
        $this->assignRoleAt($manager, 'general_manager', $this->branchB);

        $orderAtBranchB = $this->makeOrder($this->branchB);

        $this->actingAs($manager)
            ->withSession(['current_branch_id' => $this->branchA->id])
            ->postJson(route('orders.accept', $orderAtBranchB))
            ->assertOk()
            ->assertJsonPath('data.status', 'accepted');
    }

    public function test_advance_status_moves_an_accepted_order_through_the_pipeline(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);

        $order = $this->makeOrder($this->branchA, 'accepted');

        $this->actingAs($staff)
            ->postJson(route('orders.advance', $order), ['to' => 'preparing'])
            ->assertOk()
            ->assertJsonPath('data.status', 'preparing');
    }

    public function test_a_double_tapped_advance_is_a_no_op_not_an_error(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);

        $order = $this->makeOrder($this->branchA, 'accepted');

        $this->actingAs($staff)->postJson(route('orders.advance', $order), ['to' => 'preparing'])->assertOk();
        $eventsAfterFirst = $order->events()->count();

        $this->actingAs($staff)
            ->postJson(route('orders.advance', $order), ['to' => 'preparing'])
            ->assertOk()
            ->assertJsonPath('data.status', 'preparing');

        $this->assertSame($eventsAfterFirst, $order->events()->count());
    }

    public function test_tapping_dispatched_on_an_order_the_rider_already_delivered_is_a_clear_409_not_a_500(): void
    {
        // Sentry PHP-LARAVEL-9: the board still showed "ready" after the
        // rider delivered it, and the stale tap was an unhandled 500.
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);
        $order = $this->makeOrder($this->branchA, 'delivered');
        $events = $order->events()->count();

        $this->actingAs($staff)
            ->postJson(route('orders.advance', $order), ['to' => 'dispatched'])
            ->assertStatus(409)
            ->assertJsonPath('message', "Order {$order->reference} is already delivered, so it can't be marked dispatched. The screen has been refreshed.")
            ->assertJsonPath('data.status', 'delivered');

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame($events, $order->events()->count());
    }

    public function test_cancelling_an_order_that_already_finished_is_a_409_too(): void
    {
        $manager = User::factory()->create();
        $this->assignRoleAt($manager, 'manager', $this->branchA);
        $order = $this->makeOrder($this->branchA, 'delivered');

        $this->actingAs($manager)
            ->postJson(route('orders.cancel', $order), ['reason' => 'Customer called'])
            ->assertStatus(409)
            ->assertJsonPath('data.status', 'delivered');
    }

    public function test_advance_status_rejects_an_invalid_target(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);

        $order = $this->makeOrder($this->branchA, 'accepted');

        $this->actingAs($staff)
            ->postJson(route('orders.advance', $order), ['to' => 'not-a-real-status'])
            ->assertUnprocessable();
    }

    public function test_dashboard_data_includes_preparing_at_derived_from_order_events(): void
    {
        // No dedicated preparing_at column — derived from order_events
        // (see OrderResource), so this exercises the real transition path
        // (OrderStateMachine via the advance endpoint) rather than faking
        // the status directly, to prove the derivation actually works off
        // a real event row, not just a hand-inserted one.
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);
        Shift::create(['user_id' => $staff->id, 'branch_id' => $this->branchA->id, 'started_at' => now()]);

        $order = $this->makeOrder($this->branchA, 'accepted');

        $this->actingAs($staff)->postJson(route('orders.advance', $order), ['to' => 'preparing'])->assertOk();

        $response = $this->actingAs($staff)->getJson(route('dashboard.orders.data'));
        $data = collect($response->json('data'))->firstWhere('id', $order->id);

        $this->assertNotNull($data['preparing_at']);

        $expected = $order->events()->where('to_status', 'preparing')->first()->created_at;
        $this->assertSame($expected->toIso8601String(), $data['preparing_at']);
    }

    public function test_dashboard_data_omits_preparing_at_for_orders_never_prepared(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);

        $order = $this->makeOrder($this->branchA, 'accepted');

        $response = $this->actingAs($staff)->getJson(route('dashboard.orders.data'));
        $data = collect($response->json('data'))->firstWhere('id', $order->id);

        $this->assertNull($data['preparing_at'] ?? null);
    }

    public function test_a_dispatched_delivery_can_be_marked_failed(): void
    {
        // Regression: 'failed' was missing from advance()'s allowed target
        // list even though OrderStateMachine allows dispatched -> failed —
        // there was no way to ever reach it, and refunded is only reachable
        // from failed/rejected/cancelled, so a failed delivery could never
        // be refunded either.
        $rider = User::factory()->create();
        $this->assignRoleAt($rider, 'rider', $this->branchA);

        $order = $this->makeOrder($this->branchA, 'dispatched');
        $order->rider_id = $rider->id;
        $order->save();

        $this->actingAs($rider)
            ->postJson(route('orders.advance', $order), ['to' => 'failed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'failed');
    }

    /**
     * A rider being assigned isn't enough to pull an order off the staff
     * board by itself — staff still needs to see it sitting "ready" in
     * case the assigned rider never shows up to collect it.
     */
    public function test_an_assigned_but_not_yet_picked_up_order_still_shows_on_the_staff_board(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);
        $rider = User::factory()->create();
        $this->assignRoleAt($rider, 'rider', $this->branchA);

        $unassigned = $this->makeOrder($this->branchA, 'ready');
        $assigned = $this->makeOrder($this->branchA, 'ready');
        $assigned->rider_id = $rider->id;
        $assigned->claimed_at = now();
        $assigned->save();

        $response = $this->actingAs($staff)->getJson(route('dashboard.orders.data'));

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($unassigned->id));
        $this->assertTrue($ids->contains($assigned->id));
    }

    public function test_an_order_disappears_from_the_staff_board_once_the_rider_marks_it_picked_up(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);
        $rider = User::factory()->create();
        $this->assignRoleAt($rider, 'rider', $this->branchA);

        $pickedUp = $this->makeOrder($this->branchA, 'dispatched');
        $pickedUp->rider_id = $rider->id;
        $pickedUp->claimed_at = now();
        $pickedUp->save();

        $response = $this->actingAs($staff)->getJson(route('dashboard.orders.data'));

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id');

        $this->assertFalse($ids->contains($pickedUp->id));
    }

    /**
     * Handed over is done (owner, 2026-11-28): a pickup order at
     * 'dispatched' has been collected (orders.md: "ready -> dispatched on
     * collection"), so it leaves the staff board. A delivery at
     * 'dispatched' with no rider recorded still shows, for staff to mark
     * delivered.
     */
    public function test_a_collected_pickup_order_leaves_the_staff_board(): void
    {
        $staff = User::factory()->create();
        $this->assignRoleAt($staff, 'staff', $this->branchA);

        $collected = $this->makeOrder($this->branchA, 'dispatched');
        $collected->fulfilment_type = 'pickup';
        $collected->save();
        $onTheRoad = $this->makeOrder($this->branchA, 'dispatched');
        $onTheRoad->fulfilment_type = 'delivery';
        $onTheRoad->save();

        $response = $this->actingAs($staff)->getJson(route('dashboard.orders.data'));

        $response->assertOk();
        $ids = collect($response->json('data'))->pluck('id');

        $this->assertFalse($ids->contains($collected->id));
        $this->assertTrue($ids->contains($onTheRoad->id));
    }
}
