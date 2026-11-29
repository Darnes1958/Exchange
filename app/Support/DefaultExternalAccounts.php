<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DefaultExternalAccounts
{
    /**
     * @return list<array{code: string, name: string, sort_order: int}>
     */
    public static function rows(): array
    {
        return [
            ['code' => 'TR', 'name' => 'تركيا', 'sort_order' => 1],
            ['code' => 'AE', 'name' => 'الإمارات (دبي)', 'sort_order' => 2],
            ['code' => 'EG', 'name' => 'مصر', 'sort_order' => 3],
        ];
    }

    public static function insertMissing(string $connection): void
    {
        if (! Schema::connection($connection)->hasTable('countries')
            || ! Schema::connection($connection)->hasTable('external_accounts')) {
            return;
        }

        DefaultCountries::insertMissing($connection);
        $now = now();

        foreach (self::rows() as $account) {
            $countryId = DB::connection($connection)
                ->table('countries')
                ->where('code', $account['code'])
                ->value('id');

            $existing = DB::connection($connection)
                ->table('external_accounts')
                ->where('name', $account['name'])
                ->first();

            if ($existing !== null) {
                DB::connection($connection)->table('external_accounts')
                    ->where('id', $existing->id)
                    ->update([
                        'country_id' => $existing->country_id ?: $countryId,
                        'sort_order' => $account['sort_order'],
                        'updated_at' => $now,
                    ]);

                continue;
            }

            DB::connection($connection)->table('external_accounts')->insert([
                'name' => $account['name'],
                'country_id' => $countryId,
                'sort_order' => $account['sort_order'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
