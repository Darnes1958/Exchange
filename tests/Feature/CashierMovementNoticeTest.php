<?php

namespace Tests\Feature;

use App\Enums\DailyMovementKind;
use App\Enums\UserRole;
use App\Enums\WorkDayStatus;
use App\Livewire\MovementNumberPrompt;
use App\Models\Branch;
use App\Models\CashierVault;
use App\Models\User;
use App\Models\WorkDay;
use App\Services\DailyMovementService;
use App\Support\CashierMovementNotice;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use RuntimeException;
use Tests\TestCase;

class CashierMovementNoticeTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private User $manager;

    private CashierVault $vault;

    private WorkDay $day;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTables();

        $branch = Branch::query()->create([
            'name' => 'الفرع الرئيسي',
            'is_active' => true,
        ]);

        $this->cashier = User::factory()->create([
            'role' => UserRole::Cashier,
            'company' => 'sqlite',
            'branch_id' => $branch->id,
        ]);

        $this->manager = User::factory()->create([
            'role' => UserRole::Admin,
            'company' => 'sqlite',
            'branch_id' => $branch->id,
        ]);

        $this->vault = CashierVault::query()->create([
            'user_id' => $this->cashier->id,
            'name' => 'عهدة الصراف',
            'is_active' => true,
        ]);

        $this->day = WorkDay::query()->create([
            'work_date' => now()->toDateString(),
            'status' => WorkDayStatus::Open,
            'opened_at' => now(),
            'opened_by_user_id' => $this->manager->id,
            'opened_by_name' => $this->manager->name,
        ]);
    }

    public function test_a_saved_cashier_movement_stays_on_screen_until_confirmed(): void
    {
        DB::transaction(function (): void {
            $this->recordCashier('بيع USD 10');
            $this->recordCashier('شراء USD 10');
        });

        $this->assertSame(['C1', 'C2'], array_column(CashierMovementNotice::peek(), 'serial'));

        \Livewire\Livewire::test(MovementNumberPrompt::class)
            ->assertSee('أرقام الحركة')
            ->assertSee('C1')
            ->assertSee('C2')
            ->assertSee('بيع USD 10')
            ->assertSee('موافق')
            ->call('confirm')
            ->assertSet('serials', [])
            ->assertDontSee('C1');

        $this->assertFalse(CashierMovementNotice::pending());
    }

    public function test_a_rolled_back_or_manager_movement_is_not_shown(): void
    {
        try {
            DB::transaction(function (): void {
                $this->recordCashier('بيع لم يكتمل');
                throw new RuntimeException('stop');
            });
        } catch (RuntimeException) {
            // تراجع العملية يلغي الرقم.
        }

        DailyMovementService::recordManager(
            $this->day,
            $this->manager,
            $this->day,
            DailyMovementKind::VoucherPayment,
            'إيصال دفع',
            25,
            (int) $this->manager->branch_id,
        );

        $this->assertFalse(CashierMovementNotice::pending());
    }

    public function test_the_open_screen_announces_the_number_and_a_redirect_keeps_it_for_the_next_page(): void
    {
        MovementNumberProbe::$perform = function (): void {
            DB::transaction(function (): void {
                $this->recordCashier('حوالة داخلية');
            });
        };

        \Livewire\Livewire::test(MovementNumberProbe::class)
            ->call('store')
            ->assertDispatched('cashier-movement-number');

        \Livewire\Livewire::test(MovementNumberPrompt::class)
            ->assertSee('C1')
            ->call('confirm');

        MovementNumberProbe::$perform = function (): void {
            DB::transaction(function (): void {
                $this->recordCashier('بطاقة فيزا');
            });
        };

        \Livewire\Livewire::test(MovementNumberProbe::class)
            ->call('storeAndLeave')
            ->assertNotDispatched('cashier-movement-number');

        \Livewire\Livewire::test(MovementNumberPrompt::class)
            ->assertSee('رقم الحركة')
            ->assertSee('C2')
            ->assertSee('بطاقة فيزا');
    }

    private function recordCashier(string $title): void
    {
        DailyMovementService::recordCashier(
            $this->day,
            $this->cashier,
            $this->vault,
            $this->day,
            DailyMovementKind::ExchangeDeal,
            $title,
            50,
        );
    }

    private function createTables(): void
    {
        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('cashier_vaults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->unsignedBigInteger('user_id')->unique();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('work_days', function (Blueprint $table): void {
            $table->id();
            $table->date('work_date');
            $table->string('status', 16);
            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();
            $table->unsignedBigInteger('opened_by_user_id')->nullable();
            $table->string('opened_by_name')->nullable();
            $table->unsignedBigInteger('closed_by_user_id')->nullable();
            $table->string('closed_by_name')->nullable();
            $table->timestamps();
        });

        $this->createDailyMovementTables();
    }
}

class MovementNumberProbe extends Component
{
    public static ?\Closure $perform = null;

    public function store(): void
    {
        (self::$perform)();
    }

    public function storeAndLeave(): void
    {
        (self::$perform)();
        $this->redirect('/admin');
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
