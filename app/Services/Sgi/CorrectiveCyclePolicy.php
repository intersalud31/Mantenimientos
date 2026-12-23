<?php

namespace App\Services\Sgi;

/** Identifies the plans affected by an independent corrective intervention. */
final class CorrectiveCyclePolicy
{
    public function affects(string $intervention): bool
    {
        return in_array($intervention, ['M Preventivo', 'Mantenimiento preventivo'], true);
    }
}
