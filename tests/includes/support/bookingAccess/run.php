<?php
// 20261218 CDX/ASR Isolate booking entry scripts: only master licence/routing reads are allowed before a denial.
// 20261218 CDX/ASR Model the authenticated tenant database and surface PHP diagnostics consistently with CI.
// 20261219 CDX/ASR Load completion ownership guards while exercising the disabled entry points.

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

$root = dirname(__DIR__, 4);
$endpoint = $argv[1];
$state = $argv[2];
$temporary = sys_get_temp_dir() . '/saldi-booking-access-' . bin2hex(random_bytes(8));
$tenantAccess = false;
$error = null;
$masterConnection = true;
$db_id = 902;
$sqhost = $squser = $sqpass = '';
$bruger_id = 1;
$authenticated = str_starts_with($endpoint, 'rental/') || $endpoint === 'debitor/rental.php';
$grantId = $authenticated ? 902 : 701;
$_GET = ['id' => $endpoint === 'booking/index.php' ? '701' : 'fixture_7', 'db' => 'fixture_7', 'condition' => 'used', 'getAllProducts' => '1'];
$_SERVER['SCRIPT_NAME'] = '/' . $endpoint;
$_SERVER['REQUEST_URI'] = '/' . $endpoint;
$_SERVER['REQUEST_SCHEME'] = 'https';
$_SERVER['HTTP_HOST'] = 'example.invalid';
http_response_code(200);
ob_start();

/** @return void */
function removeBookingFixture($directory)
{
    foreach (new FilesystemIterator($directory) as $entry) {
        if ($entry->isDir()) {
            removeBookingFixture($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($directory);
}

register_shutdown_function(static function () use (&$tenantAccess, &$error, $temporary): void {
    $output = '';
    while (ob_get_level()) {
        $output = ob_get_clean() . $output;
    }
    $lastError = error_get_last();
    if ($lastError !== null && in_array($lastError['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true)) {
        $error = $lastError['message'];
    }
    if (is_dir($temporary)) {
        removeBookingFixture($temporary);
    }
    echo json_encode(['status' => http_response_code(), 'tenantAccess' => $tenantAccess, 'globalDbId' => $GLOBALS['db_id'], 'output' => $output, 'error' => $error]);
});

final class BookingDataReached extends RuntimeException {}

/** @return ArrayIterator */
function db_select($query, $source)
{
    global $masterConnection, $state, $grantId, $tenantAccess;
    if (!$masterConnection) {
        $tenantAccess = true;
        throw new BookingDataReached();
    }
    if (str_contains($query, 'information_schema.tables')) {
        return new ArrayIterator($state === 'missing-table' ? [] : [['exists' => 1]]);
    }
    if (str_contains($query, 'FROM license_features')) {
        $rows = in_array($state, ['missing', 'unregistered'], true) ? [] : [[
            'regnskab_id' => $state === 'other-account' ? ($grantId === 701 ? 902 : 701) : $grantId,
            'feature_key' => 'booking',
            'enabled' => $state === 'disabled' ? 'f' : 't',
            'expires_at' => $state === 'expired' ? '2000-01-01' : null,
        ]];
        return new ArrayIterator($rows);
    }
    if (stripos($query, 'from regnskab') !== false) {
        return new ArrayIterator($state === 'unregistered' ? [] : [['id' => 701, 'db' => 'fixture_7']]);
    }
    if (str_contains($query, 'SELECT db FROM mysale')) {
        return new ArrayIterator([['db' => 'fixture_7']]);
    }
    $tenantAccess = true;
    throw new BookingDataReached();
}

/** @return array|false */
function db_fetch_array($result)
{
    if (!$result->valid()) {
        return false;
    }
    $row = $result->current();
    $result->next();
    return $row;
}

/** @return string */
function db_escape_string($value) { return str_replace("'", "''", (string) $value); }
/** @return mixed */
function ifset($value, $key, $default = null) { return $value[$key] ?? $default; }
/** @return void */
function rental_booking_customer_session($database) {}
/** @return void */
function ensureTableAndColumns(...$arguments)
{
    $GLOBALS['tenantAccess'] = true;
    throw new BookingDataReached();
}
/** @return void */
function db_connect(...$arguments)
{
    $GLOBALS['tenantAccess'] = true;
    throw new BookingDataReached();
}
/** @return void */
function db_modify(...$arguments)
{
    $GLOBALS['tenantAccess'] = true;
    throw new BookingDataReached();
}

$copied = [$endpoint, 'includes/bookingAccess.php', 'includes/bookingPaymentCompletion.php', 'includes/license_func.php', 'includes/stdFunc/featureLicense.php', 'includes/publicTenantDb.php', 'includes/stdFunc/rentalBookingCustomer.php', 'mysale/shopLookup.php'];
foreach ($copied as $path) {
    $directory = dirname($temporary . '/' . $path);
    if (!is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    $source = file_get_contents($root . '/' . $path);
    // CLI has php://stdin, whereas the web entry point reads php://input.
    file_put_contents($temporary . '/' . $path, str_replace('php://input', 'php://stdin', $source));
}
foreach (['includes/connect.php', 'includes/std_func.php', 'includes/ordrefunc.php', 'includes/vibrantPayment.php', 'includes/stdFunc/ensureTableAndColumns.php', 'includes/stdFunc/rentalPeriodTaken.php', 'includes/stdFunc/rentalClosedDays.php'] as $path) {
    $directory = dirname($temporary . '/' . $path);
    if (!is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    file_put_contents($temporary . '/' . $path, '<?php');
}
file_put_contents($temporary . '/includes/online.php', '<?php $masterConnection = false; $db_id = 902; $db = "fixture_7";');
chdir(dirname($temporary . '/' . $endpoint));
try {
    include $temporary . '/' . $endpoint;
} catch (BookingDataReached $reached) {
    // The enabled request reached its normal data path; no actual database or network is touched.
} catch (Throwable $failure) {
    $error = get_class($failure) . ': ' . $failure->getMessage();
}
