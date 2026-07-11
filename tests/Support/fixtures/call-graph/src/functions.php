<?php

namespace App\Graph;

function helper(): void {}

function usesHelper(): void
{
    helper();
    strlen('external builtin');
}
