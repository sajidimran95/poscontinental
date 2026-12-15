<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class AttendanceGeo
{
    /**
     * @return array{latitude: ?float, longitude: ?float, address: ?string}
     */
    public static function normalize(?float $latitude, ?float $longitude): array
    {
        if ($latitude === null || $longitude === null) {
            return ['latitude' => null, 'longitude' => null, 'address' => null];
        }
        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return ['latitude' => null, 'longitude' => null, 'address' => null];
        }

        $lat = round($latitude, 7);
        $lng = round($longitude, 7);

        return [
            'latitude' => $lat,
            'longitude' => $lng,
            'address' => self::reverseGeocode($lat, $lng),
        ];
    }

    public static function reverseGeocode(float $latitude, float $longitude): ?string
    {
        try {
            $response = Http::timeout(4)
                ->withHeaders([
                    'User-Agent' => 'ContinentalPOS-Attendance/1.0',
                    'Accept' => 'application/json',
                    'Accept-Language' => 'en',
                ])
                ->get('https://nominatim.openstreetmap.org/reverse', [
                    'format' => 'jsonv2',
                    'lat' => $latitude,
                    'lon' => $longitude,
                    'zoom' => 18,
                    'addressdetails' => 1,
                    'accept-language' => 'en',
                ]);

            if (! $response->successful()) {
                return self::coordsLabel($latitude, $longitude);
            }

            $display = trim((string) ($response->json('display_name') ?? ''));
            if ($display !== '') {
                return mb_substr($display, 0, 500);
            }
        } catch (\Throwable $e) {
            Log::debug('Attendance reverse geocode failed', ['message' => $e->getMessage()]);
        }

        return self::coordsLabel($latitude, $longitude);
    }

    public static function coordsLabel(float $latitude, float $longitude): string
    {
        return sprintf('%.5f, %.5f', $latitude, $longitude);
    }

    public static function mapsUrl(?float $latitude, ?float $longitude): ?string
    {
        if ($latitude === null || $longitude === null) {
            return null;
        }

        return 'https://maps.google.com/?q='.rawurlencode($latitude.','.$longitude);
    }
}
