<?php

namespace App\Actions\TaskFlow;

final readonly class PendingInvitation
{
    public function __construct(public int $id, public string $email, public string $secret) {}
}
