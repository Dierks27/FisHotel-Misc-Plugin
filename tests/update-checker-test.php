<?php
/**
 * Update checker — one press of "Update now" is enough.
 *
 * Run from the plugin root:
 *   php tests/update-checker-test.php
 *
 * Why: in the request that installs an update the OLD code is still in
 * memory, so FISHOTEL_MISC_VERSION is still the old number. Right after the
 * install WordPress rebuilds the update_plugins list
 * (upgrader_process_complete -> wp_update_plugins -> the
 * pre_set_site_transient_update_plugins filter -> check_for_update). If the
 * checker compares GitHub's version with the old constant, the update just
 * installed is put back on the list and the owner has to press Update a
 * second time. The checker must compare with the version WordPress reports
 * as installed (the list's ->checked entry, read fresh from the file header)
 * and fall back to the constant only when that entry is missing; and once
 * this plugin is installed or updated its own cached GitHub answer is
 * dropped. No WordPress, no network: the GitHub answer is a stub.
 *
 * @package FisHotel\Misc
 */

namespace {

	define( 'ABSPATH', __DIR__ . '/' );
	define( 'MINUTE_IN_SECONDS', 60 );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'FISHOTEL_MISC_FILE', '/srv/wp-content/plugins/FisHotel-Misc-Plugin-main/fishotel-misc-plugin.php' );
	// The version of the code in memory: the OLD one while an update installs.
	define( 'FISHOTEL_MISC_VERSION', '0.46.28' );

	$GLOBALS['fh_transients'] = array();
	$GLOBALS['fh_site_transients'] = array();
	$GLOBALS['fh_hooks'] = array();
	$GLOBALS['fh_remote_version'] = '0.46.28.1';
	$GLOBALS['fh_remote_calls'] = 0;

	class WP_Error {
		private $message;
		public function __construct( $code = '', $message = '' ) {
			$this->message = $message;
		}
		public function get_error_message() {
			return $this->message;
		}
	}
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
	function __( $text, $domain = null ) {
		return $text;
	}
	function esc_html__( $text, $domain = null ) {
		return $text;
	}
	function esc_attr( $text ) {
		return (string) $text;
	}
	function plugin_basename( $file ) {
		return basename( dirname( $file ) ) . '/' . basename( $file );
	}
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['fh_hooks'][] = array( $hook, $callback, $priority, $args );
		return true;
	}
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
		return add_filter( $hook, $callback, $priority, $args );
	}
	function get_transient( $key ) {
		return array_key_exists( $key, $GLOBALS['fh_transients'] ) ? $GLOBALS['fh_transients'][ $key ] : false;
	}
	function set_transient( $key, $value, $ttl = 0 ) {
		$GLOBALS['fh_transients'][ $key ] = $value;
		return true;
	}
	function delete_transient( $key ) {
		unset( $GLOBALS['fh_transients'][ $key ] );
		return true;
	}
	function delete_site_transient( $key ) {
		unset( $GLOBALS['fh_site_transients'][ $key ] );
		return true;
	}
	function wp_remote_get( $url, $args = array() ) {
		$GLOBALS['fh_remote_calls']++;
		return array(
			'code' => 200,
			'body' => "<?php\n/**\n * Plugin Name: FisHotel Misc Plugin\n * Version:     " . $GLOBALS['fh_remote_version'] . "\n */\n",
		);
	}
	function wp_remote_retrieve_response_code( $response ) {
		return $response['code'];
	}
	function wp_remote_retrieve_body( $response ) {
		return $response['body'];
	}

	/** An upgrader stand-in for a zip upload ("install"), which names the plugin it put in place. */
	class FH_Fake_Upgrader {
		private $info;
		public function __construct( $info ) {
			$this->info = $info;
		}
		public function plugin_info() {
			return $this->info;
		}
	}
}

namespace FisHotel\Misc\Tests {

	require_once dirname( __DIR__ ) . '/includes/class-update-checker.php';

	use FisHotel\Misc\Update_Checker;

	$fh_checks   = 0;
	$fh_failures = 0;

	function check( $label, $condition, $detail = '' ) {
		global $fh_checks, $fh_failures;
		$fh_checks++;
		if ( $condition ) {
			echo "  ok   $label\n";
			return;
		}
		$fh_failures++;
		echo "  FAIL $label" . ( '' !== $detail ? "\n       $detail" : '' ) . "\n";
	}

