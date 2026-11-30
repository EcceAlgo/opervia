<?php

namespace App\Service;

use Symfony\Component\String\UnicodeString;
use Symfony\Contracts\Cache\{CacheInterface, ItemInterface};
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class FrenchAddressLookup
{
    public const POSTAL_CODE = '/^[0-9]{5}$/D';

    public function __construct(private readonly HttpClientInterface $http, private readonly CacheInterface $cache)
    {
    }

    public function matchesMunicipality(string $postalCode, string $city): bool
    {
        if (!preg_match(self::POSTAL_CODE, $postalCode)) {
            return false;
        }

        $municipalities = $this->cache->get('address.fr.municipalities.'.$postalCode, function (ItemInterface $item) use ($postalCode): array {
            $rows = $this->get('https://geo.api.gouv.fr/communes', ['codePostal' => $postalCode, 'fields' => 'nom']);
            if (!array_is_list($rows) || count(array_column($rows, 'nom')) !== count($rows)) {
                throw new \UnexpectedValueException('Unexpected municipality response.');
            }
            $item->expiresAfter(86400);

            return array_column($rows, 'nom');
        });

        $key = self::cityKey($city);
        foreach ($municipalities as $municipality) {
            if ($key === self::cityKey($municipality)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{label: string, street: string, postalCode: string, city: string}> */
    public function suggestions(string $query): array
    {
        $data = $this->get('https://data.geopf.fr/geocodage/search', ['q' => $query, 'index' => 'address', 'limit' => 5]);
        $features = $data['features'] ?? null;
        if (!is_array($features)) {
            throw new \UnexpectedValueException('Unexpected address response.');
        }
        $suggestions = [];
        foreach ($features as $feature) {
            $address = $feature['properties'] ?? [];
            if (!in_array($address['type'] ?? null, ['housenumber', 'street', 'locality'], true) ||
                !isset($address['label'], $address['name'], $address['postcode'], $address['city']) ||
                !preg_match(self::POSTAL_CODE, $address['postcode'])) {
                continue;
            }
            $suggestions[] = [
                'label' => $address['label'], 'street' => $address['name'],
                'postalCode' => $address['postcode'], 'city' => $address['city'],
            ];
        }

        return $suggestions;
    }

    private function get(string $url, array $query): array
    {
        return $this->http->request('GET', $url, [
            'query' => $query, 'timeout' => 2.5, 'max_duration' => 3, 'max_redirects' => 0,
            'headers' => ['Accept' => 'application/json'],
        ])->toArray();
    }

    private static function cityKey(string $city): string
    {
        return (new UnicodeString($city))->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', '')->toString();
    }
}
