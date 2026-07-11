<?php

namespace App\Blog;

use App\Models\Model;

class Post extends Model implements Publishable
{
    use Timestamps;

    public string $title = '';

    protected int $views = 0;

    /** @var list<string> */
    private array $tags = [];

    public function __construct(private Author $author) {}

    /** @return bool */
    public function publish(): bool
    {
        return true;
    }

    protected function slug(string $value): string
    {
        return $value;
    }

    private function secret(): void {}
}
