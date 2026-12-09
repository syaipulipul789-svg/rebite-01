<?php

namespace App\Notifications;

use App\Models\RentalRequest;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Notifikasi untuk staff (owner & kasir) saat pelanggan mengajukan sewa baru.
 *
 * Disimpan di channel database agar tetap ada di lonceng notifikasi walau
 * staff sedang tidak membuka halaman Permintaan Sewa.
 */
class NewRentalRequestReceived extends Notification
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

        return [
            'title' => 'Permintaan sewa baru',
            'message' => sprintf(
                '%s mengajukan sewa %s (%s), jadwal %s → %s. Kode %s.',
                $request->customer_name,
                $unitName,
                $unitCode,
                $request->start_time->format('d M Y H:i'),
                $request->end_time->format('d M Y H:i'),
                $request->rentalRequestCode(),
            ),
            'url' => route('pos.rental-requests.index').'#rental-request-'.$request->id,
            'rental_code' => $request->rentalRequestCode(),
        ];
    }
}
