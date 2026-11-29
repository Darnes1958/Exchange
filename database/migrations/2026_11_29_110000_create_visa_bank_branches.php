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
            if (! Schema::connection($connection)->hasTable('visa_bank_branches')) {
                Schema::connection($connection)->create('visa_bank_branches', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('visa_bank_id')->constrained('visa_banks')->cascadeOnDelete();
                    $table->string('name');
                    $table->boolean('is_active')->default(true);
                    $table->timestamps();
                    $table->unique(['visa_bank_id', 'name']);
                });
            }

            if (! Schema::connection($connection)->hasTable('visa_cards')) {
                return;
            }

            if (! Schema::connection($connection)->hasColumn('visa_cards', 'visa_bank_branch_id')) {
                Schema::connection($connection)->table('visa_cards', function (Blueprint $table) {
                    $table->foreignId('visa_bank_branch_id')->nullable()->constrained('visa_bank_branches');
                });
            }

            if (Schema::connection($connection)->hasColumn('visa_cards', 'bank_branch')) {
                $cards = DB::connection($connection)->table('visa_cards')->select('id', 'visa_bank_id', 'bank_branch')->get();

                foreach ($cards as $card) {
                    $name = trim((string) $card->bank_branch);

                    if ($name === '') {
                        $name = 'فرع';
                    }

                    $branchId = DB::connection($connection)->table('visa_bank_branches')
                        ->where('visa_bank_id', $card->visa_bank_id)
                        ->where('name', $name)
                        ->value('id');

                    if ($branchId === null) {
                        $branchId = DB::connection($connection)->table('visa_bank_branches')->insertGetId([
                            'visa_bank_id' => $card->visa_bank_id,
                            'name' => $name,
                            'is_active' => true,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    DB::connection($connection)->table('visa_cards')->where('id', $card->id)->update([
                        'visa_bank_branch_id' => $branchId,
                    ]);
                }

                Schema::connection($connection)->table('visa_cards', function (Blueprint $table) {
                    $table->dropColumn('bank_branch');
                });
            }
        });
    }

    public function down(): void
    {
        $this->onEachCompanyConnection(function (string $connection): void {
            if (Schema::connection($connection)->hasTable('visa_cards')
                && ! Schema::connection($connection)->hasColumn('visa_cards', 'bank_branch')) {
                Schema::connection($connection)->table('visa_cards', function (Blueprint $table) {
                    $table->string('bank_branch')->nullable();
                });
            }

            if (Schema::connection($connection)->hasColumn('visa_cards', 'visa_bank_branch_id')) {
                Schema::connection($connection)->table('visa_cards', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('visa_bank_branch_id');
                });
            }

            Schema::connection($connection)->dropIfExists('visa_bank_branches');
        });
    }
};
