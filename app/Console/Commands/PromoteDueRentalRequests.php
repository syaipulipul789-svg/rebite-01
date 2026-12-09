<?php

namespace App\Console\Commands;

use App\Services\RentalRequestService;
use Illuminate\Console\Command;

class PromoteDueRentalRequests extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'rentals:promote';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Ubah permintaan sewa terkonfirmasi yang jamnya tiba menjadi sesi rental berjalan';

    /**
     * Execute the console command.
     */
    public function handle(RentalRequestService $rentals): int
    {
        $promoted = $rentals->promoteDueRequests();

        $this->info(sprintf('%d permintaan sewa dipromosikan menjadi sesi rental.', $promoted));

        return self::SUCCESS;
    }
}
