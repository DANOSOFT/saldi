<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/restoreDumpCheck.php';

/**
 * A stream that stores at most $capacity bytes and takes at most 3 bytes per write, to test short and failing writes.
 * With $stall, every write that stored something is followed by one that stores nothing, so one fwrite() returns a short
 * positive count (PHP calls stream_write() again inside one fwrite() until it gets 0) and the next fwrite() goes on.
 */
final class restoreDumpCheckShortStream
{
    /** @var resource|null */
    public $context;
    public static int $capacity = 0;
    public static string $stored = '';
    public static bool $stall = false;
    private static bool $stalled = true;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        self::$stored = '';
        self::$stalled = true;
        return true;
    }

    public function stream_write(string $data): int
    {
        if (self::$stall && !self::$stalled) {
            self::$stalled = true;
            return 0;
        }
        $n = min(3, strlen($data), self::$capacity - strlen(self::$stored));
        if ($n <= 0) return 0;
        self::$stored .= substr($data, 0, $n);
        self::$stalled = false;
        return $n;
    }
}

/**
 * restore_dump_check_*() decide, before admin/restore.php drops a ledger, whether psql may load a backup:
 * psql runs backslash commands from the file outside COPY data, so only SQL and COPY ... FROM stdin data pass.
 */
final class restoreDumpCheck extends TestCase
{
    /**
     * Runs the check over a dump given as text.
     *
     * @return array{0: bool, 1: string, 2: string} accepted, the work file text, the reason for a refusal
     */
    private function check(string $dump): array
    {
        $state = restore_dump_check_start();
        $out = '';
        foreach (preg_split('/(?<=\n)/', $dump, -1, PREG_SPLIT_NO_EMPTY) as $line) {
            $r = restore_dump_check_line($state, $line);
            if ($r === false) return array(false, $out, $state['error']);
            $out .= $r;
        }
        $ok = restore_dump_check_end($state);
        return array($ok, $out, $state['error']);
    }

    private function saldiDump(string $middle = ''): string
    {
        return "--\n-- PostgreSQL database dump\n--\n\n"
            . "\\restrict MvQdvmV3Sl6i0FEDlh84nKMg5Ro36ZXQQp4hwMjPnuJGF2SB0Fo09MpUUJJ7KkK\n\n"
            . "SET statement_timeout = 0;\nSET client_encoding = 'UTF8';\nSET standard_conforming_strings = on;\n"
            . "SELECT pg_catalog.set_config('search_path', '', false);\n"
            . "CREATE FUNCTION public.update_modtime_column() RETURNS trigger\n    LANGUAGE plpgsql\n    AS \$\$\nBEGIN\n   NEW.modtime = now();\n   RETURN NEW;\nEND;\n\$\$;\n"
            . "CREATE TABLE public.adresser (\n    id integer NOT NULL,\n    firmanavn text,\n    \"user\" text DEFAULT 'a;b'::text\n);\n"
            . "COMMENT ON TABLE public.adresser IS 'it''s; fine';\n"
            . "COPY public.adresser (id, firmanavn, \"user\") FROM stdin;\n"
            . "1\tDemo A/S\t\\N\n2\tback\\\\slash\\ttab\t\\! not a command here\n3\t\\. inside a value\tx\n\\.\n"
            . $middle
            . "SELECT pg_catalog.setval('public.adresser_id_seq', 3, true);\n"
            . "ALTER TABLE ONLY public.adresser\n    ADD CONSTRAINT adresser_pkey PRIMARY KEY (id);\n"
            . "--\n-- PostgreSQL database dump complete\n--\n\n"
            . "\\unrestrict MvQdvmV3Sl6i0FEDlh84nKMg5Ro36ZXQQp4hwMjPnuJGF2SB0Fo09MpUUJJ7KkK\n\n";
    }

    public function testAPlainSaldiBackupIsAcceptedAndPgDumpsWrapperDropped(): void
    {
        list($ok, $out, $why) = $this->check($this->saldiDump());
        $this->assertTrue($ok, $why);
        $this->assertStringNotContainsString('restrict', $out);
        $this->assertStringContainsString("2\tback\\\\slash\\ttab\t\\! not a command here\n", $out, 'COPY data is passed on unchanged');
    }

    public function testAnOlderBackupWithoutTheWrapperIsAccepted(): void
    {
        $dump = preg_replace('/^\\\\(un)?restrict .*\n/m', '', $this->saldiDump());
        list($ok, , $why) = $this->check($dump);
        $this->assertTrue($ok, $why);
    }

