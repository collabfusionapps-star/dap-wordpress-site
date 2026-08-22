<?php
// Runs via `wp eval-file` so wp_remote_request()/wp_json_encode()/etc are
// available — the same convention CloudPanelProvisioner itself relies on.
require_once '/tmp/ProvisionerInterface.php';
require_once '/tmp/CloudPanelProvisioner.php';

use AgencyAutomation\Automation\Provisioner\CloudPanelProvisioner;

@unlink( '/tmp/fault-injection-state.json' );

$provisioner = new CloudPanelProvisioner( 'http://127.0.0.1:8099', 'fake-api-key', 5, 3 );

echo "=== Scenario 1: 429, then 500, then success — provision() should retry through both and succeed ===\n";
$start  = microtime( true );
$result = $provisioner->provision( array( 'domain' => 'retry-succeeds.example.com' ) );
$elapsed = round( microtime( true ) - $start, 2 );
echo "elapsed: {$elapsed}s\n";
echo 'success: ' . var_export( $result['success'], true ) . "\n";
foreach ( $result['messages'] as $m ) {
	echo "  message: {$m}\n";
}
foreach ( $result['errors'] as $e ) {
	echo "  error: {$e}\n";
}
echo "\n";

echo "=== Scenario 2: every attempt 500 — retries should exhaust and return a real error, not hang or return null ===\n";
$start  = microtime( true );
$result = $provisioner->provision( array( 'domain' => 'always-fails.example.com' ) );
$elapsed = round( microtime( true ) - $start, 2 );
echo "elapsed: {$elapsed}s\n";
echo 'success: ' . var_export( $result['success'], true ) . "\n";
foreach ( $result['errors'] as $e ) {
	echo "  error: {$e}\n";
}
echo "\n";

echo "=== Scenario 3: idempotency — provision() for a domain the fake API says already exists should be a no-op, not attempt creation ===\n";
$result = $provisioner->provision( array( 'domain' => 'already-exists.example.com' ) );
echo 'success: ' . var_export( $result['success'], true ) . "\n";
foreach ( $result['messages'] as $m ) {
	echo "  message: {$m}\n";
}
echo "\n";

echo "=== State file (per-endpoint attempt counts actually made against the fake API) ===\n";
echo file_get_contents( '/tmp/fault-injection-state.json' ) . "\n";
