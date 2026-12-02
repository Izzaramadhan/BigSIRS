<?php

namespace App\Models\Concerns;

use App\Support\SimrsBasicDataConnection;

trait UsesBasicDataConnection
{
    public function getConnectionName(): ?string
    {
        return SimrsBasicDataConnection::forTable($this->getTable());
    }
}