	const BASE  = 'FisHotel-Misc-Plugin-main/fishotel-misc-plugin.php';
	const OTHER = 'fishotel-batch-manager/fishotel-batch-manager.php';
	const KEY   = 'fishotel_misc_update_check';

	/** A fresh update_plugins list as wp_update_plugins() hands it to the filter. */
	function fresh_list( $checked ) {
		$t               = new \stdClass();
		$t->last_checked = 1;
		$t->checked      = $checked;
		$t->response     = array();
		$t->no_update    = array();
		return $t;
	}

	function reset_world( $remote ) {
		$GLOBALS['fh_transients']     = array();
		$GLOBALS['fh_remote_version'] = $remote;
		$GLOBALS['fh_remote_calls']   = 0;
	}

	function offered( $t ) {
		return isset( $t->response[ BASE ] ) ? $t->response[ BASE ]->new_version : null;
	}

	$checker = new Update_Checker();
	$checker->init();

	echo "The list WordPress rebuilds right after the install (old code still in memory)\n";
	reset_world( '0.46.28.1' );
	$t = $checker->check_for_update( fresh_list( array( BASE => '0.46.28.1', OTHER => '10.40' ) ) );
	check( 'just installed 0.46.28.1 (constant still 0.46.28): 0.46.28.1 is NOT offered again', null === offered( $t ), 'offered ' . var_export( offered( $t ), true ) );
	check( '... and it is listed as up to date at the installed version', isset( $t->no_update[ BASE ] ) && '0.46.28.1' === $t->no_update[ BASE ]->new_version, var_export( $t->no_update[ BASE ] ?? null, true ) );

	reset_world( '0.46.28.1' );
	$stale                   = fresh_list( array( BASE => '0.46.28.1' ) );
	$stale->response[ BASE ] = (object) array( 'new_version' => '0.46.28.1' );
	$t                       = $checker->check_for_update( $stale );
	check( 'an entry for this plugin already on the list is taken off when nothing newer exists', null === offered( $t ) );

	echo "A real update is still offered\n";
	reset_world( '0.46.28.1' );
	$t = $checker->check_for_update( fresh_list( array( BASE => '0.46.28', OTHER => '10.40' ) ) );
	check( 'installed 0.46.28, GitHub has 0.46.28.1: offered', '0.46.28.1' === offered( $t ), var_export( offered( $t ), true ) );
	check( '... with the main-branch zip as the package', isset( $t->response[ BASE ] ) && 'https://github.com/Dierks27/fishotel-misc-plugin/archive/refs/heads/main.zip' === $t->response[ BASE ]->package );
	check( '... and not also listed as up to date', ! isset( $t->no_update[ BASE ] ) );

	reset_world( '0.46.28.3' );
	$t = $checker->check_for_update( fresh_list( array( BASE => '0.46.28.2' ) ) );
	check( 'installed 0.46.28.2 (constant 0.46.28), GitHub 0.46.28.3: offered', '0.46.28.3' === offered( $t ), var_export( offered( $t ), true ) );

	echo "A lower or equal version is never offered\n";
	foreach ( array( '0.46.28.1' => '0.46.28.1', '0.46.29' => '0.46.28.2', '0.46.28.1 ' => '0.46.28' ) as $installed => $remote ) {
		reset_world( $remote );
		$t = $checker->check_for_update( fresh_list( array( BASE => trim( $installed ) ) ) );
		check( "installed $installed, GitHub $remote: not offered", null === offered( $t ), var_export( offered( $t ), true ) );
	}

	echo "No ->checked entry for this plugin: the constant decides (as before)\n";
	reset_world( '0.46.28.1' );
	$t = $checker->check_for_update( fresh_list( array( OTHER => '10.40' ) ) );
	check( 'constant 0.46.28, GitHub 0.46.28.1: offered', '0.46.28.1' === offered( $t ), var_export( offered( $t ), true ) );
	reset_world( '0.46.28' );
	$t = $checker->check_for_update( fresh_list( array( OTHER => '10.40' ) ) );
	check( 'constant 0.46.28, GitHub 0.46.28: not offered', null === offered( $t ) );
	reset_world( '0.46.28.1' );
	$t = $checker->check_for_update( fresh_list( array( BASE => '', OTHER => '10.40' ) ) );
	check( 'an empty ->checked entry counts as missing (constant decides)', '0.46.28.1' === offered( $t ), var_export( offered( $t ), true ) );
	reset_world( '0.46.28.1' );
	$t = $checker->check_for_update( fresh_list( array() ) );
	check( 'an empty ->checked list is left alone (as before)', null === offered( $t ) && 0 === $GLOBALS['fh_remote_calls'] );

