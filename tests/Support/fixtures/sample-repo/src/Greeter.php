<?php

namespace Fixture\SampleRepo;

class Greeter
{
    public function greet(string $name): string
    {
        return "Hello, {$name}!";
    }
}
