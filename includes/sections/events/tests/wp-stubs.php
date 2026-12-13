<?php
/**
 * Just enough WordPress to run the Events section headless: hooks, options
 * and transients, the REST pieces, and a $wpdb over an in-memory SQLite
 * database (PDO) so the section's own SQL really runs. Options live in a
 * real wp_options table, so a query that reads that table sees them.
 *
 * A test that needs the old "FisHotel Events" plugin present defines
 * fhe_events() itself before booting the section.
 *
 * @package FisHotel\Misc\Sections\Events
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'FISHOTEL_MISC_PATH', dirname( __DIR__, 4 ) . '/' );
define( 'FISHOTEL_MISC_URL', 'https://shop.test/wp-content/plugins/fishotel-misc-plugin/' );
define( 'FISHOTEL_MISC_VERSION', 'test' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['fh_checks']   = 0;
$GLOBALS['fh_failures'] = 0;
function check( $label, $cond, $detail = '' ) {
	$GLOBALS['fh_checks']++;
	if ( $cond ) {
		echo "  ok   $label\n";
		return;
	}
	$GLOBALS['fh_failures']++;
	echo "  FAIL $label" . ( '' !== (string) $detail ? "\n       $detail" : '' ) . "\n";
}
function fh_finish() {
	echo "\n" . ( $GLOBALS['fh_failures'] ? $GLOBALS['fh_failures'] . ' of ' . $GLOBALS['fh_checks'] . " checks FAILED\n" : 'All ' . $GLOBALS['fh_checks'] . " checks passed\n" );
	exit( $GLOBALS['fh_failures'] ? 1 : 0 );
}

/* ---- hooks ---------------------------------------------------------- */
$GLOBALS['fh_hooks'] = array();
function add_filter( $hook, $cb, $prio = 10, $args = 1 ) {
	$GLOBALS['fh_hooks'][ $hook ][ $prio ][] = array( $cb, $args );
	return true;
}
function add_action( $hook, $cb, $prio = 10, $args = 1 ) {
	return add_filter( $hook, $cb, $prio, $args );
}
function remove_all_actions( $hook ) {
	unset( $GLOBALS['fh_hooks'][ $hook ] );
}
function has_hook_named( $hook ) {
	return ! empty( $GLOBALS['fh_hooks'][ $hook ] );
}
function apply_filters( $hook, $value, ...$rest ) {
	if ( empty( $GLOBALS['fh_hooks'][ $hook ] ) ) {
		return $value;
	}
	ksort( $GLOBALS['fh_hooks'][ $hook ] );
	foreach ( $GLOBALS['fh_hooks'][ $hook ] as $list ) {
		foreach ( $list as $h ) {
			$value = call_user_func_array( $h[0], array_slice( array_merge( array( $value ), $rest ), 0, max( 1, $h[1] ) ) );
		}
	}
	return $value;
}
function do_action( $hook, ...$args ) {
	if ( empty( $GLOBALS['fh_hooks'][ $hook ] ) ) {
		return;
	}
	ksort( $GLOBALS['fh_hooks'][ $hook ] );
	foreach ( $GLOBALS['fh_hooks'][ $hook ] as $list ) {
		foreach ( $list as $h ) {
			call_user_func_array( $h[0], array_slice( $args, 0, $h[1] ) );
		}
	}
}
function add_shortcode( $tag, $cb ) {
	$GLOBALS['fh_shortcodes'][ $tag ] = $cb;
}
function register_activation_hook() {}

