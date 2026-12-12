<?php
/**
 * The module runner (PHP): every events/{kinds,styles,themes}/<id>/tests/
 * *-test.php runs as its own PHP process (PHP_BINARY), and any exit code
 * but 0 fails this test, so a new folder's tests run in CI with no edit
 * anywhere. A folder without tests is fine.
 *
 * It first proves itself: run on a planted folder (FHE_MODULES_BASE), a
 * failing test makes it fail and a passing one does not.
 *
 * Run from the plugin root:  php includes/sections/events/tests/modules-test.php
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$fh_base = getenv( 'FHE_MODULES_BASE' );
$fh_self = false === $fh_base || '' === $fh_base;
$fh_base = $fh_self ? dirname( __DIR__ ) . '/' : rtrim( $fh_base, '/' ) . '/';
$fh_fail = 0;
$fh_runs = 0;

/**
 * Run one file as its own process; returns its exit code and output.
 *
 * @param string $file File.
 * @param array  $env  Extra environment.
 * @return array{0: int, 1: string}
 */
function fh_run( $file, array $env = array() ) {
	$prefix = '';
	foreach ( $env as $k => $v ) {
		$prefix .= $k . '=' . escapeshellarg( $v ) . ' ';
	}
	$out  = array();
	$code = 0;
	exec( $prefix . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
	return array( $code, implode( "\n", $out ) );
}

if ( $fh_self ) {
	echo "0. The runner catches a failing folder test\n";
	$tmp = sys_get_temp_dir() . '/fhe-modules-' . getmypid() . '/';
	@mkdir( $tmp . 'kinds/planted/tests', 0777, true );
	file_put_contents( $tmp . 'kinds/planted/tests/good-test.php', "<?php\necho 'fine';\n" );
	$good = fh_run( __FILE__, array( 'FHE_MODULES_BASE' => $tmp ) );
	file_put_contents( $tmp . 'kinds/planted/tests/bad-test.php', "<?php\nexit( 1 );\n" );
	$bad = fh_run( __FILE__, array( 'FHE_MODULES_BASE' => $tmp ) );
	unlink( $tmp . 'kinds/planted/tests/good-test.php' );
	unlink( $tmp . 'kinds/planted/tests/bad-test.php' );
	rmdir( $tmp . 'kinds/planted/tests' );
	rmdir( $tmp . 'kinds/planted' );
	rmdir( $tmp . 'kinds' );
	rmdir( $tmp );
	$ok = 0 === $good[0] && false !== strpos( $good[1], 'kinds/planted/tests/good-test.php' );
	echo ( $ok ? '  ok   ' : '  FAIL ' ) . "a passing planted test: the runner passes\n";
	$fh_fail += $ok ? 0 : 1;
	$ok = 1 === $bad[0] && false !== strpos( $bad[1], 'FAIL kinds/planted/tests/bad-test.php' );
	echo ( $ok ? '  ok   ' : '  FAIL ' ) . "a failing planted test: the runner fails and names it\n";
	$fh_fail += $ok ? 0 : 1;
	echo "1. Every module folder's PHP tests\n";
}

$fh_files = array();
foreach ( array( 'kinds', 'styles', 'themes' ) as $fh_what ) {
	foreach ( (array) glob( $fh_base . $fh_what . '/*/tests/*-test.php' ) as $fh_f ) {
		$fh_files[] = $fh_f;
	}
}
sort( $fh_files );
foreach ( $fh_files as $fh_f ) {
	$fh_runs++;
	$rel = substr( $fh_f, strlen( $fh_base ) );
	$r   = fh_run( $fh_f );
	if ( 0 === $r[0] ) {
		echo "  ok   $rel\n";
		continue;
	}
	$fh_fail++;
	echo "  FAIL $rel (exit {$r[0]})\n" . preg_replace( '/^/m', '       ', $r[1] ) . "\n";
}
if ( ! $fh_runs ) {
	echo "  (no module folder has PHP tests yet)\n";
}
echo "\n" . ( $fh_fail ? "$fh_fail FAILED\n" : "All passed ($fh_runs folder test files)\n" );
exit( $fh_fail ? 1 : 0 );
