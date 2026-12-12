<?php
// --- includes/saftImport/SaftValidationException.php --- ver 5.1.1 --- 2026-12-12 ---
// Copyright (c) 2026 Danosoft ApS
// SPDX-License-Identifier: GPL-2.0-or-later
// 20261128 CL/LH Add structured validation exception for Danish SAF-T import reader.
// 20261212 CDX/AST Report structured SAF-T validation failures.

/**
 * Thrown by SaftReader when a SAF-T file fails version/namespace detection or XSD validation.
 */
final class SaftValidationException extends RuntimeException
{
    /** @var list<array{line: int, column: int, code: int, message: string}> */
    private array $errors;

    private int $totalErrors;

    private ?string $version;

    /**
     * @param string $message Summary message describing why validation failed.
     * @param list<array{line: int, column: int, code: int, message: string}> $errors First validation errors (capped).
     * @param int $totalErrors Total number of errors collected before capping.
     * @param string|null $version Detected SAF-T version, or null if not detected.
     */
    public function __construct(
        string $message,
        array $errors = array(),
        int $totalErrors = 0,
        ?string $version = null
    ) {
        parent::__construct($message);
        $this->errors = $errors;
        $this->totalErrors = $totalErrors > 0 ? $totalErrors : count($errors);
        $this->version = $version;
    }

    /**
     * First validation errors (capped by the reader's maxErrors limit).
     *
     * @return list<array{
     *   line: int,       Source line number (0 when unavailable).
     *   column: int,     Source column number (0 when unavailable).
     *   code: int,       libxml or reader error code (0 for reader-level refusals).
     *   message: string, Human-readable error message.
     * }>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }

    /**
     * Total number of validation errors observed before capping.
     */
    public function getTotalErrors(): int
    {
        return $this->totalErrors;
    }

    /**
     * Detected SAF-T version ('1.0', '2.0', '2.1'), or null if detection failed.
     */
    public function getVersion(): ?string
    {
        return $this->version;
    }
}
