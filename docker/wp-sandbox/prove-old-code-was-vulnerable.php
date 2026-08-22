<?php
// The OLD default path (command_type='wp_cli', the default) called
// \WP_CLI::runcommand( $command, ... ) with ZERO escaping applied to the
// substituted value — escapeshellcmd() was only ever applied on the
// non-default shell-fallback branch. This reproduces that zero-escaping
// path directly with shell_exec() to show what an unescaped substitution
// does, without touching any production file.
@unlink( '/tmp/PWNED_OLD' );

$malicious_post_title = "innocuous`touch /tmp/PWNED_OLD`still going";

// This is exactly what the old wp_cli branch handed to WP_CLI::runcommand():
// the raw command string, placeholder replaced with zero escaping.
$command_after_naive_substitution = "echo INJECTION_TEST_START {$malicious_post_title} INJECTION_TEST_END";

echo "Command with zero escaping (what WP_CLI::runcommand() received):\n{$command_after_naive_substitution}\n\n";
$out = shell_exec( $command_after_naive_substitution );
echo "shell output: {$out}\n";

echo file_exists( '/tmp/PWNED_OLD' )
	? "CONFIRMED VULNERABLE: unescaped substitution let /tmp/PWNED_OLD get created\n"
	: "old approach did not reproduce (unexpected)\n";
