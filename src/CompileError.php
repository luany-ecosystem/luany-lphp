<?php

namespace Luany\Lphp;

/** A .lphp that cannot be compiled — always with the .lphp file and line. */
final class CompileError extends \RuntimeException
{
    public function __construct(string $message, public readonly string $sourcePath, public readonly int $sourceLine)
    {
        parent::__construct("{$message} in {$sourcePath} on line {$sourceLine}");
    }
}
