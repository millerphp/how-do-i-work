<?php

namespace App\Graph;

class A
{
    public function run(): void
    {
        B::help();
    }
}

class B
{
    public static function help(): void {}
}
