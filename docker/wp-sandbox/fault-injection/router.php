<?php
// Fake CloudPanel API for fault-injection testing. Tracks a per-endpoint
// attempt counter in a state file so it can return a scripted sequence of
// statuses (429, then 500, then a real success) to prove
// CloudPanelProvisioner::apiRequest() actually retries with backoff and
// eventually succeeds — and, for a domain scripted to always fail, that it
// gives up after max_retries with a real error message instead of hanging
// or silently returning null.
$state_file = '/tmp/fault-injection-state.json';
$state      = file_exists( $state_file ) ? json_decode( file_get_contents( $state_file ), true ) : array();

$path   = parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH );
$method = $_SERVER['REQUEST_METHOD'];
$key    = $method . ' ' . $path;

$state[ $key ] = ( $state[ $key ] ?? 0 ) + 1;
$attempt       = $state[ $key ];
file_put_contents( $state_file, json_encode( $state ) );

header( 'Content-Type: application/json' );

// GET /api/v1/sites/{domain} — domainExists() check. 200 for the one
// domain scripted to already exist (proves the idempotent no-op path);
// 404 for everything else, so provision() proceeds to the create call.
if ( 'GET' === $method && preg_match( '#^/api/v1/sites/([^/]+)$#', $path, $m ) ) {
	if ( 'already-exists.example.com' === $m[1] ) {
		http_response_code( 200 );
		echo json_encode( array( 'site_id' => 'pre-existing-site-1' ) );
		exit;
	}

	http_response_code( 404 );
	echo json_encode( array( 'error' => 'Site not found' ) );
	exit;
}

// POST /api/v1/sites — the scripted fault sequence.
if ( 'POST' === $method && '/api/v1/sites' === $path ) {
	$body = json_decode( file_get_contents( 'php://input' ), true );
	$domain = $body['domain'] ?? '';

	if ( 'always-fails.example.com' === $domain ) {
		// Every attempt is a 500 — proves retries are exhausted and a real
		// error surfaces, not an infinite loop or a silent null.
		http_response_code( 500 );
		echo json_encode( array( 'error' => "Simulated permanent server error (attempt {$attempt})" ) );
		exit;
	}

	// Default scripted sequence for any other domain: 429, then 500, then success.
	if ( 1 === $attempt ) {
		http_response_code( 429 );
		header( 'Retry-After: 1' );
		echo json_encode( array( 'error' => 'Rate limited (simulated)' ) );
		exit;
	}

	if ( 2 === $attempt ) {
		http_response_code( 500 );
		echo json_encode( array( 'error' => 'Simulated transient server error' ) );
		exit;
	}

	http_response_code( 201 );
	echo json_encode( array( 'site_id' => 'fault-test-site-42' ) );
	exit;
}

http_response_code( 404 );
echo json_encode( array( 'error' => 'Unhandled route in fake API' ) );
