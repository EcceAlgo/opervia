<?php

namespace App\Tests\Support;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FrenchAddressHttpClient
{
    public static function create(): MockHttpClient
    {
        return new MockHttpClient(static function (string $method, string $url): MockResponse {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $host = parse_url($url, PHP_URL_HOST);
            if ($method !== 'GET') {
                throw new \LogicException('Unexpected mock HTTP method.');
            }
            if ($host === 'geo.api.gouv.fr') {
                $body = match ($query['codePostal'] ?? '') {
                    '59000' => [['nom' => 'Lille']],
                    '21000' => [['nom' => 'Dijon']],
                    '92260' => [['nom' => 'Fontenay-aux-Roses']],
                    default => [],
                };
            } elseif ($host === 'data.geopf.fr') {
                $body = ['features' => [[
                    'properties' => ['type' => 'housenumber', 'label' => '14 rue de Lille 59000 Lille',
                        'name' => '14 rue de Lille', 'postcode' => '59000', 'city' => 'Lille'],
                ]]];
            } else {
                throw new \LogicException('Unexpected mock HTTP host.');
            }

            return new MockResponse(json_encode($body, JSON_THROW_ON_ERROR));
        });
    }
}
