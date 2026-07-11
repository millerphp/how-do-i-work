<?php

namespace App\Http\Controllers;

class PhotoController
{
    public function index(): string
    {
        return 'index';
    }

    public function create(): string
    {
        return 'create';
    }

    public function store(): string
    {
        return 'store';
    }

    public function show(string $id): string
    {
        return 'show';
    }

    public function edit(string $id): string
    {
        return 'edit';
    }

    public function update(string $id): string
    {
        return 'update';
    }

    public function destroy(string $id): string
    {
        return 'destroy';
    }
}
