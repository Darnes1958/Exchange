<?php

namespace App\Database;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Processors\SqlServerProcessor;

class SqlServerOdbcProcessor extends SqlServerProcessor
{
    public function processSelect(Builder $query, $results)
    {
        foreach ($results as $key => $row) {
            $results[$key] = $this->decodeRow($row);
        }

        return $results;
    }

    private function decodeRow(mixed $row): mixed
    {
        if (is_array($row)) {
            foreach ($row as $column => $value) {
                $row[$column] = $this->decodeValue($value);
            }

            return $row;
        }

        if (is_object($row)) {
            foreach (get_object_vars($row) as $column => $value) {
                $row->{$column} = $this->decodeValue($value);
            }
        }

        return $row;
    }

    private function decodeValue(mixed $value): mixed
    {
        if (! is_string($value) || $value === '') {
            return $value;
        }

        if (preg_match('//u', $value) === 1) {
            return $value;
        }

        $decoded = @iconv('CP1256', 'UTF-8//IGNORE', $value);

        return is_string($decoded) && $decoded !== '' && preg_match('//u', $decoded) === 1
            ? $decoded
            : $value;
    }
}
