<?php

namespace App\Database;

use Illuminate\Database\PostgresConnection as BaseConnection;

class PostgresConnection extends BaseConnection
{
    protected function getDefaultQueryGrammar()
    {
        return new PostgresGrammar($this);
    }
}
