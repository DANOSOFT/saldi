<?php
// tests/characterization/support/run_attachment_pool.php
//
// Child runner for the two ways a voucher's date reaches the pool, against a real tenant. It prints the
// pool_files row it wrote as JSON, then removes the row and the file again.
//   php run_attachment_pool.php <tenant_db> app <date>   the Saldi app: AttachmentModel::saveBase64File() with the
//                                                        metadata restapi/endpoints/v1/attachment builds
//   php run_attachment_pool.php <tenant_db> scan <date>  the pool's upload: extractInvoiceData(), the service answering
//                                                        <date>, then poolUploadRegisterFile() with its result
//
// History:
// 20261130 CL/SS SST-948: created.

if ($argc < 4) {
	fwrite(STDERR, "usage: php run_attachment_pool.php <tenant_db> <app|scan> <date>\n");
	exit(2);
}
$tenantDb = $argv[1];
$path = $argv[2];
$readDate = $argv[3];

error_reporting(E_ALL);
$_SERVER['REQUEST_URI'] = '/saldi/restapi/endpoints/v1/attachment/index.php';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
chdir(dirname(__DIR__, 3) . '/includes');

ob_start();
include 'connect.php';
require_once dirname(__DIR__, 3) . '/restapi/models/attachment/AttachmentModel.php';
require_once dirname(__DIR__, 3) . '/includes/docsIncludes/invoiceExtractionApi.php';
$db = $tenantDb;
if (!db_connect($sqhost, $squser, $sqpass, $db)) {
	ob_end_clean();
	fwrite(STDERR, "cannot connect to $tenantDb\n");
	exit(2);
}

$name = 'sst948_' . bin2hex(random_bytes(4)) . '.pdf';
$content = "%PDF-1.7\nkassebon " . $name . "\n%%EOF";
$saved = false;
$error = '';
$file = '';
if ($path === 'app') {
	AttachmentModel::setDatabase($tenantDb);
	$attachment = new AttachmentModel();
	$saved = $attachment->saveBase64File($content, $name,
		array('date' => $readDate, 'amount' => '42.50', 'accountnr' => '', 'invoiceNumber' => '', 'invoiceDescription' => '', 'currency' => 'DKK',
			'subject' => null, 'vendorIdentity' => array()));
	$error = (string)$attachment->getLastError();
	$name = (string)$attachment->getFilename();
	$file = dirname(__DIR__, 3) . '/' . poolDocFolderName() . '/' . $tenantDb . '/pulje/' . $name;
} else {
	$file = sys_get_temp_dir() . '/' . $name;
	file_put_contents($file, $content);
	$GLOBALS['invoiceExtractionApiDependencies'] = array(
		'key_resolver' => function () { return 'test-key'; },
		'transport' => function () use ($readDate) {
			return array('response' => json_encode(array('status' => 'success', 'extracted_data' => array('total_amount' => '42.50', 'invoice_date' => $readDate))),
				'http_code' => 200, 'error' => '', 'errno' => 0);
		},
	);
	poolUploadEnsureSchema();
	poolUploadRegisterFile($file, '', extractInvoiceData($file, 'sst948'));
	$saved = true;
}
$row = db_fetch_array(db_select("SELECT file_date FROM pool_files WHERE filename = '" . db_escape_string($name) . "'", __FILE__ . ' linje ' . __LINE__));
db_modify("DELETE FROM pool_files WHERE filename = '" . db_escape_string($name) . "'", __FILE__ . ' linje ' . __LINE__);
if ($name !== '' && is_file($file)) {
	unlink($file);
}
// The app path creates the tenant's pool folder and its lock; leave the installation as it was.
if ($path === 'app') {
	$pool = dirname($file);
	$tenantDir = dirname($pool);
	if (is_file($tenantDir . '/.uploads.lock')) {
		unlink($tenantDir . '/.uploads.lock');
	}
	foreach (array($pool, $tenantDir) as $dir) {
		if (is_dir($dir) && count(scandir($dir)) === 2) {
			rmdir($dir);
		}
	}
}
ob_end_clean();
echo json_encode(array('saved' => (bool)$saved, 'error' => $error, 'file_date' => $row ? $row['file_date'] : null)), "\n";
