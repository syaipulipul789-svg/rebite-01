<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\RentalRequestStatus;
use App\Enums\RentalSessionStatus;
use App\Enums\UnitStatus;
use App\Models\RentalRequest;
use App\Models\RentalSession;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\NewRentalRequestReceived;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RentalRequestNotificationTest extends TestCase
{
    public function test_new_request_is_saved_for_every_active_staff_member_only(): void
    {
        $owner = $this->makeOwner();
        $cashier = $this->makeCashier();
        $inactiveCashier = $this->makeCashier('kasir02', ['is_active' => false]);
        $customer = $this->makeCustomer();
        $unit = $this->makeUnit();

        $request = $this->submitRentalRequest($customer, $unit, now()->addDay(), now()->addDay()->addHours(2));

        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame(1, $cashier->notifications()->count());
        $this->assertSame(0, $inactiveCashier->notifications()->count());
        $this->assertSame(0, $customer->notifications()->count());

        $notification = $owner->notifications()->firstOrFail();

        $this->assertSame(NewRentalRequestReceived::class, $notification->type);
        $this->assertSame('Permintaan sewa baru', $notification->data['title']);
        $this->assertStringContainsString($request->rentalRequestCode(), $notification->data['message']);
        $this->assertSame(route('pos.rental-requests.index').'#rental-request-'.$request->id, $notification->data['url']);

        $this->actingAs($owner)->get(route('owner.dashboard'))
            ->assertOk()
            ->assertSee('Notifikasi')
            ->assertSee('Permintaan Sewa');
    }

    public function test_future_confirmation_notifies_customer_and_locks_the_requested_slot(): void
    {
        $customer = $this->makeCustomer();
        $otherCustomer = $this->makeCustomer('081234567891');
        $cashier = $this->makeCashier();
        $this->makeOpenShift($cashier);
        $unit = $this->makeUnit();
        $start = now()->addDay()->startOfHour();
        $request = $this->submitRentalRequest($customer, $unit, $start, $start->copy()->addHours(2));

        $this->actingAs($cashier)
            ->post(route('pos.rental-requests.confirm', $request))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(UnitStatus::READY, $unit->fresh()->status);
        $this->assertNull($request->fresh()->rental_session_id);

        $this->actingAs($customer)->getJson(route('customer.bookings.status'))
            ->assertOk()
            ->assertJsonPath('rentals.0.status.label', 'Terkonfirmasi')
            ->assertJsonPath('units.0.is_reserved', true)
            ->assertJsonPath('units.0.reservation_label', $start->format('d M Y H:i').' → '.$start->copy()->addHours(2)->format('d M Y H:i'));

        $this->assertSame(1, $customer->notifications()->count());
        $this->assertSame('Permintaan Anda diterima', $customer->notifications()->firstOrFail()->data['title']);
        $this->assertSame(0, $otherCustomer->notifications()->count());

        $this->actingAs($otherCustomer)->postJson(route('customer.rentals.store'), [
            'unit_id' => $unit->id,
            'start_time' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'end_time' => $start->copy()->addHours(3)->format('Y-m-d\TH:i'),
        ])->assertUnprocessable();

        $this->assertDatabaseCount('rental_requests', 1);
    }

    public function test_cancellation_releases_the_reserved_slot_and_notifies_customer(): void
    {
        $customer = $this->makeCustomer();
        $cashier = $this->makeCashier();
        $this->makeOpenShift($cashier);
        $unit = $this->makeUnit();
        $start = now()->addDay()->startOfHour();
        $request = $this->submitRentalRequest($customer, $unit, $start, $start->copy()->addHours(2));

        $this->actingAs($cashier)->post(route('pos.rental-requests.confirm', $request))->assertRedirect();
        $this->actingAs($cashier)
            ->post(route('pos.rental-requests.cancel', $request))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(RentalRequestStatus::CANCELLED, $request->fresh()->status);
        $this->assertTrue($customer->notifications()->get()->contains(
            fn ($notification): bool => $notification->data['title'] === 'Permintaan Anda dibatalkan',
        ));

        $this->actingAs($customer)->getJson(route('customer.bookings.status'))
            ->assertOk()
            ->assertJsonPath('units.0.is_reserved', false);
    }

    public function test_active_confirmation_starts_a_session_with_the_quoted_duration_and_price(): void
    {
        $customer = $this->makeCustomer();
        $cashier = $this->makeCashier();
        $this->makeOpenShift($cashier);
        $unit = $this->makeUnit(['hourly_rate' => 12000]);
        $start = now()->addMinutes(10)->startOfMinute();
        $request = $this->submitRentalRequest($customer, $unit, $start, $start->copy()->addHours(2));
        $this->travelTo($start->copy()->addMinute());

        $this->actingAs($cashier)->post(route('pos.rental-requests.confirm', $request))->assertRedirect();

        $session = RentalSession::query()->findOrFail($request->fresh()->rental_session_id);

        $this->assertSame(RentalRequestStatus::CONFIRMED, $request->fresh()->status);
        $this->assertSame(UnitStatus::BUSY, $unit->fresh()->status);
        $this->assertSame(RentalSessionStatus::RUNNING, $session->status);
        $this->assertSame(120, $session->planned_minutes);
        $this->assertSame('24000.00', $session->rental_fee);
    }

    public function test_due_confirmed_request_is_promoted_by_the_rentals_command(): void
    {
        $customer = $this->makeCustomer();
        $cashier = $this->makeCashier();
        $this->makeOpenShift($cashier);
        $unit = $this->makeUnit();
        $start = now()->addHour()->startOfMinute();
        $request = $this->submitRentalRequest($customer, $unit, $start, $start->copy()->addHours(2));

        $this->actingAs($cashier)->post(route('pos.rental-requests.confirm', $request))->assertRedirect();
        $this->travelTo($start->copy()->addMinute());

        $this->artisan('rentals:promote')->assertSuccessful();

        $this->assertNotNull($request->fresh()->rental_session_id);
        $this->assertSame(UnitStatus::BUSY, $unit->fresh()->status);
        $this->assertSame(RentalSessionStatus::RUNNING, RentalSession::findOrFail($request->fresh()->rental_session_id)->status);
    }

    public function test_running_session_cannot_be_cancelled_and_completion_releases_unit_and_notifies_customer(): void
    {
        $customer = $this->makeCustomer();
        $cashier = $this->makeCashier();
        $shift = $this->makeOpenShift($cashier);
        $unit = $this->makeUnit(['hourly_rate' => 12000]);
        $start = now()->addMinutes(10)->startOfMinute();
        $request = $this->submitRentalRequest($customer, $unit, $start, $start->copy()->addHours(2));

        $this->travelTo($start->copy()->addMinute());
        $this->actingAs($cashier)->post(route('pos.rental-requests.confirm', $request))->assertRedirect();
        $session = RentalSession::findOrFail($request->fresh()->rental_session_id);

        $this->actingAs($cashier)
            ->from(route('pos.rental-requests.index'))
            ->post(route('pos.rental-requests.cancel', $request))
            ->assertRedirect(route('pos.rental-requests.index'))
            ->assertSessionHas('error');

        $this->assertSame(RentalRequestStatus::CONFIRMED, $request->fresh()->status);
        $this->assertSame(UnitStatus::BUSY, $unit->fresh()->status);

        $this->actingAs($cashier)
            ->post(route('pos.rental-requests.complete', $request), [
                'payment_method' => PaymentMethod::QRIS->value,
                'notes' => 'Pembayaran selesai',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(RentalRequestStatus::COMPLETED, $request->fresh()->status);
        $this->assertSame(RentalSessionStatus::COMPLETED, $session->fresh()->status);
        $this->assertSame(UnitStatus::READY, $unit->fresh()->status);
        $this->assertSame('24000.00', $shift->fresh()->system_qris_revenue);
        $this->assertTrue($customer->notifications()->get()->contains(
            fn ($notification): bool => $notification->data['title'] === 'Permintaan Anda selesai',
        ));
    }

    public function test_booking_is_rejected_when_it_overlaps_a_confirmed_rental_request(): void
    {
        $customer = $this->makeCustomer();
        $otherCustomer = $this->makeCustomer('081234567891');
        $cashier = $this->makeCashier();
        $this->makeOpenShift($cashier);
        $unit = $this->makeUnit();
        $start = now()->addDay()->startOfHour();
        $request = $this->submitRentalRequest($customer, $unit, $start, $start->copy()->addHours(2));
        $this->actingAs($cashier)->post(route('pos.rental-requests.confirm', $request))->assertRedirect();

        $this->actingAs($otherCustomer)
            ->from(route('customer.dashboard'))
            ->post(route('customer.bookings.store'), [
                'console_id' => $unit->id,
                'start_time' => $start->copy()->addHour()->format('Y-m-d H:i'),
                'duration_hours' => 1,
            ])
            ->assertRedirect(route('customer.dashboard'))
            ->assertSessionHasErrors('start_time');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_rental_request_is_rejected_when_it_overlaps_a_pending_booking(): void
    {
        $customer = $this->makeCustomer();
        $otherCustomer = $this->makeCustomer('081234567891');
        $unit = $this->makeUnit();
        $start = now()->addDay()->startOfHour();

        $this->actingAs($customer)->post(route('customer.bookings.store'), [
            'console_id' => $unit->id,
            'start_time' => $start->format('Y-m-d H:i'),
            'duration_hours' => 2,
        ])->assertRedirect();

        $this->actingAs($otherCustomer)->postJson(route('customer.rentals.store'), [
            'unit_id' => $unit->id,
            'start_time' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
            'end_time' => $start->copy()->addHours(3)->format('Y-m-d\TH:i'),
        ])->assertUnprocessable();

        $this->assertDatabaseCount('rental_requests', 0);
    }

    public function test_notification_endpoints_only_return_and_update_the_authenticated_users_records(): void
    {
        $owner = $this->makeOwner();
        $customer = $this->makeCustomer();
        $otherCustomer = $this->makeCustomer('081234567891');
        $cashier = $this->makeCashier();
        $this->makeOpenShift($cashier);
        $unit = $this->makeUnit();
        $start = now()->addDay();
        $request = $this->submitRentalRequest($customer, $unit, $start, $start->copy()->addHours(2));

        $this->actingAs($cashier)->post(route('pos.rental-requests.confirm', $request))->assertRedirect();
        $notification = $customer->notifications()->firstOrFail();

        $this->actingAs($otherCustomer)->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0)
            ->assertJsonPath('notifications', []);

        $this->actingAs($otherCustomer)
            ->postJson(route('notifications.read', $notification->id))
            ->assertNotFound();

        $this->actingAs($customer)->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.id', $notification->id)
            ->assertJsonPath('notifications.0.is_read', false);

        $this->actingAs($customer)
            ->postJson(route('notifications.read', $notification->id))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->assertNotNull($customer->notifications()->findOrFail($notification->id)->read_at);

        $this->actingAs($owner)->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1);
        $ownerNotification = $owner->notifications()->firstOrFail();
        $this->actingAs($owner)
            ->postJson(route('notifications.read-all'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
        $this->assertNotNull($owner->notifications()->findOrFail($ownerNotification->id)->read_at);
    }

    private function submitRentalRequest(User $customer, Unit $unit, Carbon $start, Carbon $end): RentalRequest
    {
        $this->actingAs($customer)
            ->postJson(route('customer.rentals.store'), [
                'unit_id' => $unit->id,
                'start_time' => $start->format('Y-m-d\TH:i'),
                'end_time' => $end->format('Y-m-d\TH:i'),
            ])
            ->assertCreated();

        return RentalRequest::query()
            ->where('user_id', $customer->id)
            ->latest('id')
            ->firstOrFail();
    }
}
