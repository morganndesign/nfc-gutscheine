<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Loyalty\LoyaltyMessageService;
use Illuminate\Console\Command;

final class SendLoyaltyBirthdayGreetings extends Command
{
    protected $signature = 'loyalty:birthday-greetings';

    protected $description = 'Put the program\'s birthday greeting on the Wallet pass of every member whose birthday is today (once a year).';

    public function handle(LoyaltyMessageService $messages): int
    {
        $count = $messages->sendBirthdayGreetings();
        $this->info("Sent {$count} birthday greeting(s).");

        return self::SUCCESS;
    }
}
