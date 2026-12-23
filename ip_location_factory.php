<?php

// Database seeder — shapes match server-resolved geo (ipinfo / maxmind-geolite).
// Uses major cities + fictional ISP labels only (no real customer hostnames/orgs).

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Ip_location_model::class, function (Faker\Generator $faker) {

    $profiles = [
        [
            'city' => 'London',
            'region' => 'England',
            'country' => 'GB',
            'location' => '51.5074,-0.1278',
            'organization' => 'AS64500 Example ISP Ltd',
            'postal_code' => 'EC1A',
            'timezone' => 'Europe/London',
        ],
        [
            'city' => 'Manchester',
            'region' => 'England',
            'country' => 'GB',
            'location' => '53.4808,-2.2426',
            'organization' => 'AS64501 Demo Broadband',
            'postal_code' => 'M1',
            'timezone' => 'Europe/London',
        ],
        [
            'city' => 'Edinburgh',
            'region' => 'Scotland',
            'country' => 'GB',
            'location' => '55.9533,-3.1883',
            'organization' => 'AS64502 Sample Fibre',
            'postal_code' => 'EH1',
            'timezone' => 'Europe/London',
        ],
        [
            'city' => 'Dublin',
            'region' => 'Leinster',
            'country' => 'IE',
            'location' => '53.3498,-6.2603',
            'organization' => 'AS64510 ExampleNet IE',
            'postal_code' => 'D02',
            'timezone' => 'Europe/Dublin',
        ],
        [
            'city' => 'Amsterdam',
            'region' => 'North Holland',
            'country' => 'NL',
            'location' => '52.3676,4.9041',
            'organization' => 'AS64520 Demo Telecom NL',
            'postal_code' => '1012',
            'timezone' => 'Europe/Amsterdam',
        ],
        [
            'city' => 'Berlin',
            'region' => 'Berlin',
            'country' => 'DE',
            'location' => '52.5200,13.4050',
            'organization' => 'AS64530 Example ISP DE',
            'postal_code' => '10115',
            'timezone' => 'Europe/Berlin',
        ],
        [
            'city' => 'Paris',
            'region' => 'Île-de-France',
            'country' => 'FR',
            'location' => '48.8566,2.3522',
            'organization' => 'AS64540 Demo Fibre FR',
            'postal_code' => '75001',
            'timezone' => 'Europe/Paris',
        ],
        [
            'city' => 'New York',
            'region' => 'New York',
            'country' => 'US',
            'location' => '40.7128,-74.0060',
            'organization' => 'AS64550 Example Cable US',
            'postal_code' => '10001',
            'timezone' => 'America/New_York',
        ],
        [
            'city' => 'San Francisco',
            'region' => 'California',
            'country' => 'US',
            'location' => '37.7749,-122.4194',
            'organization' => 'AS64551 Demo Broadband US',
            'postal_code' => '94105',
            'timezone' => 'America/Los_Angeles',
        ],
        [
            'city' => 'Toronto',
            'region' => 'Ontario',
            'country' => 'CA',
            'location' => '43.6532,-79.3832',
            'organization' => 'AS64560 Example ISP CA',
            'postal_code' => 'M5H',
            'timezone' => 'America/Toronto',
        ],
        [
            'city' => 'Sydney',
            'region' => 'New South Wales',
            'country' => 'AU',
            'location' => '-33.8688,151.2093',
            'organization' => 'AS64570 Demo Net AU',
            'postal_code' => '2000',
            'timezone' => 'Australia/Sydney',
        ],
        [
            'city' => 'Tokyo',
            'region' => 'Tokyo',
            'country' => 'JP',
            'location' => '35.6762,139.6503',
            'organization' => 'AS64580 Example Telecom JP',
            'postal_code' => '100-0001',
            'timezone' => 'Asia/Tokyo',
        ],
    ];

    $profile = $faker->randomElement($profiles);
    // TEST-NET-3 (RFC 5737) — documentation-only public range, safe for demos
    $ip = sprintf('203.0.113.%d', $faker->numberBetween(1, 254));
    $octets = array_map('intval', explode('.', $ip));

    // Jitter city-center coords so seeds are not exact public map pins
    list($baseLat, $baseLon) = array_map('floatval', explode(',', $profile['location']));
    $location = sprintf(
        '%.4f,%.4f',
        $baseLat + $faker->randomFloat(4, -0.05, 0.05),
        $baseLon + $faker->randomFloat(4, -0.05, 0.05)
    );

    $hostname = sprintf(
        'host-%d-%d-%d-%d.example.invalid',
        $octets[0] % 200 + 1,
        $octets[1] % 200 + 1,
        $octets[2] % 200 + 1,
        $octets[3] % 200 + 1
    );
    if (! $faker->boolean(85)) {
        $hostname = 'N/A';
    }

    $lastIpChange = (int) $faker->dateTimeBetween('-6 months')->format('U');

    return [
        'ip' => $ip,
        'hostname' => $hostname,
        'city' => $profile['city'],
        'region' => $profile['region'],
        'country' => $profile['country'],
        'location' => $location,
        'organization' => $profile['organization'],
        'postal_code' => $profile['postal_code'],
        'timezone' => $profile['timezone'],
        'last_update' => $lastIpChange,
        'provider' => $faker->randomElement(['ipinfo', 'maxmind-geolite']),
        'geo_applied_at' => $lastIpChange,
    ];
});
