<?php

namespace App\Graph;

interface Notifier
{
    public function notify(): void;
}

class SmsNotifier implements Notifier
{
    public function notify(): void {}
}

class EmailNotifier implements Notifier
{
    public function notify(): void {}
}

class Dispatcher
{
    public function __construct(private Notifier $notifier) {}

    public function fire(): void
    {
        $this->notifier->notify();
    }
}
