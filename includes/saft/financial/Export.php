<?php
// Copyright (c) 2026 Danosoft ApS
// 20261206 CDX/ASR Authenticate financial export requests and download only validated XML.
// 20261212 CDX/AST Stream ledger rows through a cursor and write the file inside the read-only snapshot.

require_once __DIR__ . '/Data.php';
require_once __DIR__ . '/Repository.php';
require_once __DIR__ . '/Xml.php';

/** Request validation and database access for the existing financial export action. */
final class SaftFinancialExport
{
    /** @return array{year:int,start:string,end:string,standardVersion:string} */
    public static function authorize(string $method, array $request, array $session, ?string $tenant = null): array
    {
        if ($method !== 'POST') {
            throw new InvalidArgumentException('SAF-T skal oprettes fra rapportens formular.');
        }
        $token = $request['saft_token'] ?? null;
        $expected = $session['saft_financial_token'] ?? null;
        if (!is_string($token) || !is_string($expected) || $expected === '' || !hash_equals($expected, $token)) {
            throw new InvalidArgumentException('Formularen er udløbet. Åbn SAF-T-rapporten igen.');
        }
        if ($tenant !== null && ($session['saft_financial_tenant'] ?? null) !== $tenant) {
            throw new InvalidArgumentException('Regnskabet er skiftet. Åbn SAF-T-rapporten igen.');
        }
        return SaftFinancialData::selection($request);
    }

    /**
     * Read-only repeatable snapshot, released before the file is returned to the browser.
     * Authentication and finans.regnskab read permission are enforced by the calling controller.
     *
     * @param array{year:int,start:string,end:string,standardVersion:string} $selection
     * @return DOMDocument Validated XML; no public file and no account data written back.
     */
    public static function generate(array $selection, string $dbType, string $version, string $user, string $encoding): DOMDocument
    {
        return self::read($selection, $dbType, $version, $user, $encoding, static fn(array $data) => (new SaftFinancialXml())->build($data));
    }

    /** @param array{year:int,start:string,end:string,standardVersion:string} $selection @return string Validated private file; caller owns unlink in finally. */
    public static function generateFile(array $selection, string $dbType, string $version, string $user, string $encoding): string
    {
        return self::read($selection, $dbType, $version, $user, $encoding, static fn(array $data) => (new SaftFinancialXml())->writeFile($data));
    }

    /**
     * Ledger rows are re-read per pass, so the writer runs inside the snapshot; the transaction
     * always ends before the result is returned.
     *
     * @param array{year:int,start:string,end:string,standardVersion:string} $selection
     * @param Closure(array<string,mixed>):(string|DOMDocument) $write
     * @return string|DOMDocument What $write returns.
     */
    private static function read(array $selection, string $dbType, string $version, string $user, string $encoding, Closure $write)
    {
        $connection = db_query_connection(false);
        $mysql = in_array($dbType, ['mysql', 'mysqli'], true);
        // The connection's actual charset can differ from the tenant configuration.
        $encoding = $mysql ? mysqli_character_set_name($connection) : pg_client_encoding($connection);
        $encoding = match (strtoupper($encoding)) {
            'UTF8', 'UTF8MB4', 'UTF8MB3' => 'UTF-8',
            'LATIN9' => 'ISO-8859-15',
            'LATIN1' => $mysql ? 'Windows-1252' : 'ISO-8859-1',
            default => $encoding,
        };
        $execute = static function (string $sql) use ($connection, $mysql) {
            try {
                $result = $mysql ? mysqli_query($connection, $sql) : pg_query($connection, $sql);
            } catch (Throwable $error) {
                error_log('SAF-T database error: ' . $error->getMessage());
                throw new RuntimeException('SAF-T kunne ikke læse regnskabsdata. Se serverens fejllog.', 0, $error);
            }
            if ($result === false) {
                throw new RuntimeException('SAF-T kunne ikke læse regnskabsdata. Se serverens fejllog.');
            }
            return $result;
        };
        $query = static function (string $sql) use ($execute, $mysql): array {
            $result = $execute($sql);
            $rows = [];
            while ($row = $mysql ? mysqli_fetch_assoc($result) : pg_fetch_assoc($result)) {
                $rows[] = $row;
            }
            if ($mysql) {
                mysqli_free_result($result);
            } else {
                pg_free_result($result);
            }
            return $rows;
        };
        $cursor = 0;
        // Bounded reads: a PostgreSQL cursor fetched in batches, or an unbuffered MySQL result.
        // No other query runs on the connection while a pass is being consumed.
        $active = null;
        $stream = static function (string $sql) use ($execute, $connection, $mysql, &$cursor, &$active): Generator {
            if ($mysql) {
                try {
                    $result = mysqli_query($connection, $sql, MYSQLI_USE_RESULT);
                } catch (Throwable $error) {
                    error_log('SAF-T database error: ' . $error->getMessage());
                    throw new RuntimeException('SAF-T kunne ikke læse regnskabsdata. Se serverens fejllog.', 0, $error);
                }
                if ($result === false) {
                    throw new RuntimeException('SAF-T kunne ikke læse regnskabsdata. Se serverens fejllog.');
                }
                $active = $result;
                while ($row = mysqli_fetch_assoc($result)) {
                    yield $row;
                }
                mysqli_free_result($result);
                $active = null;
                return;
            }
            // An abandoned pass leaves its cursor open; ROLLBACK closes it.
            $name = 'saft_entries_' . ++$cursor;
            $execute("DECLARE $name NO SCROLL CURSOR FOR $sql");
            do {
                $result = $execute("FETCH FORWARD 2000 FROM $name");
                $count = pg_num_rows($result);
                while ($row = pg_fetch_assoc($result)) {
                    yield $row;
                }
                pg_free_result($result);
            } while ($count > 0);
            $execute("CLOSE $name");
        };
        if ($mysql) {
            $execute('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $execute('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        } else {
            $execute('BEGIN TRANSACTION ISOLATION LEVEL REPEATABLE READ READ ONLY');
        }
        try {
            return $write(SaftFinancialData::prepare(SaftFinancialRepository::read($query, $selection, $stream), $selection, $version, $user, $encoding));
        } finally {
            if ($active !== null) {
                mysqli_free_result($active);
            }
            $execute('ROLLBACK');
        }
    }
}
