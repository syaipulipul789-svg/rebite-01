<?php

namespace App\Notifications;

use App\Enums\RentalRequestStatus;
use App\Models\RentalRequest;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Notifikasi untuk pelanggan setiap kali status permintaan sewanya berubah:
 * diterima, dibatalkan, atau selesai.
 */
class RentalRequestStatusChanged extends Notification
{
    public function __construct(private readonly RentalRequest $rentalRequest) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(User $notifiable): array
    {
        $request = $this->rentalRequest;
        $unitName = $request->unit?->name ?? 'unit';
        $unitCode = $request->unit?->code ?? '-';
        [$title, $message] = $this->content($request, $unitName, $unitCode);

        return [
            'title' => $title,
            'message' => $message,
            'url' => route('customer.dashboard').'#rentals',
            'rental_code' => $request->rentalRequestCode(),
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function content(RentalRequest $request, string $unitName, string $unitCode): array
    {
        return match ($request->status) {
            RentalRequestStatus::CONFIRMED => [
                'Permintaan Anda diterima',
                sprintf(
                    'Permintaan sewa %s untuk %s (%s) telah diterima kasir. Silakan datang sesuai jadwal.',
                    $request->rentalRequestCode(),
                    $unitName,
                    $unitCode,
                ),
            ],
            RentalRequestStatus::CANCELLED => [
                'Permintaan Anda dibatalkan',
                sprintf(
                    'Permintaan sewa %s untuk %s (%s) dibatalkan. Silakan ajukan jadwal lain lewat tombol Ajukan Sewa.',
                    $request->rentalRequestCode(),
                    $unitName,
                    $unitCode,
                ),
            ],
            RentalRequestStatus::COMPLETED => [
                'Permintaan Anda selesai',
                sprintf(
                    'Permintaan sewa %s untuk %s (%s) telah selesai. Terima kasih sudah bermain di %s.',
                    $request->rentalRequestCode(),
                    $unitName,
                    $unitCode,
                    config('app.name'),
                ),
            ],
            default => [
                'Status permintaan sewa diperbarui',
                sprintf('Permintaan sewa %s kini berstatus %s.', $request->rentalRequestCode(), $request->status->label()),
            ],
        };
    }
}
