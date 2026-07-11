<?php

namespace App\Graph;

class Service
{
    public function do(): void {}
}

class Consumer
{
    public function __construct(private Service $service) {}

    public function handle(): void
    {
        $this->service->do();
    }
}
