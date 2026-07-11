<?php

namespace App\Blog;

class Page implements Publishable
{
    public function publish(): bool
    {
        return false;
    }
}
