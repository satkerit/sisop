<?php

namespace App\Events;

use App\Models\SopVersion;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SopRejected implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public SopVersion $version,
        public User $actor,
        public string $rejectionNote,
    ) {}
}
