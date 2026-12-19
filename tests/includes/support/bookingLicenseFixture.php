<?php
// 20261218 CDX/ASR Isolated licence readers and admin toggle fixture; no real database or credentials.
// 20261219 CDX/ASR Model explicit-state writes and execute both admin AJAX controllers without a real database.

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$fixtureRows = $input['rows'] ?? array();
$fixtureQueries = $fixtureWrites = array();
$fixtureMasterWrites = array();
$fixtureTableExists = $input['table_exists'] ?? true;
$db_id = $input['account_id'] ?? 17;
$db_type = $input['db_type'] ?? 'postgres';
$sqdb = 'fixture_master';

final class BookingLicenceFixtureRows
{
    public function __construct(public array $rows) {}
}

/** @return BookingLicenceFixtureRows Rows from the in-memory master database. */
function db_select($sql, $location, $master = false)
{
    global $input, $fixtureRows, $fixtureQueries, $fixtureTableExists;
    $fixtureQueries[] = array('sql' => $sql, 'master' => $master);
    if (str_contains($sql, 'information_schema.tables')) {
        if (str_contains($sql, "'audit_log'")) {
            return new BookingLicenceFixtureRows(array());
        }
        return new BookingLicenceFixtureRows($fixtureTableExists ? array(array('table_name' => 'license_features')) : array());
    }
    if (str_contains($sql, 'GET_LOCK') || str_contains($sql, 'pg_try_advisory_lock')) {
        return new BookingLicenceFixtureRows(array(array('ok' => ($input['lock_available'] ?? true) ? 1 : 0)));
    }
    if (str_contains($sql, 'RELEASE_LOCK') || str_contains($sql, 'pg_advisory_unlock')) {
        return new BookingLicenceFixtureRows(array());
    }
    if (!str_contains($sql, 'license_features')) {
        throw new RuntimeException('Unexpected fixture query: ' . $sql);
    }
    $rows = $fixtureRows;
    if (preg_match("/regnskab_id = '?(-?[0-9]+)'?/", $sql, $match)) {
        $rows = array_filter($rows, static fn(array $row): bool => (int) $row['regnskab_id'] === (int) $match[1]);
    }
    if (preg_match("/feature_key = '([^']+)'/", $sql, $match)) {
        $rows = array_filter($rows, static fn(array $row): bool => $row['feature_key'] === $match[1]);
    }
    return new BookingLicenceFixtureRows(array_values($rows));
}

/** @return array|false The next fixture row, as the database wrapper returns it. */
function db_fetch_array($result)
{
    return array_shift($result->rows) ?? false;
}

/** @return string An escaped SQL string, without using a connection. */
function db_escape_string($value)
{
    return str_replace("'", "''", (string) $value);
}

/** @return void Apply licence state to the in-memory rows without touching a database. */
function db_modify($sql, $location, $master = false): void
{
    $GLOBALS['fixtureWrites'][] = $sql;
    $GLOBALS['fixtureMasterWrites'][] = $master;
    if (preg_match("/^INSERT INTO license_features \(regnskab_id, feature_key, enabled\) VALUES \((-?[0-9]+), '([^']+)', (true|false)\)/", $sql, $match)) {
        $found = false;
        foreach ($GLOBALS['fixtureRows'] as &$row) {
            if ((int) $row['regnskab_id'] === (int) $match[1] && $row['feature_key'] === $match[2]) {
                $row['enabled'] = $match[3] === 'true';
                $found = true;
                break;
            }
        }
        unset($row);
        if (!$found) {
            $GLOBALS['fixtureRows'][] = array('regnskab_id' => (int) $match[1], 'feature_key' => $match[2], 'enabled' => $match[3] === 'true', 'expires_at' => null);
        }
    }
    if (str_starts_with($sql, 'CREATE TABLE')) {
        $GLOBALS['fixtureTableExists'] = true;
    }
}

