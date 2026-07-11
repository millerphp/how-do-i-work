<?php

namespace App\Http\Controllers;

class PostController
{
    public function index(): string
    {
        return 'index';
    }

    public function dashboard(): string
    {
        return 'dashboard';
    }

    public function store(): string
    {
        return 'store';
    }

    public function latest(): string
    {
        return 'latest';
    }
}
