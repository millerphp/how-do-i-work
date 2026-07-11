<?php

namespace App\Blog;

interface Publishable
{
    public function publish(): bool;
}
