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
	// A real file in a temporary folder: the checker reads the Version header
	// on disk (as WordPress does). No file there = the header cannot be read.
	define( 'FH_TEST_DIR', sys_get_temp_dir() . '/fh-update-checker-test-' . getmypid() );
	define( 'FISHOTEL_MISC_FILE', FH_TEST_DIR . '/FisHotel-Misc-Plugin-main/fishotel-misc-plugin.php' );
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
	function set_site_transient( $key, $value, $ttl = 0 ) {
		$GLOBALS['fh_site_transients'][ $key ] = $value;
		return true;
	}
	function get_site_transient( $key ) {
		return array_key_exists( $key, $GLOBALS['fh_site_transients'] ) ? $GLOBALS['fh_site_transients'][ $key ] : false;
	}
	/** As core's get_file_data(): the first 8 KB, one regex per header, '' when missing. */
	function get_file_data( $file, $default_headers, $context = '' ) {
		$data = (string) file_get_contents( $file, false, null, 0, 8192 );
		$out  = array();
		foreach ( $default_headers as $field => $regex ) {
			$out[ $field ] = preg_match( '/^(?:[ \t]*<\?php)?[ \t\/*#@]*' . preg_quote( $regex, '/' ) . ':(.*)$/mi', $data, $m ) ? trim( $m[1] ) : '';
		}
		return $out;
	}
	function current_user_can( $cap ) {
		return true;
	}
	function check_admin_referer( $action ) {
		return 1;
	}
	function admin_url( $path = '' ) {
		return 'https://shop.example/wp-admin/' . $path;
	}
	class FH_Redirect extends \Exception {}
	/** Core exits after this; the stub throws so the test can go on. */
	function wp_safe_redirect( $url ) {
		throw new FH_Redirect( $url );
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
	$fh_warnings = array();
	set_error_handler( function ( $no, $msg, $file, $line ) {
		$GLOBALS['fh_warnings'][] = "$msg ($file:$line)";
		return true;
	} );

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

	/**
	 * @param string      $remote The version GitHub answers with.
	 * @param string|null $disk   The Version header of the plugin file on disk; null = no file.
	 */
	function reset_world( $remote, $disk = null ) {
		$GLOBALS['fh_transients']      = array();
		$GLOBALS['fh_site_transients'] = array();
		$GLOBALS['fh_remote_version']  = $remote;
		$GLOBALS['fh_remote_calls']    = 0;
		if ( is_file( FISHOTEL_MISC_FILE ) ) {
			unlink( FISHOTEL_MISC_FILE );
		}
		if ( null !== $disk ) {
			if ( ! is_dir( dirname( FISHOTEL_MISC_FILE ) ) ) {
				mkdir( dirname( FISHOTEL_MISC_FILE ), 0777, true );
			}
			file_put_contents( FISHOTEL_MISC_FILE, "<?php\n/**\n * Plugin Name: FisHotel Misc Plugin\n * Version:     $disk\n */\n" );
		}
	}
	register_shutdown_function( function () {
		if ( is_file( FISHOTEL_MISC_FILE ) ) {
			unlink( FISHOTEL_MISC_FILE );
		}
		if ( is_dir( dirname( FISHOTEL_MISC_FILE ) ) ) {
			rmdir( dirname( FISHOTEL_MISC_FILE ) );
		}
		if ( is_dir( FH_TEST_DIR ) ) {
			rmdir( FH_TEST_DIR );
		}
	} );

	function offered( $t ) {
		return isset( $t->response[ BASE ] ) ? $t->response[ BASE ]->new_version : null;
	}

	$checker = new Update_Checker();
	$checker->init();

	echo "The list WordPress rebuilds right after the install (old code still in memory)\n";
	reset_world( '0.46.28.1', '0.46.28.1' );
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


	echo "The plugin file on disk decides, even when the stored list is old (review finding 1)\n";
	// wp_update_plugins() first re-saves the OLD list (old ->checked); if
	// api.wordpress.org then fails, that old list stays stored and is re-saved
	// on every Plugins page load (after a background update or a file deploy).
	reset_world( '0.46.28.2', '0.46.28.2' );
	$t = $checker->check_for_update( fresh_list( array( BASE => '0.46.28.1', OTHER => '10.40' ) ) );
	check( 'file says 0.46.28.2, stale list says 0.46.28.1, GitHub 0.46.28.2: NOT offered', null === offered( $t ), 'offered ' . var_export( offered( $t ), true ) );
	check( '... listed as up to date at the version on disk', isset( $t->no_update[ BASE ] ) && '0.46.28.2' === $t->no_update[ BASE ]->new_version, var_export( $t->no_update[ BASE ] ?? null, true ) );
	$t = $checker->check_for_update( fresh_list( array( BASE => '0.46.28.1' ) ) );
	check( '... and still not offered on the next page load (same stale list)', null === offered( $t ) );
	reset_world( '0.46.28.3', '0.46.28.2' );
	$t = $checker->check_for_update( fresh_list( array( BASE => '0.46.28.3' ) ) );
	check( 'downgraded by hand to 0.46.28.2, stale list says 0.46.28.3, GitHub 0.46.28.3: offered', '0.46.28.3' === offered( $t ), var_export( offered( $t ), true ) );
	reset_world( '0.46.28.1', '0.46.28.1' );
	$t = $checker->check_for_update( fresh_list( array( OTHER => '10.40' ) ) );
	check( 'no ->checked entry, file 0.46.28.1, GitHub 0.46.28.1: not offered (the file beats the constant 0.46.28)', null === offered( $t ), var_export( offered( $t ), true ) );
	reset_world( '0.46.28.1', '' );
	$t = $checker->check_for_update( fresh_list( array( BASE => '0.46.28.1' ) ) );
	check( 'a file with no Version header: the ->checked entry decides', null === offered( $t ), var_export( offered( $t ), true ) );

	echo "The ->checked entry, when the file cannot be read\n";
	reset_world( '0.46.28' );
	$t = $checker->check_for_update( fresh_list( array( BASE => '', OTHER => '10.40' ) ) );
	check( 'an empty entry, GitHub equal to the constant: not offered', null === offered( $t ), var_export( offered( $t ), true ) );
	reset_world( '0.46.28.1' );
	$t = $checker->check_for_update( fresh_list( array( BASE => ' 0.46.28.1 ' ) ) );
	check( 'an entry with spaces around 0.46.28.1, GitHub 0.46.28.1: not offered', null === offered( $t ), var_export( offered( $t ), true ) );
	foreach ( array(
		'an array'                 => array( '0.46.28.1' ),
		'an object'                => new \stdClass(),
		'the number 1'             => 1,
		'true'                     => true,
	) as $what => $odd ) {
		reset_world( '0.46.28.1' );
		$res = null;
		try {
			$res = offered( $checker->check_for_update( fresh_list( array( BASE => $odd ) ) ) );
			$err = '';
		} catch ( \Throwable $e ) {
			$err = get_class( $e ) . ': ' . $e->getMessage();
		}
		check( "an entry that is $what (another plugin's doing): ignored, the constant 0.46.28 decides, GitHub 0.46.28.1 offered", '' === $err && '0.46.28.1' === $res, '' !== $err ? $err : 'offered ' . var_export( $res, true ) );
		reset_world( '0.46.28' );
		$res = 'x';
		try {
			$res = offered( $checker->check_for_update( fresh_list( array( BASE => $odd ) ) ) );
		} catch ( \Throwable $e ) {
			$res = 'x';
		}
		check( "... and with GitHub equal to the constant: not offered", null === $res, var_export( $res, true ) );
	}
	$odd_list          = fresh_list( array() );
	$odd_list->checked = new \stdClass();
	$odd_list->checked->x = '1';
	reset_world( '0.46.28.1' );
	try {
		$res = offered( $checker->check_for_update( $odd_list ) );
		$err = '';
	} catch ( \Throwable $e ) {
		$err = get_class( $e ) . ': ' . $e->getMessage();
	}
	check( 'a ->checked that is an object, not a list: no error, the constant decides', '' === $err && '0.46.28.1' === $res, '' !== $err ? $err : var_export( $res, true ) );

	echo "Offering an update takes this plugin off the up-to-date list\n";
	reset_world( '0.46.28.1', '0.46.28' );
	$pre                    = fresh_list( array( BASE => '0.46.28' ) );
	$pre->no_update[ BASE ] = (object) array( 'new_version' => '0.46.28' );
	$t                      = $checker->check_for_update( $pre );
	check( 'already listed as up to date, GitHub has 0.46.28.1: offered and no longer listed as up to date', '0.46.28.1' === offered( $t ) && ! isset( $t->no_update[ BASE ] ) );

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
		'a theme update that names this plugin' => array( null, array( 'type' => 'theme', 'action' => 'update', 'plugin' => BASE, 'plugins' => array( BASE ) ), false ),
		'an update of another plugin, upgrader last saw this one' => array( new \FH_Fake_Upgrader( BASE ), array( 'type' => 'plugin', 'action' => 'update', 'plugin' => OTHER ), false ),
		'a bulk list with true / 0 in it'       => array( null, array( 'type' => 'plugin', 'action' => 'update', 'bulk' => true, 'plugins' => array( true, 0 ) ), false ),
		'an install with no upgrader object'    => array( null, array( 'type' => 'plugin', 'action' => 'install' ), false ),
	);
	foreach ( $cases as $label => $case ) {
		reset_world( '0.46.28.1' );
		set_transient( KEY, array( 'version' => '0.46.28.1', 'download_url' => 'x' ) );
		set_transient( 'other_plugin_cache', 'kept' );
		set_site_transient( 'update_plugins', 'core list' );
		$err = '';
		try {
			if ( is_callable( $forget ) ) {
				call_user_func( $forget, $case[0], $case[1] );
			}
		} catch ( \Throwable $e ) {
			$err = get_class( $e ) . ': ' . $e->getMessage();
		}
		$gone = false === get_transient( KEY );
		check( $label . ': cached answer ' . ( $case[2] ? 'dropped' : 'kept' ) . ', core\'s update list untouched', '' === $err && $case[2] === $gone && 'kept' === get_transient( 'other_plugin_cache' ) && 'core list' === get_site_transient( 'update_plugins' ) && 0 === $GLOBALS['fh_remote_calls'], $err );
	}

	echo "The whole install request, in order (old code in memory)\n";
	reset_world( '0.46.28.1', '0.46.28.1' );
	set_transient( KEY, array( 'version' => '0.46.28.1', 'download_url' => 'x' ) );
	if ( is_callable( $forget ) ) {
		call_user_func( $forget, null, array( 'type' => 'plugin', 'action' => 'update', 'plugin' => BASE ) ); // priority < 10
	}
	$t = $checker->check_for_update( fresh_list( array( BASE => '0.46.28.1', OTHER => '10.40' ) ) );          // wp_update_plugins at 10
	check( 'update gone from the list after one press', null === offered( $t ) );
	check( 'GitHub asked once for a fresh answer, and it is cached again', 1 === $GLOBALS['fh_remote_calls'] && is_array( get_transient( KEY ) ) );
	$t = $checker->check_for_update( fresh_list( array( BASE => '0.46.28.1' ) ) );
	check( 'the next check uses the cache (no second fetch)', 1 === $GLOBALS['fh_remote_calls'] && null === offered( $t ) );


	echo "The Check for Updates link (unchanged): its notice\n";
	foreach ( array( '0.46.28' => 'FisHotel Misc Plugin is up to date.', '0.46.27' => 'FisHotel Misc Plugin is up to date.', '0.46.28.1' => 'FisHotel Misc Plugin v0.46.28.1 is available! Update from the plugins page.' ) as $remote => $want ) {
		reset_world( $remote, '0.46.28' );
		$_GET['fishotel_misc_check_update'] = '1';
		$to = '';
		try {
			$checker->handle_manual_check();
		} catch ( \FH_Redirect $r ) {
			$to = $r->getMessage();
		}
		unset( $_GET['fishotel_misc_check_update'] );
		$notice = get_transient( 'fishotel_misc_update_notice' );
		check( "loaded 0.46.28, GitHub $remote: \"$want\" and back to the Plugins screen", is_array( $notice ) && $want === $notice['message'] && 'https://shop.example/wp-admin/plugins.php' === $to, var_export( $notice, true ) );
	}

	echo "No PHP warnings or notices\n";
	check( 'none raised by the checker in any case above', array() === $fh_warnings, implode( "\n       ", array_slice( $fh_warnings, 0, 3 ) ) );

	echo "\n$fh_checks checks, $fh_failures failures\n";
	exit( $fh_failures ? 1 : 0 );
}