$root = dirname(__DIR__, 3);
$mode = $input['mode'];
if ($mode === 'runtime') {
    require $root . '/includes/license_func.php';
    if (array_key_exists('cache_loaded', $input)) {
        $GLOBALS['_license_cache_loaded'] = $input['cache_loaded'];
    }
    if (!empty($input['missing_account'])) {
        unset($db_id);
    }
    $result = array();
    foreach (array('booking', 'lager', 'kreditor') as $feature) {
        $result[$feature] = is_feature_licensed($feature, $input['explicit_account_id'] ?? null);
    }
} elseif ($mode === 'settings') {
    require $root . '/systemdata/settingsRegistry.php';
    if (!empty($input['missing_account'])) {
        unset($db_id);
    }
    $result = array();
    foreach (array('booking', 'lager', 'kreditor') as $feature) {
        $result[$feature] = settings_feature_licensed($feature);
    }
} elseif ($mode === 'assist') {
    require $root . '/includes/saldi_assist_context_token.php';
    $result = saldi_assist_licence_map(saldi_assist_licence_rows($db_id));
} elseif ($mode === 'set') {
    require $root . '/includes/stdFunc/featureLicense.php';
    $result = array();
    foreach ($input['states'] as $enabled) {
        $result[] = feature_license_set_enabled($db_id, $input['feature'], $enabled);
    }
} elseif ($mode === 'admin_set') {
    require $root . '/includes/stdFunc/featureLicense.php';
    function db_table_exists(string $table): bool
    {
        return $table === 'license_features';
    }
    $available_features = array('booking' => 'Booking', 'lager' => 'Lager', 'kreditor' => 'Kreditor');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_GET['ajax_license_toggle'] = '1';
    register_shutdown_function(static function (): void {
        echo "\n" . json_encode(array('status' => http_response_code(), 'queries' => $GLOBALS['fixtureQueries'], 'writes' => $GLOBALS['fixtureWrites'], 'rows' => $GLOBALS['fixtureRows']));
    });
    $source = file_get_contents($root . '/admin/' . $input['panel'] . '.php');
    $start = strpos($source, '// Handle AJAX License state update');
    $end = strpos($source, '// Handle AJAX Invoice fetch', $start);
    if ($start === false || $end === false) {
        throw new RuntimeException('Licence AJAX controller not found.');
    }
    $controller = substr($source, $start, $end - $start);
    // CLI has no HTTP request body; only the transport input is replaced, keeping validation and writes intact.
    $controller = str_replace("file_get_contents('php://input')", "json_encode(\$GLOBALS['input']['request'])", $controller);
    eval($controller);
} elseif ($mode === 'schema') {
    require $root . '/includes/structure/licenseFeaturesSchema.php';
    $result = array(license_features_schema(), license_features_schema());
} elseif ($mode === 'admin_guard') {
    // Execute the actual pre-controller guard with an authenticated-session resolver and translation fixture.
    // The existing MasterAdminRightTest checks how the resolver interprets stored master rights.
    function masterUserHasAdminRights(string $username): bool
    {
        return $username === 'fixture-user' && !empty($GLOBALS['input']['admin']);
    }
    function findtekst($key, $language): string
    {
        return 'No access';
    }
    require $root . '/includes/permissions.php';
    $db = !empty($input['tenant']) ? 'fixture_tenant' : $sqdb;
    $brugernavn_raw = 'fixture-user';
    $sprog_id = 1;
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/admin/license_manager.php';
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    if (!empty($input['valid_csrf'])) {
        $_POST['csrf_token'] = $_SESSION['csrf_token'];
    }
    $reachedController = false;
    register_shutdown_function(static function () use (&$reachedController): void {
        echo "\n" . json_encode(array('result' => array('allowed' => $reachedController, 'status' => http_response_code()), 'writes' => $GLOBALS['fixtureWrites']));
    });
    $source = file_get_contents($root . '/admin/license_manager.php');
    $start = strpos($source, 'if ($db !== $sqdb');
    $end = strpos($source, '// Available features', $start);
    if ($start === false || $end === false || $end > strpos($source, 'db_modify(')) {
        throw new RuntimeException('Licence administration must be guarded before its controller writes.');
    }
    eval(substr($source, $start, $end - $start));
    $reachedController = true;
    exit;
} else {
    throw new RuntimeException('Unknown fixture mode');
}
echo json_encode(array('result' => $result, 'queries' => $fixtureQueries, 'writes' => $fixtureWrites, 'master_writes' => $fixtureMasterWrites, 'rows' => $fixtureRows), JSON_THROW_ON_ERROR);
