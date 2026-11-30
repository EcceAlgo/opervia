<?php

namespace App\Tests\Service;

use App\Service\FrenchAddressLookup;
use App\Tests\Support\FrenchAddressHttpClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

final class FrenchAddressLookupTest extends TestCase
{
    public function testCommuneMatchingDoesNotDependOnAnIndexedStreet(): void
    {
        $client = FrenchAddressHttpClient::create();
        $lookup = new FrenchAddressLookup($client, new ArrayAdapter());

        self::assertFalse($lookup->matchesMunicipality('59A00', 'Lille'));
        self::assertSame(0, $client->getRequestsCount());
        self::assertTrue($lookup->matchesMunicipality('92260', 'FONTENAY AUX ROSES'));
        self::assertFalse($lookup->matchesMunicipality('92260', 'Paris'));
        self::assertSame(1, $client->getRequestsCount());
        self::assertSame('59000', $lookup->suggestions('14 rue de Lille')[0]['postalCode']);
    }

    public function testUnavailableMunicipalitiesAreNotReportedAsAMismatch(): void
    {
        $lookup = new FrenchAddressLookup(new MockHttpClient(new MockResponse('Unavailable', ['http_code' => 503])), new ArrayAdapter());
        $this->expectException(ExceptionInterface::class);
        $lookup->matchesMunicipality('59000', 'Lille');
    }
}
