<?php

namespace App\Enums;

enum Plan: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function price(): float
    {
        return (float) config("plans.{$this->value}.price");
    }

    public function durationDays(): int
    {
        return (int) config("plans.{$this->value}.duration_days");
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
