<?php

namespace App\Services;

/**
 * A plain service class — must NOT be misdetected as a data Model, even though it
 * mentions models and has a relationship-shaped method name.
 */
class PostService
{
    public function comments(): array
    {
        return [];
    }
}