	echo "The cached GitHub answer is dropped after THIS plugin is installed or updated\n";
	$hooked = null;
	foreach ( $GLOBALS['fh_hooks'] as $h ) {
		if ( 'upgrader_process_complete' === $h[0] ) {
			$hooked = $h;
		}
	}
	check( 'a callback is hooked to upgrader_process_complete with both arguments', null !== $hooked && is_array( $hooked[1] ) && $hooked[1][0] === $checker && 2 === $hooked[3] );
	check( '... running before WordPress rebuilds the update list (priority < 10)', null !== $hooked && $hooked[2] < 10, var_export( $hooked[2] ?? null, true ) );
	$forget = null !== $hooked ? $hooked[1] : array( $checker, 'missing' );

	$cases = array(
		'single update of this plugin'          => array( null, array( 'type' => 'plugin', 'action' => 'update', 'plugin' => BASE ), true ),
		'bulk update that includes this plugin' => array( null, array( 'type' => 'plugin', 'action' => 'update', 'bulk' => true, 'plugins' => array( OTHER, BASE ) ), true ),
		'zip upload that replaced this plugin'  => array( new \FH_Fake_Upgrader( BASE ), array( 'type' => 'plugin', 'action' => 'install' ), true ),
		'single update of another plugin'       => array( null, array( 'type' => 'plugin', 'action' => 'update', 'plugin' => OTHER ), false ),
		'bulk update of other plugins only'     => array( null, array( 'type' => 'plugin', 'action' => 'update', 'bulk' => true, 'plugins' => array( OTHER ) ), false ),
		'zip upload of another plugin'          => array( new \FH_Fake_Upgrader( OTHER ), array( 'type' => 'plugin', 'action' => 'install' ), false ),
		'a theme update'                        => array( null, array( 'type' => 'theme', 'action' => 'update', 'theme' => 'fishotel-theme' ), false ),
		'a core update'                         => array( null, array( 'type' => 'core', 'action' => 'update' ), false ),
		'a translation update'                  => array( null, array( 'type' => 'translation', 'action' => 'update', 'translations' => array() ), false ),
		'odd arguments (not an array)'          => array( null, 'nonsense', false ),
	);
	foreach ( $cases as $label => $case ) {
		reset_world( '0.46.28.1' );
		set_transient( KEY, array( 'version' => '0.46.28.1', 'download_url' => 'x' ) );
		set_transient( 'other_plugin_cache', 'kept' );
		if ( is_callable( $forget ) ) {
			call_user_func( $forget, $case[0], $case[1] );
		}
		$gone = false === get_transient( KEY );
		check( $label . ': cached answer ' . ( $case[2] ? 'dropped' : 'kept' ), $case[2] === $gone && 'kept' === get_transient( 'other_plugin_cache' ) && 0 === $GLOBALS['fh_remote_calls'] );
	}

	echo "The whole install request, in order (old code in memory)\n";
	reset_world( '0.46.28.1' );
	set_transient( KEY, array( 'version' => '0.46.28.1', 'download_url' => 'x' ) );
	if ( is_callable( $forget ) ) {
		call_user_func( $forget, null, array( 'type' => 'plugin', 'action' => 'update', 'plugin' => BASE ) ); // priority < 10
	}
	$t = $checker->check_for_update( fresh_list( array( BASE => '0.46.28.1', OTHER => '10.40' ) ) );          // wp_update_plugins at 10
	check( 'update gone from the list after one press', null === offered( $t ) );
	check( 'GitHub asked once for a fresh answer, and it is cached again', 1 === $GLOBALS['fh_remote_calls'] && is_array( get_transient( KEY ) ) );
	$t = $checker->check_for_update( fresh_list( array( BASE => '0.46.28.1' ) ) );
	check( 'the next check uses the cache (no second fetch)', 1 === $GLOBALS['fh_remote_calls'] && null === offered( $t ) );

	echo "\n$fh_checks checks, $fh_failures failures\n";
	exit( $fh_failures ? 1 : 0 );
}
