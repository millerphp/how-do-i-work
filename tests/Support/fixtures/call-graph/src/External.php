<?php

namespace App\Graph;

use Some\Vendor\Client;

class Caller
{
    public function __construct(private Client $client) {}

    public function ping(): void
    {
        $this->client->connect();
    }
}
