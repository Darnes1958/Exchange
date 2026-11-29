<?php

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use App\Support\DefaultCountries;
use App\Support\DefaultExternalAccounts;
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
            if (Schema::connection($connection)->hasTable('countries')) {
                DefaultCountries::insertMissing($connection);
            }

            if (! Schema::connection($connection)->hasTable('external_accounts')) {
                Schema::connection($connection)->create('external_accounts', function (Blueprint $table) {
                    $table->id();
                    $table->string('name');
                    $table->foreignId('country_id')->nullable()->constrained('countries');
                    $table->unsignedSmallInteger('sort_order')->default(100);
                    $table->boolean('is_active')->default(true);
                    $table->text('notes')->nullable();
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('external_account_balances')) {
                Schema::connection($connection)->create('external_account_balances', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('external_account_id')->constrained('external_accounts')->cascadeOnDelete();
                    $table->foreignId('currency_id')->constrained('currencies');
                    $table->decimal('opening_balance', 18, 3)->default(0);
                    $table->decimal('current_balance', 18, 3)->default(0);
                    $table->timestamps();
                    $table->unique(['external_account_id', 'currency_id']);
                });
            }

            $map = $this->moveForeignAccounts($connection);

            if (Schema::connection($connection)->hasTable('external_bank_movements')
                && ! Schema::connection($connection)->hasColumn('external_bank_movements', 'external_account_id')) {
                Schema::connection($connection)->table('external_bank_movements', function (Blueprint $table) {
                    $table->foreignId('external_account_id')->nullable()->constrained('external_accounts');
                });
            }

            if ($map !== []
                && Schema::connection($connection)->hasColumn('external_bank_movements', 'bank_account_id')
                && Schema::connection($connection)->hasColumn('external_bank_movements', 'external_account_id')) {
                foreach ($map as $bankId => $accountId) {
                    DB::connection($connection)->table('external_bank_movements')
                        ->where('bank_account_id', $bankId)
                        ->update(['external_account_id' => $accountId]);
                }
            }

            if (Schema::connection($connection)->hasColumn('external_bank_movements', 'bank_account_id')
                && Schema::connection($connection)->hasColumn('external_bank_movements', 'external_account_id')) {
                Schema::connection($connection)->table('external_bank_movements', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('bank_account_id');
                });
            }

            if (Schema::connection($connection)->hasTable('bank_accounts')
                && ! Schema::connection($connection)->hasColumn('external_bank_movements', 'bank_account_id')) {
                $foreignIds = DB::connection($connection)->table('bank_accounts')->where('type', 'foreign')->pluck('id');

                if ($foreignIds->isNotEmpty()) {
                    DB::connection($connection)->table('bank_accounts')->whereIn('id', $foreignIds)->delete();
                }
            }

            DefaultExternalAccounts::insertMissing($connection);
        });
    }

    /**
     * @return array<int, int>
     */
    private function moveForeignAccounts(string $connection): array
    {
        if (! Schema::connection($connection)->hasTable('bank_accounts')) {
            return [];
        }

        $map = [];
        $accounts = DB::connection($connection)->table('bank_accounts')->where('type', 'foreign')->get();

        foreach ($accounts as $account) {
            $newId = DB::connection($connection)->table('external_accounts')->insertGetId([
                'name' => $account->bank_name,
                'country_id' => null,
                'sort_order' => 100,
                'is_active' => (bool) $account->is_active,
                'notes' => $account->notes,
                'created_at' => $account->created_at ?? now(),
                'updated_at' => $account->updated_at ?? now(),
            ]);
            $map[(int) $account->id] = (int) $newId;

            $balances = DB::connection($connection)->table('bank_account_balances')
                ->where('bank_account_id', $account->id)
                ->get();

            foreach ($balances as $balance) {
                DB::connection($connection)->table('external_account_balances')->insert([
                    'external_account_id' => $newId,
                    'currency_id' => $balance->currency_id,
                    'opening_balance' => $balance->opening_balance,
                    'current_balance' => $balance->current_balance,
                    'created_at' => $balance->created_at ?? now(),
                    'updated_at' => $balance->updated_at ?? now(),
                ]);
            }
        }

        return $map;
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            Schema::connection($connection)->dropIfExists('external_account_balances');
            Schema::connection($connection)->dropIfExists('external_accounts');
        });
    }
};
