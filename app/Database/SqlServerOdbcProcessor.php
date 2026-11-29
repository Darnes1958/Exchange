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

        if (preg_match('//u', $value) === 1 && ! preg_match('/[\x80-\xFF]/', $value)) {
            return $value;
        }

        if (preg_match('//u', $value) === 1 && preg_match('/[\xD8-\xDB][\x80-\xBF]/', $value)) {
            return $value;
        }

        $decoded = @iconv('CP1256', 'UTF-8', $value);

        return is_string($decoded) && $decoded !== '' ? $decoded : $value;
    }
}