    public function testCrlfLinesAreAccepted(): void
    {
        list($ok, , $why) = $this->check(str_replace("\n", "\r\n", $this->saldiDump()));
        $this->assertTrue($ok, $why);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function refusedSql(): array
    {
        return array(
            'shell at line start' => array("\\! echo saldi-test\n"),
            'shell after SQL' => array("SELECT 1; \\! echo saldi-test\n"),
            'shell after a string' => array("SELECT 'a'\\! echo saldi-test\n"),
            'connect at column 0' => array("\\connect postgres\n"),
            'short connect' => array("\\c postgres\n"),
            'output to a pipe' => array("\\o | cat\n"),
            'client copy from program' => array("\\copy t from program 'echo 1'\n"),
            'set with backticks' => array("\\set x `echo 1`\n"),
            'own restrict in a statement' => array("SELECT 1\n\\restrict abc\n;\n"),
            'unrestrict with a guess after SQL' => array("SELECT 1; \\unrestrict abc\n"),
            'copy to program' => array("COPY public.adresser TO PROGRAM 'cat';\n"),
            'copy from program' => array("COPY public.adresser FROM PROGRAM 'cat';\n"),
            'copy split over lines' => array("COPY public.adresser\nTO\nPROGRAM 'cat';\n"),
            'copy of a query to a file' => array("copy (select 1) to 'saldi_test_out.txt';\n"),
            'copy from a server file' => array("COPY public.adresser FROM 'saldi_test_in.csv';\n"),
            'copy from stdin with options' => array("COPY public.adresser FROM stdin WITH (FORMAT binary);\n"),
            'two statements before copy' => array("SELECT 1; COPY public.adresser (id) FROM stdin;\n1\n\\.\n"),
            'create database' => array("CREATE DATABASE other;\n"),
            'drop database over lines' => array("drop\n  database\n  saldi_1;\n"),
            'begin atomic' => array("CREATE FUNCTION f() RETURNS int LANGUAGE sql BEGIN ATOMIC SELECT 1; END;\n"),
            'dollar after a number' => array("SELECT 1\$a\$;\n"),
            'nul byte' => array("SELECT 1;\0\\! echo saldi-test\n"),
        );
    }

    /**
     * @dataProvider refusedSql
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refusedSql')]
    public function testRefusedOutsideCopyData(string $sql): void
    {
        list($ok, , $why) = $this->check($this->saldiDump($sql));
        $this->assertFalse($ok);
        $this->assertNotSame('', $why);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function hiddenCopyStart(): array
    {
        return array(
            'inside a string' => array("SELECT '\nCOPY public.adresser (id) FROM stdin;\n' AS x;\n\\! echo saldi-test\n\\.\n"),
            'inside a quoted name' => array("SELECT 1 AS \"\nCOPY public.adresser (id) FROM stdin;\n\";\n\\! echo saldi-test\n\\.\n"),
            'inside a dollar quote' => array("SELECT \$q\$\nCOPY public.adresser (id) FROM stdin;\n\$q\$;\n\\! echo saldi-test\n\\.\n"),
            'inside a nested comment' => array("/* /* */\nCOPY public.adresser (id) FROM stdin;\n*/\n\\! echo saldi-test\n\\.\n"),
            'inside parentheses' => array("SELECT (\nCOPY public.adresser (id) FROM stdin;\n\\! echo saldi-test\n\\.\n"),
            'after an unfinished statement' => array("SELECT 1\nCOPY public.adresser (id) FROM stdin;\n\\! echo saldi-test\n\\.\n"),
        );
    }

    /**
     * A COPY line only opens a data block where psql sends it as a statement of its own.
     *
     * @dataProvider hiddenCopyStart
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('hiddenCopyStart')]
    public function testACopyLineThatPsqlDoesNotSendOpensNoDataBlock(string $sql): void
    {
        list($ok) = $this->check($this->saldiDump($sql));
        $this->assertFalse($ok);
    }

    /**
     * pg_dump 16.15 output for a table whose columns are named like key words, and a function with RETURN CASE ... END.
     */
    public function testColumnsNamedLikeKeyWordsAreAccepted(): void
    {
        $sql = "CREATE FUNCTION public.f_case(x integer) RETURNS integer\n    LANGUAGE sql\n    RETURN CASE WHEN (x > 0) THEN 1 ELSE 0 END;\n"
            . "ALTER FUNCTION public.f_case(x integer) OWNER TO postgres;\n"
            . "CREATE TABLE public.varer (\n    id integer,\n    program integer,\n    atomic integer,\n    begin integer,\n    \"case\" integer,\n    \"end\" integer\n);\n"
            . "ALTER TABLE public.varer OWNER TO postgres;\n"
            . "COMMENT ON COLUMN public.varer.program IS 'the program; not a COPY';\n"
            . "COPY public.varer (id, program, atomic, begin, \"case\", \"end\") FROM stdin;\n1\t2\t3\t4\t5\t6\n\\.\n";
        list($ok, , $why) = $this->check($this->saldiDump($sql));
        $this->assertTrue($ok, $why);
    }

    /**
     * pg_dump 16.15 output for a column whose quoted name holds a line break: the COPY header spans two lines, and its data
     * (with a NULL written as \N) is COPY data, passed on unchanged.
     */
    public function testCopyHeaderOverTwoLinesOpensTheDataBlock(): void
    {
        $sql = "CREATE TABLE public.visning (\n    id integer,\n    \"display\nlabel\" text,\n    \"x\"\"y\" text\n);\n"
            . "ALTER TABLE public.visning OWNER TO postgres;\n"
            . "COMMENT ON COLUMN public.visning.\"display\nlabel\" IS 'kolonne med linjeskift';\n"
            . "COPY public.visning (id, \"display\nlabel\", \"x\"\"y\") FROM stdin;\n"
            . "1\tDemo tekst\ta\n2\t\\N\tb\n\\.\n";
        list($ok, $out, $why) = $this->check($this->saldiDump($sql));
        $this->assertTrue($ok, $why);
        $this->assertStringContainsString("COPY public.visning (id, \"display\nlabel\", \"x\"\"y\") FROM stdin;\n1\tDemo tekst\ta\n2\t\\N\tb\n\\.\n", $out, 'header and data are passed on unchanged');
    }

    /**
     * A table with many quoted column names (here 1,600, PostgreSQL's maximum) gives a long COPY header; it is read without
     * a regular expression, so its length never makes the check refuse a valid backup. On one line and over two lines.
     */
    public function testWideCopyHeaderIsAccepted(): void
    {
        $names = array_map(static fn(int $i): string => '"Display column ' . str_repeat('x', 40) . $i . '"', range(1, 1600));
        $oneLine = 'COPY public.wide (' . implode(', ', $names) . ") FROM stdin;\n" . implode("\t", range(1, 1600)) . "\n\\.\n";
        list($ok, $out, $why) = $this->check($this->saldiDump($oneLine));
        $this->assertTrue($ok, $why);
        $this->assertStringContainsString($oneLine, $out);
        $names[800] = "\"Display\ncolumn 801\"";
        $twoLines = 'COPY public.wide (' . implode(', ', $names) . ") FROM stdin;\n" . implode("\t", range(1, 1600)) . "\n\\.\n";
        list($ok, $out, $why) = $this->check($this->saldiDump($twoLines));
        $this->assertTrue($ok, $why);
        $this->assertStringContainsString($twoLines, $out);
    }

    /**
     * pg_dump 16.15 output for a table without columns that holds one row: the COPY line has two spaces before FROM (the empty
     * column list) and the row is an empty line. Accepted and passed on unchanged.
     */
    public function testCopyOfATableWithoutColumnsIsAccepted(): void
    {
        $sql = "CREATE TABLE public.tom (\n);\n\nALTER TABLE public.tom OWNER TO postgres;\n\n"
            . "COPY public.tom  FROM stdin;\n\n\\.\n\n";
        list($ok, $out, $why) = $this->check($this->saldiDump($sql));
        $this->assertTrue($ok, $why);
        $this->assertStringContainsString("COPY public.tom  FROM stdin;\n\n\\.\n", $out, 'header and the empty row are passed on unchanged');
    }

    /**
     * restore_dump_copy_from_stdin() accepts exactly the plain form, in any case, with only spaces, tabs and the line break after it.
     *
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function copyHeaders(): array
    {
        return array(
            'plain' => array("COPY public.adresser (id, firmanavn) FROM stdin;\n", true),
            'lower case key words' => array("copy public.adresser (id) from STDIN;\r\n", true),
            'no column list' => array("COPY adresser FROM stdin;", true),
            'quoted names with quotes and a line break' => array("COPY \"s\".\"a\"\"b\" (\"x\ny\") FROM stdin; \t\n", true),
            'empty quoted name' => array("COPY public.\"\" FROM stdin;\n", false),
            'unclosed quoted name' => array("COPY public.\"adresser FROM stdin;\n", false),
            'name starting with a digit' => array("COPY 1adresser FROM stdin;\n", false),
            'two spaces' => array("COPY  adresser FROM stdin;\n", false),
            'a table without columns, as pg_dump writes it' => array("COPY public.tom  FROM stdin;\n", true),
            'three spaces before FROM' => array("COPY public.tom   FROM stdin;\n", false),
            'two spaces after a column list' => array("COPY public.adresser (id)  FROM stdin;\n", false),
            'empty column list' => array("COPY adresser () FROM stdin;\n", false),
            'something after the semicolon' => array("COPY adresser FROM stdin; x\n", false),
            'two line breaks after it' => array("COPY adresser FROM stdin;\n\n", false),
            'to stdout' => array("COPY adresser TO stdout;\n", false),
        );
    }

    /**
     * @dataProvider copyHeaders
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('copyHeaders')]
    public function testCopyFromStdinForm(string $text, bool $expected): void
    {
        $this->assertSame($expected, restore_dump_copy_from_stdin($text));
    }

    /**
     * A COPY statement over several lines opens a data block only in the plain FROM stdin form, ended by its ; at the end of a line.
     *
     * @return array<string, array{0: string}>
     */
    public static function copyOverLinesNotPlain(): array
    {
        return array(
            'to program' => array("COPY public.visning (id, \"display\nlabel\") TO PROGRAM 'cat';\n"),
            'from a file' => array("COPY public.visning (id, \"display\nlabel\") FROM 'saldi_test_in.csv';\n"),
            'with options' => array("COPY public.visning (id, \"display\nlabel\") FROM stdin WITH (FORMAT csv);\n1,a\n\\.\n"),
            'another statement after it' => array("COPY public.visning (id, \"display\nlabel\") FROM stdin; SELECT 1;\n1\ta\n\\.\n"),
            'a comment inside' => array("COPY public.visning -- note\n(id, \"display\nlabel\") FROM stdin;\n1\ta\n\\.\n"),
            'line break outside quotes' => array("COPY public.visning\n(id) FROM stdin;\n1\n\\.\n"),
        );
    }

    /**
     * @dataProvider copyOverLinesNotPlain
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('copyOverLinesNotPlain')]
    public function testCopyOverLinesInAnotherFormIsRefused(string $sql): void
    {
        list($ok, , $why) = $this->check($this->saldiDump($sql));
        $this->assertFalse($ok);
        $this->assertNotSame('', $why);
    }

    /**
     * psql 14+ keeps reading a CREATE FUNCTION|PROCEDURE ... BEGIN ATOMIC body past its ; while psql 13 ends the statement there.
     *
     * @return array<string, array{0: string}>
     */
    public static function beginAtomicBodies(): array
    {
        return array(
            'pg_dump 16.15 function' => array("CREATE FUNCTION public.f_atomic() RETURNS integer\n    LANGUAGE sql\n    BEGIN ATOMIC\n SELECT 1;\nEND;\n"),
            'create or replace procedure' => array("create or replace procedure p() language sql begin atomic insert into t values (1); end;\n"),
            'case inside the body' => array("CREATE FUNCTION f() RETURNS int LANGUAGE sql BEGIN ATOMIC SELECT CASE WHEN true THEN 1 END; END;\n"),
        );
    }

    /**
     * @dataProvider beginAtomicBodies
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('beginAtomicBodies')]
    public function testSemicolonInsideBeginAtomicIsRefused(string $sql): void
    {
        list($ok, , $why) = $this->check($this->saldiDump($sql));
        $this->assertFalse($ok);
        $this->assertStringContainsString('BEGIN ATOMIC', $why);
    }

    /**
     * pg_dump 16.15 output with backslashes inside strings, a dollar-quoted body, a quoted name and comments: text, not commands.
     */
    public function testBackslashesInsideQuotesAreAccepted(): void
    {
        $sql = "CREATE FUNCTION public.f_rx(t text) RETURNS boolean\n    LANGUAGE plpgsql\n    AS \$_\$ begin return t ~ '^\\d+\$'; end \$_\$;\n"
            . "CREATE TABLE public.sti (\n    id integer,\n    note text DEFAULT E'linje1\\nlinje2\\\\'::text,\n    \"C:\\mappe\" text\n);\n"
            . "COMMENT ON TABLE public.sti IS 'C:\\Invoices';\n"
            . "COMMENT ON COLUMN public.sti.note IS 'two backslashes before the end \\\\';\n"
            . "-- a comment with C:\\path\n"
            . "/* and C:\\path\n   over two lines */\n"
            . "SELECT 'a string\n with C:\\ on two lines';\n"
            . "SELECT 'x\n\\unrestrict abc\n';\n"
            . "COPY public.sti (id, note, \"C:\\mappe\") FROM stdin;\n1\tD:\\\\data\\\\\ttab\\there\n\\.\n";
        list($ok, , $why) = $this->check($this->saldiDump($sql));
        $this->assertTrue($ok, $why);
    }

    /**
     * An odd run of backslashes right before a quote in a plain one-line string, in a dump that declared
     * standard_conforming_strings on: the string is passed to psql as the same value in E'' form, which psql and the
     * server read the same way whatever the setting is at run time.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function rewrittenStrings(): array
    {
        return array(
            'pg_dump trailing backslash' => array("    mappe text DEFAULT 'C:\\Faktura\\'::text,\n", "    mappe text DEFAULT E'C:\\\\Faktura\\\\'::text,\n"),
            'comment ending in a backslash' => array("COMMENT ON COLUMN public.sti.mappe IS 'ends with \\';\n", "COMMENT ON COLUMN public.sti.mappe IS E'ends with \\\\';\n"),
            'three backslashes' => array("SELECT 'a\\\\\\';\n", "SELECT E'a\\\\\\\\\\\\';\n"),
            'odd run before a doubled quote' => array("SELECT 'a\\'' x';\n", "SELECT E'a\\\\'' x';\n"),
            'name right before the string' => array("SELECT text'C:\\', 'b\\';\n", "SELECT text E'C:\\\\', E'b\\\\';\n"),
            'CRLF line' => array("SELECT 'x\\';\r\n", "SELECT E'x\\\\';\r\n"),
            'pg_dump comment over two lines' => array("COMMENT ON TABLE public.t IS 'Invoice archive\nC:\\Faktura\\';\n", "COMMENT ON TABLE public.t IS E'Invoice archive\nC:\\\\Faktura\\\\';\n"),
            'two lines with CRLF' => array("SELECT 'one\r\ntwo\\';\r\n", "SELECT E'one\r\ntwo\\\\';\r\n"),
            'odd run at the start of the next line' => array("SELECT 'line one\n\\';\n", "SELECT E'line one\n\\\\';\n"),
            'odd run on the first of three lines' => array("SELECT 'a\\'' x\nmore\nend';\n", "SELECT E'a\\\\'' x\nmore\nend';\n"),
            'continued on the next line' => array("SELECT encode(convert_to('folder\\'\n'next\\n', 'UTF8'), 'hex');\n", "SELECT encode(convert_to(E'folder\\\\'\n'next\\\\n', E'UTF8'), E'hex');\n"),
            'continued after a -- comment' => array("SELECT 'a\\' -- note\n'b\\';\n", "SELECT E'a\\\\' -- note\n'b\\\\';\n"),
            'no backslash: E form all the same' => array("SELECT 'it''s', 'x'::text;\n", "SELECT E'it''s', E'x'::text;\n"),
        );
    }

    /**
     * @dataProvider rewrittenStrings
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('rewrittenStrings')]
    public function testTrailingBackslashStringIsRewrittenToTheSameValue(string $in, string $out): void
    {
        list($ok, $work, $why) = $this->check($this->saldiDump($in));
        $this->assertTrue($ok, $why);
        $this->assertStringContainsString($out, $work);
    }

    /**
     * Where a string cannot be passed on in E'' form and its end is unclear, the file is refused.
     *
     * @return array<string, array{0: string}>
     */
    public static function unclearStringEnds(): array
    {
        return array(
            'escaped quote in an E string' => array("SELECT E'it\\'s';\n"),
            'N string' => array("SELECT N'a\\';\n"),
            'unicode string' => array("SELECT U&'a\\';\n"),
            'continuing an E string' => array("SELECT E'a'\n'b\\';\n"),
        );
    }

    /**
     * @dataProvider unclearStringEnds
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('unclearStringEnds')]
    public function testUnclearStringEndIsRefused(string $sql): void
    {
        list($ok, , $why) = $this->check($this->saldiDump($sql));
        $this->assertFalse($ok);
        $this->assertStringContainsString('backslash right before a quote', $why);
    }

    /**
     * The test PostgreSQL server's settings with the characterization suite's defaults (CharacterizationEnv: host postgres,
     * user user), so the PostgreSQL tests here run in CI as that suite does; SALDI_CHAR_PGHOST, SALDI_CHAR_PGUSER and
     * SALDI_CHAR_PGPORT override them.
     *
     * @return list<string> "key=value" parts of a connection string, without dbname and password
     */
    private function pgParts(): array
    {
        $parts = array('host=' . (getenv('SALDI_CHAR_PGHOST') ?: 'postgres'), 'user=' . (getenv('SALDI_CHAR_PGUSER') ?: 'user'));
        if (getenv('SALDI_CHAR_PGPORT')) $parts[] = 'port=' . getenv('SALDI_CHAR_PGPORT');
        return $parts;
    }

    /**
     * A new connection to the test server's postgres database (password SALDI_CHAR_PGPASS, as the characterization suite).
     * The test is skipped, without trying to connect, when the pgsql extension is missing or no test server is configured
     * (neither SALDI_CHAR_PGHOST nor SALDI_CHAR_PGPASS set: a bare checkout); in CI tools/ci/check-skips.php turns such a
     * skip into a red job. A configured server that does not accept the connection fails the test, with PHP's message
     * and the password left out of it.
     *
     * @return \PgSql\Connection
     */
    private function pgConnectOrSkip()
    {
        if (!function_exists('pg_connect')) $this->markTestSkipped('pgsql extension not loaded');
        $password = $this->pgPassword();
        if (getenv('SALDI_CHAR_PGHOST') === false && $password === '') $this->markTestSkipped('no test PostgreSQL server configured (SALDI_CHAR_PGHOST or SALDI_CHAR_PGPASS)');
        $conn = implode(' ', $this->pgParts()) . ' dbname=postgres connect_timeout=3';
        if ($password !== '') $conn .= " password='" . addcslashes($password, "'\\") . "'";
        $warning = '';
        set_error_handler(function ($no, $message) use (&$warning) {
            $warning = (string) $message;
            return true;
        });
        try {
            $db = pg_connect($conn, PGSQL_CONNECT_FORCE_NEW);
        } finally {
            restore_error_handler();
        }
        if (!$db) $this->fail('the configured test PostgreSQL server (' . implode(' ', $this->pgParts()) . ') did not accept the connection: ' . ($password === '' ? $warning : str_replace($password, '***', $warning)));
        return $db;
    }

    /**
     * The psql the real-psql tests run: SALDI_CHAR_PSQL, which must name an executable file, else the first psql on PATH
     * (CI's web container has postgresql-client). The program is found before it is started, so a missing one is a skip
     * (no psql here; in CI check-skips reports it) and never a proc_open() warning; a psql that is found but does not
     * answer --version fails the test with what it wrote. PATH is searched as execvp() does (an empty entry is the
     * current folder; an unset PATH is /bin:/usr/bin). A relative path (in SALDI_CHAR_PSQL or a PATH entry) is made
     * absolute from the current folder, because restore_psql_import() starts psql in the work file's folder; a symbolic
     * link is kept as it is (Debian's psql is a link to pg_wrapper, which reads the name it was started by).
     */
    private function psqlOrSkip(): string
    {
        if (!restore_psql_import_available()) $this->markTestSkipped('proc_open() or proc_close() is disabled');
        $psql = (string) getenv('SALDI_CHAR_PSQL');
        if ($psql !== '') {
            if (!is_file($psql) || !is_executable($psql)) $this->fail("SALDI_CHAR_PSQL ($psql) is not an executable file");
        } else {
            // as execvp() searches: an empty entry is the current folder, and an unset PATH is /bin:/usr/bin
            $path = getenv('PATH');
            foreach (explode(PATH_SEPARATOR, $path === false ? '/bin:/usr/bin' : $path) as $dir) {
                if ($dir === '') $dir = '.';
                if (is_file("$dir/psql") && is_executable("$dir/psql")) {
                    $psql = "$dir/psql";
                    break;
                }
            }
            if ($psql === '') $this->markTestSkipped('psql is not on PATH and SALDI_CHAR_PSQL is not set');
        }
        if ($psql[0] !== '/') $psql = getcwd() . '/' . $psql;
        $version = restore_psql_run($psql, array('--version'));
        if (strpos($version, 'psql') === false) $this->fail("$psql --version did not answer as psql: " . trim($version));
        return $psql;
    }

    /**
     * Gives psql the test server's password (PGPASSWORD = SALDI_CHAR_PGPASS, when set) for the real-psql tests.
     *
     * @return string|false the PGPASSWORD before, for the caller to put back
     */
    private function psqlPasswordSet()
    {
        $before = getenv('PGPASSWORD');
        $password = $this->pgPassword();
        if ($password !== '') putenv('PGPASSWORD=' . $password);
        return $before;
    }

    /**
     * The test server's password (SALDI_CHAR_PGPASS), read the same way for pg_connect() and for psql: any non-empty
     * value, also «0».
     */
    private function pgPassword(): string
    {
        $password = getenv('SALDI_CHAR_PGPASS');
        return $password === false ? '' : $password;
    }

    /**
     * PostgreSQL itself reads the original under standard_conforming_strings on and the rewritten work-file SQL as the same
     * bytes: under on always, and under off as well where every string with a backslash was rewritten (a plain string that
     * is not rewritten keeps its plain form, which off reads differently with or without this check). Needs the test PostgreSQL
     * server (pgConnectOrSkip(): the characterization suite's settings and defaults, so it runs in CI).
     */
    public function testRewrittenValuesAreTheSameInPostgres(): void
    {
        $db = $this->pgConnectOrSkip();
        $value = function (string $sql, string $std) use ($db): string {
            pg_query($db, "SET standard_conforming_strings = $std");
            return (string) pg_fetch_result(pg_query($db, 'SELECT encode(convert_to((' . rtrim($sql, ";\r\n") . ')::text, \'UTF8\'), \'hex\')'), 0, 0);
        };
        $cases = array("'C:\\Faktura\\'" => true, "'Invoice archive\nC:\\Faktura\\'" => true, "'one\r\ntwo\\' || 'x'" => true, "'folder\\'\n'next\\n'" => true, "'a\\' -- note\n'b\\'" => true, "'a\\\\\\'" => true, "'a\\'' x'" => true, "'ends with \\' || 'x'" => true, "concat('a\\', 'b\\\\')" => false, "'\\n\\'::text" => true);
        foreach ($cases as $expr => $allRewritten) {
            list($ok, $work, $why) = $this->check("SET standard_conforming_strings = on;\nSELECT $expr;\n");
            $this->assertTrue($ok, "$expr: $why");
            $rewritten = substr($work, strpos($work, "SELECT ") + 7);
            $this->assertStringContainsString("E'", $rewritten, $expr);
            $original = $value($expr, 'on');
            $this->assertSame($original, $value($rewritten, 'on'), "$expr -> $rewritten, on");
            if ($allRewritten) $this->assertSame($original, $value($rewritten, 'off'), "$expr -> $rewritten, off");
        }
        pg_close($db);
    }

    /**
     * A long string over many lines is passed on line by line (nothing held back), with memory well below its size,
     * both when it has no backslash and when its quotes need the E'' form.
     */
    public function testLongStringIsPassedOnLineByLine(): void
    {
        foreach (array('plain' => str_repeat('x', 1000), 'backslash' => str_repeat('x', 998) . 'C:\\') as $kind => $body) {
            $state = restore_dump_check_start();
            restore_dump_check_line($state, "SET standard_conforming_strings = on;\n");
            $this->assertSame("COMMENT ON TABLE t IS E'start\n", restore_dump_check_line($state, "COMMENT ON TABLE t IS 'start\n"));
            $before = memory_get_usage();
            $peak = 0;
            $expected = $kind === 'plain' ? $body . "\n" : str_repeat('x', 998) . 'C:\\\\' . "\n";
            $wrong = 0;
            for ($n = 0; $n < 20000; $n++) {
                if (restore_dump_check_line($state, $body . "\n") !== $expected) $wrong++;
                $peak = max($peak, memory_get_usage() - $before);
            }
            $this->assertSame(0, $wrong, "$kind: lines not passed on as expected, one by one");
            $this->assertSame("end';\n", restore_dump_check_line($state, "end';\n"));
            $this->assertTrue(restore_dump_check_end($state), $state['error']);
            $this->assertLessThan(2 * 1024 * 1024, $peak, "$kind: memory grew with the string (20 MB over 20000 lines)");
        }
    }

    /**
     * A very long single line goes to the work file in pieces: memory beyond the line itself stays small, and the text is the E'' form of it.
     */
    public function testLongSingleLineIsWrittenInPieces(): void
    {
        if (!function_exists('memory_reset_peak_usage')) $this->markTestSkipped('needs PHP 8.2 or newer');
        $line = "COMMENT ON TABLE t IS '" . str_repeat('A\\', 2 * 1024 * 1024) . "';\n"; // 4 MiB with 2 Mi backslashes
        $state = restore_dump_check_start();
        restore_dump_check_line($state, "SET standard_conforming_strings = on;\n");
        $work = fopen('php://temp/maxmemory:65536', 'w+');
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $ok = restore_dump_check_line($state, $line, function ($piece) use ($work) {
            return fwrite($work, $piece) === strlen($piece);
        });
        $peak = memory_get_peak_usage() - $before;
        $this->assertTrue($ok, $state['error']);
        $this->assertLessThan(1024 * 1024, $peak, 'the 4 MiB line was copied instead of written in pieces');
        unset($line);
        $expected = hash_init('sha256'); // compared by hash, so the test itself stays small as well
        hash_update($expected, "COMMENT ON TABLE t IS E'");
        for ($n = 0; $n < 32; $n++) hash_update($expected, str_repeat('A\\\\', 64 * 1024));
        hash_update($expected, "';\n");
        rewind($work);
        $got = hash_init('sha256');
        hash_update_stream($got, $work);
        $this->assertSame(hash_final($expected), hash_final($got));
        fclose($work);
    }

    /**
     * Runs $lines through the check with a callback that converts like admin/restore.php (restore_dump_encode()) and writes to
     * php://temp; returns the largest input piece, the largest converted piece, the extra peak memory and the SHA-256 of the output.
     *
     * @param array<int, string> $lines
     * @return array{0: int, 1: int, 2: int, 3: string}
     */
    private function writeConverted(array $lines, bool $sourceUtf8, string $backupEncode, string $dbEncode): array
    {
        $state = restore_dump_check_start($sourceUtf8, $backupEncode != $dbEncode ? $dbEncode : null);
        $work = fopen('php://temp/maxmemory:65536', 'w+');
        $largestIn = $largestOut = 0;
        memory_reset_peak_usage();
        $before = memory_get_usage();
        foreach ($lines as $line) {
            $ok = restore_dump_check_line($state, $line, function ($piece) use ($work, $backupEncode, $dbEncode, &$largestIn, &$largestOut) {
                $converted = restore_dump_encode($piece, $backupEncode, $dbEncode);
                $largestIn = max($largestIn, strlen($piece));
                $largestOut = max($largestOut, strlen((string) $converted));
                return $converted !== false && fwrite($work, $converted) === strlen($converted);
            });
            $this->assertTrue($ok, $state['error']);
        }
        $peak = memory_get_peak_usage() - $before;
        rewind($work);
        $hash = hash_init('sha256');
        hash_update_stream($hash, $work);
        fclose($work);
        return array($largestIn, $largestOut, $peak, hash_final($hash));
    }

    /**
     * A LATIN9 dump: a 4 MiB COMMENT of pound signs (byte A3, a whole character in LATIN9, a continuation byte in UTF-8) ending in a
     * backslash, and a 4 MiB unchanged COPY row of them, converted to UTF8 piece by piece as admin/restore.php does.
     */
    public function testLatin9LongLinesAreConvertedInBoundedPieces(): void
    {
        if (!function_exists('memory_reset_peak_usage')) $this->markTestSkipped('needs PHP 8.2 or newer');
        $pounds = str_repeat("\xa3", 4 * 1024 * 1024);
        $lines = array("SET client_encoding = 'LATIN9';\n", "SET standard_conforming_strings = on;\n", "COMMENT ON TABLE t IS '" . $pounds . "\\';\n", "COPY public.t (x) FROM stdin;\n", $pounds . "\n", "\\.\n");
        unset($pounds);
        list($in, $out, $peak, $hash) = $this->writeConverted($lines, false, 'LATIN9', 'UTF8');
        unset($lines);
        $this->assertLessThanOrEqual(65536, $in);
        $this->assertLessThanOrEqual(131072, $out, 'a LATIN9 byte becomes at most two UTF-8 bytes');
        $this->assertLessThan(1024 * 1024, $peak, 'the long lines were converted whole instead of in pieces');
        $expected = hash_init('sha256');
        hash_update($expected, "SET client_encoding = 'UTF8';\nSET standard_conforming_strings = on;\nCOMMENT ON TABLE t IS E'");
        for ($n = 0; $n < 64; $n++) hash_update($expected, str_repeat("\xc2\xa3", 64 * 1024));
        hash_update($expected, "\\\\';\nCOPY public.t (x) FROM stdin;\n");
        for ($n = 0; $n < 64; $n++) hash_update($expected, str_repeat("\xc2\xa3", 64 * 1024));
        hash_update($expected, "\n\\.\n");
        $this->assertSame(hash_final($expected), $hash);
    }

    /**
     * Doubling keeps a piece within 64 KiB, and pieces of a UTF-8 dump start on a character.
     */
    public function testPiecesStayWithin64KibAndUtf8Characters(): void
    {
        $state = restore_dump_check_start(true);
        restore_dump_check_line($state, "SET standard_conforming_strings = on;\n");
        $pieces = array();
        $ok = restore_dump_check_line($state, "COMMENT ON TABLE t IS '" . str_repeat('\\', 100000) . str_repeat("\xc3\xa6", 100000) . "';\n", function ($piece) use (&$pieces) {
            $pieces[] = $piece;
            return true;
        });
        $this->assertTrue($ok, $state['error']);
        foreach ($pieces as $n => $piece) {
            $this->assertLessThanOrEqual(65536, strlen($piece), "piece $n");
            $this->assertNotSame(0x80, ord($piece[0]) & 0xC0, "piece $n starts inside a UTF-8 character");
        }
        $this->assertSame("COMMENT ON TABLE t IS E'" . str_repeat('\\\\', 100000) . str_repeat("\xc3\xa6", 100000) . "';\n", implode('', $pieces));
    }

    /**
     * Characters of two, three and four bytes across the 64 KiB limit, in an unchanged line and in a COPY row: no piece is longer
     * than 64 KiB, none starts inside a character, and the pieces put together are the line.
     *
     * @return array<string, array{0: string}>
     */
    public static function utf8Characters(): array
    {
        return array('two bytes' => array("\xc3\xa6"), 'three bytes' => array("\xe2\x82\xac"), 'four bytes' => array("\xf0\x9f\x98\x80"));
    }

    /**
     * @dataProvider utf8Characters
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('utf8Characters')]
    public function testUtf8CutsStayWithin64KibAndBeforeACharacter(string $char): void
    {
        foreach (array(0, 1, 2, 3) as $shift) {
            $state = restore_dump_check_start(true);
            $comment = '-- ' . str_repeat('x', 65536 - 3 - $shift) . str_repeat($char, 40000) . "\n"; // a character on the limit
            $copyRow = str_repeat('y', 65536 - $shift) . str_repeat($char, 40000) . "\n";
            foreach (array($comment, "COPY public.t (x) FROM stdin;\n", $copyRow, "\\.\n") as $line) {
                $pieces = array();
                $ok = restore_dump_check_line($state, $line, function ($piece) use (&$pieces) {
                    $pieces[] = $piece;
                    return true;
                });
                $this->assertTrue($ok, $state['error']);
                $this->assertSame($line, implode('', $pieces));
                foreach ($pieces as $n => $piece) {
                    $this->assertLessThanOrEqual(65536, strlen($piece), "shift $shift piece $n");
                    $this->assertNotSame(0x80, ord($piece[0]) & 0xC0, "shift $shift piece $n starts inside a character");
                }
            }
        }
    }

    /**
     * LATIN9 is ISO-8859-15: the euro sign and the other seven characters that differ from ISO-8859-1 convert both ways;
     * a UTF-8 character LATIN9 does not have becomes ?, whatever mb_substitute_character() is set to, and that setting is kept.
     */
    public function testEncodingConversionIsLatin9(): void
    {
        $latin9 = "\xa4 \xa6 \xa8 \xb4 \xb8 \xbc \xbd \xbe \xe6\xf8\xe5 SET client_encoding = 'LATIN9';";
        $utf8 = "\u{20ac} \u{0160} \u{0161} \u{017d} \u{017e} \u{0152} \u{0153} \u{0178} \u{e6}\u{f8}\u{e5} SET client_encoding = 'LATIN9';";
        $this->assertSame($utf8, restore_dump_encode($latin9, 'LATIN9', 'UTF8'));
        $this->assertSame($latin9, restore_dump_encode($utf8, 'UTF8', 'LATIN9'));
        $this->assertSame('same', restore_dump_encode('same', 'UTF8', 'UTF8'));
        $this->assertFalse(restore_dump_encode('x', 'SQL_ASCII', 'UTF8'));
        $caller = mb_substitute_character();
        foreach (array('none', 'long', 0x3F, 0x2A) as $setting) {
            mb_substitute_character($setting);
            $before = mb_substitute_character();
            $this->assertSame('a ? b', restore_dump_encode("a \u{2014} b", 'UTF8', 'LATIN9'), "mb_substitute_character $setting");
            $this->assertSame($before, mb_substitute_character(), 'the caller\'s mb_substitute_character is kept');
        }
        mb_substitute_character($caller);
    }

    /**
     * Without mbstring restore_dump_encode() converts with restore_dump_latin9_map() and restore_dump_utf8_to_latin9(); they give
     * the same bytes as mbstring: all 256 LATIN9 bytes, every Unicode code point, and broken UTF-8 (each invalid part becomes ?).
     */
    public function testLatin9ConversionWithoutMbstringGivesTheSameBytes(): void
    {
        $all = '';
        for ($i = 0; $i < 256; $i++) {
            $all .= chr($i);
        }
        $this->assertSame(mb_convert_encoding($all, 'UTF-8', 'ISO-8859-15'), strtr($all, restore_dump_latin9_map()));
        $this->assertSame("\u{20ac}\u{0160}\u{0161}\u{017d}\u{017e}\u{0152}\u{0153}\u{0178}\u{a5}\u{e6}", strtr("\xa4\xa6\xa8\xb4\xb8\xbc\xbd\xbe\xa5\xe6", restore_dump_latin9_map()));
        $caller = mb_substitute_character();
        mb_substitute_character(0x3F);
        $text = '';
        $differs = array();
        for ($cp = 0; $cp <= 0x10FFFF; $cp++) {
            if ($cp >= 0xD800 && $cp <= 0xDFFF) {
                continue;
            }
            $text .= mb_chr($cp, 'UTF-8');
            if (strlen($text) > 65536 || $cp == 0x10FFFF) {
                if (restore_dump_utf8_to_latin9($text) !== mb_convert_encoding($text, 'ISO-8859-15', 'UTF-8')) {
                    $differs[] = sprintf('block ending at U+%X', $cp);
                }
                $text = '';
            }
        }
        $broken = array("\xc3", "a\xe2\x82", "\xe2\x82\xe2\x82\xac", "\xed\xa0\x80", "\xf0\x9f\x98", "\xf4\x90\x80\x80", "\xc0\xaf", "\x80\xbf",
            "\xf8\x88\x80\x80\x80", "\xe0\x80\xaf", "\xc3\xa6\xff\xc3", "\xef\xbf\xbd");
        mt_srand(1053);
        for ($k = 0; $k < 20000; $k++) {
            $s = '';
            for ($j = mt_rand(1, 8); $j > 0; $j--) {
                $s .= chr(mt_rand(0, 3) ? mt_rand(0x80, 0xFF) : mt_rand(0x20, 0x7F));
            }
            $broken[] = $s;
        }
        foreach ($broken as $s) {
            if (restore_dump_utf8_to_latin9($s) !== mb_convert_encoding($s, 'ISO-8859-15', 'UTF-8')) {
                $differs[] = bin2hex($s);
            }
        }
        mb_substitute_character($caller);
        $this->assertSame(array(), $differs);
        $this->assertSame('a ? b', restore_dump_utf8_to_latin9("a \u{2014} b"));
        $this->assertSame('plain', restore_dump_utf8_to_latin9('plain'));
    }

    /**
     * Only a converted dump's own SET client_encoding statement is changed to the ledger's encoding: the same text in COPY data,
     * in a string or in a comment stays as it is; without a target encoding nothing is changed.
     */
    public function testOnlyTheClientEncodingStatementIsChanged(): void
    {
        $dump = "SET client_encoding = 'LATIN9';\nSET standard_conforming_strings = on;\n"
            . "COPY public.note (t) FROM stdin;\nSET client_encoding = 'LATIN9';\n\\.\n"
            . "COMMENT ON TABLE public.note IS 'SET client_encoding = ''LATIN9'';';\n"
            . "-- SET client_encoding = 'LATIN9';\n";
        foreach (array(null, 'UTF8') as $client) {
            $state = restore_dump_check_start(false, $client);
            $out = '';
            foreach (preg_split('/(?<=\n)/', $dump, -1, PREG_SPLIT_NO_EMPTY) as $line) {
                $r = restore_dump_check_line($state, $line);
                $this->assertNotFalse($r, $state['error']);
                $out .= $r;
            }
            $expected = ($client ? "SET client_encoding = 'UTF8';\n" : "SET client_encoding = 'LATIN9';\n") . "SET standard_conforming_strings = on;\n"
                . "COPY public.note (t) FROM stdin;\nSET client_encoding = 'LATIN9';\n\\.\n"
                . "COMMENT ON TABLE public.note IS E'SET client_encoding = ''LATIN9'';';\n"
                . "-- SET client_encoding = 'LATIN9';\n";
            $this->assertSame($expected, $out, 'client ' . var_export($client, true));
        }
    }

    /**
     * The dump's own encoding statement is found whatever spaces or tabs surround it on its line, also past 200 bytes.
     *
     * @return array<string, array{0: string}>
     */
    public static function paddedClientEncodingLines(): array
    {
        return array(
            'plain' => array("SET client_encoding = 'LATIN9';\n"),
            '197 spaces (199 bytes before the line break)' => array("SET client_encoding = 'LATIN9';" . str_repeat(' ', 168) . "\n"),
            '201 bytes' => array("SET client_encoding = 'LATIN9';" . str_repeat(' ', 170) . "\n"),
            '202 bytes and CRLF' => array("SET client_encoding = 'LATIN9';" . str_repeat(' ', 171) . "\r\n"),
            'tabs and 100 000 spaces' => array("\t SET client_encoding = 'LATIN9';\t" . str_repeat(' ', 100000) . "\n"),
            'lower case' => array("set CLIENT_ENCODING = 'latin9';\n"),
        );
    }

    /**
     * @dataProvider paddedClientEncodingLines
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('paddedClientEncodingLines')]
    public function testPaddedClientEncodingStatementIsChanged(string $line): void
    {
        $state = restore_dump_check_start(false, 'UTF8');
        $eol = substr($line, -2) === "\r\n" ? "\r\n" : "\n";
        $this->assertSame("SET client_encoding = 'UTF8';" . $eol, restore_dump_check_line($state, $line));
    }

    /**
     * In a converted dump, any other statement that sets or resets client_encoding refuses the file; without conversion it is left alone.
     *
     * @return array<string, array{0: string}>
     */
    public static function otherClientEncodingStatements(): array
    {
        return array(
            'after another statement' => array("SELECT 1; SET client_encoding = 'LATIN9';\n"),
            'TO' => array("SET client_encoding TO 'LATIN9';\n"),
            'unquoted value' => array("SET client_encoding = LATIN9;\n"),
            'SESSION' => array("SET SESSION client_encoding = 'LATIN9';\n"),
            'RESET' => array("RESET client_encoding;\n"),
            'over two lines' => array("SET client_encoding =\n'LATIN9';\n"),
            'SET NAMES' => array("SET NAMES 'LATIN9';\n"),
            'SET NAMES lower case' => array("set names 'LATIN9';\n"),
            'SET LOCAL NAMES' => array("SET LOCAL NAMES 'LATIN9';\n"),
            'SET NAMES DEFAULT' => array("SET NAMES DEFAULT;\n"),
        );
    }

    /**
     * @dataProvider otherClientEncodingStatements
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('otherClientEncodingStatements')]
    public function testOtherClientEncodingStatementsRefuseAConvertedDump(string $sql): void
    {
        list($ok) = $this->check($sql);
        $this->assertTrue($ok, 'not converted: left alone');
        $state = restore_dump_check_start(false, 'UTF8');
        $refused = false;
        foreach (preg_split('/(?<=\n)/', $sql, -1, PREG_SPLIT_NO_EMPTY) as $line) {
            if (restore_dump_check_line($state, $line) === false) {
                $refused = true;
                break;
            }
        }
        if (!$refused) $refused = !restore_dump_check_end($state);
        $this->assertTrue($refused, 'a converted dump is refused');
        $this->assertStringContainsString('client_encoding', $state['error']);
    }

    /**
     * pg_dump never quotes a setting's name: SET or RESET of a quoted one refuses every dump, converted or not, so neither
     * client_encoding nor standard_conforming_strings can change unseen; a quoted value, role or column name is fine.
     */
    public function testQuotedSettingNamesAreRefused(): void
    {
        foreach (array(
            "SET \"client_encoding\" = 'LATIN9';\n",
            "SET SESSION \"CLIENT_ENCODING\" TO 'LATIN9';\n",
            "RESET \"client_encoding\";\n",
            "SET \"standard_conforming_strings\" = off;\n",
            "SET U&\"client\\0065ncoding\" = 'LATIN9';\n",
            "SET \"client_\nencoding\" = 'LATIN9';\n",
        ) as $sql) {
            list($ok, , $why) = $this->check($sql);
            $this->assertFalse($ok, $sql);
            $this->assertStringContainsString('quoted setting name', $why, $sql);
        }
        foreach (array(
            "SET search_path = \"public\";\n",
            "SET ROLE \"saldi\";\n",
            "SET SESSION AUTHORIZATION \"saldi\";\n",
            "CREATE TABLE public.t (\"names\" integer, \"client_encoding\" text);\n",
            "SELECT pg_catalog.set_config('search_path', '', false);\n",
        ) as $sql) {
            list($ok, , $why) = $this->check($sql);
            $this->assertTrue($ok, $sql . ' ' . $why);
        }
        list($ok, , $why) = $this->check("SET NAMES 'UTF8';\n");
        $this->assertTrue($ok, 'not converted: SET NAMES is left alone ' . $why);
    }

    /**
     * A string passed on in E'' form with very many doubled quotes is one range to double, and a line with very many
     * strings sends its changes out every 1024: the text is the same as before, and the memory for the changes stays small.
     */
    public function testManyQuotesAndStringsOnOneLineNeedLittleMemory(): void
    {
        if (!function_exists('memory_reset_peak_usage')) $this->markTestSkipped('needs PHP 8.2 or newer');
        $cases = array(
            'doubled quotes' => array("COMMENT ON TABLE t IS 'a\\" . str_repeat("x''", 700000) . "b';\n", "COMMENT ON TABLE t IS E'a\\\\" . str_repeat("x''", 700000) . "b';\n"),
            'many strings' => array("SELECT " . str_repeat("'x\\', ", 200000) . "'y';\n", "SELECT " . str_repeat("E'x\\\\', ", 200000) . "E'y';\n"),
        );
        foreach ($cases as $kind => list($line, $want)) {
            $state = restore_dump_check_start();
            restore_dump_check_line($state, "SET standard_conforming_strings = on;\n");
            $work = fopen('php://temp/maxmemory:65536', 'w+');
            memory_reset_peak_usage();
            $before = memory_get_usage();
            $ok = restore_dump_check_line($state, $line, function ($piece) use ($work) {
                return fwrite($work, $piece) === strlen($piece);
            });
            $peak = memory_get_peak_usage() - $before;
            $this->assertTrue($ok, "$kind: " . $state['error']);
            $this->assertLessThan(2 * 1024 * 1024, $peak, "$kind: the changes of one line were all kept in memory");
            rewind($work);
            $this->assertSame(hash('sha256', $want), hash('sha256', (string) stream_get_contents($work)), $kind);
            fclose($work);
        }
    }

    /**
     * PostgreSQL runs the work file of a converted LATIN9 dump: whatever the padding of the encoding statement, the session's
     * client_encoding is UTF8 and a LATIN9 æ (E6) arrives as UTF-8 c3a6. Needs the test PostgreSQL server (pgConnectOrSkip()).
     */
    public function testConvertedEncodingStatementTakesEffectInPostgres(): void
    {
        foreach (array(0, 168, 170, 171, 5000) as $pad) {
            $db = $this->pgConnectOrSkip();
            $state = restore_dump_check_start(false, 'UTF8');
            $work = '';
            foreach (array("SET client_encoding = 'LATIN9';" . str_repeat(' ', $pad) . "\n", "SELECT current_setting('client_encoding'), encode(convert_to('\xe6', 'UTF8'), 'hex');\n") as $line) {
                $this->assertTrue(restore_dump_check_line($state, $line, function ($piece) use (&$work) {
                    $work .= restore_dump_encode($piece, 'LATIN9', 'UTF8');
                    return true;
                }), $state['error']);
            }
            $row = pg_fetch_row(pg_query($db, $work));
            $this->assertSame(array('UTF8', 'c3a6'), $row, "padding $pad");
            pg_close($db);
        }
    }

    public function testNoRewriteWithoutStandardConformingStringsOn(): void
    {
        foreach (array("SET standard_conforming_strings = off;\n", "SET standard_conforming_strings = 'on';\n", "RESET standard_conforming_strings;\n") as $set) {
            list($ok, , $why) = $this->check($set . "SELECT 'C:\\';\n");
            $this->assertFalse($ok, $set);
            $this->assertStringContainsString('backslash right before a quote', $why);
        }
        list($ok, , $why) = $this->check("SELECT 'C:\\';\n");
        $this->assertFalse($ok, 'no SET at all');
        list($ok, , $why) = $this->check("SET standard_conforming_strings = on;\nSET standard_conforming_strings = off;\nSET standard_conforming_strings = on;\nSELECT 'C:\\';\n");
        $this->assertFalse($ok, 'once switched off, the dump is not trusted to mean on');
    }

    public function testCopyDataMustEndClearly(): void
    {
        list($ok) = $this->check("COPY public.adresser (id) FROM stdin;\n1\n");
        $this->assertFalse($ok, 'no end of the data');
        list($ok) = $this->check("COPY public.adresser (id) FROM stdin;\n1\n\\.x\n\\! echo saldi-test\n\\.\n");
        $this->assertFalse($ok, 'a line that starts like the end marker');
        list($ok, , $why) = $this->check("COPY public.adresser (id) FROM stdin;\n1\n\\.\r\nSELECT 1;\n");
        $this->assertTrue($ok, $why);
    }

    public function testAnUnclosedStringAtTheEndIsRefused(): void
    {
        list($ok) = $this->check("SELECT 'abc;\n");
        $this->assertFalse($ok);
    }

    public function testTheFirstRefusalIsKept(): void
    {
        $state = restore_dump_check_start();
        restore_dump_check_line($state, "SELECT 1;\n");
        $this->assertFalse(restore_dump_check_line($state, "\\! echo saldi-test\n"));
        $this->assertFalse(restore_dump_check_line($state, "SELECT 2;\n"));
        $this->assertSame('line 2: backslash command', $state['error']);
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function psqlVersions(): array
    {
        return array(
            'ubuntu 16.15' => array('psql (PostgreSQL) 16.15 (Ubuntu 16.15-0ubuntu0.24.04.1)', true),
            '16.10' => array('psql (PostgreSQL) 16.10', true),
            '16.9' => array('psql (PostgreSQL) 16.9', false),
            '17.6' => array('psql (PostgreSQL) 17.6', true),
            '17.5' => array('psql (PostgreSQL) 17.5', false),
            '15.14' => array('psql (PostgreSQL) 15.14', true),
            '15.13' => array('psql (PostgreSQL) 15.13', false),
            '14.19' => array('psql (PostgreSQL) 14.19', true),
            '14.18' => array('psql (PostgreSQL) 14.18', false),
            '13.22' => array('psql (PostgreSQL) 13.22', true),
            '13.21' => array('psql (PostgreSQL) 13.21', false),
            '12.22' => array('psql (PostgreSQL) 12.22', false),
            '9.6.24' => array('psql (PostgreSQL) 9.6.24', false),
            '18.1' => array('psql (PostgreSQL) 18.1', true),
            '18beta2' => array('psql (PostgreSQL) 18beta2', false),
            '18rc1' => array('psql (PostgreSQL) 18rc1', true),
            '19.0' => array('psql (PostgreSQL) 19.0', true),
            'empty' => array('', false),
            'other text' => array('bash: psql: command not found', false),
        );
    }

    /**
     * @dataProvider psqlVersions
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('psqlVersions')]
    public function testPsqlVersionsThatKnowRestrict(string $line, bool $ok): void
    {
        $this->assertSame($ok, restore_psql_restrict_ok($line));
    }

    /**
     * One fwrite() on the stalling stream returns a short positive count (3 of 38 bytes); restore_write_all() calls fwrite()
     * again until all is written, so a helper that wrote only once would fail here.
     */
    public function testWriteAllContinuesAfterShortWrites(): void
    {
        if (!in_array('sst1053short', stream_get_wrappers(), true)) stream_wrapper_register('sst1053short', restoreDumpCheckShortStream::class);
        restoreDumpCheckShortStream::$capacity = 100;
        restoreDumpCheckShortStream::$stall = true;
        try {
            $fp = fopen('sst1053short://probe', 'w');
            $this->assertSame(3, fwrite($fp, "COPY public.adresser (id) FROM stdin;\n"), 'the fixture gives a short positive count');
            $this->assertSame(3, fwrite($fp, "COPY"), 'and takes more on the next fwrite()');
            fclose($fp);
            $fp = fopen('sst1053short://work', 'w');
            $this->assertTrue(restore_write_all($fp, "COPY public.adresser (id) FROM stdin;\n"));
            $this->assertSame("COPY public.adresser (id) FROM stdin;\n", restoreDumpCheckShortStream::$stored);
            $this->assertTrue(restore_write_all($fp, ''));
            fclose($fp);
        } finally {
            restoreDumpCheckShortStream::$stall = false;
        }
    }

    public function testWriteAllFailsWhenTheFileIsFull(): void
    {
        if (!in_array('sst1053short', stream_get_wrappers(), true)) stream_wrapper_register('sst1053short', restoreDumpCheckShortStream::class);
        restoreDumpCheckShortStream::$capacity = 10;
        restoreDumpCheckShortStream::$stall = false;
        $fp = fopen('sst1053short://work', 'w');
        $this->assertFalse(restore_write_all($fp, str_repeat('x', 11)));
        $this->assertSame(10, strlen(restoreDumpCheckShortStream::$stored));
        fclose($fp);
    }

    /**
     * Writes $text to a new temp file for restore_psql_errors_read() and returns its path (removed by the caller).
     */
    private function psqlErrorFile(string $text): string
    {
        $path = tempnam(sys_get_temp_dir(), 'sst1053err');
        file_put_contents($path, $text);
        return $path;
    }

    /**
     * restore_psql_errors_read() on $text (a temp file, removed again).
     *
     * @return array{readable: bool, count: int, messages: list<array{text: string, times: int}>, more: int, truncated: bool, size: int, read: int, log: string}
     */
    private function readPsqlErrors(string $text, string $encoding = 'UTF8', string $charset = 'UTF-8', int $maxShown = 20, int $maxBytes = 1048576, bool $asPsql = true, array $words = self::ENGLISH): array
    {
        $path = $this->psqlErrorFile($this->calibrationLines($words) . ($asPsql ? $this->psqlStderr($text) : $text));
        $res = restore_psql_errors_read($path, self::WORK_FILE, self::CAL_KEY, $encoding, $charset, $maxShown, $maxBytes);
        unlink($path);
        return $res;
    }

    /** The calibration key the test output uses (restore_psql_calibration_sql()). */
    private const CAL_KEY = '0123456789abcdef0123456789abcdef';

    /** The severity words of a server that writes English. */
    private const ENGLISH = array('debug' => 'DEBUG', 'log' => 'LOG', 'notice' => 'NOTICE', 'info' => 'INFO', 'warning' => 'WARNING', 'error' => 'ERROR');

    /**
     * What psql writes for the calibration messages at the start of the work file, with the server's words $words (as
     * VERBOSITY=verbose writes them, each followed by its CONTEXT and LOCATION lines).
     *
     * @param array<string, string> $words severity word by kind
     */
    private function calibrationLines(array $words = self::ENGLISH): string
    {
        $codes = array('debug' => '00000', 'log' => '00000', 'notice' => '00000', 'info' => '00000', 'warning' => '01000', 'error' => 'P0001');
        $out = '';
        foreach ($words as $kind => $word) {
            $out .= 'psql:' . self::WORK_FILE . ':' . ($kind === 'error' ? 3 : 2) . ": $word:  {$codes[$kind]}: sst1053-calibration-" . self::CAL_KEY . "-$kind\nCONTEXT:  PL/pgSQL function inline_code_block line 1 at RAISE\nLOCATION:  exec_stmt_raise, pl_exec.c:3897\n";
        }
        return $out;
    }

    /** The work file's plain name as psql gets it after -f (admin/restore.php runs psql in the work file's folder). */
    private const WORK_FILE = 'restore_0123456789abcdef.sql';

    /**
     * $text as psql -f -v VERBOSITY=verbose writes it: a line that starts a message (ERROR:, FATAL:, PANIC:, NOTICE:,
     * WARNING:, error: at the start of a line, after any line break) gets "psql:<work file>:<line>: ", and a server
     * message gets its SQLSTATE after the severity word (42P01 for ERROR/FATAL/PANIC, 01000 for WARNING, 00000 for NOTICE);
     * the further lines of a message get neither.
     */
    private function psqlStderr(string $text): string
    {
        $codes = array('ERROR' => '42P01', 'FATAL' => '57P01', 'PANIC' => 'XX000', 'WARNING' => '01000', 'NOTICE' => '00000');
        $text = preg_replace_callback('/(?:\A|(?<=\n|\r))(ERROR|FATAL|PANIC|NOTICE|WARNING):[ \t]+/', function ($m) use ($codes) {
            return $m[1] . ':  ' . $codes[$m[1]] . ': ';
        }, $text);
        return preg_replace('/(?:\A|(?<=\n|\r))(?=(?:ERROR|FATAL|PANIC|NOTICE|WARNING|error):)/', 'psql:' . self::WORK_FILE . ':7: ', $text);
    }

    /**
     * @return array{title: string, info: string, info_truncated: string, more: string, truncated: string, unchecked_title: string, unchecked: string, unreadable: string, login: string, close: string}
     */
    private function psqlErrorTexts(): array
    {
        return array('title' => 'Regnskabet er gendannet med fejl', 'info' => 'Databasen meldte %s fejl.', 'info_truncated' => 'Databasen meldte %s fejl i den første 1 MB.',
            'more' => '... og %s flere fejl. Fejlene er skrevet i serverens log (op til 1 MB).', 'truncated' => 'Fejlteksten er afkortet.', 'unchecked_title' => 'Kunne ikke kontrolleres helt',
            'unchecked' => 'Over 1 MB og ingen fejl i den første 1 MB.', 'unreadable' => 'Kunne ikke læses.', 'login' => 'Log ind igen', 'close' => 'Luk');
    }

    /**
     * What psql 16.15 wrote to its error output for a dump read from stdin with a missing owner role, a missing table, a
     * division by zero and a bad cast (no "psql:" prefix for stdin; LINE and ^ lines follow a server message).
     */
    public function testPsqlErrorOutputGivesItsErrorsAndNotTheLinesAfterThem(): void
    {
        $out = "ERROR:  role \"sst1053_no_such_role\" does not exist\n"
            . "ERROR:  relation \"public.sst1053_missing\" does not exist\n"
            . "LINE 1: INSERT INTO public.sst1053_missing VALUES (1);\n"
            . "                    ^\n"
            . "ERROR:  division by zero\n"
            . "ERROR:  invalid input syntax for type integer: \"\xc3\xa6\"\n"
            . "LINE 1: SELECT '\xc3\xa6'::int;\n"
            . "               ^\n";
        $res = $this->readPsqlErrors($out);
        $this->assertTrue($res['readable']);
        $this->assertSame(4, $res['count']);
        $this->assertSame(0, $res['more']);
        $this->assertFalse($res['truncated']);
        $this->assertSame(strlen($this->calibrationLines() . $this->psqlStderr($out)), $res['size']);
        $this->assertSame(strlen($this->calibrationLines() . $this->psqlStderr($out)), $res['read']);
        $this->assertSame($this->calibrationLines() . $this->psqlStderr($out), $res['log']);
        $this->assertSame(array(
            array('text' => 'ERROR: role "sst1053_no_such_role" does not exist', 'times' => 1),
            array('text' => 'ERROR: relation "public.sst1053_missing" does not exist', 'times' => 1),
            array('text' => 'ERROR: division by zero', 'times' => 1),
            array('text' => "ERROR: invalid input syntax for type integer: \"\xc3\xa6\"", 'times' => 1),
        ), $res['messages']);
    }

    public function testAnEmptyErrorOutputIsACleanImport(): void
    {
        $res = $this->readPsqlErrors('');
        $this->assertSame(array(true, 0, array(), 0, false), array($res['readable'], $res['count'], $res['messages'], $res['more'], $res['truncated']));
        $this->assertSame($this->calibrationLines(), $res['log']); // only the calibration messages, which are not counted
        $empty = $this->psqlErrorFile('');
        $this->assertSame(array('readable' => true, 'count' => 0, 'messages' => array(), 'more' => 0, 'truncated' => false, 'size' => 0, 'read' => 0, 'log' => ''), restore_psql_errors_read($empty, self::WORK_FILE, self::CAL_KEY));
        unlink($empty);
    }

    /**
     * Only a line with psql's own prefix for the work file starts a message: ERROR, FATAL, PANIC and psql's own error:
     * after it count; notices and warnings do not, nor a line with another file's or no prefix (a further line of a
     * message, DETAIL, CONTEXT, HINT), nor "psql: error:" without a file (psql's connection errors end with a non-zero
     * exit status, which restore() handles on its own).
     */
    public function testOnlyMessagesWithTheWorkFilePrefixCount(): void
    {
        $p = 'psql:' . self::WORK_FILE . ':';
        $res = $this->readPsqlErrors($p . "12: ERROR:  23505: duplicate key value violates unique constraint \"t1_pkey\"\r\n"
            . "DETAIL:  Key (id)=(1) already exists.\n"
            . "CONTEXT:  COPY t1, line 2\n"
            . "HINT:  something\n"
            . $p . "3: FATAL:  57P01: terminating connection\n"
            . $p . "5: error: backslash commands are restricted; only \\unrestrict is allowed\n"
            . $p . "6: PANIC:  XX000: x\n"
            . "psql: error: connection to server failed\n"
            . "psql:<stdin>:12: ERROR:  another input\n"
            . "psql:/tmp/other.sql:4: ERROR:  another file\n"
            . "ERROR:  no prefix\n"
            . $p . "9: NOTICE:  00000: table \"t1\" does not exist, skipping\n"
            . $p . "10: WARNING:  01003: no privileges were granted for \"public\"\n"
            . $p . "11: warning: psql's own warning\n"
            . "LOCATION:  int4div, int.c:870\n"
            . "SET\n", 'UTF8', 'UTF-8', 20, 1048576, false);
        $this->assertSame(4, $res['count']);
        $this->assertSame(array(
            'ERROR: duplicate key value violates unique constraint "t1_pkey"',
            'FATAL: terminating connection',
            'error: backslash commands are restricted; only \\unrestrict is allowed',
            'PANIC: x',
        ), array_column($res['messages'], 'text'));
    }

    /**
     * Your round 74 case: a warning whose text goes on over a line break with a line that starts with ERROR: (psql
     * prints that line without its prefix). Alone it is no error and a clean import stays clean; next to a real error
     * exactly that one counts.
     */
    public function testAFurtherLineOfAWarningIsNotAnError(): void
    {
        $p = 'psql:' . self::WORK_FILE . ':';
        $warning = $p . "6143: WARNING:  01000: first line\nERROR:  only text of the warning\nLOCATION:  exec_stmt_raise, pl_exec.c:3897\n";
        $alone = $this->readPsqlErrors($warning, 'UTF8', 'UTF-8', 20, 1048576, false);
        $this->assertSame(0, $alone['count']);
        $this->assertFalse(restore_psql_errors_need_page($alone));
        $mixed = $this->readPsqlErrors($warning . $p . "6145: ERROR:  22012: division by zero\nLOCATION:  int4div, int.c:870\n", 'UTF8', 'UTF-8', 20, 1048576, false);
        $this->assertSame(1, $mixed['count']);
        $this->assertSame(array(array('text' => 'ERROR: division by zero', 'times' => 1)), $mixed['messages']);
    }

    /**
     * Line breaks are made LF on the whole text before it is split: CRLF, a lone CR and LF anywhere (also around 8 KiB and
     * 1 KiB, where a reader in parts once split them) give the same lines, each error counted once, and the log has no CR.
     */
    public function testCrlfAndCrAtAnyPositionAreLineBreaks(): void
    {
        foreach (array(0, 1, 1015, 1016, 1017, 8181, 8182, 8183, 8190, 8191, 8192) as $n) {
            foreach (array("\r\n", "\r", "\n") as $eol) {
                $first = 'ERROR:  ' . str_repeat('a', $n);
                $res = $this->readPsqlErrors($first . $eol . 'ERROR:  next' . $eol . 'NOTICE:  x' . $eol);
                $this->assertSame(2, $res['count'], "n=$n eol=" . bin2hex($eol));
                $this->assertSame($this->calibrationLines() . $this->psqlStderr($first . "\nERROR:  next\nNOTICE:  x\n"), $res['log'], "n=$n eol=" . bin2hex($eol));
                $this->assertSame('ERROR: next', $res['messages'][1]['text'], "n=$n eol=" . bin2hex($eol));
            }
        }
    }

    /**
     * A long run of white space (9000 spaces, longer than any read part) and a suffix stay one line: the suffix reaches
     * the page text and the log.
     */
    public function testALongRunOfWhiteSpaceKeepsTheRestOfTheLine(): void
    {
        $line = 'ERROR:  value x' . str_repeat(' ', 9000) . "\t suffix";
        $res = $this->readPsqlErrors($line . "\nERROR:  next\n");
        $this->assertSame(2, $res['count']);
        $this->assertSame(array('ERROR: value x suffix', 'ERROR: next'), array_column($res['messages'], 'text'));
        $this->assertSame($this->calibrationLines() . $this->psqlStderr($line . "\nERROR:  next\n"), $res['log']);
    }

    /**
     * Identical lines are listed once with how often they came; at most $maxShown lines are listed and the error lines
     * not listed are counted in 'more'.
     */
    public function testTheListIsCappedByLinesAndTheRestAreCounted(): void
    {
        $text = str_repeat("ERROR:  role \"x\" does not exist\n", 50);
        for ($i = 1; $i <= 30; $i++) $text .= "ERROR:  relation \"t$i\" does not exist\n";
        $text .= "ERROR:  relation \"t2\" does not exist\n"; // a repeat of a listed line counts as listed
        $res = $this->readPsqlErrors($text);
        $this->assertSame(81, $res['count']);
        $this->assertCount(20, $res['messages']);
        $this->assertSame(array('text' => 'ERROR: role "x" does not exist', 'times' => 50), $res['messages'][0]);
        $this->assertSame(array('text' => 'ERROR: relation "t2" does not exist', 'times' => 2), $res['messages'][2]);
        $this->assertSame('ERROR: relation "t19" does not exist', $res['messages'][19]['text']);
        $this->assertSame(11, $res['more']); // t20 .. t30
        $html = restore_psql_errors_html($res, $this->psqlErrorTexts(), 'UTF-8', 'x');
        $this->assertSame(20, substr_count($html, '<li>'));
        $this->assertStringContainsString('<p>... og 11 flere fejl. Fejlene er skrevet i serverens log (op til 1 MB).</p>', $html);
        $this->assertStringNotContainsString('afkortet', $html);
    }

    /**
     * Error output larger than the limit (1 MB by default; the test uses the real default): the first 1 MB is read, the
     * errors in it are counted, 'truncated' is set, the page says «Fejlteksten er afkortet» and the log holds what was read.
     */
    public function testErrorOutputOverOneMegabyteIsReadUpToTheLimit(): void
    {
        $line = $this->psqlStderr('ERROR:  relation "' . str_repeat('x', 1000) . "\" does not exist\n");
        $res = $this->readPsqlErrors(str_repeat($line, 1100), 'UTF8', 'UTF-8', 20, 1048576, false);
        $avail = 1048576 - strlen($this->calibrationLines());
        $whole = intdiv($avail, strlen($line));
        $rest = $avail - $whole * strlen($line); // the start of the next line, counted when its prefix is there
        $this->assertTrue($res['truncated']);
        $this->assertSame(strlen($this->calibrationLines()) + 1100 * strlen($line), $res['size']);
        $this->assertSame(1048576, $res['read']);
        $this->assertSame(1048576, strlen($res['log']));
        $this->assertSame($whole + ($rest > strlen('psql:' . self::WORK_FILE . ':7: ') ? 1 : 0), $res['count']);
        $this->assertSame($res['count'], array_sum(array_column($res['messages'], 'times')));
        $this->assertSame(303, strlen($res['messages'][0]['text'])); // 300 characters and "..."
        $this->assertTrue(restore_psql_errors_need_page($res));
        $html = restore_psql_errors_html($res, $this->psqlErrorTexts(), 'UTF-8', 'x');
        $this->assertStringContainsString('<p>Fejlteksten er afkortet.</p>', $html);
        $this->assertStringContainsString('Databasen meldte ' . $res['count'] . ' fejl i den første 1 MB.', $html);
    }

    /**
     * Your round 73 case: notices fill the first 1 MB and the error comes after it. Nothing in the part read is an error,
     * but the page is still the error page («kunne ikke kontrolleres helt»), never the success message.
     */
    public function testAnErrorAfterTheFirstMegabyteStillGetsTheErrorPage(): void
    {
        $notice = 'NOTICE:  ' . str_repeat('n', 1000) . "\n";
        $res = $this->readPsqlErrors(str_repeat($notice, 1100) . "ERROR:  division by zero\n");
        $this->assertTrue($res['truncated']);
        $this->assertSame(0, $res['count']);
        $this->assertTrue(restore_psql_errors_need_page($res));
        $html = restore_psql_errors_html($res, $this->psqlErrorTexts(), 'UTF-8', 'x');
        $this->assertStringContainsString('Kunne ikke kontrolleres helt', $html);
        $this->assertStringContainsString('Over 1 MB og ingen fejl i den første 1 MB.', $html);
        $this->assertStringNotContainsString('gendannet med fejl', $html);
        $this->assertStringNotContainsString('<ul', $html);
    }

    /**
     * The error page is needed for errors, an unreadable output or a cut one; a clean, complete output is the success path.
     */
    public function testWhenTheErrorPageIsNeeded(): void
    {
        $this->assertFalse(restore_psql_errors_need_page($this->readPsqlErrors("NOTICE:  x\n")));
        $this->assertFalse(restore_psql_errors_need_page($this->readPsqlErrors('')));
        $this->assertTrue(restore_psql_errors_need_page($this->readPsqlErrors("ERROR:  x\n")));
        $this->assertTrue(restore_psql_errors_need_page(array('readable' => false, 'count' => 0, 'truncated' => false)));
        $this->assertTrue(restore_psql_errors_need_page(array('readable' => true, 'count' => 0, 'truncated' => true)));
    }

    /**
     * 'read' is the number of bytes read before the line breaks are changed: a CRLF output over 1 MB reports 1 048 576
     * read, while its log text (CRLF made LF) is shorter.
     */
    public function testTheBytesReadAreCountedBeforeLineBreaksChange(): void
    {
        $raw = $this->psqlStderr(str_repeat("NOTICE:  x\r\n", 30000));
        $res = $this->readPsqlErrors($raw, 'UTF8', 'UTF-8', 20, 1048576, false);
        $content = $this->calibrationLines() . $raw;
        $this->assertGreaterThan(1048576, strlen($content));
        $this->assertTrue($res['truncated']);
        $this->assertSame(strlen($content), $res['size']);
        $this->assertSame(1048576, $res['read']);
        $this->assertSame(str_replace(array("\r\n", "\r"), "\n", substr($content, 0, 1048576)), $res['log']); // shorter: one CR less per CRLF
        $this->assertLessThan(1048576, strlen($res['log']));
    }

    public function testAMissingFileOrALinkIsNotReadable(): void
    {
        $missing = sys_get_temp_dir() . '/sst1053err_missing_' . bin2hex(random_bytes(8));
        $this->assertFalse(restore_psql_errors_read($missing, self::WORK_FILE, self::CAL_KEY)['readable']);
        $target = $this->psqlErrorFile("ERROR:  x\n");
        $link = $target . '.link';
        symlink($target, $link);
        $res = restore_psql_errors_read($link, self::WORK_FILE, self::CAL_KEY);
        unlink($link);
        unlink($target);
        $this->assertSame(array('readable' => false, 'count' => 0, 'messages' => array(), 'more' => 0, 'truncated' => false, 'size' => 0, 'read' => 0, 'log' => ''), $res);
    }

    /**
     * Whole characters on a UTF-8 page: café, Åland (C3 85: byte 85 is not white space) and € from a UTF-8 import, and the
     * same words from a LATIN9 import (€ is A4 in LATIN9), all end up as the same UTF-8 text.
     */
    public function testWholeCharactersReachAUtf8Page(): void
    {
        $want = "ERROR: caf\xc3\xa9 \xc3\x85land 100 \xe2\x82\xac";
        $a = $this->readPsqlErrors("ERROR:  caf\xc3\xa9  \xc3\x85land\t100 \xe2\x82\xac\r\n", 'UTF8', 'UTF-8');
        $b = $this->readPsqlErrors("ERROR:  caf\xe9  \xc5land\t100 \xa4\r\n", 'LATIN9', 'UTF-8');
        $this->assertSame($want, $a['messages'][0]['text']);
        $this->assertSame($want, $b['messages'][0]['text']);
        $this->assertSame($this->calibrationLines() . $this->psqlStderr("ERROR:  caf\xe9  \xc5land\t100 \xa4\n"), $b['log']); // the log keeps the messages' own encoding
        $this->assertStringContainsString("<li>$want</li>", restore_psql_errors_html($b, $this->psqlErrorTexts(), 'UTF-8', 'x'));
    }

    /**
     * Whole characters on a LATIN9 install's page (single-byte, declared ISO-8859-1, LATIN9 bytes): € (A4), café and Åland
     * from a UTF-8 import and from a LATIN9 import; a character LATIN9 lacks becomes ?.
     */
    public function testWholeCharactersReachALatin9Page(): void
    {
        $want = "ERROR: caf\xe9 \xc5land 100 \xa4";
        $a = $this->readPsqlErrors("ERROR:  caf\xc3\xa9 \xc3\x85land 100 \xe2\x82\xac\n", 'UTF8', 'ISO-8859-1');
        $b = $this->readPsqlErrors("ERROR:  caf\xe9 \xc5land 100 \xa4\n", 'LATIN9', 'ISO-8859-1');
        $this->assertSame($want, $a['messages'][0]['text']);
        $this->assertSame($want, $b['messages'][0]['text']);
        $this->assertSame("ERROR: a ? b", $this->readPsqlErrors("ERROR: a \xe2\x80\x94 b\n", 'UTF8', 'ISO-8859-1')['messages'][0]['text']);
        $this->assertStringContainsString("<li>$want</li>", restore_psql_errors_html($b, $this->psqlErrorTexts(), 'ISO-8859-1', 'x'));
    }

    /**
     * A long line is capped by characters after the conversion, never by bytes: 400 × æ keeps 300 whole æ (UTF-8 page) or
     * 300 bytes E6 (LATIN9 page); a byte that is not valid UTF-8 becomes ? instead of breaking the rest; LATIN9 C3 A9 E9
     * (Ã © é, bytes that also look like UTF-8) arrives whole.
     */
    public function testALongLineIsCappedByCharacters(): void
    {
        $this->assertSame('ERROR: ' . str_repeat("\xc3\xa6", 293) . '...', $this->readPsqlErrors('ERROR: ' . str_repeat("\xc3\xa6", 400))['messages'][0]['text']);
        $this->assertSame('ERROR: ' . str_repeat("\xe6", 293) . '...', $this->readPsqlErrors('ERROR: ' . str_repeat("\xe6", 400), 'LATIN9', 'ISO-8859-1')['messages'][0]['text']);
        $this->assertSame("ERROR: caf\xc3\xa9 ? x", $this->readPsqlErrors("ERROR: caf\xc3\xa9 \xff x")['messages'][0]['text']);
        $this->assertSame('ERROR: ' . str_repeat('a', 290) . "\xc3\x83\xc2\xa9\xc3\xa9", $this->readPsqlErrors('ERROR: ' . str_repeat('a', 290) . "\xc3\xa9\xe9", 'LATIN9', 'UTF-8')['messages'][0]['text']);
    }

    public function testTheErrorPageListsTheLinesEscapedWithALinkToTheLogin(): void
    {
        $errors = array('readable' => true, 'count' => 3, 'more' => 0, 'truncated' => false, 'messages' => array(
            array('text' => 'ERROR: relation "<b>x</b>" does not exist', 'times' => 2),
            array('text' => 'ERROR: division by zero', 'times' => 1),
        ));
        $html = restore_psql_errors_html($errors, $this->psqlErrorTexts(), 'UTF-8', '../index/index.php?regnskab=Kursus 1&x="y"');
        $this->assertStringContainsString('Regnskabet er gendannet med fejl', $html);
        $this->assertStringContainsString('Databasen meldte 3 fejl.', $html);
        $this->assertStringContainsString('<li>ERROR: relation &quot;&lt;b&gt;x&lt;/b&gt;&quot; does not exist (2&times;)</li>', $html);
        $this->assertStringContainsString('<li>ERROR: division by zero</li>', $html);
        $this->assertStringContainsString("<a href='../index/index.php?regnskab=Kursus 1&amp;x=&quot;y&quot;'>Log ind igen</a>", $html);
        $this->assertStringNotContainsString('flere fejl', $html);
        $this->assertStringNotContainsString('genskabt', $html);
        $this->assertStringNotContainsString('alert(', $html);
    }

    /**
     * When the restore fails after psql has run (Greptile/CodeRabbit on #1308/#1309: no version in the restored data),
     * the failure message gets psql's errors in the same box as the error page, without its title and link; nothing when
     * psql did not run or the error page would not have been shown. printRestoreFailure() (lifted from admin/restore.php)
     * prints the box under the message for a RestoreImportFailure and nothing more for another RuntimeException.
     */
    public function testAFailureAfterPsqlShowsItsErrors(): void
    {
        $errors = array('readable' => true, 'count' => 2, 'more' => 0, 'truncated' => false, 'messages' => array(
            array('text' => 'ERROR: invalid input syntax for type integer: "<x>"', 'times' => 1),
            array('text' => 'ERROR: relation "public.grupper" does not exist', 'times' => 1),
        ));
        $box = restore_psql_errors_failure_html($errors, $this->psqlErrorTexts(), 'UTF-8');
        $this->assertStringStartsWith("<div id='restore-import-errors' role='alert'", $box);
        $this->assertStringContainsString('Databasen meldte 2 fejl.', $box);
        $this->assertStringContainsString('<li>ERROR: invalid input syntax for type integer: &quot;&lt;x&gt;&quot;</li>', $box);
        $this->assertStringNotContainsString('gendannet med fejl', $box);
        $this->assertStringNotContainsString('<a ', $box);
        $this->assertSame(restore_psql_errors_list_html($errors, $this->psqlErrorTexts(), 'UTF-8'), substr($box, strpos($box, '>') + 1, -strlen('</div>')));
        $this->assertStringContainsString(restore_psql_errors_list_html($errors, $this->psqlErrorTexts(), 'UTF-8'), restore_psql_errors_html($errors, $this->psqlErrorTexts(), 'UTF-8', 'x'));
        $clean = array('readable' => true, 'count' => 0, 'more' => 0, 'truncated' => false, 'messages' => array());
        $this->assertSame('', restore_psql_errors_failure_html($clean, $this->psqlErrorTexts(), 'UTF-8'));
        $this->assertSame('', restore_psql_errors_failure_html(null, $this->psqlErrorTexts(), 'UTF-8'));
        $unreadable = array('readable' => false, 'count' => 0, 'more' => 0, 'truncated' => false, 'messages' => array());
        $this->assertStringContainsString('Kunne ikke læses.', restore_psql_errors_failure_html($unreadable, $this->psqlErrorTexts(), 'UTF-8'));

        $failure = new RestoreImportFailure('The restored database has no version. The existing data has already been replaced.', $box);
        $this->assertInstanceOf(RuntimeException::class, $failure);
        $this->assertSame($box, $failure->getDetailsHtml());
        $this->assertSame('', (new RestoreImportFailure('x'))->getDetailsHtml());

        if (!function_exists('printRestoreFailure')) {
            $page = (string) file_get_contents(__DIR__ . '/../../admin/restore.php');
            $this->assertSame(1, preg_match('/^function printRestoreFailure\(RuntimeException \$e\) \{\n.*?^\}\n/ms', $page, $m), 'printRestoreFailure() in admin/restore.php');
            eval($m[0]);
        }
        $log = (string) tempnam(sys_get_temp_dir(), 'sst1053log');
        $oldLog = ini_set('error_log', $log); // printRestoreFailure() logs the message
        try {
            ob_start();
            printRestoreFailure($failure);
            $shown = (string) ob_get_clean();
            ob_start();
            printRestoreFailure(new RuntimeException('Database restore failed.'));
            $plain = (string) ob_get_clean();
        } finally {
            ini_set('error_log', (string) $oldLog);
            unlink($log);
        }
        $this->assertStringContainsString('has no version', $shown);
        $this->assertStringContainsString($box, $shown);
        $this->assertLessThan(strpos($shown, '<script>'), strpos($shown, $box), 'the errors come under the message, before the alert');
        $this->assertStringContainsString('Database restore failed.', $plain);
        $this->assertStringNotContainsString('restore-import-errors', $plain);
    }

    public function testTheErrorPageClosesAPopupAndSaysWhenTheOutputIsUnreadable(): void
    {
        $one = array('readable' => true, 'count' => 1, 'more' => 0, 'truncated' => false, 'messages' => array(array('text' => 'ERROR: a', 'times' => 1)));
        $popupHtml = restore_psql_errors_html($one, $this->psqlErrorTexts(), 'UTF-8', '../index/index.php?regnskab=Kursus%201', true);
        $this->assertStringContainsString("<a href='../index/index.php?regnskab=Kursus%201' onclick=\"if (window.opener &amp;&amp; !window.opener.closed) {window.opener.location.href = &quot;../index/index.php?regnskab=Kursus%201&quot;; window.close(); return false;}\">Luk</a>", $popupHtml);
        $this->assertStringNotContainsString('onclick', restore_psql_errors_html($one, $this->psqlErrorTexts(), 'UTF-8', 'x'));
        $none = array('readable' => false, 'count' => 0, 'more' => 0, 'truncated' => false, 'messages' => array());
        $html = restore_psql_errors_html($none, $this->psqlErrorTexts(), 'UTF-8', 'x');
        $this->assertStringContainsString('Kunne ikke læses.', $html);
        $this->assertStringNotContainsString('Databasen meldte', $html);
        $this->assertStringNotContainsString('<ul', $html);
    }

    /**
     * Your round 76 case: restore_psql_import() starts psql without a shell, in the work file's folder, with the plain name
     * after -f, also when the folder's name has non-ASCII characters, a line break and spaces and PHP runs in the C locale
     * (where escapeshellarg() drops non-ASCII bytes). A stand-in program records its arguments and folder, writes to its
     * output (passed on) and its error output (into the error file) and exits with status 3.
     */
    public function testThePsqlImportRunsWithoutAShellInTheWorkFolder(): void
    {
        $locale = setlocale(LC_CTYPE, '0');
        setlocale(LC_CTYPE, 'C');
        $base = sys_get_temp_dir() . '/sst1053imp' . bin2hex(random_bytes(4));
        $dir = $base . "/ty\xc3\xa6 mappe\nmed linjeskift";
        mkdir($dir, 0700, true);
        $work = $dir . '/restore_0123456789abcdef.sql';
        file_put_contents($work, "SELECT 1;\n");
        $err = $dir . '/restore_err.txt';
        $prog = $base . '/fake-psql';
        file_put_contents($prog, "#!/bin/sh\nprintf '%s\\n' \"\$@\" > \"\$0.args\"\npwd > \"\$0.cwd\"\nhead -c 20 \"\$7\" > \"\$0.input\"\necho \"\${LC_MESSAGES-unset} \${LC_ALL-unset}\" > \"\$0.lc\"\necho 'SET'\necho 'psql:restore_0123456789abcdef.sql:1: ERROR:  22012: x' >&2\nexit 3\n");
        chmod($prog, 0700);
        ob_start();
        $code = restore_psql_import($prog, 'host=/tmp/pgsock dbname=x user=y', $work, $err);
        $out = ob_get_clean();
        setlocale(LC_CTYPE, $locale);
        $this->assertSame(3, $code);
        $this->assertSame("SET\n", $out);
        $this->assertSame("-X\n-v\nVERBOSITY=verbose\n-d\nhost=/tmp/pgsock dbname=x user=y\n-f\nrestore_0123456789abcdef.sql\n", file_get_contents($prog . '.args'));
        $this->assertSame("C unset\n", file_get_contents($prog . '.lc')); // psql's own texts in English; LC_ALL (if set) moved to LC_CTYPE
        $this->assertSame($dir . "\n", file_get_contents($prog . '.cwd'));
        $this->assertSame("SELECT 1;\n", file_get_contents($prog . '.input'));
        $this->assertSame("psql:restore_0123456789abcdef.sql:1: ERROR:  22012: x\n", file_get_contents($err));
        $res = restore_psql_errors_read($err, basename($work), self::CAL_KEY);
        $this->assertSame(1, $res['count']); // no calibration in this output: an unknown severity word counts as an error
        foreach (array($work, $err, $prog, $prog . '.args', $prog . '.cwd', $prog . '.input', $prog . '.lc') as $f) unlink($f);
        rmdir($dir);
        rmdir(dirname($dir));
    }

    /**
     * Your round 77/78 cases: with proc_open() or proc_close() disabled in PHP (each alone), restore_psql_import_available()
     * says no and restore_psql_import() returns -1 instead of stopping with an error (admin/restore.php refuses before the
     * ledger is dropped). Run in a child PHP with disable_functions; the child must exit 0. Without either disabled both work.
     */
    public function testThePsqlImportReportsADisabledProcFunction(): void
    {
        $inc = var_export(dirname(__DIR__, 2) . '/includes/restoreDumpCheck.php', true);
        foreach (array('proc_open' => 'false -1', 'proc_close' => 'false -1', '' => 'true 0') as $disabled => $want) {
            $code = 0;
            $out = array();
            $php = "require $inc; var_export(restore_psql_import_available()); echo ' '; echo restore_psql_import('/bin/true', 'x', '/tmp/restore_x.sql', '/dev/null');";
            exec(escapeshellarg(PHP_BINARY) . ' -n -d disable_functions=' . escapeshellarg($disabled) . ' -r ' . escapeshellarg($php) . ' 2>&1', $out, $code);
            $this->assertSame(0, $code, "disabled '$disabled': " . implode("\n", $out));
            $this->assertSame(array($want), $out, "disabled '$disabled'");
        }
    }

    /**
     * Your round 79 case: 21 different errors early, then over 1 MB of warnings, then one more error after the part read.
     * The page lists 20, counts 1 more and says the errors are in the server log up to 1 MB (not that all are there),
     * and that the text was cut. The same output without the warnings (complete) is the control: 22 errors, 2 more.
     */
    public function testTheMoreLineDoesNotPromiseMoreThanTheLogHas(): void
    {
        $early = '';
        for ($i = 1; $i <= 21; $i++) $early .= "ERROR:  relation \"early_$i\" does not exist\n";
        $late = "ERROR:  relation \"after_the_cut\" does not exist\n";
        $cut = $this->readPsqlErrors($early . str_repeat('WARNING:  ' . str_repeat('w', 1000) . "\n", 1100) . $late);
        $this->assertTrue($cut['truncated']);
        $this->assertSame(21, $cut['count']);
        $this->assertCount(20, $cut['messages']);
        $this->assertSame(1, $cut['more']);
        $this->assertStringNotContainsString('after_the_cut', $cut['log']);
        $html = restore_psql_errors_html($cut, $this->psqlErrorTexts(), 'UTF-8', 'x');
        $this->assertStringContainsString('<p>... og 1 flere fejl. Fejlene er skrevet i serverens log (op til 1 MB).</p>', $html);
        $this->assertStringContainsString('<p>Fejlteksten er afkortet.</p>', $html);
        $this->assertStringNotContainsString('after_the_cut', $html);
        $whole = $this->readPsqlErrors($early . $late);
        $this->assertFalse($whole['truncated']);
        $this->assertSame(22, $whole['count']);
        $this->assertSame(2, $whole['more']);
        $this->assertStringContainsString('after_the_cut', $whole['log']);
        $this->assertStringNotContainsString('afkortet', restore_psql_errors_html($whole, $this->psqlErrorTexts(), 'UTF-8', 'x'));
    }

    /**
     * Your round 80 case: the server writes its severity words in its own language. The calibration lines give this
     * session's words (Danish FEJL/ADVARSEL/BEMÆRK/INFO, French ERREUR/AVERTISSEMENT/NOTICE/INFO), and the page shows the
     * server's own words.
     */
    public function testErrorsAreFoundByTheCalibratedWordInAnyLanguage(): void
    {
        $p = 'psql:' . self::WORK_FILE . ':';
        $da = array('notice' => "BEM\xc3\x86RK", 'info' => 'INFO', 'warning' => 'ADVARSEL', 'error' => 'FEJL');
        $danish = $p . "10: FEJL:  22012: division med nul\nLOCATION:  int4div, int.c:870\n"
            . $p . "11: ADVARSEL:  01000: bare en advarsel\n"
            . $p . "12: BEM\xc3\x86RK:  00000: en bem\xc3\xa6rkning\n"
            . $p . "13: FEJL:  42P01: relationen \"t\" findes ikke\n";
        $res = $this->readPsqlErrors($danish, 'UTF8', 'UTF-8', 20, 1048576, false, $da);
        $this->assertSame(2, $res['count']);
        $this->assertSame(array('FEJL: division med nul', 'FEJL: relationen "t" findes ikke'), array_column($res['messages'], 'text'));
        $fr = array('notice' => 'NOTICE', 'info' => 'INFO', 'warning' => 'ATTENTION', 'error' => 'ERREUR');
        $french = $p . "10: ERREUR:  22012: division par z\xc3\xa9ro\n" . $p . "11: ATTENTION:  01000: seulement un avertissement\n";
        $res = $this->readPsqlErrors($french, 'UTF8', 'UTF-8', 20, 1048576, false, $fr);
        $this->assertSame(1, $res['count']);
        $this->assertSame("ERREUR: division par z\xc3\xa9ro", $res['messages'][0]['text']);
        $warningsOnly = $this->readPsqlErrors($p . "10: ADVARSEL:  01000: kun en advarsel\n" . $p . "11: INFO:  00000: info\n", 'UTF8', 'UTF-8', 20, 1048576, false, $da);
        $this->assertSame(0, $warningsOnly['count']);
        $this->assertFalse(restore_psql_errors_need_page($warningsOnly));
    }

    /**
     * Your round 81 case: PL/pgSQL can give a severity any SQLSTATE. An EXCEPTION raised with a warning-class SQLSTATE is
     * an error; a WARNING raised with an error-class SQLSTATE is not; the word decides, in English and in Danish.
     */
    public function testTheSeverityWordDecidesNotTheSqlstate(): void
    {
        $p = 'psql:' . self::WORK_FILE . ':';
        $da = array('notice' => "BEM\xc3\x86RK", 'info' => 'INFO', 'warning' => 'ADVARSEL', 'error' => 'FEJL');
        foreach (array(array(self::ENGLISH, 'ERROR', 'WARNING'), array($da, 'FEJL', 'ADVARSEL')) as $case) {
            list($words, $err, $warn) = $case;
            $res = $this->readPsqlErrors($p . "10: $err:  01000: raised as an exception\n" . $p . "11: $warn:  22012: raised as a warning\n", 'UTF8', 'UTF-8', 20, 1048576, false, $words);
            $this->assertSame(1, $res['count'], $err);
            $this->assertSame(array("$err: raised as an exception"), array_column($res['messages'], 'text'));
            $this->assertTrue(restore_psql_errors_need_page($res));
            $warningOnly = $this->readPsqlErrors($p . "11: $warn:  22012: raised as a warning\n", 'UTF8', 'UTF-8', 20, 1048576, false, $words);
            $this->assertSame(0, $warningOnly['count'], $warn);
            $this->assertFalse(restore_psql_errors_need_page($warningOnly));
        }
    }

    /**
     * restore_psql_error_message() with calibrated words: the error word is an error, the notice/info/warning words are
     * not; psql's own error: is an error and its warning:/notice: are not; FATAL, PANIC, an unknown word and no calibration
     * at all count as errors. The calibration SQL has the four messages with the key's letters and digits only.
     */
    public function testWhichPsqlMessagesAreErrors(): void
    {
        $w = self::ENGLISH;
        $this->assertNull(restore_psql_error_message('NOTICE:  00000: x', $w));
        $this->assertNull(restore_psql_error_message('WARNING:  22012: x', $w));
        $this->assertNull(restore_psql_error_message('INFO:  00000: x', $w));
        $this->assertSame('ERROR: x', restore_psql_error_message('ERROR:  01000: x', $w));
        $this->assertSame('FATAL: x', restore_psql_error_message('FATAL:  57P01: x', $w));
        $this->assertSame('PANIC: x', restore_psql_error_message('PANIC:  XX000: x', $w));
        $this->assertSame('ERREUR: x', restore_psql_error_message('ERREUR:  22012: x', $w)); // another language than calibrated
        $this->assertSame('WARNING: x', restore_psql_error_message('WARNING:  01000: x', array())); // no calibration
        $this->assertSame('error: connection lost', restore_psql_error_message('error: connection lost', $w));
        $this->assertNull(restore_psql_error_message('warning: x', $w));
        $this->assertNull(restore_psql_error_message('notice: x', $w));
        $this->assertSame('SOMETHING ELSE', restore_psql_error_message('SOMETHING ELSE', $w));
        $sql = restore_psql_calibration_sql("ab'c;12");
        $this->assertStringContainsString("RAISE EXCEPTION 'sst1053-calibration-abc12-error'", $sql);
        $this->assertSame(6, substr_count($sql, 'sst1053-calibration-abc12-'));
        $this->assertNull(restore_psql_error_message('DEBUG:  00000: x', $w));
        $this->assertNull(restore_psql_error_message('LOG:  00000: x', $w));
        $this->assertStringNotContainsString('\\', $sql);
    }

    /**
     * restore_psql_error_message() compares severity words as UTF-8 text: a word calibrated in UTF-8 or LATIN9 matches the
     * same word written in UTF8, LATIN1, LATIN9 or WIN1252 later in the session; the calibrated error word is an error in
     * any of them; a word that is none of the calibrated ones is still an error. restore_psql_severity_decode() reads the
     * characters where LATIN9 and WIN1252 differ from LATIN1, and refuses a byte WIN1252 does not define and invalid UTF-8.
     */
    public function testSeverityWordsMatchAcrossEncodings(): void
    {
        $danish = array('debug' => "FEJLS\xc3\x98GNING", 'log' => 'LOGBESKED', 'notice' => "BEM\xc3\x86RK", 'info' => 'INFO', 'warning' => 'ADVARSEL', 'error' => 'FEJL');
        $latin9 = array_map(function ($w) {
            return (string) restore_dump_encode($w, 'UTF8', 'LATIN9');
        }, $danish);
        foreach (array('UTF8' => $danish, 'LATIN9' => $latin9) as $calibrated => $words) {
            foreach (array("FEJLS\xc3\x98GNING", "FEJLS\xd8GNING", "BEM\xc3\x86RK", "BEM\xc6RK", 'ADVARSEL', 'INFO', 'LOGBESKED') as $seen) {
                $this->assertNull(restore_psql_error_message("$seen:  00000: x", $words, $calibrated), "$calibrated " . bin2hex($seen));
            }
            $this->assertSame('FEJL: x', restore_psql_error_message('FEJL:  01000: x', $words, $calibrated));
            $this->assertSame("FEJLS\xc3\x85GNING: x", restore_psql_error_message("FEJLS\xc3\x85GNING:  00000: x", $words, $calibrated)); // another word
            $this->assertSame("BEM\xe6RK: x", restore_psql_error_message("BEM\xe6RK:  00000: x", $words, $calibrated)); // lower-case \xe6 is another word
        }
        $this->assertSame("\xe2\x82\xac\xc5\xa0\xc5\x92", restore_psql_severity_decode("\xa4\xa6\xbc", 'LATIN9'));
        $this->assertSame("\xc2\xa4\xc2\xa6\xc2\xbc", restore_psql_severity_decode("\xa4\xa6\xbc", 'LATIN1'));
        $this->assertSame("\xe2\x82\xac\xe2\x80\x9c", restore_psql_severity_decode("\x80\x93", 'WIN1252'));
        $this->assertNull(restore_psql_severity_decode("\x81", 'WIN1252'));
        $this->assertNull(restore_psql_severity_decode("\xd8", 'UTF8'));
        $this->assertNull(restore_psql_severity_decode('x', 'SJIS'));
        $this->assertSame(array("FEJLS\xc3\x98GNING"), restore_psql_severity_forms("FEJLS\xd8GNING")); // not UTF-8; the same in LATIN1, LATIN9 and WIN1252
        $this->assertSame(array("FEJLS\xc3\x98GNING", "FEJLS\xc3\x83\xc2\x98GNING", "FEJLS\xc3\x83\xcb\x9cGNING"), restore_psql_severity_forms("FEJLS\xc3\x98GNING"));
    }

    /**
     * restore_psql_errors_read() on output where the calibration came in UTF-8 and the backup then switched the session
     * to LATIN1: the Danish debug and notice words in LATIN1 are not errors, the error word is, and its line is listed.
     */
    public function testErrorOutputAfterAClientEncodingSwitchIsReadWithTheSameWords(): void
    {
        $danish = array('debug' => "FEJLS\xc3\x98GNING", 'log' => 'LOGBESKED', 'notice' => "BEM\xc3\x86RK", 'info' => 'INFO', 'warning' => 'ADVARSEL', 'error' => 'FEJL');
        $p = 'psql:' . self::WORK_FILE . ':9: ';
        $res = $this->readPsqlErrors($p . "FEJLS\xd8GNING:  00000: a debug message\n" . $p . "BEM\xc6RK:  00000: a notice\n" . $p . "FEJL:  22012: division med nul\n", 'UTF8', 'UTF-8', 20, 1048576, false, $danish);
        $this->assertSame(1, $res['count']);
        $this->assertSame(array(array('text' => 'FEJL: division med nul', 'times' => 1)), $res['messages']);
        $this->assertTrue(restore_psql_errors_need_page($res));
    }

    /**
     * Real psql and PostgreSQL (psqlOrSkip(), pgConnectOrSkip(): runs in CI as the characterization suite does): restore_psql_import()
     * on a work file that starts with restore_psql_calibration_sql(), as admin/restore.php writes it, then each case and a
     * statement that works. With SALDI_CHAR_PG_LC_MESSAGES (e.g. da_DK.utf8 with a Danish catalog) the server writes in that
     * language. A division by zero, and an EXCEPTION raised with a warning-class SQLSTATE, are errors (count 1, the error
     * page); a WARNING, also one raised with an error-class SQLSTATE, is not; the statement after each one ran.
     */
    public function testRealPsqlErrorsAreFoundInTheServersLanguage(): void
    {
        $psql = $this->psqlOrSkip();
        pg_close($this->pgConnectOrSkip());
        $conn = implode(' ', $this->pgParts()) . ' dbname=postgres';
        $password = $this->psqlPasswordSet();
        $lc = getenv('SALDI_CHAR_PG_LC_MESSAGES');
        $options = getenv('PGOPTIONS');
        if ($lc !== false && $lc !== '') putenv('PGOPTIONS=' . trim(($options === false ? '' : $options) . ' -c lc_messages=' . $lc));
        $dir = sys_get_temp_dir() . '/sst1053real' . bin2hex(random_bytes(4));
        mkdir($dir, 0700);
        $key = bin2hex(random_bytes(16));
        $cases = array(
            'division' => array("SELECT 1/0;\n", 1),
            'exception01' => array("DO $$ BEGIN RAISE EXCEPTION 'exception with a warning code' USING ERRCODE = '01000'; END $$;\n", 1),
            'warning' => array("DO $$ BEGIN RAISE WARNING 'only a warning'; END $$;\n", 0),
            'warning22' => array("DO $$ BEGIN RAISE WARNING 'warning with an error code' USING ERRCODE = '22012'; END $$;\n", 0),
            'debuglog' => array("SET client_min_messages = debug1;\nDO $$ BEGIN RAISE DEBUG 'a debug message'; RAISE LOG 'a log message'; END $$;\nSET client_min_messages = warning;\n", 0),
        );
        $runs = array();
        foreach ($cases as $k => $case) {
            $work = "$dir/restore_0123456789abcdef.sql";
            $err = "$dir/err_$k.txt";
            file_put_contents($work, restore_psql_calibration_sql($key) . $case[0] . "SELECT 'after' AS still_runs;\n");
            ob_start();
            $code = restore_psql_import($psql, $conn, $work, $err);
            $out = ob_get_clean();
            $runs[$k] = array($code, $out, restore_psql_errors_read($err, basename($work), $key), file_get_contents($err));
            unlink($work);
            unlink($err);
        }
        rmdir($dir);
        if ($lc !== false && $lc !== '') putenv($options === false ? 'PGOPTIONS' : 'PGOPTIONS=' . $options);
        putenv($password === false ? 'PGPASSWORD' : 'PGPASSWORD=' . $password);
        $this->assertSame($password, getenv('PGPASSWORD')); // put back as it was
        foreach ($cases as $k => $case) {
            list($code, $out, $res, $raw) = $runs[$k];
            $this->assertSame(0, $code, "$k: $raw");
            $this->assertStringContainsString('after', $out, $k);
            $this->assertSame($case[1], $res['count'], "$k: $raw");
            $this->assertSame($case[1] > 0, restore_psql_errors_need_page($res), $k);
        }
        if ($lc !== false && strncmp($lc, 'da_', 3) === 0) $this->assertStringContainsString('FEJL:', $runs['division'][3]); // the server wrote Danish
    }

    /**
     * The severity cases of the encoding matrix: SQL, and how many errors it gives. DEBUG and LOG are sent with
     * client_min_messages debug1; an EXCEPTION with a warning-class SQLSTATE is an error, a WARNING with an error-class one
     * is not.
     *
     * @return array<string, array{0: string, 1: int}>
     */
    private function severityCases(): array
    {
        return array(
            'DEBUG' => array("SET client_min_messages = debug1;\nDO $$ BEGIN RAISE DEBUG 'a debug message'; END $$;\nSET client_min_messages = notice;\n", 0),
            'LOG' => array("SET client_min_messages = debug1;\nDO $$ BEGIN RAISE LOG 'a log message'; END $$;\nSET client_min_messages = notice;\n", 0),
            'INFO' => array("DO $$ BEGIN RAISE INFO 'an info message'; END $$;\n", 0),
            'NOTICE' => array("DO $$ BEGIN RAISE NOTICE 'a notice'; END $$;\n", 0),
            'WARNING' => array("DO $$ BEGIN RAISE WARNING 'a warning'; END $$;\n", 0),
            'WARNING 22012' => array("DO $$ BEGIN RAISE WARNING 'a warning with an error code' USING ERRCODE = '22012'; END $$;\n", 0),
            'ERROR' => array("SELECT 1/0;\n", 1),
            'EXCEPTION 01000' => array("DO $$ BEGIN RAISE EXCEPTION 'an exception with a warning code' USING ERRCODE = '01000'; END $$;\n", 1),
        );
    }

    /**
     * Real psql and PostgreSQL (psqlOrSkip(), pgConnectOrSkip(): runs in CI; SALDI_CHAR_PG_LC_MESSAGES for a server in another
     * language): a UTF8 and a LATIN9 ledger (own databases, dropped again), with no PGCLIENTENCODING in the environment and
     * with an inherited PGCLIENTENCODING=UTF8, and a work file that starts with the calibration and then switches
     * client_encoding to UTF8, LATIN1, LATIN9, WIN1252 or SQL_ASCII before each severity case (severityCases()).
     * restore_psql_import() gets the ledger's encoding, as admin/restore.php gives it. Each case gives its own number of
     * errors (a PostgreSQL that cannot convert between the ledger's encoding and the one switched to refuses the SET, one
     * error more), the page that goes with it, and the statement after it runs.
     */
    public function testRealPsqlSeverityIsReadAcrossClientEncodings(): void
    {
        $psql = $this->psqlOrSkip();
        $db = $this->pgConnectOrSkip();
        $parts = $this->pgParts();
        $suffix = bin2hex(random_bytes(4));
        $ledgers = array('UTF8' => "sst1053enc_u_$suffix", 'LATIN9' => "sst1053enc_l_$suffix");
        $lc = getenv('SALDI_CHAR_PG_LC_MESSAGES');
        $options = getenv('PGOPTIONS');
        $inherited = getenv('PGCLIENTENCODING');
        $password = $this->psqlPasswordSet();
        $dir = sys_get_temp_dir() . '/sst1053enc' . $suffix;
        mkdir($dir, 0700);
        $runs = array();
        try {
            foreach ($ledgers as $encoding => $name) {
                $this->assertNotFalse(pg_query($db, "CREATE DATABASE $name ENCODING '$encoding' LC_COLLATE 'C' LC_CTYPE 'C' TEMPLATE template0"));
            }
            if ($lc !== false && $lc !== '') putenv('PGOPTIONS=' . trim(($options === false ? '' : $options) . ' -c lc_messages=' . $lc));
            $key = bin2hex(random_bytes(16));
            foreach ($ledgers as $encoding => $name) {
                foreach (array('', 'UTF8') as $env) {
                    putenv($env === '' ? 'PGCLIENTENCODING' : "PGCLIENTENCODING=$env");
                    foreach (array('UTF8', 'LATIN1', 'LATIN9', 'WIN1252', 'SQL_ASCII') as $switch) {
                        foreach ($this->severityCases() as $case => $sql) {
                            $work = "$dir/restore_0123456789abcdef.sql";
                            $err = "$dir/err.txt";
                            file_put_contents($work, restore_psql_calibration_sql($key) . "SET client_encoding = '$switch';\n" . $sql[0] . "SELECT 'after' AS still_runs;\n");
                            ob_start();
                            $code = restore_psql_import($psql, implode(' ', $parts) . " dbname=$name", $work, $err, $encoding);
                            $out = ob_get_clean();
                            $res = restore_psql_errors_read($err, basename($work), $key, $encoding, $encoding === 'UTF8' ? 'UTF-8' : 'ISO-8859-15');
                            $runs[] = array("$encoding ledger, PGCLIENTENCODING=$env, client_encoding $switch, $case", $code, $out, $res, (string) file_get_contents($err),
                                $sql[1] + ($encoding === 'LATIN9' && ($switch === 'LATIN1' || $switch === 'WIN1252') ? 1 : 0));
                            unlink($work);
                            unlink($err);
                        }
                    }
                }
            }
        } finally {
            putenv($inherited === false ? 'PGCLIENTENCODING' : "PGCLIENTENCODING=$inherited");
            if ($lc !== false && $lc !== '') putenv($options === false ? 'PGOPTIONS' : 'PGOPTIONS=' . $options);
            putenv($password === false ? 'PGPASSWORD' : 'PGPASSWORD=' . $password);
            foreach (glob("$dir/*") ?: array() as $left) unlink($left); // a run that stopped half-way leaves its work and error file
            rmdir($dir);
            foreach ($ledgers as $name) pg_query($db, "DROP DATABASE IF EXISTS $name");
            pg_close($db);
        }
        $this->assertSame($password, getenv('PGPASSWORD')); // put back as it was
        $this->assertCount(2 * 2 * 5 * 8, $runs);
        $raws = '';
        foreach ($runs as $run) {
            list($label, $code, $out, $res, $raw, $want) = $run;
            $this->assertSame(0, $code, "$label: $raw");
            $this->assertStringContainsString('after', $out, $label);
            $this->assertSame($want, $res['count'], "$label: " . bin2hex($raw));
            $this->assertSame($want > 0, restore_psql_errors_need_page($res), $label);
            $raws .= $raw;
        }
        if ($lc !== false && strncmp($lc, 'da_', 3) === 0) { // the server wrote Danish, with its non-ASCII words in UTF-8 and in LATIN1/LATIN9
            $this->assertStringContainsString("FEJLS\xc3\x98GNING:", $raws);
            $this->assertStringContainsString("FEJLS\xd8GNING:", $raws);
        }
    }

    /**
     * restore_dump_piece_writer(): a LATIN9 piece is converted to UTF-8 and written whole; a pair of encodings that cannot
     * be converted writes the piece unchanged and sets the flag.
     */
    public function testThePieceWriterConvertsAndReportsAnUnknownPair(): void
    {
        $fp = fopen('php://memory', 'w+');
        $failed = false;
        $write = restore_dump_piece_writer($fp, 'LATIN9', 'UTF8', $failed);
        $this->assertTrue($write("caf\xe9 \xa4\n"));
        $this->assertFalse($failed);
        rewind($fp);
        $this->assertSame("caf\xc3\xa9 \xe2\x82\xac\n", stream_get_contents($fp));
        fclose($fp);
        $fp = fopen('php://memory', 'w+');
        $write = restore_dump_piece_writer($fp, 'SJIS', 'UTF8', $failed);
        $this->assertTrue($write("x\n"));
        $this->assertTrue($failed);
        rewind($fp);
        $this->assertSame("x\n", stream_get_contents($fp));
        fclose($fp);
    }

    /**
     * restore_psql_run() (the probes before the drop) runs a program without a shell and returns its output; in a child
     * PHP with shell_exec disabled it works the same, and with proc_open or proc_close disabled it returns ''.
     */
    public function testThePsqlProbesRunWithoutShellExec(): void
    {
        $this->assertSame("a b\n", restore_psql_run('/bin/echo', array('a', 'b')));
        $inc = var_export(dirname(__DIR__, 2) . '/includes/restoreDumpCheck.php', true);
        foreach (array('shell_exec' => '"x y\\n"', 'proc_open' => '""', 'proc_close' => '""') as $disabled => $want) {
            $code = 0;
            $out = array();
            $php = "require $inc; echo json_encode(restore_psql_run('/bin/echo', array('x', 'y')));";
            exec(escapeshellarg(PHP_BINARY) . ' -n -d disable_functions=' . escapeshellarg($disabled) . ' -r ' . escapeshellarg($php) . ' 2>&1', $out, $code);
            $this->assertSame(0, $code, "disabled $disabled: " . implode("\n", $out));
            $this->assertSame($want, implode("\n", $out), "disabled $disabled");
        }
    }
}
