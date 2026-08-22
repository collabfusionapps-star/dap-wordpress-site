<?php
// Real end-to-end proof of WordPressRestClient against a live WordPress
// instance's REST API, authenticated with a genuine Application Password.
// Runs via `wp eval-file` so wp_remote_request()/wp_json_encode()/etc are
// available (this client follows the same convention as the existing
// CloudPanelProvisioner, which also relies on WP's HTTP API rather than a
// standalone HTTP library) — but the requests themselves are real outbound
// HTTP calls (via host.docker.internal, reaching WordPress at the same
// URL it's actually configured with) handled by WordPress's real REST
// routing, auth, and capability stack. Nothing here is in-process or mocked.
require '/tmp/WordPressRestClient.php';

use AgencyAutomation\Automation\Client\WordPressRestClient;

$client = new WordPressRestClient(
	'http://host.docker.internal:8085',
	getenv( 'WP_SANDBOX_ADMIN_USER' ),
	getenv( 'WP_SANDBOX_ADMIN_APP_PASSWORD' )
);

echo "=== 1. Auth check: GET /wp-json/wp/v2/users/me ===\n";
$me = $client->getCurrentUser();
echo 'success=' . var_export( $me['success'], true ) . ' status=' . $me['status'] . "\n";
echo 'authenticated as: ' . ( $me['data']['name'] ?? 'N/A' ) . " (id={$me['data']['id']})\n\n";

echo "=== 2. Create: POST /wp-json/wp/v2/posts ===\n";
$create = $client->createPost( array(
	'title'   => 'Phase 2 real-integration proof',
	'content' => 'Created via WordPressRestClient over real HTTP + Application Password auth.',
	'status'  => 'publish',
) );
echo 'success=' . var_export( $create['success'], true ) . ' status=' . $create['status'] . "\n";
$post_id = $create['data']['id'] ?? null;
echo "created post_id={$post_id}\n\n";

echo "=== 3. Read: GET /wp-json/wp/v2/posts/{$post_id} ===\n";
$read = $client->getPost( $post_id );
echo 'success=' . var_export( $read['success'], true ) . ' status=' . $read['status'] . "\n";
echo 'title=' . ( $read['data']['title']['rendered'] ?? $read['data']['title']['raw'] ?? 'N/A' ) . "\n\n";

echo "=== 4. Update: POST /wp-json/wp/v2/posts/{$post_id} ===\n";
$update = $client->updatePost( $post_id, array( 'title' => 'Phase 2 real-integration proof (updated)' ) );
echo 'success=' . var_export( $update['success'], true ) . ' status=' . $update['status'] . "\n\n";

echo "=== 5. Failure mode: 404 on a nonexistent post ===\n";
$missing = $client->getPost( 999999 );
echo 'success=' . var_export( $missing['success'], true ) . ' status=' . $missing['status'] . ' error=' . $missing['error'] . "\n\n";

echo "=== 6. Failure mode: 401/403 with a bad Application Password ===\n";
$bad = new WordPressRestClient( 'http://host.docker.internal:8085', getenv( 'WP_SANDBOX_ADMIN_USER' ), 'not-a-real-password' );
$bad_result = $bad->getCurrentUser();
echo 'success=' . var_export( $bad_result['success'], true ) . ' status=' . $bad_result['status'] . ' error=' . $bad_result['error'] . "\n\n";

echo "=== 7. Cleanup: DELETE /wp-json/wp/v2/posts/{$post_id} ===\n";
$delete = $client->deletePost( $post_id, true );
echo 'success=' . var_export( $delete['success'], true ) . ' status=' . $delete['status'] . "\n";
