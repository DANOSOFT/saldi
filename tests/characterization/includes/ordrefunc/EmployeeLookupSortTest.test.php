<?php
// 20261130 CDX/NTR Exercise the employee lookup's default sort without its page header and footer.
// 20261210 CL/LH MB-177 Load contact_lookup_sort_column(), which ansatopslag() now sorts through.

namespace EmployeeLookupSortFixture;

use PHPUnit\Framework\TestCase;

function findtekst($id, $language) { return (string) $id; }
function sidehoved(...$args) {}
function db_fetch_array($result) { return $result; }
function db_select($sql, ...$args)
{
    if (str_starts_with($sql, 'select * from ansatte')) {
        throw new \DomainException($sql);
    }
    return ['konto_id' => 42];
}

final class EmployeeLookupSortTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        $source = file_get_contents(dirname(__DIR__, 4) . '/includes/ordrefunc.php');
        // Execute the actual function, replacing only page and database boundaries.
        self::assertSame(1, preg_match('/^function ansatopslag\(.*?^}/ms', $source, $match));
        require_once dirname(__DIR__, 4) . '/includes/stdFunc/orderIdFromLink.php';
        eval('namespace ' . __NAMESPACE__ . ';' . $match[0]);
    }

    public function test_default_and_selected_employee_sort_columns(): void
    {
        $oldGet = $_GET;
        $oldMenu = $GLOBALS['menu'] ?? null;
        $GLOBALS['menu'] = '';
        $warnings = [];
        set_error_handler(static function ($severity, $message) use (&$warnings): bool {
            $warnings[] = $message;
            return true;
        });
        try {
            foreach (['' => 'navn', 'navn' => 'navn', 'tlf' => 'tlf', 'mobil' => 'mobil', 'email' => 'email'] as $sort => $column) {
                $_GET = ['sort' => $sort];
                ob_start();
                try {
                    ansatopslag($sort, 'kontakt', 7);
                    self::fail('Expected the employee lookup query');
                } catch (\DomainException $error) {
                    self::assertSame('select * from ansatte where konto_id = 42 order by ' . $column, $error->getMessage());
                } finally {
                    ob_end_clean();
                }
            }
            // Existing translation-scope warnings remain visible as an explicit baseline.
            self::assertSame(array_fill(0, 10, 'Undefined variable $sprog_id'), $warnings);
        } finally {
            restore_error_handler();
            $_GET = $oldGet;
            $GLOBALS['menu'] = $oldMenu;
        }
    }
}
