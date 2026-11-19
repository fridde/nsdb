<?php

namespace App\Utils;

use App\Settings;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class BusBooker
{
    private const string BUS_ROUTES_PATH = '/data/bus_routes.json';

    public function __construct(
        private readonly HttpClientInterface $client,
        private readonly Settings            $settings,
        private readonly string              $baseUrl,
        private readonly string              $apiKey,
        private readonly int                 $customerNr
    )
    {
    }

    public function getBookedTrips(): array
    {
        $query = [
            'auth' => $this->apiKey,
            'head' => [
                'customerNo' => $this->customerNr,
                'id' => $this->settings->get('last_bus_order_id')
            ]
        ];

        $response = $this->client->request('GET', $this->baseUrl . '/api/syncRequest', ['query' => $query]);

        return [];
    }


}