/* ---- the database (SQLite in memory) --------------------------------- */
class Fh_Wpdb {
	public $prefix  = 'wp_';
	public $options = 'wp_options';
	public $pdo;
	public $last_error = '';
	public $queries    = array();
	public function __construct() {
		$this->pdo = new PDO( 'sqlite::memory:' );
		$this->pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
		$this->pdo->exec( 'CREATE TABLE wp_options (option_id INTEGER PRIMARY KEY AUTOINCREMENT, option_name TEXT UNIQUE, option_value TEXT, autoload TEXT)' );
		// SQL MD5(): PHP's md5(), unless a test sets $GLOBALS['fh_sql_md5'] (a callable) to stand for a
		// database whose column and connection character sets differ (its MD5 of a text is not PHP's).
		$this->pdo->sqliteCreateFunction(
			'MD5',
			function ( $s ) {
				return isset( $GLOBALS['fh_sql_md5'] ) && is_callable( $GLOBALS['fh_sql_md5'] ) ? call_user_func( $GLOBALS['fh_sql_md5'], $s ) : md5( (string) $s );
			},
			1
		);
	}
	public function create_scores_table() {
		$this->pdo->exec( 'CREATE TABLE wp_fhe_scores (id INTEGER PRIMARY KEY AUTOINCREMENT, event TEXT NOT NULL, name TEXT NOT NULL, score INTEGER NOT NULL DEFAULT 0, ip_hash TEXT NOT NULL DEFAULT \'\', created TEXT NOT NULL)' );
	}
	public function get_charset_collate() {
		return '';
	}
	public function esc_like( $t ) {
		return addcslashes( $t, '_%\\' );
	}
	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$pdo = $this->pdo;
		$i   = 0;
		return preg_replace_callback(
			'/%[sd]/',
			function ( $m ) use ( &$i, $args, $pdo ) {
				$v = $args[ $i++ ];
				return '%d' === $m[0] ? (string) (int) $v : $pdo->quote( (string) $v );
			},
			$sql
		);
	}
	private function run( $sql ) {
		$this->queries[] = $sql;
		// MySQL spellings SQLite reads otherwise (Events core: insert_once / swap).
		$sql = preg_replace( '/^INSERT IGNORE INTO/', 'INSERT OR IGNORE INTO', $sql );
		$sql = str_replace( 'CAST(option_value AS BINARY)', 'option_value', $sql );
		if ( preg_match( "/^SHOW TABLES LIKE '([^']+)'$/", $sql, $m ) ) {
			$r = $this->pdo->query( "SELECT name FROM sqlite_master WHERE type='table' AND name=" . $this->pdo->quote( stripslashes( $m[1] ) ) );
			return $r;
		}
		if ( preg_match( '/^SELECT (GET|RELEASE)_LOCK/', $sql, $m ) ) {
			// GET_LOCK answers $GLOBALS['fh_lock_answer']: '1' (default), '0' (held elsewhere) or null (not supported).
			$answer = array_key_exists( 'fh_lock_answer', $GLOBALS ) ? $GLOBALS['fh_lock_answer'] : '1';
			if ( 'GET' === $m[1] ) {
				$GLOBALS['fh_lock_held'] = '1' === $answer;
				return $this->pdo->query( null === $answer ? 'SELECT NULL' : 'SELECT ' . $this->pdo->quote( (string) $answer ) );
			}
			$GLOBALS['fh_lock_held'] = false;
			return $this->pdo->query( "SELECT '1'" );
		}
		return $this->pdo->query( $sql );
	}
	public function get_results( $sql, $out = 'OBJECT' ) {
		$rows = $this->run( $sql )->fetchAll( PDO::FETCH_ASSOC );
		return ARRAY_A === $out ? $rows : array_map( function ( $r ) { return (object) $r; }, $rows );
	}
	public function get_var( $sql ) {
		$r = $this->run( $sql )->fetch( PDO::FETCH_NUM );
		return $r ? $r[0] : null;
	}
	public function get_col( $sql ) {
		return $this->run( $sql )->fetchAll( PDO::FETCH_COLUMN, 0 );
	}
	public function query( $sql ) {
		return $this->run( $sql )->rowCount(); // Rows affected, as wpdb answers for INSERT / UPDATE / DELETE.
	}
	public function insert( $table, $data, $format = null ) {
		$cols = array_keys( $data );
		$st   = $this->pdo->prepare( "INSERT INTO $table (" . implode( ',', $cols ) . ') VALUES (' . implode( ',', array_fill( 0, count( $cols ), '?' ) ) . ')' );
		$st->execute( array_values( $data ) );
		return 1;
	}
	public function delete( $table, $where, $format = null ) {
		$w  = array();
		foreach ( array_keys( $where ) as $c ) {
			$w[] = "$c = ?";
		}
		$st = $this->pdo->prepare( "DELETE FROM $table WHERE " . implode( ' AND ', $w ) );
		$st->execute( array_values( $where ) );
		return $st->rowCount();
	}
}
$GLOBALS['wpdb'] = new Fh_Wpdb();
$GLOBALS['fh_dbdelta'] = array();
function dbDelta( $sql ) {
	$GLOBALS['fh_dbdelta'][] = $sql;
	$GLOBALS['wpdb']->create_scores_table();
	return array();
}

