<?php

namespace App\Graph;

class Dynamic
{
    public function call(object $obj, string $method): void
    {
        $obj->$method();
    }
}
