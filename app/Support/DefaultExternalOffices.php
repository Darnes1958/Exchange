<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DefaultExternalOffices
{
    public static function insertMissing(string $connection): void
    {
        if (! Schema::connection($connection)->hasTable('countries')
            || ! Schema::connection($connection)->hasTable('external_offices')) {
            return;
        }

        DefaultCountries::insertMissing($connection);
        $now = now();

        foreach (DefaultCountries::rows() as $country) {
            $countryId = DB::connection($connection)
                ->table('countries')
                ->where('code', $country['code'])
                ->value('id');

            $existing = DB::connection($connection)
                ->table('external_offices')
                ->where('name', $country['name'])
                ->first();

            if ($existing !== null) {
                DB::connection($connection)->table('external_offices')
                    ->where('id', $existing->id)
                    ->update([
                        'country_id' => $countryId,
                        'is_active' => true,
                        'updated_at' => $now,
                    ]);

                continue;
            }

            DB::connection($connection)->table('external_offices')->insert([
                'name' => $country['name'],
                'country_id' => $countryId,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
}
