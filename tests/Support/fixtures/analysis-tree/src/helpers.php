<?php

namespace App\Support;

function slugify(string $value): string
{
    return strtolower($value);
}
