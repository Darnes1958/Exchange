<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\CompanySettings;
use App\Filament\Pages\EditProfile;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

class CompanyAccessTest extends TestCase
{
    use RefreshDatabase;

    private Company $currentCompany;

    private Company $otherCompany;

    private User $programmer;

    private User $generalManager;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('company_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('branch_mode', 16)->default('single');
            $table->timestamps();
        });

        Schema::create('branches', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        CompanySetting::query()->create(['branch_mode' => 'single']);
        Branch::query()->create(['name' => 'الفرع الرئيسي', 'is_active' => true]);

        $this->currentCompany = Company::query()->create([
            'connection_name' => 'sqlite',
            'database_name' => 'memory',
            'name' => 'الشركة الحالية',
            'is_active' => true,
        ]);
        $this->otherCompany = Company::query()->create([
            'connection_name' => 'otherEXC',
            'database_name' => 'otherEXC',
            'name' => 'شركة أخرى',
            'is_active' => true,
        ]);

        $this->programmer = $this->user('مبرمج', UserRole::Prog, 'sqlite');
        $this->generalManager = $this->user('مدير عام', UserRole::SupperAdmin, 'sqlite');
        $this->manager = $this->user('مدير', UserRole::Admin, 'sqlite');
        $this->user('صراف', UserRole::Cashier, 'sqlite');
        $this->user('مبرمج آخر', UserRole::Prog, 'otherEXC');
        $this->user('مدير عام آخر', UserRole::SupperAdmin, 'otherEXC');
        $this->user('مدير آخر', UserRole::Admin, 'otherEXC');
        $this->user('صراف آخر', UserRole::Cashier, 'otherEXC');
    }

    public function test_company_screens_are_limited_to_the_general_manager_and_programmer(): void
    {
        $this->actingAs($this->manager);
        $this->assertFalse(CompanyResource::canAccess());
        $this->assertFalse(ListCompanies::canAccess());
        $this->assertFalse(CompanySettings::canAccess());

        $this->actingAs($this->generalManager);
        $this->assertTrue(CompanyResource::canAccess());
        $this->assertTrue(ListCompanies::canAccess());
        $this->assertTrue(CompanySettings::canAccess());

        $this->actingAs($this->programmer);
        $this->assertTrue(CompanyResource::canAccess());
        $this->assertTrue(CompanySettings::canAccess());
    }

    public function test_company_list_shows_only_the_current_company_and_hides_the_database_from_the_general_manager(): void
    {
        $this->actingAs($this->generalManager);

        Livewire::test(ListCompanies::class)
            ->assertCanSeeTableRecords([$this->currentCompany])
            ->assertCanNotSeeTableRecords([$this->otherCompany])
            ->assertTableColumnHidden('connection_name')
            ->assertTableColumnHidden('database_name');

        Livewire::test(EditCompany::class, ['record' => $this->currentCompany->getKey()])
            ->assertFormFieldHidden('connection_name')
            ->assertFormFieldHidden('database_name');

        $this->actingAs($this->programmer);

        Livewire::test(ListCompanies::class)
            ->assertCanSeeTableRecords([$this->currentCompany])
            ->assertCanNotSeeTableRecords([$this->otherCompany])
            ->assertTableColumnVisible('connection_name')
            ->assertTableColumnVisible('database_name');

        Livewire::test(EditCompany::class, ['record' => $this->currentCompany->getKey()])
            ->assertFormFieldVisible('connection_name')
            ->assertFormFieldVisible('database_name');
    }

    public function test_users_are_limited_to_the_current_company_and_hidden_roles(): void
    {
        $this->actingAs($this->generalManager);
        $visibleToGeneralManager = UserResource::getEloquentQuery()->pluck('name')->all();
        $this->assertEqualsCanonicalizing(
            ['مدير عام', 'مدير', 'صراف'],
            $visibleToGeneralManager,
        );

        $this->actingAs($this->manager);
        $visibleToManager = UserResource::getEloquentQuery()->pluck('name')->all();
        $this->assertEqualsCanonicalizing(
            ['مدير', 'صراف'],
            $visibleToManager,
        );

        $this->actingAs($this->programmer);
        $visibleToProgrammer = UserResource::getEloquentQuery()->pluck('name')->all();
        $this->assertEqualsCanonicalizing(
            ['مبرمج', 'مدير', 'صراف'],
            $visibleToProgrammer,
        );
        $this->assertSame(['sqlite' => 'الشركة الحالية'], UserResource::currentCompanyOptions());
        $this->assertSame(
            'sqlite',
            UserResource::lockToCurrentCompany(['company' => 'otherEXC'])['company'],
        );
    }

    public function test_creating_a_user_stores_the_current_company(): void
    {
        $this->actingAs($this->programmer);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'صراف جديد',
                'email' => 'cashier@example.com',
                'password' => 'password1',
                'role' => UserRole::Cashier->value,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::query()->where('email', 'cashier@example.com')->first();
        $this->assertNotNull($created);
        $this->assertSame('sqlite', $created->company);
        $this->assertSame(UserRole::Cashier, $created->role);
    }

    public function test_only_the_general_manager_and_programmer_can_change_another_users_password(): void
    {
        $cashier = User::query()->where('name', 'صراف')->firstOrFail();

        $this->actingAs($this->manager);

        Livewire::test(ListUsers::class)->assertTableColumnExists('avatar');

        Livewire::test(EditUser::class, ['record' => $cashier->getKey()])
            ->assertFormFieldHidden('password');

        $cashier->password = 'manager-password';
        $cashier->save();
        $this->assertTrue(Hash::check('password', $cashier->fresh()->password));

        $this->actingAs($this->generalManager);

        Livewire::test(EditUser::class, ['record' => $cashier->getKey()])
            ->assertFormFieldVisible('reset_password')
            ->assertFormFieldHidden('password')
            ->fillForm([
                'name' => $cashier->name,
                'email' => $cashier->email,
                'role' => UserRole::Cashier->value,
                'company' => 'sqlite',
                'reset_password' => true,
                'password' => 'general-password',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('general-password', $cashier->fresh()->password));
        $this->assertTrue(UserResource::canResetUserPasswords());

        $this->actingAs($this->programmer);
        $this->assertTrue(UserResource::canResetUserPasswords());
    }

    public function test_any_user_can_change_their_own_password_and_photo_from_the_profile(): void
    {
        $cashier = User::query()->where('name', 'صراف')->firstOrFail();
        $this->actingAs($cashier);

        $this->get('/admin/profile')->assertOk();

        Livewire::test(EditProfile::class)
            ->fillForm([
                'name' => $cashier->name,
                'email' => $cashier->email,
                'password' => 'own-password',
                'passwordConfirmation' => 'own-password',
                'currentPassword' => 'password',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $cashier->refresh();
        $this->assertTrue(Hash::check('own-password', $cashier->password));
        $this->assertNull($cashier->getFilamentAvatarUrl());

        $cashier->avatar = 'avatars/cashier.jpg';
        $cashier->save();

        $this->assertStringContainsString('avatars/cashier.jpg', (string) $cashier->fresh()->getFilamentAvatarUrl());
    }

    private function user(string $name, UserRole $role, string $company): User
    {
        return User::factory()->create([
            'name' => $name,
            'role' => $role,
            'company' => $company,
        ]);
    }
}
