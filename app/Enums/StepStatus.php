<?php

namespace App\Enums;

enum StepStatus: string
{
    case Waiting = 'waiting';
    case Running = 'running';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Not started',
            self::Running => 'In progress',
            self::Done => 'Completed',
        };
    }
}
