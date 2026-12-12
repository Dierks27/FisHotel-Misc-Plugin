<?php
/**
 * Stand-down holds for the new core: while the old "FisHotel Events"
 * plugin is loaded, no kind, style or theme folder is even looked for, no
 * kind's boot() runs, and nothing new is added (no init action of the
 * registry, no fishotel_events_is_open filter, no route, rule, query var,
 * shortcode or admin-post). The second half, in a child process without
 * the old plugin, proves the same registry does boot then — so the first
 * half is not empty by accident.
 *
 * Run from the plugin root:  php includes/sections/events/tests/standdown-core-test.php
 */

if ( getenv( 'FHE_STANDDOWN_CHILD' ) ) {
	// The child: the old plugin is NOT there.
	require_once __DIR__ . '/core-fixtures.php';
	fh_core_fixtures();
	$GLOBALS['fhe_fixture_boots'] = 0;
	\FisHotel\Misc\Sections\Events\Events::boot();
	do_action( 'init' );
	echo json_encode(
		array(
			'boots' => $GLOBALS['fhe_fixture_boots'],
			'kinds' => array_keys( \FisHotel\Misc\Sections\Events\Core\Registry::kinds() ),
		)
	);
	exit( 0 );
}

require_once __DIR__ . '/wp-stubs.php';

if ( ! function_exists( 'fhe_events' ) ) {
	/** The old plugin's own function: its presence means it is loaded (declared here only, never in the child). */
	function fhe_events() {
		return array();
	}
}

require_once __DIR__ . '/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Events;

$fh_looked = 0;
add_filter(
	'fishotel_events_module_dirs',
	function ( $dirs ) use ( &$fh_looked ) {
		$fh_looked++;
		return $dirs;
	}
);
fh_core_fixtures();
$GLOBALS['fhe_fixture_boots'] = 0;
$fh_hooks_before              = array_keys( $GLOBALS['fh_hooks'] );

echo "1. The old plugin is loaded: nothing new\n";
$GLOBALS['fh_is_admin'] = true;
$GLOBALS['fh_caps']     = array( 'manage_options' );
Events::boot();
do_action( 'init' );
do_action( 'rest_api_init' );
do_action( 'admin_init' );
check( 'no module folder looked for', 0 === $fh_looked );
check( 'no kind booted', 0 === $GLOBALS['fhe_fixture_boots'] );
check( 'nothing on init', ! has_hook_named( 'init' ) );
check( 'no fishotel_events_is_open filter', ! has_hook_named( 'fishotel_events_is_open' ) );
check( 'no route, rule, query var or shortcode', array() === $GLOBALS['fh_routes'] && array() === $GLOBALS['fh_rules'] && array() === apply_filters( 'query_vars', array() ) && empty( $GLOBALS['fh_shortcodes'] ) );
check( 'no admin-post action of the new screen', ! has_hook_named( 'admin_post_fishotel_events_contest' ) );
$fh_new = array_diff( array_keys( $GLOBALS['fh_hooks'] ), $fh_hooks_before );
sort( $fh_new );
check( 'the only hooks added are the stand-down notice and the rules marker', array( 'admin_init', 'admin_notices' ) === array_values( $fh_new ), json_encode( array_values( $fh_new ) ) );

echo "2. Without the old plugin the same registry boots (child process)\n";
$fh_out = array();
exec( 'FHE_STANDDOWN_CHILD=1 ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1', $fh_out, $fh_code );
$fh_child = json_decode( (string) end( $fh_out ), true );
check( 'the child ran', 0 === $fh_code && is_array( $fh_child ), implode( "\n", $fh_out ) );
check( 'it found the fixture kind and booted it once on init', is_array( $fh_child ) && in_array( 'fixture', $fh_child['kinds'], true ) && 1 === $fh_child['boots'], json_encode( $fh_child ) );

fh_finish();
