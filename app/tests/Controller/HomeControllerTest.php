<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HomeControllerTest extends WebTestCase
{
    public function testHomePage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains(
            'h1',
            'Pilotez vos prestations de nettoyage, simplement.'
        );
        self::assertSelectorTextContains('#apercu figcaption', 'Aperçu illustratif');
    }
}
