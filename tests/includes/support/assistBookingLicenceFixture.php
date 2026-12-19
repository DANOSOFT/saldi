<?php
// 20261219 CDX/ASR Distinguish tenant and master connections when loading Assist licences.

declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$db = 'tenant_17';
$queries = array();

/** @return object{rows:array<int,array<string,mixed>>} */
function db_select(string $sql, string $where, bool $master = false): object
{
    global $input, $queries;
    $queries[] = array('sql' => $sql, 'master' => $master);
    $source = $master ? 'master' : 'tenant';
    if (str_contains($sql, 'information_schema.tables')) {
        return (object) array('rows' => ($input[$source . '_table'] ?? true) ? array(array('exists' => 1)) : array());
    }
    if (!preg_match('/WHERE regnskab_id = (\d+)$/', $sql, $match)) {
        throw new RuntimeException('Unexpected fixture query: ' . $sql);
    }
    $rows = array_values(array_filter($input[$source . '_rows'] ?? array(), static fn(array $row): bool => (int) $row['regnskab_id'] === (int) $match[1]));
    return (object) array('rows' => $rows);
}

/** @return array<string,mixed>|false */
function db_fetch_array(object $result)
{
    return array_shift($result->rows) ?? false;
}

require __DIR__ . '/../../../includes/saldi_assist_context_token.php';
$licences = saldi_assist_licence_map(saldi_assist_licence_rows(17));
echo json_encode(array('licences' => $licences, 'queries' => $queries, 'active_database' => $db), JSON_THROW_ON_ERROR);
