<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Offline\LicenceSigner;
use Illuminate\Console\Command;

/** Makes the key pair for offline app licences. Run once; keep the secret key only in the server .env. */
class OfflineKeygen extends Command
{
    protected $signature = 'offline:keygen';

    protected $description = 'Make a new Ed25519 key pair for offline app licences';

    public function handle(): int
    {
        if (config('offline.secret_key')) {
            $this->warn('A key is already set. A new pair makes every offline app built with the old public key stop accepting new licences.');
            if (! $this->confirm('Make a new pair anyway?')) {
                return self::SUCCESS;
            }
        }
        $pair = LicenceSigner::newKeyPair();
        $this->line('Put this in the server .env only (never commit it):');
        $this->line('OFFLINE_LICENCE_SECRET_KEY='.$pair['secret']);
        $this->line('');
        $this->line('Public key (goes in the offline app build and OFFLINE_LICENCE_PUBLIC_KEY):');
        $this->line('OFFLINE_LICENCE_PUBLIC_KEY='.$pair['public']);

        return self::SUCCESS;
    }
}