/* ---- options and transients ------------------------------------------ */
function get_option( $key, $default = false ) {
	$st = $GLOBALS['wpdb']->pdo->prepare( 'SELECT option_value FROM wp_options WHERE option_name = ?' );
	$st->execute( array( $key ) );
	$v = $st->fetchColumn();
	return false === $v ? $default : unserialize( $v );
}
function update_option( $key, $value, $autoload = null ) {
	if ( get_option( $key, '__fh_none__' ) === $value ) {
		return false;
	}
	$GLOBALS['fh_option_writes'][] = $key;
	if ( 0 === strpos( $key, 'fhe_wheel_' ) ) {
		$GLOBALS['fh_wheel_writes'][] = ! empty( $GLOBALS['fh_lock_held'] ); // Written while the drawing's lock was held?
	}
	$st = $GLOBALS['wpdb']->pdo->prepare( 'INSERT INTO wp_options (option_name, option_value, autoload) VALUES (?, ?, ?) ON CONFLICT(option_name) DO UPDATE SET option_value = excluded.option_value' );
	$st->execute( array( $key, serialize( $value ), false === $autoload ? 'no' : 'yes' ) );
	return true;
}
function add_option( $key, $value = '', $dep = '', $autoload = 'yes' ) {
	if ( '__fh_none__' !== get_option( $key, '__fh_none__' ) ) {
		return false;
	}
	return update_option( $key, $value, $autoload );
}
function delete_option( $key ) {
	$st = $GLOBALS['wpdb']->pdo->prepare( 'DELETE FROM wp_options WHERE option_name = ?' );
	$st->execute( array( $key ) );
	return $st->rowCount() > 0;
}
$GLOBALS['fh_transients'] = array();
function get_transient( $k ) {
	return array_key_exists( $k, $GLOBALS['fh_transients'] ) ? $GLOBALS['fh_transients'][ $k ] : false;
}
function set_transient( $k, $v, $ttl = 0 ) {
	$GLOBALS['fh_transients'][ $k ] = $v;
	return true;
}
function delete_transient( $k ) {
	// A key in fh_transient_race was deleted by another request in between: this delete removes nothing.
	if ( ! array_key_exists( $k, $GLOBALS['fh_transients'] ) || ! empty( $GLOBALS['fh_transient_race'][ $k ] ) ) {
		return false;
	}
	unset( $GLOBALS['fh_transients'][ $k ] );
	return true;
}

/* ---- the object cache, the time zone, serialising (Events core) ------- */
$GLOBALS['fh_cache'] = array();
function wp_cache_get( $key, $group = '' ) {
	return isset( $GLOBALS['fh_cache'][ $group ][ $key ] ) ? $GLOBALS['fh_cache'][ $group ][ $key ] : false;
}
function wp_cache_set( $key, $value, $group = '', $ttl = 0 ) {
	$GLOBALS['fh_cache'][ $group ][ $key ] = $value;
	return true;
}
function wp_cache_delete( $key, $group = '' ) {
	$had = isset( $GLOBALS['fh_cache'][ $group ][ $key ] );
	unset( $GLOBALS['fh_cache'][ $group ][ $key ] );
	return $had;
}
/** As WordPress: timezone_string, else gmt_offset as ±HH:MM. */
function wp_timezone() {
	$name = (string) get_option( 'timezone_string', '' );
	if ( '' !== $name ) {
		return new DateTimeZone( $name );
	}
	$offset = (float) get_option( 'gmt_offset', 0 );
	$hours  = (int) $offset;
	$mins   = abs( $offset - $hours ) * 60;
	return new DateTimeZone( sprintf( '%s%02d:%02d', $offset < 0 ? '-' : '+', abs( $hours ), $mins ) );
}
function maybe_serialize( $data ) {
	return ( is_array( $data ) || is_object( $data ) ) ? serialize( $data ) : $data;
}
function maybe_unserialize( $data ) {
	if ( ! is_string( $data ) ) {
		return $data;
	}
	$t = trim( $data );
	if ( 'N;' === $t || preg_match( '/^([adObis]):/', $t ) ) {
		$u = @unserialize( $t ); // phpcs:ignore
		return false === $u && 'b:0;' !== $t ? $data : $u;
	}
	return $data;
}
$GLOBALS['fh_users'] = array();
function get_userdata( $id ) {
	return isset( $GLOBALS['fh_users'][ $id ] ) ? $GLOBALS['fh_users'][ $id ] : false;
}
function wp_json_encode( $data, $options = 0, $depth = 512 ) {
	return json_encode( $data, $options, $depth );
}
function get_body_class_list( array $extra = array() ) {
	return apply_filters( 'body_class', $extra, array() );
}

