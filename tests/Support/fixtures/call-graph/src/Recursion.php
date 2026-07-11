<?php

namespace App\Graph;

class Recursive
{
    public function loop(int $n): void
    {
        if ($n > 0) {
            $this->loop($n - 1);
        }
    }
}
