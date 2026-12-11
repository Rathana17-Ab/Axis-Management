<?php

namespace App\Console\Commands;

use App\Services\TelegramLinker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('telegram:link')]
#[Description('Link Telegram chats of people who sent /start CODE to the bot')]
class SyncTelegramLinks extends Command
{
    public function handle(TelegramLinker $linker): int
    {
        $this->info('Linked '.$linker->syncPending().' chat(s).');

        return self::SUCCESS;
    }
}
