<?php

namespace App\Models;

use App\Enums\BookingStatus;
use App\Enums\RentalRequestStatus;
use App\Enums\UnitStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Unit extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'type',
        'hourly_rate',
        'status',
        'location',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => UnitStatus::class,
            'hourly_rate' => 'decimal:2',
        ];
    }

    public function rentalSessions(): HasMany
    {
        return $this->hasMany(RentalSession::class);
    }

    public function runningSession(): HasOne
    {
        return $this->hasOne(RentalSession::class)
            ->where('status', 'RUNNING')
            ->latest('start_time');
    }

    /**
     * Booking reservasi yang menempel ke unit (kolom `console_id`).
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'console_id');
    }

    /**
     * Booking yang sudah dikonfirmasi dan masih mengunci slot unit ini,
     * diurutkan berdasarkan jam mulai. Dipakai untuk tahu apakah unit sedang
     * "dipesan" dan kapan slot berikutnya bebas.
     */
    public function confirmedBookings(): HasMany
    {
        return $this->bookings()
            ->where('status', BookingStatus::CONFIRMED)
            ->orderBy('start_time');
    }

    public function rentalRequests(): HasMany
    {
        return $this->hasMany(RentalRequest::class);
    }

    /**
     * Permintaan sewa yang sudah disetujui kasir dan mengunci slot unit ini,
     * diurutkan berdasarkan jam mulai. Dipakai untuk menampilkan unit sebagai
     * "Dipesan / Terisi" kepada pelanggan lain.
     */
    public function confirmedRentalRequests(): HasMany
    {
        return $this->rentalRequests()
            ->where('status', RentalRequestStatus::CONFIRMED)
            ->where('end_time', '>', now())
            ->orderBy('start_time');
    }

    /**
     * Unit sedang memegang reservasi (booking online atau permintaan sewa)
     * untuk suatu slot waktu, sehingga pelanggan lain melihatnya terisi.
     */
    public function hasConfirmedReservation(): bool
    {
        $this->loadMissing(['confirmedBookings', 'confirmedRentalRequests']);

        return $this->confirmedBookings->isNotEmpty() || $this->confirmedRentalRequests->isNotEmpty();
    }

    /**
     * Reservasi terdekat dari booking maupun permintaan sewa terkonfirmasi.
     */
    public function nextReservation(): Booking|RentalRequest|null
    {
        $this->loadMissing(['confirmedBookings', 'confirmedRentalRequests']);

        return $this->confirmedBookings
            ->concat($this->confirmedRentalRequests)
            ->sortBy(fn (Booking|RentalRequest $reservation) => $reservation->start_time)
            ->first();
    }

    public function scopeReady(Builder $query): Builder
    {
        return $query->where('status', UnitStatus::READY);
    }

    public function scopeMonitorable(Builder $query): Builder
    {
        return $query->orderBy('type')->orderBy('code');
    }

    public function isFree(): bool
    {
        return $this->hourly_rate <= 0;
    }
}
