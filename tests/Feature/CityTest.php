<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\TransferOffice;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('cities', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('transfer_offices', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->foreignId('city_id')->nullable()->constrained('cities');
            $table->decimal('opening_balance', 18, 3)->default(0);
            $table->decimal('balance', 18, 3)->default(0);
            $table->decimal('cost_price', 18, 6)->nullable();
            $table->timestamps();
        });
    }

    public function test_internal_office_city_comes_from_the_cities_table(): void
    {
        $city = City::query()->create(['name' => '  طرابلس  ']);
        $this->assertSame('طرابلس', $city->name);

        try {
            City::query()->create(['name' => 'طرابلس']);
            $this->fail('اسم المدينة لا يتكرر.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('موجودة', collect($exception->errors())->flatten()->first());
        }

        $office = TransferOffice::query()->create([
            'name' => 'مكتب طرابلس',
            'city_id' => $city->id,
        ]);

        $this->assertSame('طرابلس', $office->city?->name);

        try {
            $city->delete();
            $this->fail('المدينة المرتبطة بمكتب تبقى.');
        } catch (AuthorizationException $exception) {
            $this->assertStringContainsString('مرتبطة', $exception->getMessage());
        }

        $this->assertTrue(City::query()->whereKey($city->id)->exists());
    }
}
