<?php

namespace App\Console\Commands;

use App\Services\Order\OrderStateMachine;
use Illuminate\Console\Command;

/**
 * Safety net: paid orders from earlier days that nobody marked as delivered
 * are closed, so the boards and dashboard start each day empty.
 */
class CloseUndeliveredOrdersCommand extends Command
{
    protected $signature = 'orders:close-undelivered';

    protected $description = 'Tandai selesai pesanan lunas dari hari sebelumnya yang lupa ditandai diantar';

    public function handle(OrderStateMachine $stateMachine): int
    {
        $count = $stateMachine->closeUndelivered(today());

        $this->info($count === 0 ? 'Tidak ada pesanan yang lupa ditandai diantar.' : "{$count} pesanan dari hari sebelumnya ditandai selesai.");

        return self::SUCCESS;
    }
}
