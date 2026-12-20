<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Copies the Aristo Billing platform admins (name, email and password hash) so they sign in to
 * /resturant/admin with the same email and password. Safe to run again: existing admins are updated.
 * Needs the BILLING_DB_* settings in .env. Passwords are never shown or changed.
 */
class ImportBillingAdmins extends Command
{
    protected $signature = 'restaurant:import-admins';

    protected $description = 'Copy the Aristo Billing platform admins into the restaurant admin panel';

    public function handle(): int
    {
        try {
            $admins = DB::connection('billing')->table('users')
                ->where('is_platform_admin', true)->get(['name', 'email', 'mobile', 'password']);
        } catch (Throwable $e) {
            $this->error('Could not read the billing database: '.$e->getMessage());

            return self::FAILURE;
        }
        $n = 0;
        foreach ($admins as $a) {
            $u = User::query()->firstOrNew(['email' => $a->email]);
            if ($u->exists && ! $u->is_platform_admin) {
                $this->warn('Skipped '.$a->email.': already a restaurant staff login.');

                continue;
            }
            $u->forceFill([
                'name' => $a->name,
                'mobile' => $a->mobile ?? null,
                'password' => $a->password, // already a bcrypt hash
                'is_platform_admin' => true,
                'is_active' => true,
                'email_verified_at' => now(),
            ]);
            // Store the hash as is (skip the "hashed" cast).
            $u->setRawAttributes([...$u->getAttributes(), 'password' => $a->password]);
            $u->save();
            $n++;
        }
        $this->info($n.' admin(s) imported.');

        return self::SUCCESS;
    }
}
