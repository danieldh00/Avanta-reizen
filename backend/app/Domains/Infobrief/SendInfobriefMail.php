<?php

namespace App\Domains\Infobrief;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The mail of one infobrief to one recipient. Never retried by the queue (`tries` 1): a mail that may have left must
 * not go again; a failed one is put back by the retry action of the office. The work is in InfobriefSender::sendOne.
 */
class SendInfobriefMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly string $infobriefId, public readonly string $recipientId) {}

    public function handle(InfobriefSender $sender): void
    {
        $sender->sendOne($this->infobriefId, $this->recipientId);
    }
}
