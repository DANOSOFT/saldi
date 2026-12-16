<?php
// 20261130 CDX/NTR Exercise the employee lookup's default sort without its page header and footer.
// 20261216 CL/SZ MB-146 An unknown column or a subquery in sort sorts by name instead of reaching the query.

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
            $sorts = [
                '' => 'navn', 'navn' => 'navn', 'tlf' => 'tlf', 'mobil' => 'mobil', 'email' => 'email',
                'nosuchcolumn' => 'navn', '(select count(*) from brugere)' => 'navn', 'tlf desc' => 'navn',
            ];
            foreach ($sorts as $sort => $column) {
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
            self::assertSame(array_fill(0, 2 * count($sorts), 'Undefined variable $sprog_id'), $warnings);
        } finally {
            restore_error_handler();
            $_GET = $oldGet;
            $GLOBALS['menu'] = $oldMenu;
        }
    }
}
