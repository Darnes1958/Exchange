<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DefaultCountries
{
    /**
     * @return list<array{code: string, name: string, sort_order: int}>
     */
    public static function rows(): array
    {
        return [
            ['code' => 'EG', 'name' => 'مصر', 'sort_order' => 1],
            ['code' => 'TN', 'name' => 'تونس', 'sort_order' => 2],
            ['code' => 'TR', 'name' => 'تركيا', 'sort_order' => 3],
            ['code' => 'AE', 'name' => 'الإمارات (دبي)', 'sort_order' => 4],
        ];
    }

    public static function insertMissing(string $connection): void
    {
        $hasSort = Schema::connection($connection)->hasColumn('countries', 'sort_order');
        $now = now();

        foreach (self::rows() as $country) {
            $exists = DB::connection($connection)
                ->table('countries')
                ->where('code', $country['code'])
                ->exists();

            if ($exists) {
                if ($hasSort) {
                    DB::connection($connection)->table('countries')
                        ->where('code', $country['code'])
                        ->update([
                            'sort_order' => $country['sort_order'],
                            'updated_at' => $now,
                        ]);
                }

                continue;
            }

            $row = [
                'code' => $country['code'],
                'name' => $country['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($hasSort) {
                $row['sort_order'] = $country['sort_order'];
            }

            DB::connection($connection)->table('countries')->insert($row);
        }
    }
}
