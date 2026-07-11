<?php

namespace App\Enums;

/**
 * The visibility modifier of a class-member Symbol (Method / Property).
 */
enum Visibility: string
{
    case Public = 'public';
    case Protected = 'protected';
    case Private = 'private';
}