/* ---- the rest -------------------------------------------------------- */
function __( $t, $d = null ) {
	return $t;
}
function esc_html__( $t, $d = null ) {
	return esc_html( $t );
}
function esc_attr__( $t, $d = null ) {
	return esc_html( $t );
}
function esc_html_e( $t, $d = null ) {
	echo esc_html( $t );
}
function _n( $a, $b, $n, $d = null ) {
	return 1 === (int) $n ? $a : $b;
}
function esc_html( $t ) {
	return htmlspecialchars( (string) $t, ENT_QUOTES, 'UTF-8', false );
}
function esc_attr( $t ) {
	return esc_html( $t );
}
function esc_textarea( $t ) {
	return esc_html( $t );
}
function esc_url( $u ) {
	return htmlspecialchars( (string) $u, ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( $u ) {
	return (string) $u;
}
function wp_kses_post( $t ) {
	return $t;
}
function sanitize_key( $k ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) );
}
function sanitize_text_field( $t ) {
	$t = strip_tags( (string) $t );
	return trim( preg_replace( '/[\r\n\t ]+/', ' ', $t ) );
}
function wp_unslash( $v ) {
	return is_string( $v ) ? stripslashes( $v ) : $v;
}
function wp_parse_args( $a, $d = array() ) {
	return array_merge( $d, (array) $a );
}
function absint( $n ) {
	return abs( (int) $n );
}
function wp_salt( $s = 'auth' ) {
	return 'test-salt';
}
function wp_generate_password( $len = 12, $sc = true, $esc = false ) {
	return substr( str_replace( array( '+', '/', '=' ), '', base64_encode( random_bytes( 48 ) ) ), 0, $len );
}
$GLOBALS['fh_now'] = '2026-12-16 20:34:00';
function current_time( $type, $gmt = false ) {
	return $GLOBALS['fh_now'];
}
$GLOBALS['fh_caps'] = array();
function current_user_can( $cap ) {
	return in_array( $cap, $GLOBALS['fh_caps'], true );
}
function wp_get_current_user() {
	return (object) array( 'ID' => 1, 'display_name' => 'Shop Owner', 'user_login' => 'owner' );
}
function get_current_user_id() {
	return 1;
}
function wp_create_nonce( $a = -1 ) {
	return 'nonce-' . $a;
}
function home_url( $p = '' ) {
	return 'https://shop.test' . $p;
}
function rest_url( $p = '' ) {
	return 'https://shop.test/wp-json/' . $p;
}
function admin_url( $p = '' ) {
	return 'https://shop.test/wp-admin/' . $p;
}
function add_query_arg( $args, $url = '', $url3 = '' ) {
	if ( ! is_array( $args ) ) {
		$args = array( $args => $url );
		$url  = $url3;
	}
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}
function get_query_var( $k, $d = '' ) {
	return isset( $GLOBALS['fh_qv'][ $k ] ) ? $GLOBALS['fh_qv'][ $k ] : $d;
}
function is_admin() {
	return ! empty( $GLOBALS['fh_is_admin'] );
}
function wp_doing_ajax() {
	return false;
}
function is_plugin_active( $p ) {
	return in_array( $p, (array) get_option( 'active_plugins', array() ), true );
}
$GLOBALS['fh_routes'] = array();
function register_rest_route( $ns, $route, $args ) {
	$GLOBALS['fh_routes'][ $ns . $route ] = $args;
	return true;
}
$GLOBALS['fh_rules'] = array();
function add_rewrite_rule( $re, $q, $after = 'bottom' ) {
	$GLOBALS['fh_rules'][ $re ] = $q;
}
$GLOBALS['fh_flushes'] = 0;
function flush_rewrite_rules( $hard = true ) {
	$GLOBALS['fh_flushes']++;
}
$GLOBALS['fh_menus'] = array();
function add_submenu_page( $parent, $title, $menu, $cap, $slug, $cb = '' ) {
	$GLOBALS['fh_menus'][] = array( $parent, $slug, $cap, $cb );
	return 'hook';
}
function add_management_page( $title, $menu, $cap, $slug, $cb = '' ) {
	return add_submenu_page( 'tools.php', $title, $menu, $cap, $slug, $cb );
}
function wp_enqueue_style() {}
function wp_register_style() {}
function wp_nonce_field( $a = -1, $n = '_wpnonce' ) {
	echo '<input type="hidden" name="' . $n . '" value="nonce-' . $a . '">';
}
function get_current_screen() {
	return isset( $GLOBALS['fh_screen'] ) ? (object) array( 'id' => $GLOBALS['fh_screen'] ) : null;
}

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code() {
		return $this->code;
	}
	public function get_error_message() {
		return $this->message;
	}
	public function get_error_data() {
		return $this->data;
	}
}
function is_wp_error( $t ) {
	return $t instanceof WP_Error;
}
class WP_REST_Response {
	public $data;
	public $status;
	public $headers = array();
	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}
	public function header( $k, $v ) {
		$this->headers[ $k ] = $v;
	}
	public function get_data() {
		return $this->data;
	}
}
class WP_REST_Request implements ArrayAccess {
	public $params;
	public function __construct( $params = array() ) {
		$this->params = $params;
	}
	public function get_param( $k ) {
		return isset( $this->params[ $k ] ) ? $this->params[ $k ] : null;
	}
	#[\ReturnTypeWillChange]
	public function offsetExists( $k ) {
		return isset( $this->params[ $k ] );
	}
	#[\ReturnTypeWillChange]
	public function offsetGet( $k ) {
		return $this->get_param( $k );
	}
	#[\ReturnTypeWillChange]
	public function offsetSet( $k, $v ) {
		$this->params[ $k ] = $v;
	}
	#[\ReturnTypeWillChange]
	public function offsetUnset( $k ) {
		unset( $this->params[ $k ] );
	}
}

