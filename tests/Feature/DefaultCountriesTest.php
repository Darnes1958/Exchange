<?php

namespace Tests\Feature;

use App\Models\Country;
use App\Support\DefaultCountries;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DefaultCountriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_database_includes_the_default_countries_in_order(): void
    {
        Schema::create('countries', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('code', 2)->unique();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->timestamps();
        });

        DefaultCountries::insertMissing(DB::getDefaultConnection());
        DefaultCountries::insertMissing(DB::getDefaultConnection());

        $this->assertSame(
            ['EG', 'TN', 'TR', 'AE'],
            DB::table('countries')->orderBy('sort_order')->pluck('code')->all(),
        );
        $this->assertSame('مصر', DB::table('countries')->where('code', 'EG')->value('name'));
        $this->assertSame('تونس', DB::table('countries')->where('code', 'TN')->value('name'));
        $this->assertSame('تركيا', DB::table('countries')->where('code', 'TR')->value('name'));
        $this->assertSame('الإمارات (دبي)', DB::table('countries')->where('code', 'AE')->value('name'));
        $this->assertSame('🇪🇬', Country::flagFor('EG'));
        $this->assertSame('🇹🇳', Country::flagFor('TN'));
        $this->assertSame('🇹🇷', Country::flagFor('TR'));
        $this->assertSame('🇦🇪', Country::flagFor('AE'));
    }
}
