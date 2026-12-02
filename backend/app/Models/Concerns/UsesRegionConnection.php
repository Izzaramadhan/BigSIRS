<?php

namespace App\Models\Concerns;

use App\Support\SimrsRegionConnection;

trait UsesRegionConnection
{
    public function getConnectionName(): ?string
    {
        return SimrsRegionConnection::forTable($this->getTable());
    }
}
