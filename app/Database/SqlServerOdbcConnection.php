<?php

namespace App\Database;

use Illuminate\Database\SqlServerConnection;

class SqlServerOdbcConnection extends SqlServerConnection
{
    protected function escapeString($value)
    {
        return "N'".str_replace("'", "''", $value)."'";
    }

    protected function getDefaultPostProcessor()
    {
        return new SqlServerOdbcProcessor;
    }
}
