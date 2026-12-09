<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\RentalRequestStatus;
use App\Enums\ShiftStatus;
use App\Enums\UnitStatus;
use App\Models\RatePackage;
use App\Models\RentalRequest;
use App\Models\RentalSession;
use App\Models\Shift;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\NewRentalRequestReceived;
use App\Notifications\RentalRequestStatusChanged;
use App\Support\AvailabilityConflict;
use App\Support\Phone;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class RentalRequestService
{
    public function __construct(
        private readonly PricingService $pricing,
        private readonly RentalService $rental,
    ) {}

    /**
     * Membuat permintaan sewa (rental request) oleh pelanggan yang sedang login.
     * Status default PENDING, membutuhkan konfirmasi kasir (no.1).
     */
    public function createForCustomer(
        User $customer,
        Unit $unit,
        ?RatePackage $package,
        Carbon $startTime,
        Carbon $endTime,
        ?string $notes = null
    ): RentalRequest {
        if ($startTime->greaterThanOrEqualTo($endTime)) {
            throw new InvalidArgumentException('Waktu selesai harus lebih besar dari waktu mulai.');
        }

        $duration = (int) $startTime->diffInMinutes($endTime, true);

        if ($duration < 60) {
            throw new InvalidArgumentException('Durasi sewa minimal 1 jam.');
        }

        return DB::transaction(function () use ($customer, $unit, $package, $startTime, $endTime, $duration, $notes) {
            $lockedUnit = Unit::query()->lockForUpdate()->findOrFail($unit->id);

            if ($lockedUnit->status === UnitStatus::MAINTENANCE) {
                throw AvailabilityConflict::forUnit($lockedUnit, collect(['Unit sedang dalam servis.']));
            }

            $this->ensureUnitAvailable($lockedUnit, $startTime, $endTime);

            $pricingResult = $this->pricing->calculate($lockedUnit, $package, $duration);

            $rentalRequest = RentalRequest::create([
                'rental_request_code' => $this->generateCode(),
                'customer_name' => $customer->name,
                'customer_phone' => Phone::normalize($customer->phone ?? ''),
                'unit_id' => $lockedUnit->id,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'duration_minutes' => $duration,
                'package_id' => $package?->id,
                'package_name' => $package?->name,
                'hourly_rate' => $pricingResult['hourly_rate'],
                'total_price' => $pricingResult['total_price'],
                'status' => RentalRequestStatus::PENDING,
                'notes' => $notes,
                'user_id' => $customer->id,
            ]);

            Notification::send(
                User::query()->staff()->get(),
                new NewRentalRequestReceived($rentalRequest->load('unit')),
            );

            return $rentalRequest->load('unit');
        });
    }

    /**
     * Konfirmasi permintaan sewa. Slot aktif langsung menjadi sesi rental;
     * slot masa depan tetap READY dan dipromosikan scheduler saat waktunya.
     */
    public function confirm(RentalRequest $rentalRequest, User $confirmer): RentalRequest
    {
        return DB::transaction(function () use ($rentalRequest, $confirmer) {
            $lockedRequest = RentalRequest::query()->lockForUpdate()->findOrFail($rentalRequest->id);

            if (! $lockedRequest->isPending()) {
                throw new InvalidArgumentException('Hanya permintaan sewa berstatus PENDING yang bisa dikonfirmasi.');
            }

            $unit = Unit::query()->lockForUpdate()->findOrFail($lockedRequest->unit_id);

            if ($unit->status === UnitStatus::MAINTENANCE) {
                throw AvailabilityConflict::forUnit($unit, collect(['Unit sedang dalam servis.']));
            }

            $this->ensureUnitAvailable($unit, $lockedRequest->start_time, $lockedRequest->end_time, $lockedRequest);

            $lockedRequest->forceFill([
                'status' => RentalRequestStatus::CONFIRMED,
                'confirmed_by' => $confirmer->id,
                'confirmed_at' => now(),
            ])->save();

            $this->promoteToSession($lockedRequest->fresh(['unit', 'package']), $confirmer, true);
            $this->notifyCustomer($lockedRequest);

            return $lockedRequest->fresh(['unit', 'package', 'confirmer', 'rentalSession']);
        });
    }

    public function cancel(RentalRequest $rentalRequest): RentalRequest
    {
        return DB::transaction(function () use ($rentalRequest) {
            $lockedRequest = RentalRequest::query()->lockForUpdate()->with('rentalSession')->findOrFail($rentalRequest->id);

            if (! in_array($lockedRequest->status, [RentalRequestStatus::PENDING, RentalRequestStatus::CONFIRMED], true)) {
                throw new InvalidArgumentException('Permintaan sewa yang sudah selesai atau dibatalkan tidak bisa dibatalkan.');
            }

            if ($lockedRequest->hasRunningRentalSession()) {
                throw new InvalidArgumentException('Sesi rental sedang berjalan. Selesaikan sesi terlebih dahulu sebelum membatalkan permintaan.');
            }

            $lockedRequest->forceFill(['status' => RentalRequestStatus::CANCELLED])->save();
            $this->notifyCustomer($lockedRequest);

            return $lockedRequest->fresh('unit');
        });
    }

    public function complete(RentalRequest $rentalRequest, array $payload = []): RentalRequest
    {
        return DB::transaction(function () use ($rentalRequest, $payload) {
            $lockedRequest = RentalRequest::query()->lockForUpdate()->with('rentalSession')->findOrFail($rentalRequest->id);

            if (! $lockedRequest->isConfirmed()) {
                throw new InvalidArgumentException('Hanya permintaan sewa berstatus CONFIRMED yang bisa diselesaikan.');
            }

            $session = $lockedRequest->rentalSession;

            if ($session?->isRunning()) {
                $paymentMethod = PaymentMethod::tryFrom((string) ($payload['payment_method'] ?? ''));

                if ($paymentMethod === null) {
                    throw new InvalidArgumentException('Pilih metode pembayaran yang valid untuk menyelesaikan sesi rental.');
                }

                $this->rental->complete(
                    $session,
                    $paymentMethod,
                    $payload['notes'] ?? null,
                );
            }

            $lockedRequest->forceFill(['status' => RentalRequestStatus::COMPLETED])->save();
            $this->notifyCustomer($lockedRequest);

            return $lockedRequest->fresh(['unit', 'rentalSession']);
        });
    }

    private function ensureUnitAvailable(Unit $unit, Carbon $startTime, Carbon $endTime, ?RentalRequest $ignore = null): void
    {
        $conflicts = $this->detectConflicts($unit, $startTime, $endTime, $ignore);

        if ($conflicts->isNotEmpty()) {
            throw AvailabilityConflict::forUnit($unit, $conflicts);
        }
    }

    private function detectConflicts(Unit $unit, Carbon $startTime, Carbon $endTime, ?RentalRequest $ignore): Collection
    {
        $conflicts = collect();

        $bookingQuery = $unit->bookings()
            ->holdingSlot()
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime);

        if ($bookingQuery->exists()) {
            $conflicts->push('Terdapat booking yang sedang menahan slot dan bentrok dengan jadwal ini.');
        }

        $unit->loadMissing('runningSession');
        if ($unit->runningSession) {
            $session = $unit->runningSession;
            $sessionEnd = $session->estimatedEndTime() ?? now()->addMinutes(5);
            if ($startTime->lt($sessionEnd) && $endTime->gt($session->start_time)) {
                $conflicts->push('Unit sedang digunakan dalam sesi rental yang berjalan.');
            }
        }

        $rrQuery = $unit->rentalRequests()
            ->whereIn('status', [RentalRequestStatus::PENDING, RentalRequestStatus::CONFIRMED])
            ->where('end_time', '>', now())
            ->where('start_time', '<', $endTime)
            ->where('end_time', '>', $startTime);

        if ($ignore) {
            $rrQuery->where('id', '!=', $ignore->id);
        }

        if ($rrQuery->exists()) {
            $conflicts->push('Terdapat permintaan sewa lain (PENDING/CONFIRMED) yang bentrok dengan jadwal ini.');
        }

        return $conflicts;
    }

    /**
     * Promosikan jadwal aktif yang sudah dikonfirmasi menjadi sesi rental.
     *
     * @return int jumlah permintaan yang berhasil dipromosikan
     */
    public function promoteDueRequests(): int
    {
        $requestIds = RentalRequest::query()
            ->where('status', RentalRequestStatus::CONFIRMED)
            ->whereNull('rental_session_id')
            ->where('start_time', '<=', now())
            ->where('end_time', '>', now())
            ->orderBy('start_time')
            ->pluck('id');

        $promoted = 0;

        foreach ($requestIds as $requestId) {
            $session = DB::transaction(function () use ($requestId) {
                $rentalRequest = RentalRequest::query()
                    ->lockForUpdate()
                    ->with(['unit', 'package'])
                    ->find($requestId);

                if ($rentalRequest === null || ! $rentalRequest->isConfirmed() || $rentalRequest->rental_session_id !== null) {
                    return null;
                }

                $unit = Unit::query()->lockForUpdate()->findOrFail($rentalRequest->unit_id);

                return $this->promoteToSession($rentalRequest, null, false, $unit);
            });

            if ($session !== null) {
                $promoted++;
            }
        }

        return $promoted;
    }

    private function promoteToSession(
        RentalRequest $rentalRequest,
        ?User $confirmer,
        bool $requireShift,
        ?Unit $lockedUnit = null,
    ): ?RentalSession {
        $now = now();

        if ($rentalRequest->start_time->gt($now) || $rentalRequest->end_time->lte($now)) {
            return null;
        }

        $unit = $lockedUnit ?? $rentalRequest->unit;

        if ($unit->status !== UnitStatus::READY || $unit->runningSession()->exists()) {
            if ($requireShift) {
                throw new RuntimeException('Unit tidak dalam status Ready untuk memulai sesi rental.');
            }

            Log::warning('Permintaan sewa yang sudah jatuh tempo belum bisa dimulai karena unit tidak Ready.', [
                'rental_request_id' => $rentalRequest->id,
                'rental_request_code' => $rentalRequest->rentalRequestCode(),
                'unit_id' => $unit->id,
                'unit_status' => $unit->status->value,
            ]);

            return null;
        }

        $cashier = $this->resolveOpenShiftOwner($confirmer);

        if ($cashier === null) {
            $message = 'Permintaan sewa terkonfirmasi tidak bisa dimulai karena tidak ada shift kasir aktif.';

            if ($requireShift) {
                throw new RuntimeException($message);
            }

            Log::warning($message, [
                'rental_request_id' => $rentalRequest->id,
                'rental_request_code' => $rentalRequest->rentalRequestCode(),
            ]);

            return null;
        }

        $session = $this->rental->start(
            unit: $unit,
            cashier: $cashier,
            package: $rentalRequest->package,
            openPlayMinutes: $rentalRequest->duration_minutes,
            isFreePlay: false,
            plannedMinutesOverride: $rentalRequest->duration_minutes,
            rentalFeeOverride: (float) $rentalRequest->total_price,
            packageNameOverride: $rentalRequest->package_name,
        );

        $rentalRequest->forceFill(['rental_session_id' => $session->id])->save();

        return $session;
    }

    private function resolveOpenShiftOwner(?User $preferred = null): ?User
    {
        if ($preferred !== null && $preferred->isCashier() && $preferred->activeShift() !== null) {
            return $preferred;
        }

        return Shift::query()
            ->where('status', ShiftStatus::OPEN)
            ->latest('start_time')
            ->with('user')
            ->first()
            ?->user;
    }

    private function notifyCustomer(RentalRequest $rentalRequest): void
    {
        $customer = $rentalRequest->user;

        if ($customer !== null) {
            $customer->notify(new RentalRequestStatusChanged($rentalRequest->load('unit')));
        }
    }

    private function generateCode(): string
    {
        do {
            $code = 'RR-'.Str::upper(Str::padLeft((string) random_int(1, 9999), 4, '0'));
        } while (RentalRequest::where('rental_request_code', $code)->exists());

        return $code;
    }
}