/* ---- what the admin-post handler and the pages call ------------------ */
class Fh_Stop extends Exception {}
function wp_die( $m = '', $title = '', $args = array() ) {
	// The HTTP code WordPress would answer with (wp_die() answers 500 unless told otherwise).
	$GLOBALS['fh_die_code'] = is_array( $args ) && isset( $args['response'] ) ? (int) $args['response'] : ( is_int( $title ) ? $title : 500 );
	throw new Fh_Stop( 'die: ' . $m );
}
function check_admin_referer( $action = -1, $name = '_wpnonce' ) {
	if ( ! isset( $_REQUEST[ $name ] ) || 'nonce-' . $action !== $_REQUEST[ $name ] ) {
		throw new Fh_Stop( 'die: bad nonce' );
	}
	return 1;
}
function wp_safe_redirect( $url, $status = 302 ) {
	throw new Fh_Stop( 'redirect: ' . $url );
}
$GLOBALS['fh_nocache'] = 0;
function nocache_headers() {
	$GLOBALS['fh_nocache']++;
}
function status_header( $c ) {}
function esc_js( $t ) {
	return str_replace( array( '\\', "'", '"', "\n", '<', '>' ), array( '\\\\', "\\'", '&quot;', '\\n', '&lt;', '&gt;' ), (string) $t );
}
function is_singular() {
	return ! empty( $GLOBALS['fh_post'] );
}
function get_post() {
	return isset( $GLOBALS['fh_post'] ) ? $GLOBALS['fh_post'] : null;
}
function has_shortcode( $content, $tag ) {
	return false !== strpos( (string) $content, '[' . $tag );
}

/** A request to a route, as the REST server would make it. */
function fh_req( $event, array $params = array() ) {
	return new WP_REST_Request( array_merge( array( 'event' => $event ), $params ) );
}
/** The status a callback answered with (200 for a response). */
function fh_status( $r ) {
	if ( is_wp_error( $r ) ) {
		$d = $r->get_error_data();
		return is_array( $d ) && isset( $d['status'] ) ? (int) $d['status'] : 500;
	}
	return (int) $r->status;
}

$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

require_once FISHOTEL_MISC_PATH . 'includes/class-dates.php';

/**
 * An owner screen a test rendered, kept for owner-look-test.php: with
 * FHE_SCREENS_OUT set, each one is added to that file as one JSON line
 * (the test file, the query, the markup). Without it nothing happens.
 *
 * @param string $html The screen.
 * @param array  $get  Its query.
 * @return string The same screen.
 */
function fh_keep_screen( $html, array $get = array() ) {
	$out = getenv( 'FHE_SCREENS_OUT' );
	if ( is_string( $out ) && '' !== $out ) {
		$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 2 );
		$file  = isset( $trace[0]['file'] ) ? basename( (string) $trace[0]['file'] ) : '';
		file_put_contents( $out, json_encode( array( 'test' => $file, 'get' => $get, 'html' => (string) $html ) ) . "\n", FILE_APPEND );
	}
	return (string) $html;
}
