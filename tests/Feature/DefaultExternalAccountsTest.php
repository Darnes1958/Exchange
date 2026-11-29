<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Support\DefaultExternalAccounts;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DefaultExternalAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_database_includes_turkey_uae_and_egypt_in_order(): void
    {
        Schema::create('countries', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 2)->unique();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->timestamps();
        });

        Schema::create('external_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->foreignId('country_id')->nullable()->constrained('countries');
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        DefaultExternalAccounts::insertMissing(DB::getDefaultConnection());
        DefaultExternalAccounts::insertMissing(DB::getDefaultConnection());

        $this->assertSame(
            ['تركيا', 'الإمارات (دبي)', 'مصر'],
            DB::table('external_accounts')->orderBy('sort_order')->pluck('name')->all(),
        );
        $this->assertSame('TR', DB::table('countries')->where('name', 'تركيا')->value('code'));
        $this->assertSame('🇹🇷', Country::flagFor('TR'));
        $this->assertSame('🇦🇪', Country::flagFor('AE'));
        $this->assertSame('🇪🇬', Country::flagFor('EG'));
    }
}
