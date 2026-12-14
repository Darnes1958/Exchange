<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\LocalBank;
use App\Models\LocalBankBranch;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LocalBankAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('local_banks', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('local_bank_branches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('local_bank_id')->constrained('local_banks')->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['local_bank_id', 'name']);
        });

        Schema::create('bank_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('local_bank_branch_id')->constrained('local_bank_branches');
            $table->string('name')->nullable();
            $table->string('account_number')->unique();
            $table->string('type', 16);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function test_account_belongs_to_a_bank_branch_and_keeps_the_branch_unique_inside_its_bank(): void
    {
        $bank = LocalBank::query()->create([
            'name' => 'مصرف الجمهورية',
            'is_active' => true,
        ]);
        $branch = LocalBankBranch::query()->create([
            'local_bank_id' => $bank->id,
            'name' => 'طرابلس',
            'is_active' => true,
        ]);
        $account = BankAccount::query()->create([
            'local_bank_branch_id' => $branch->id,
            'name' => 'حساب تشغيل',
            'account_number' => '12345',
            'is_active' => true,
        ]);

        $this->assertSame('حساب تشغيل — مصرف الجمهورية — طرابلس — 12345', $account->fresh()->label());

        try {
            LocalBankBranch::query()->create([
                'local_bank_id' => $bank->id,
                'name' => 'طرابلس',
                'is_active' => true,
            ]);
            $this->fail('تكرر الفرع داخل المصرف.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('name', $exception->errors());
        }

        try {
            BankAccount::query()->create([
                'account_number' => '999',
                'is_active' => true,
            ]);
            $this->fail('قُبل حساب بلا فرع.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('local_bank_branch_id', $exception->errors());
        }
    }
}
