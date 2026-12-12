<?php
/**
 * The plugin's version is the same in its header (what WordPress and the
 * update check compare) and in FISHOTEL_MISC_VERSION (the ?ver= on the
 * plugin's own CSS and JS, so browsers fetch fresh files after an update).
 *
 *   php tests/version-header-test.php
 *
 * Reads the source. CLI only.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
$root     = dirname( __DIR__ );
$failures = 0;
function check( $label, $ok, $detail = '' ) {
	global $failures;
	if ( $ok ) {
		echo "  ok   {$label}\n";
	} else {
		$failures++;
		echo "  FAIL {$label}" . ( '' !== $detail ? ' — ' . $detail : '' ) . "\n";
	}
}

$main     = (string) file_get_contents( $root . '/fishotel-misc-plugin.php' );
$header   = preg_match( '/^\s*\*\s*Version:\s*(\S+)\s*$/m', $main, $m ) ? $m[1] : '';
$constant = preg_match( "/^define\(\s*'FISHOTEL_MISC_VERSION',\s*'([^']+)'\s*\);/m", $main, $m ) ? $m[1] : '';
check( 'the header has a Version line', '' !== $header );
check( 'FISHOTEL_MISC_VERSION is defined on a live line', '' !== $constant );
check( 'the header Version equals FISHOTEL_MISC_VERSION', '' !== $header && $header === $constant, "header {$header}, constant {$constant}" );
check( 'the version is numbers and dots (version_compare reads it)', 1 === preg_match( '/^\d+(\.\d+){1,3}$/', $header ), $header );

echo $failures ? "\n{$failures} failed.\n" : "\nAll passed.\n";
exit( $failures ? 1 : 0 );
