<?php
// 20261219 CDX/ASR Execute the real legacy debtor entry point with isolated session and database doubles.

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$root = dirname(__DIR__, 3);
$temporary = sys_get_temp_dir() . '/saldi-legacy-booking-' . bin2hex(random_bytes(8));
$tenantQueries = $writes = [];
$route = $error = null;
$masterConnection = true;
$db_id = 902;
$_GET = $input['get'] + ['sort' => '', 'nysort' => '', 'start' => ''];
$_POST = $input['post'];
$_SERVER['REQUEST_URI'] = '/fixture/debitor/debitor.php';
http_response_code(200);
ob_start();

final class LegacyDebtorDataReached extends RuntimeException {}

/** @return void */
function removeLegacyDebtorFixture(string $directory): void
{
    foreach (new FilesystemIterator($directory) as $entry) {
        if ($entry->isDir()) {
            removeLegacyDebtorFixture($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($directory);
}

register_shutdown_function(static function () use ($temporary): void {
    $output = '';
    while (ob_get_level()) {
        $output = ob_get_clean() . $output;
    }
    $lastError = error_get_last();
    if ($lastError !== null && in_array($lastError['type'], [E_ERROR, E_PARSE, E_COMPILE_ERROR], true)) {
        $GLOBALS['error'] = $lastError['message'];
    }
    if (is_dir($temporary)) {
        removeLegacyDebtorFixture($temporary);
    }
    echo json_encode([
        'status' => http_response_code(),
        'tenantQueries' => $GLOBALS['tenantQueries'],
        'writes' => $GLOBALS['writes'],
        'selection' => $GLOBALS['valg'] ?? null,
        'route' => $GLOBALS['route'],
        'output' => $output,
        'error' => $GLOBALS['error'],
    ], JSON_THROW_ON_ERROR);
});

/** @return ArrayIterator */
function db_select($query, $source)
{
    if (!$GLOBALS['masterConnection']) {
        $GLOBALS['tenantQueries'][] = $query;
        throw new LegacyDebtorDataReached();
    }
    if (str_contains($query, 'information_schema.tables')) {
        return new ArrayIterator([['exists' => 1]]);
    }
    if (str_contains($query, 'FROM license_features')) {
        $state = $GLOBALS['input']['state'];
        return new ArrayIterator($state === 'missing' ? [] : [[
            'regnskab_id' => 902,
            'feature_key' => 'booking',
            'enabled' => $state === 'disabled' ? 'f' : 't',
            'expires_at' => $state === 'expired' ? '2000-01-01' : null,
        ]]);
    }
    throw new RuntimeException('Unexpected master query: ' . $query);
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

/** @return void */
function db_modify($query, $source): void
{
    $GLOBALS['writes'][] = $query;
    throw new LegacyDebtorDataReached();
}

foreach (['debitor/debitor.php', 'includes/bookingAccess.php', 'includes/license_func.php', 'includes/stdFunc/featureLicense.php'] as $path) {
    $directory = dirname($temporary . '/' . $path);
    if (!is_dir($directory)) {
        mkdir($directory, 0700, true);
    }
    copy($root . '/' . $path, $temporary . '/' . $path);
}
foreach (['connect.php', 'udvaelg.php', 'row-hover-style.js.php', 'grid.php'] as $path) {
    file_put_contents($temporary . '/includes/' . $path, '<?php');
}
file_put_contents($temporary . '/includes/std_func.php', '<?php require_once ' . var_export($root . '/includes/std_func.php', true) . ';');
file_put_contents($temporary . '/includes/online.php', '<?php $masterConnection = false; $db_id = 902;');
file_put_contents($temporary . '/includes/crmLegacyRoute.php', '<?php $route = "historik"; exit;');
file_put_contents($temporary . '/debitor/debitor_kommission.php', '<?php $route = "kommission"; exit;');
chdir($temporary . '/debitor');
try {
    include $temporary . '/debitor/debitor.php';
} catch (LegacyDebtorDataReached $reached) {
    // The enabled or non-booking view reached normal work; never connect to a real tenant.
} catch (Throwable $failure) {
    $error = get_class($failure) . ': ' . $failure->getMessage();
}
