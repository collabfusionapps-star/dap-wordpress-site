<?php
// Runs inside `wp eval-file` — full WordPress bootstrap is already loaded,
// so ABSPATH, $wpdb, sanitize_key(), wp_json_encode(), __() all exist.
require_once '/var/www/html/wp-content/plugins/ai-workflow-generator/src/Workflow/Steps/StepInterface.php';
require_once '/var/www/html/wp-content/plugins/ai-workflow-generator/src/Workflow/State/WorkflowContext.php';
require_once '/var/www/html/wp-content/plugins/ai-workflow-generator/src/Logger/WorkflowLogger.php';
require_once '/var/www/html/wp-content/plugins/ai-workflow-generator/src/Workflow/Steps/AbstractStep.php';
require_once '/var/www/html/wp-content/plugins/ai-workflow-generator/src/Workflow/Steps/RunCommandStep.php';

use WPAgency\WorkflowGenerator\Workflow\State\WorkflowContext;
use WPAgency\WorkflowGenerator\Logger\WorkflowLogger;
use WPAgency\WorkflowGenerator\Workflow\Steps\RunCommandStep;

@unlink( '/tmp/PWNED' );

// Malicious trigger data: what a real Author-role user's post_title could
// contain. Deliberately includes an embedded single quote to test the
// escapeshellarg() edge case, not just a naive semicolon.
$context = new WorkflowContext(
	array(
		'trigger' => array(
			'post_title' => "innocuous'; touch /tmp/PWNED; echo 'still going",
		),
	),
	1,
	1
);

$step = new RunCommandStep( new WorkflowLogger() );

$result = $step->execute(
	array(
		'command'      => "echo INJECTION_TEST_START {{trigger.post_title}} INJECTION_TEST_END",
		'command_type' => 'shell',
		'allow_shell'  => true,
	),
	$context
);

echo "--- Step result ---\n";
echo 'status: ' . $result->status . "\n";
echo 'output: ' . print_r( $result->output, true ) . "\n";
echo "--- Filesystem check ---\n";
echo file_exists( '/tmp/PWNED' ) ? "VULNERABLE: /tmp/PWNED was created — injection succeeded\n" : "SAFE: /tmp/PWNED was NOT created — injection blocked\n";
