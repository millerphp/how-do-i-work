<?php

namespace App\Graph;

class Widget
{
    public function render(): void {}
}

class Renderer
{
    public function draw(): void
    {
        (new Widget)->render();
    }
}

class Assembler
{
    public function assemble(): void
    {
        $widget = new Widget;
        $widget->render();
    }
}
