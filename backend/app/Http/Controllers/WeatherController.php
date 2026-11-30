<?php

namespace App\Http\Controllers;

use App\Models\Search;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class WeatherController extends Controller
{
    private const GEOCODING_URL = 'https://geocoding-api.open-meteo.com/v1/search';

    private const FORECAST_URL = 'https://api.open-meteo.com/v1/forecast';

    /**
     * WMO weather interpretation codes used by Open-Meteo.
     *
     * @var array<int, array{0: string, 1: string}>
     */
    private const CONDITIONS = [
        0 => ['Clear sky', 'clear'],
        1 => ['Mainly clear', 'clear'],
        2 => ['Partly cloudy', 'partly-cloudy'],
        3 => ['Overcast', 'cloudy'],
        45 => ['Fog', 'fog'],
        48 => ['Depositing rime fog', 'fog'],
        51 => ['Light drizzle', 'drizzle'],
        53 => ['Drizzle', 'drizzle'],
        55 => ['Dense drizzle', 'drizzle'],
        56 => ['Light freezing drizzle', 'drizzle'],
        57 => ['Freezing drizzle', 'drizzle'],
        61 => ['Light rain', 'rain'],
        63 => ['Rain', 'rain'],
        65 => ['Heavy rain', 'rain'],
        66 => ['Light freezing rain', 'rain'],
        67 => ['Freezing rain', 'rain'],
        71 => ['Light snow', 'snow'],
        73 => ['Snow', 'snow'],
        75 => ['Heavy snow', 'snow'],
        77 => ['Snow grains', 'snow'],
        80 => ['Light showers', 'rain'],
        81 => ['Showers', 'rain'],
        82 => ['Violent showers', 'rain'],
        85 => ['Light snow showers', 'snow'],
        86 => ['Snow showers', 'snow'],
        95 => ['Thunderstorm', 'thunder'],
        96 => ['Thunderstorm with hail', 'thunder'],
        99 => ['Thunderstorm with heavy hail', 'thunder'],
    ];

    /**
     * Current weather and a 7-day forecast, looked up by city name or coordinates.
     */
    public function show(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'city' => ['required_without_all:lat,lon', 'nullable', 'string', 'min:2', 'max:100'],
            'lat' => ['required_with:lon', 'nullable', 'numeric', 'between:-90,90'],
            'lon' => ['required_with:lat', 'nullable', 'numeric', 'between:-180,180'],
            'units' => ['nullable', 'in:metric,imperial'],
        ]);

        $units = $validated['units'] ?? 'metric';

        try {
            if (isset($validated['lat'], $validated['lon'])) {
                $location = [
                    'name' => 'Your location',
                    'country' => null,
                    'region' => null,
                    'latitude' => round((float) $validated['lat'], 4),
                    'longitude' => round((float) $validated['lon'], 4),
                ];
            } else {
                $location = $this->geocode(trim($validated['city']));

                if ($location === null) {
                    return response()->json([
                        'message' => "We couldn't find a place called \"{$validated['city']}\".",
                    ], 404);
                }
            }

            $forecast = $this->forecast($location['latitude'], $location['longitude'], $units);
        } catch (ConnectionException|\RuntimeException) {
            return response()->json([
                'message' => 'The weather service is unavailable right now. Please try again shortly.',
            ], 502);
        }

        $this->recordSearch($validated['city'] ?? null, $location, $forecast['current'], $units);

        return response()->json([
            'location' => $location,
            'units' => $units === 'imperial'
                ? ['temperature' => '°F', 'wind' => 'mph', 'precipitation' => 'in']
                : ['temperature' => '°C', 'wind' => 'km/h', 'precipitation' => 'mm'],
            ...$forecast,
        ]);
    }

    /**
     * The most recently searched places (one entry per place), newest first.
     */
    public function recent(): JsonResponse
    {
        $places = Search::query()
            ->whereNotNull('query')
            ->select('name', 'region', 'country')
            ->selectRaw('MAX(created_at) as last_searched_at, COUNT(*) as searches')
            ->groupBy('name', 'region', 'country')
            ->orderByDesc('last_searched_at')
            ->limit(8)
            ->get()
            ->map(fn (Search $search) => [
                'name' => $search->name,
                'region' => $search->region,
                'country' => $search->country,
                'searches' => (int) $search->searches,
                'last_searched_at' => $search->last_searched_at,
            ]);

        return response()->json(['data' => $places]);
    }

    /**
     * Save the lookup to the database. A database outage must never break the weather response.
     *
     * @param  array<string, mixed>  $location
     * @param  array<string, mixed>  $current
     */
    private function recordSearch(?string $query, array $location, array $current, string $units): void
    {
        try {
            Search::create([
                'query' => $query === null ? null : mb_substr(trim($query), 0, 100),
                'name' => $location['name'],
                'region' => $location['region'],
                'country' => $location['country'],
                'latitude' => $location['latitude'],
                'longitude' => $location['longitude'],
                'temperature' => $current['temperature'],
                'units' => $units,
                'condition' => $current['description'],
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @return array{name: string, country: ?string, region: ?string, latitude: float, longitude: float}|null
     */
    private function geocode(string $city): ?array
    {
        return Cache::remember('geocode:'.mb_strtolower($city), now()->addDay(), function () use ($city) {
            // "Paris, France" -> search "Paris", then prefer a result whose country/region matches "France".
            [$name, $hint] = array_pad(array_map('trim', explode(',', $city, 2)), 2, '');

            $response = Http::timeout(10)->get(self::GEOCODING_URL, [
                'name' => $name,
                'count' => $hint === '' ? 1 : 10,
                'language' => 'en',
                'format' => 'json',
            ]);

            if ($response->failed()) {
                throw new \RuntimeException('Geocoding request failed.');
            }

            $results = $response->json('results') ?? [];
            $place = collect($results)->first(function (array $result) use ($hint) {
                $hint = mb_strtolower($hint);

                return $hint === ''
                    || str_contains(mb_strtolower($result['country'] ?? ''), $hint)
                    || str_contains(mb_strtolower($result['admin1'] ?? ''), $hint)
                    || mb_strtolower($result['country_code'] ?? '') === $hint;
            }) ?? ($results[0] ?? null);

            if ($place === null) {
                return null;
            }

            return [
                'name' => $place['name'],
                'country' => $place['country'] ?? null,
                'region' => $place['admin1'] ?? null,
                'latitude' => (float) $place['latitude'],
                'longitude' => (float) $place['longitude'],
            ];
        });
    }

    /**
     * @return array{current: array<string, mixed>, daily: list<array<string, mixed>>, timezone: string}
     */
    private function forecast(float $latitude, float $longitude, string $units): array
    {
        $key = sprintf('forecast:%.3f:%.3f:%s', $latitude, $longitude, $units);

        return Cache::remember($key, now()->addMinutes(10), function () use ($latitude, $longitude, $units) {
            $query = [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'current' => 'temperature_2m,relative_humidity_2m,apparent_temperature,is_day,precipitation,weather_code,wind_speed_10m',
                'daily' => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_probability_max',
                'timezone' => 'auto',
                'forecast_days' => 7,
            ];

            if ($units === 'imperial') {
                $query += [
                    'temperature_unit' => 'fahrenheit',
                    'wind_speed_unit' => 'mph',
                    'precipitation_unit' => 'inch',
                ];
            }

            $response = Http::timeout(10)->get(self::FORECAST_URL, $query);

            if ($response->failed()) {
                throw new \RuntimeException('Forecast request failed.');
            }

            $current = $response->json('current');
            $daily = $response->json('daily');

            $days = [];
            foreach ($daily['time'] as $i => $date) {
                $days[] = [
                    'date' => $date,
                    ...$this->condition((int) $daily['weather_code'][$i]),
                    'max' => $daily['temperature_2m_max'][$i],
                    'min' => $daily['temperature_2m_min'][$i],
                    'precipitation_chance' => $daily['precipitation_probability_max'][$i],
                ];
            }

            return [
                'timezone' => $response->json('timezone'),
                'current' => [
                    'time' => $current['time'],
                    'temperature' => $current['temperature_2m'],
                    'feels_like' => $current['apparent_temperature'],
                    'humidity' => $current['relative_humidity_2m'],
                    'wind_speed' => $current['wind_speed_10m'],
                    'precipitation' => $current['precipitation'],
                    'is_day' => (bool) $current['is_day'],
                    ...$this->condition((int) $current['weather_code']),
                ],
                'daily' => $days,
            ];
        });
    }

    /**
     * @return array{code: int, description: string, icon: string}
     */
    private function condition(int $code): array
    {
        [$description, $icon] = self::CONDITIONS[$code] ?? ['Unknown', 'cloudy'];

        return ['code' => $code, 'description' => $description, 'icon' => $icon];
    }
}
