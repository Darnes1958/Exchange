<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use MigratesCompanyDatabases;

    public function up(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('cities')) {
                Schema::connection($connection)->create('cities', function (Blueprint $table): void {
                    $table->id();
                    $table->string('name')->unique();
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('transfer_offices')) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('transfer_offices', 'city_id')) {
                Schema::connection($connection)->table('transfer_offices', function (Blueprint $table): void {
                    $table->foreignId('city_id')->nullable()->constrained('cities');
                });
            } elseif (! $this->cityForeignKeyExists($connection)) {
                Schema::connection($connection)->table('transfer_offices', function (Blueprint $table): void {
                    $table->foreign('city_id')->references('id')->on('cities');
                });
            }

            if (! Schema::connection($connection)->hasColumn('transfer_offices', 'city')) {
                return;
            }

            $now = now();
            $cityIds = [];
            $offices = DB::connection($connection)->table('transfer_offices')->select('id', 'city')->get();

            foreach ($offices as $office) {
                $name = trim((string) $office->city);

                if ($name === '') {
                    continue;
                }

                if (! array_key_exists($name, $cityIds)) {
                    $existing = DB::connection($connection)->table('cities')->where('name', $name)->value('id');
                    $cityIds[$name] = $existing ?: DB::connection($connection)->table('cities')->insertGetId([
                        'name' => $name,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                DB::connection($connection)->table('transfer_offices')
                    ->where('id', $office->id)
                    ->update(['city_id' => $cityIds[$name]]);
            }

            Schema::connection($connection)->table('transfer_offices', function (Blueprint $table): void {
                $table->dropColumn('city');
            });
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (! Schema::connection($connection)->hasTable('transfer_offices')) {
                Schema::connection($connection)->dropIfExists('cities');

                return;
            }

            if (! Schema::connection($connection)->hasColumn('transfer_offices', 'city')) {
                Schema::connection($connection)->table('transfer_offices', function (Blueprint $table): void {
                    $table->string('city')->nullable();
                });
            }

            if (Schema::connection($connection)->hasColumn('transfer_offices', 'city_id')
                && Schema::connection($connection)->hasTable('cities')) {
                $offices = DB::connection($connection)->table('transfer_offices')->select('id', 'city_id')->get();

                foreach ($offices as $office) {
                    if (blank($office->city_id)) {
                        continue;
                    }

                    $name = DB::connection($connection)->table('cities')->where('id', $office->city_id)->value('name');

                    DB::connection($connection)->table('transfer_offices')
                        ->where('id', $office->id)
                        ->update(['city' => $name]);
                }

                Schema::connection($connection)->table('transfer_offices', function (Blueprint $table): void {
                    $table->dropConstrainedForeignId('city_id');
                });
            }

            Schema::connection($connection)->dropIfExists('cities');
        });
    }

    private function cityForeignKeyExists(string $connection): bool
    {
        $keys = Schema::connection($connection)->getForeignKeys('transfer_offices');

        foreach ($keys as $key) {
            if (in_array('city_id', $key['columns'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
};
