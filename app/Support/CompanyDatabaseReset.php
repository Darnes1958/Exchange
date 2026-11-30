<?php

namespace App\Support;

use App\Database\Migrations\Concerns\MigratesCompanyDatabases;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class CompanyDatabaseReset
{
    /**
     * @var list<array{code: string, name: string, symbol: string, decimal_places: int}>
     */
    private array $currencies = [
        ['code' => 'LYD', 'name' => 'دينار ليبي', 'symbol' => 'د.ل', 'decimal_places' => 3],
        ['code' => 'USD', 'name' => 'دولار أمريكي', 'symbol' => '$', 'decimal_places' => 2],
        ['code' => 'EUR', 'name' => 'يورو', 'symbol' => '€', 'decimal_places' => 2],
        ['code' => 'GBP', 'name' => 'جنيه إسترليني', 'symbol' => '£', 'decimal_places' => 2],
        ['code' => 'TND', 'name' => 'دينار تونسي', 'symbol' => 'د.ت', 'decimal_places' => 3],
        ['code' => 'EGP', 'name' => 'جنيه مصري', 'symbol' => 'ج.م', 'decimal_places' => 2],
        ['code' => 'TRY', 'name' => 'ليرة تركية', 'symbol' => '₺', 'decimal_places' => 2],
    ];

    /**
     * @return array{
     *     connection: string,
     *     branch_id: int,
     *     cashiers: list<string>,
     *     currencies: int,
     *     countries: int,
     *     external_accounts: int,
     *     external_offices: int
     * }
     */
    public function reset(string $connection): array
    {
        $connection = $this->resolve($connection);
        $this->ensureDatabaseExists($connection);
        $this->installSchemaIfMissing($connection);
        $this->wipe($connection);

        return $this->seed($connection);
    }

    public function resolve(string $name): string
    {
        $name = trim($name);

        if ($name === '') {
            throw new RuntimeException('حدد اسم اتصال قاعدة الشركة.');
        }

        if (config("database.connections.{$name}") === null) {
            $matches = [];

            foreach (config('database.connections', []) as $connection => $config) {
                if (($config['database'] ?? null) === $name) {
                    $matches[] = $connection;
                }
            }

            if (count($matches) !== 1) {
                throw new RuntimeException("اتصال قاعدة البيانات «{$name}» غير موجود في الإعدادات.");
            }

            $name = $matches[0];
        }

        $central = (string) config('exchange.central_connection');

        if ($name === $central) {
            throw new RuntimeException('لا يمكن تصفير قاعدة البيانات المركزية التي تحوي المستخدمين.');
        }

        $driver = config("database.connections.{$name}.driver");
        $database = config("database.connections.{$name}.database");
        $centralDatabase = config("database.connections.{$central}.database");

        if ($driver === 'sqlsrv' && $database !== null && $database === $centralDatabase) {
            throw new RuntimeException('لا يمكن تصفير قاعدة البيانات المركزية التي تحوي المستخدمين.');
        }

        return $name;
    }

    private function ensureDatabaseExists(string $connection): void
    {
        try {
            DB::connection($connection)->getPdo();

            return;
        } catch (Throwable $exception) {
            if (config("database.connections.{$connection}.driver") !== 'sqlsrv' || ! $this->databaseIsMissing($exception)) {
                throw $exception;
            }
        }

        $database = (string) config("database.connections.{$connection}.database");

        if (! preg_match('/^[A-Za-z0-9_]+$/', $database)) {
            throw new RuntimeException('اسم قاعدة البيانات غير صالح.');
        }

        $master = config("database.connections.{$connection}");
        $master['database'] = 'master';
        config(['database.connections.exchange_master_setup' => $master]);
        DB::purge('exchange_master_setup');
        DB::connection('exchange_master_setup')->statement(
            "IF DB_ID(N'{$database}') IS NULL CREATE DATABASE [{$database}]",
        );
        DB::purge($connection);
        DB::connection($connection)->getPdo();
    }

    private function databaseIsMissing(Throwable $exception): bool
    {
        $message = $exception->getMessage();

        return str_contains($message, 'Cannot open database')
            || str_contains($message, '4060')
            || str_contains($message, 'does not exist');
    }

    private function installSchemaIfMissing(string $connection): void
    {
        if ($this->schemaReady($connection)) {
            return;
        }

        if (app()->runningUnitTests()) {
            throw new RuntimeException('جداول قاعدة الشركة غير مكتملة.');
        }

        $original = config('exchange.company_connections');
        config(['exchange.company_connections' => [$connection]]);

        try {
            $files = glob(database_path('migrations/*.php')) ?: [];
            sort($files, SORT_STRING);

            foreach ($files as $file) {
                $migration = require $file;

                if (! is_object($migration)) {
                    continue;
                }

                $traits = class_uses_recursive($migration);

                if (! in_array(MigratesCompanyDatabases::class, $traits, true)) {
                    continue;
                }

                $migration->up();
            }
        } finally {
            config(['exchange.company_connections' => $original]);
        }

        if (! $this->schemaReady($connection)) {
            throw new RuntimeException('تعذر تجهيز جداول قاعدة الشركة.');
        }
    }

    private function schemaReady(string $connection): bool
    {
        foreach ([
            'company_settings',
            'branches',
            'currencies',
            'main_vaults',
            'main_vault_balances',
            'cashier_vaults',
            'cashier_vault_balances',
            'customers',
            'visa_suppliers',
            'countries',
            'external_accounts',
            'external_offices',
        ] as $table) {
            if (! Schema::connection($connection)->hasTable($table)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function baseTables(string $connection): array
    {
        $driver = DB::connection($connection)->getDriverName();

        if ($driver === 'sqlsrv') {
            $rows = DB::connection($connection)->select(
                "SELECT TABLE_NAME AS name FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_TYPE = 'BASE TABLE' AND TABLE_SCHEMA = 'dbo'",
            );
        } else {
            $rows = DB::connection($connection)->select(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'",
            );
        }

        $tables = [];

        foreach ($rows as $row) {
            $values = (array) $row;
            $name = $values['name'] ?? $values['NAME'] ?? null;

            if (is_string($name) && $name !== '' && $name !== 'migrations' && ! str_starts_with($name, 'sys')) {
                $tables[] = $name;
            }
        }

        return $tables;
    }

    private function wipe(string $connection): void
    {
        $schema = Schema::connection($connection);
        $schema->disableForeignKeyConstraints();

        try {
            $pending = $this->baseTables($connection);
            $lastError = null;

            for ($attempt = 0; $attempt < 8 && $pending !== []; $attempt++) {
                $failed = [];

                foreach ($pending as $table) {
                    try {
                        DB::connection($connection)->table($table)->delete();
                    } catch (Throwable $exception) {
                        $failed[] = $table;
                        $lastError = $exception;
                    }
                }

                if ($failed === []) {
                    $pending = [];

                    break;
                }

                if ($failed === $pending) {
                    $this->failWipe($pending, $lastError);
                }

                $pending = $failed;
            }

            if ($pending !== []) {
                $this->failWipe($pending, $lastError);
            }

            $this->reseedIdentities($connection);
        } finally {
            $schema->enableForeignKeyConstraints();
        }
    }

    /**
     * @param  list<string>  $tables
     */
    private function failWipe(array $tables, ?Throwable $exception): never
    {
        $detail = $exception instanceof Throwable ? $exception->getMessage() : '';

        throw new RuntimeException('تعذر مسح الجداول: '.implode('، ', $tables).'. '.$detail, 0, $exception);
    }

    private function reseedIdentities(string $connection): void
    {
        $driver = DB::connection($connection)->getDriverName();

        if ($driver === 'sqlite') {
            try {
                DB::connection($connection)->statement('DELETE FROM sqlite_sequence');
            } catch (Throwable) {
            }

            return;
        }

        if ($driver !== 'sqlsrv') {
            return;
        }

        foreach ($this->baseTables($connection) as $table) {
            if (! preg_match('/^[A-Za-z0-9_]+$/', $table)) {
                continue;
            }

            try {
                DB::connection($connection)->statement("DBCC CHECKIDENT ([{$table}], RESEED, 0)");
            } catch (Throwable) {
            }
        }
    }

    /**
     * @return array{
     *     connection: string,
     *     branch_id: int,
     *     cashiers: list<string>,
     *     currencies: int,
     *     countries: int,
     *     external_accounts: int,
     *     external_offices: int
     * }
     */
    private function seed(string $connection): array
    {
        if (! $this->schemaReady($connection)) {
            throw new RuntimeException('جداول قاعدة الشركة غير مكتملة.');
        }

        $now = now();
        $db = DB::connection($connection);

        $settings = [
            'branch_mode' => 'single',
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (Schema::connection($connection)->hasColumn('company_settings', 'opening_phase')) {
            $settings['opening_phase'] = true;
        }

        $db->table('company_settings')->insert($settings);

        $branchId = $db->table('branches')->insertGetId([
            'name' => 'الفرع الرئيسي',
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assignBranches($connection, $branchId);

        $currencyIds = [];

        foreach ($this->currencies as $currency) {
            $row = [
                'code' => $currency['code'],
                'name' => $currency['name'],
                'symbol' => $currency['symbol'],
                'decimal_places' => $currency['decimal_places'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            foreach (['buy_cash_rate', 'buy_check_rate', 'sell_cash_rate', 'sell_check_rate'] as $rate) {
                if (Schema::connection($connection)->hasColumn('currencies', $rate)) {
                    $row[$rate] = $currency['code'] === 'LYD' ? '1.000000' : null;
                }
            }

            $currencyIds[$currency['code']] = $db->table('currencies')->insertGetId($row);
        }

        $vault = [
            'name' => 'الخزينة الرئيسية',
            'is_active' => true,
            'notes' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        if (Schema::connection($connection)->hasColumn('main_vaults', 'branch_id')) {
            $vault['branch_id'] = $branchId;
        }

        $mainVaultId = $db->table('main_vaults')->insertGetId($vault);
        $hasCost = Schema::connection($connection)->hasColumn('main_vault_balances', 'cost_price');

        foreach ($currencyIds as $code => $currencyId) {
            $balance = [
                'main_vault_id' => $mainVaultId,
                'currency_id' => $currencyId,
                'opening_balance' => 0,
                'current_balance' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($hasCost) {
                $balance['cost_price'] = $code === 'LYD' ? '1.000000' : null;
            }

            $db->table('main_vault_balances')->insert($balance);
        }

        $cashiers = $this->seedCashierVaults($connection, $branchId, $currencyIds, $now);

        $db->table('customers')->insert([
            'name' => 'عام',
            'phone' => null,
            'notes' => null,
            'is_general' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $db->table('visa_suppliers')->insert([
            'name' => 'بسام',
            'phone' => null,
            'is_general' => true,
            'notes' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DefaultCountries::insertMissing($connection);
        DefaultExternalAccounts::insertMissing($connection);
        DefaultExternalOffices::insertMissing($connection);

        return [
            'connection' => $connection,
            'branch_id' => (int) $branchId,
            'cashiers' => $cashiers,
            'currencies' => count($currencyIds),
            'countries' => $db->table('countries')->count(),
            'external_accounts' => $db->table('external_accounts')->count(),
            'external_offices' => $db->table('external_offices')->count(),
        ];
    }

    private function assignBranches(string $connection, int $branchId): void
    {
        $central = (string) config('exchange.central_connection');
        $keys = $this->companyKeys($connection);

        if ($keys === [] || ! Schema::connection($central)->hasColumn('users', 'branch_id')) {
            return;
        }

        $now = now();
        $users = fn () => DB::connection($central)->table('users')->whereIn('company', $keys);

        $users()->whereIn('role', ['admin', 'cashier'])->update([
            'branch_id' => $branchId,
            'updated_at' => $now,
        ]);

        $users()->whereIn('role', ['prog', 'SupperAdmin'])->update([
            'branch_id' => null,
            'updated_at' => $now,
        ]);
    }

    /**
     * @param  array<string, int>  $currencyIds
     * @return list<string>
     */
    private function seedCashierVaults(string $connection, int $branchId, array $currencyIds, mixed $now): array
    {
        $central = (string) config('exchange.central_connection');
        $keys = $this->companyKeys($connection);

        if ($keys === []) {
            return [];
        }

        $cashiers = DB::connection($central)->table('users')
            ->whereIn('company', $keys)
            ->where('role', 'cashier')
            ->orderBy('id')
            ->get(['id', 'name']);

        $names = [];

        foreach ($cashiers as $cashier) {
            $name = trim((string) $cashier->name);

            if ($name === '') {
                $name = 'صراف '.$cashier->id;
            }

            $vault = [
                'user_id' => $cashier->id,
                'name' => $name,
                'is_active' => true,
                'notes' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if (Schema::connection($connection)->hasColumn('cashier_vaults', 'branch_id')) {
                $vault['branch_id'] = $branchId;
            }

            $vaultId = DB::connection($connection)->table('cashier_vaults')->insertGetId($vault);

            foreach ($currencyIds as $currencyId) {
                DB::connection($connection)->table('cashier_vault_balances')->insert([
                    'cashier_vault_id' => $vaultId,
                    'currency_id' => $currencyId,
                    'current_balance' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $names[] = $name;
        }

        return $names;
    }

    /**
     * @return list<string>
     */
    private function companyKeys(string $connection): array
    {
        $database = config("database.connections.{$connection}.database");

        return array_values(array_unique(array_filter(
            [$connection, is_string($database) ? $database : null],
            fn (mixed $value): bool => is_string($value) && $value !== '' && $value !== ':memory:',
        )));
    }
}
