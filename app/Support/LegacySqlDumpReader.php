<?php

namespace App\Support;

use Generator;
use RuntimeException;

class LegacySqlDumpReader
{
    /**
     * @return list<string>
     */
    public function tableNames(string $path): array
    {
        $file = fopen($path, 'rb');
        if ($file === false) {
            throw new RuntimeException('Unable to open the SQL dump.');
        }

        $tables = [];
        try {
            while (($line = fgets($file)) !== false) {
                if (preg_match(
                    '/^\s*CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?\s+`?([A-Za-z0-9_]+)`?/i',
                    $line,
                    $matches,
                )) {
                    $tables[] = strtolower($matches[1]);
                }
            }
        } finally {
            fclose($file);
        }

        return array_values(array_unique($tables));
    }

    /**
     * @return Generator<array{table: string, row: array<string, string|null>}>
     */
    public function rows(string $path, array $redactedColumns = []): Generator
    {
        $file = fopen($path, 'rb');
        if ($file === false) {
            throw new RuntimeException('Unable to open the SQL dump.');
        }

        $statement = '';
        try {
            while (($line = fgets($file)) !== false) {
                if ($statement === '' && ! preg_match('/^\s*INSERT\s+INTO\b/i', $line)) {
                    continue;
                }

                $statement .= $line;
                if (! str_ends_with(rtrim($statement), ';')) {
                    continue;
                }

                foreach ($this->parseStatement($statement, $redactedColumns) as $record) {
                    yield $record;
                }
                $statement = '';
            }
        } finally {
            fclose($file);
        }

        if (trim($statement) !== '') {
            throw new RuntimeException('The SQL dump ends with an incomplete INSERT statement.');
        }
    }

    /**
     * @return Generator<array{table: string, row: array<string, string|null>}>
     */
    private function parseStatement(string $statement, array $redactedColumns): Generator
    {
        if (! preg_match(
            '/^\s*INSERT\s+INTO\s+`([A-Za-z0-9_]+)`\s*\((.*?)\)\s*VALUES\s*(.*);\s*$/is',
            $statement,
            $matches,
        )) {
            throw new RuntimeException('The SQL dump contains an INSERT statement with an unsupported format.');
        }

        preg_match_all('/`([^`]+)`/', $matches[2], $columnMatches);
        $columns = $columnMatches[1];
        if ($columns === []) {
            throw new RuntimeException('The SQL dump contains an INSERT statement without explicit column names.');
        }
        $redactedIndexes = [];
        foreach ($columns as $index => $column) {
            if (in_array(strtolower($column), $redactedColumns[strtolower($matches[1])] ?? [], true)) {
                $redactedIndexes[$index] = true;
            }
        }

        foreach ($this->parseTuples($matches[3], $redactedIndexes) as $values) {
            if (count($values) !== count($columns)) {
                throw new RuntimeException('The SQL dump contains an INSERT row with a mismatched column count.');
            }

            $row = array_combine($columns, $values);
            if ($row === false) {
                throw new RuntimeException('The SQL dump contains an invalid INSERT row.');
            }

            yield [
                'table' => strtolower($matches[1]),
                'row' => $row,
            ];
        }
    }

    /**
     * @return Generator<list<string|null>>
     */
    private function parseTuples(string $values, array $redactedIndexes): Generator
    {
        $length = strlen($values);
        $offset = 0;

        while ($offset < $length) {
            while ($offset < $length && (ctype_space($values[$offset]) || $values[$offset] === ',')) {
                $offset++;
            }
            if ($offset >= $length) {
                break;
            }
            if ($values[$offset] !== '(') {
                throw new RuntimeException('The SQL dump contains an invalid INSERT row.');
            }

            $offset++;
            $fields = [];
            $field = '';
            $fieldIndex = 0;
            $inString = false;
            $escaped = false;
            $redacted = isset($redactedIndexes[$fieldIndex]);

            while ($offset < $length) {
                $character = $values[$offset];
                if ($inString) {
                    if (! $redacted) {
                        $field .= $character;
                    }
                    if ($escaped) {
                        $escaped = false;
                    } elseif ($character === '\\') {
                        $escaped = true;
                    } elseif ($character === "'") {
                        if ($offset + 1 < $length && $values[$offset + 1] === "'") {
                            $field .= $values[++$offset];
                        } else {
                            $inString = false;
                        }
                    }
                    $offset++;

                    continue;
                }

                if ($character === "'") {
                    $inString = true;
                if (! $redacted) {
                    $field .= $character;
                }
                } elseif ($character === ',') {
                $fields[] = $redacted ? null : $this->decodeValue($field);
                    $field = '';
                $fieldIndex++;
                $redacted = isset($redactedIndexes[$fieldIndex]);
                } elseif ($character === ')') {
                $fields[] = $redacted ? null : $this->decodeValue($field);
                    $offset++;
                    break;
                } else {
                    if (! $redacted) {
                        $field .= $character;
                    }
                }
                $offset++;
            }

            if ($inString || $offset > $length) {
                throw new RuntimeException('The SQL dump contains an unterminated value.');
            }

            yield $fields;
        }
    }

    private function decodeValue(string $value): ?string
    {
        $value = trim($value);
        if (strcasecmp($value, 'NULL') === 0) {
            return null;
        }
        if (! str_starts_with($value, "'") || ! str_ends_with($value, "'")) {
            return $value;
        }

        $raw = substr($value, 1, -1);
        $decoded = '';
        $length = strlen($raw);
        for ($offset = 0; $offset < $length; $offset++) {
            $character = $raw[$offset];
            if ($character === "'" && $offset + 1 < $length && $raw[$offset + 1] === "'") {
                $decoded .= "'";
                $offset++;

                continue;
            }
            if ($character !== '\\' || $offset + 1 >= $length) {
                $decoded .= $character;

                continue;
            }

            $next = $raw[++$offset];
            $decoded .= match ($next) {
                '0' => "\0",
                'b' => "\x08",
                'n' => "\n",
                'r' => "\r",
                't' => "\t",
                'Z' => "\x1a",
                default => $next,
            };
        }

        return $decoded;
    }
}
