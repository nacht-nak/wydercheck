<?php

namespace Tests\Feature;

use App\Models\Search;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WeatherTest extends TestCase
{
    use RefreshDatabase;

    private function fakeOpenMeteo(array $geocodeResults = [['name' => 'Manila', 'country' => 'Philippines', 'admin1' => 'Metro Manila', 'latitude' => 14.6, 'longitude' => 120.98]]): void
    {
        Http::fake([
            'geocoding-api.open-meteo.com/*' => Http::response(['results' => $geocodeResults]),
            'api.open-meteo.com/*' => Http::response([
                'timezone' => 'Asia/Manila',
                'current' => [
                    'time' => '2026-11-30T12:00',
                    'temperature_2m' => 31.2,
                    'relative_humidity_2m' => 70,
                    'apparent_temperature' => 36.0,
                    'is_day' => 1,
                    'precipitation' => 0,
                    'weather_code' => 2,
                    'wind_speed_10m' => 12.5,
                ],
                'daily' => [
                    'time' => ['2026-11-30', '2026-12-01'],
                    'weather_code' => [2, 61],
                    'temperature_2m_max' => [32.0, 30.1],
                    'temperature_2m_min' => [25.0, 24.4],
                    'precipitation_probability_max' => [10, 80],
                ],
            ]),
        ]);
    }

    public function test_it_returns_weather_for_a_city(): void
    {
        $this->fakeOpenMeteo();

        $this->getJson('/api/weather?city=Manila')
            ->assertOk()
            ->assertJsonPath('location.name', 'Manila')
            ->assertJsonPath('current.temperature', 31.2)
            ->assertJsonPath('current.description', 'Partly cloudy')
            ->assertJsonPath('daily.1.icon', 'rain')
            ->assertJsonPath('units.temperature', '°C');
    }

    public function test_it_returns_weather_for_coordinates(): void
    {
        $this->fakeOpenMeteo();

        $this->getJson('/api/weather?lat=14.6&lon=120.98&units=imperial')
            ->assertOk()
            ->assertJsonPath('location.name', 'Your location')
            ->assertJsonPath('units.temperature', '°F');
    }

    public function test_unknown_city_returns_404(): void
    {
        $this->fakeOpenMeteo([]);

        $this->getJson('/api/weather?city=Nowhereville')->assertNotFound();
    }

    public function test_city_or_coordinates_are_required(): void
    {
        $this->getJson('/api/weather')->assertUnprocessable();
    }

    public function test_cors_headers_are_sent(): void
    {
        $this->fakeOpenMeteo();

        $this->getJson('/api/weather?city=Manila', ['Origin' => 'https://example.vercel.app'])
            ->assertHeader('Access-Control-Allow-Origin');
    }

    public function test_searches_are_saved_and_listed_as_recent(): void
    {
        $this->fakeOpenMeteo();

        $this->getJson('/api/weather?city=manila')->assertOk();
        $this->getJson('/api/weather?city=Manila')->assertOk();
        $this->getJson('/api/weather?lat=14.6&lon=120.98')->assertOk();

        $this->assertSame(3, Search::count());
        $this->assertDatabaseHas('searches', ['query' => 'manila', 'name' => 'Manila', 'condition' => 'Partly cloudy']);

        $this->getJson('/api/searches/recent')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Manila')
            ->assertJsonPath('data.0.searches', 2);
    }
}
