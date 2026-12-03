<?php

namespace Luany\Lphp;

/**
 * The compiled PHP and where it differs from the source: for each line, the
 * columns where a Portuguese word became a PHP keyword (the editor maps
 * positions between the .lphp and the generated .php with it).
 */
final class Result
{
    /**
     * @param array<int, list<array{column: int, from: string, to: string}>> $shifts
     */
    public function __construct(
        public readonly string $php,
        public readonly array $shifts,
        /** @var list<array{line: int, message: string}> */
        public readonly array $warnings = [],
    ) {
    }

    /** Column in the generated .php for a column of the .lphp on the same line. */
    public function toPhpColumn(int $line, int $column): int
    {
        $result = $column;
        foreach ($this->shifts[$line] ?? [] as $shift) {
            if ($shift['column'] < $column) {
                $result += strlen($shift['to']) - strlen($shift['from']);
            }
        }

        return $result;
    }
}
