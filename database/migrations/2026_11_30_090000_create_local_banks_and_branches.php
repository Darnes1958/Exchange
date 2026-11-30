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
            if (! Schema::connection($connection)->hasTable('local_banks')) {
                Schema::connection($connection)->create('local_banks', function (Blueprint $table) {
                    $table->id();
                    $table->string('name')->unique();
                    $table->boolean('is_active')->default(true);
                    $table->text('notes')->nullable();
                    $table->timestamps();
                });
            }

            if (! Schema::connection($connection)->hasTable('local_bank_branches')) {
                Schema::connection($connection)->create('local_bank_branches', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('local_bank_id')->constrained('local_banks')->cascadeOnDelete();
                    $table->string('name');
                    $table->boolean('is_active')->default(true);
                    $table->timestamps();
                    $table->unique(['local_bank_id', 'name']);
                });
            }

            if (! Schema::connection($connection)->hasTable('bank_accounts')) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('bank_accounts', 'local_bank_branch_id')) {
                Schema::connection($connection)->table('bank_accounts', function (Blueprint $table) {
                    $table->foreignId('local_bank_branch_id')->nullable()->constrained('local_bank_branches');
                });
            }

            if (Schema::connection($connection)->hasColumn('bank_accounts', 'bank_name')) {
                $accounts = DB::connection($connection)->table('bank_accounts')->select('id', 'bank_name')->get();
                $branches = [];
                $now = now();

                foreach ($accounts as $account) {
                    $name = trim((string) $account->bank_name);

                    if ($name === '') {
                        $name = 'مصرف';
                    }

                    if (! isset($branches[$name])) {
                        $bankId = DB::connection($connection)->table('local_banks')->where('name', $name)->value('id');

                        if ($bankId === null) {
                            $bankId = DB::connection($connection)->table('local_banks')->insertGetId([
                                'name' => $name,
                                'is_active' => true,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        }

                        $branchId = DB::connection($connection)->table('local_bank_branches')
                            ->where('local_bank_id', $bankId)
                            ->where('name', 'الفرع الرئيسي')
                            ->value('id');

                        if ($branchId === null) {
                            $branchId = DB::connection($connection)->table('local_bank_branches')->insertGetId([
                                'local_bank_id' => $bankId,
                                'name' => 'الفرع الرئيسي',
                                'is_active' => true,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        }

                        $branches[$name] = $branchId;
                    }

                    DB::connection($connection)->table('bank_accounts')->where('id', $account->id)->update([
                        'local_bank_branch_id' => $branches[$name],
                    ]);
                }

                Schema::connection($connection)->table('bank_accounts', function (Blueprint $table) {
                    $table->dropColumn('bank_name');
                });
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (Schema::connection($connection)->hasTable('bank_accounts')
                && ! Schema::connection($connection)->hasColumn('bank_accounts', 'bank_name')) {
                Schema::connection($connection)->table('bank_accounts', function (Blueprint $table) {
                    $table->string('bank_name')->nullable();
                });

                $accounts = DB::connection($connection)->table('bank_accounts')
                    ->leftJoin('local_bank_branches', 'local_bank_branches.id', '=', 'bank_accounts.local_bank_branch_id')
                    ->leftJoin('local_banks', 'local_banks.id', '=', 'local_bank_branches.local_bank_id')
                    ->select('bank_accounts.id', 'local_banks.name as bank_name')
                    ->get();

                foreach ($accounts as $account) {
                    DB::connection($connection)->table('bank_accounts')->where('id', $account->id)->update([
                        'bank_name' => $account->bank_name ?: 'مصرف',
                    ]);
                }
            }

            if (Schema::connection($connection)->hasColumn('bank_accounts', 'local_bank_branch_id')) {
                Schema::connection($connection)->table('bank_accounts', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('local_bank_branch_id');
                });
            }

            Schema::connection($connection)->dropIfExists('local_bank_branches');
            Schema::connection($connection)->dropIfExists('local_banks');
        });
    }
};
