<?php

namespace App\Exceptions;

use App\Enums\SopVersionStatus;

class InvalidStatusTransitionException extends ConflictException
{
    public static function between(SopVersionStatus $from, SopVersionStatus $to): self
    {
        return new self("Transisi status tidak diizinkan: {$from->label()} -> {$to->label()}.");
    }
}
