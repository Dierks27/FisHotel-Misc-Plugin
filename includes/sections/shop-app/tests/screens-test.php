<?php
/**
 * The app's two overview screens — Today and Board (class-screens.php).
 *
 * Played through the real gate, as admin-ajax.php runs them:
 *   - they are offered (on the app's home, in the state, on the gate's list
 *     of shop-floor requests) only while their section is switched on —
 *     Today with the Today section, Board with the Systems section — and a
 *     switched-off one is simply not there (no error);
 *   - each is one read-only POST to admin-ajax.php carrying the app's
 *     header, with nothing in the address;
 *   - with a PIN (anybody's) the Today data holds the full Today, as the
 *     Today page shows the owner — customers and towns included; the
 *     pages' links (wp-admin) only for a person the owner marked
 *     (full-view-test.php covers the mark) — checked on the data SENT, not
 *     on what is drawn; never an e-mail address;
 *   - with a WordPress login (no PIN) it holds what the Today page shows
 *     that person, links included;
 *   - each line opens the matching app screen where there is one (the
 *     day's list, a tank), else — with the links — its page;
 *   - opening either writes nothing.
 *
 * Invented people and places only.
 *
 * Run from the plugin root:
 *   php includes/sections/shop-app/tests/screens-test.php
 *
 * @package FisHotel\Misc\Sections\Shop_App
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Shop_App\Access;
use FisHotel\Misc\Sections\Shop_App\App;
use FisHotel\Misc\Sections\Shop_App\Gate;
use FisHotel\Misc\Sections\Shop_App\People;
use FisHotel\Misc\Sections\Shop_App\Shop_App;

$store = fh_fresh_store();
fh_boot_section( true );

$screens = '\\FisHotel\\Misc\\Sections\\Shop_App\\Screens';
check( 'the Screens class is there (includes/sections/shop-app/class-screens.php)', class_exists( $screens ) );
if ( ! class_exists( $screens ) ) {
	fh_finish();
}

// The Today section, switched on: its real classes (the admin side too — admin-ajax.php is wp-admin).
require_once FISHOTEL_MISC_PATH . 'includes/sections/today/class-today.php';
\FisHotel\Misc\Sections\Today\Today::load();
require_once FISHOTEL_MISC_PATH . 'includes/sections/today/class-admin.php';
if ( is_file( FISHOTEL_MISC_PATH . 'includes/sections/today/class-app-screen.php' ) ) {
	require_once FISHOTEL_MISC_PATH . 'includes/sections/today/class-app-screen.php';
}
require_once FISHOTEL_MISC_PATH . 'includes/class-dates.php'; // Loaded by the plugin itself on every request.
// The Systems section's admin side, as admin-ajax.php loads it: the Board's pieces.
foreach ( array( 'class-admin.php', 'class-admin-no-product.php', 'class-app-board.php' ) as $fh_file ) {
	if ( is_file( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/' . $fh_file ) ) {
		require_once FISHOTEL_MISC_PATH . 'includes/sections/clean-room/' . $fh_file;
	}
}
use FisHotel\Misc\Sections\Today\Collector;
use FisHotel\Misc\Sections\Today\Model;
use FisHotel\Misc\Sections\Today\Settings as Today_Settings;

function sc_sections( array $on ) {
	$GLOBALS['fh_options']['fishotel_misc_enabled_sections'] = $on;
}
sc_sections( array( 'shop-app', 'clean-room', 'today' ) );

// The window the Today page would show this morning: in Today's cache, as Collector::get() reads it.
$GLOBALS['fh_now'] = time();
$columns = array( 'weather' => true, 'invoice' => true, 'tracking' => true );
$today   = current_time( 'Y-m-d' );
$tomorrow = gmdate( 'Y-m-d', strtotime( $today . ' +1 day' ) );
$dest = array(
	'order_id'       => 501,
	'number'         => '1201',
	'label'          => 'Order #1201',
	'edit_url'       => 'https://shop.example.test/wp-admin/post.php?post=501&action=edit',
	'is_fulfillment' => false,
	'sources'        => array(),
	'customer'       => 'Invented Customer Person',
	'place'          => 'Inventedville, ZZ',
	'status_label'   => 'Processing',
	'fish'           => 4,
	'dry'            => 1,
	'weather'        => array( 'status' => 'checked', 'action' => 'ups_store_cold', 'high' => 30, 'alerts' => array(), 'at_line' => false, 'summary' => 'Invented Customer Person, 30°F' ),
	'invoice'        => array( 'done' => false ),
	'tracking'       => array( 'done' => false, 'count' => 0, 'status_label' => '' ),
	'has_note'       => true,
);
$block = array(
	'date'         => $tomorrow,
	'ship'         => $today,
	'destinations' => array( $dest ),
	'chips'        => Model::chips( array( $dest ), $columns, true ),
	'attention'    => Model::needs_attention( array( $dest ), $columns, true ),
);
$data = array(
	'today'        => $today,
	'lookahead'    => 21,
	'dates_shown'  => 3,
	'window'       => array(),
	'counts'       => array( $tomorrow => 1 ),
	'blocks'       => array( $tomorrow => $block ),
	'chips'        => array( $tomorrow => $block['chips'] ),
	'plan'         => Model::ship_plan( $today, array( $tomorrow ) ),
	'columns'      => $columns,
	'generated_at' => time(),
	'cached'       => false,
);
function sc_seed_today() {
	global $data;
	set_transient( Collector::TRANSIENT, array( 'key' => Model::cache_key( Collector::today(), Today_Settings::get() ), 'data' => $data ), 300 );
}
sc_seed_today();

// Another section's line on the Today page: a customer's name and money in it (a WordPress login may see it).
fh_boot_hooks(
	static function () {
		add_filter(
			'fishotel_today_lines',
			static function ( $lines ) {
				$lines   = (array) $lines;
				$lines[] = array( 'key' => 'invoices', 'group' => 'customers', 'text' => 'Invoices: Invented Customer Person owes $120.00', 'url' => admin_url( 'edit.php?post_type=product' ), 'tone' => 'todo' );
				return $lines;
			}
		);
	}
);

$owner = fh_add_user( 'owner', 'administrator', 'Olive Owner' );
fh_request();
$sam    = fh_add_person( 'Sam', '4821' );
$olive  = fh_add_person( 'Olive', '7007', $owner );
$tablet = Access::instance()->enrol_here( 'Shop tablet', $owner );
$jar    = fh_jar( array() );
fh_request( array( 'cookies' => $jar ) );
Access::instance()->unlock( '4821' );
$jar   = fh_jar( $jar );
$staff = People::staff_user_id( false );
$login = array( 'wordpress_logged_in_test' => (string) $owner );

/**
 * Play admin-ajax.php for one of the screens.
 */
function sc_ajax( array $jar, $action, array $extra = array() ) {
	fh_request( array_merge( array( 'method' => 'POST', 'uri' => '/wp-admin/admin-ajax.php', 'admin' => true, 'ajax' => true, 'post' => array( 'action' => $action ), 'cookies' => $jar, 'app_header' => true ), $extra ) );
	$seen = array();
	$run  = fh_run(
		static function () use ( &$seen ) {
			do_action( 'init' );
			do_action( 'admin_init' );
			$action = isset( $_REQUEST['action'] ) ? (string) $_REQUEST['action'] : '';
			$hook   = ( is_user_logged_in() ? 'wp_ajax_' : 'wp_ajax_nopriv_' ) . $action;
			if ( ! has_action( $hook ) ) {
				throw new FH_Halt( 'die', '0', 400 );
			}
			do_action( $hook );
			throw new FH_Halt( 'die', '0', 400 );
		}
	);
	$seen['kind']    = $run['halt'] ? $run['halt']->kind : '';
	$seen['status']  = $run['halt'] ? (int) $run['halt']->status : 0;
	$seen['data']    = $run['halt'] ? $run['halt']->data : null;
	$seen['output']  = $run['output'];
	$seen['session'] = Gate::is_shop_session();
	$seen['writes']  = $GLOBALS['fh_option_writes'];
	$seen['sql']     = array_values( array_filter( (array) $GLOBALS['wpdb']->queries, static function ( $q ) { return 1 === preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)/i', is_array( $q ) ? (string) $q[0] : (string) $q ); } ) );
	return $seen;
}

/* ------------------------------------------------------------------ */
echo "1. Offered while their section is on — and only then\n";

$rules   = Gate::rules();
$actions = array_column( array_filter( $rules, static function ( $r ) { return 'ajax' === $r['type']; } ), 'action' );
check( 'the gate knows the two screens\' requests: POSTs to admin-ajax.php', in_array( 'fishotel_shopapp_today', $actions, true ) && in_array( 'fishotel_shopapp_board', $actions, true ) );
check( '… and nothing else was added (the Front Desk\'s page and five actions, the two screens)', 8 === count( $rules ), $rules );
fh_request( array( 'cookies' => $jar ) );
$state = App::state();
check_screens( 'the state of a device with a live session lists both: Today, then Board', array( 'today', 'board' ), $state );

function check_screens( $label, array $keys, array $state ) {
	check( $label, $keys === array_column( (array) ( $state['screens'] ?? array() ), 'key' ), $state['screens'] ?? null );
}
check( '… each with its words', array( 'Today', 'Board' ) === array_column( (array) ( $state['screens'] ?? array() ), 'label' ) );

sc_sections( array( 'shop-app', 'clean-room' ) );
fh_request( array( 'cookies' => $jar ) );
check_screens( 'Today switched off: only Board is offered', array( 'board' ), App::state() );
check( '… and the gate no longer knows the Today request', ! in_array( 'fishotel_shopapp_today', array_column( Gate::rules(), 'action' ), true ) );
$r = sc_ajax( $jar, 'fishotel_shopapp_today' );
check( '… asked anyway: nobody is logged in for it, no data, no error page', '0' === $r['data'] && 400 === $r['status'] && false === $r['session'] );

sc_sections( array( 'shop-app', 'today' ) );
fh_request( array( 'cookies' => $jar ) );
check_screens( 'Systems switched off: only Today is offered', array( 'today' ), App::state() );
check( '… and the gate no longer knows the Board request', ! in_array( 'fishotel_shopapp_board', array_column( Gate::rules(), 'action' ), true ) );
sc_sections( array( 'shop-app', 'clean-room', 'today' ) );

fh_request();
$fresh = App::state();
check( 'a device that is not set up, nobody logged in: nothing offered', ! isset( $fresh['screens'] ) || array() === $fresh['screens'] );
fh_request( array( 'cookies' => $login ) );
check_screens( 'a WordPress login that may open the Front Desk (a device not set up): both offered', array( 'today', 'board' ), App::state() );

/* ------------------------------------------------------------------ */
echo "2. Today with a PIN — the data sent\n";

sc_seed_today();
$r = sc_ajax( $jar, 'fishotel_shopapp_today' );
check( 'answered as JSON through the gate, with the shop session', 'json' === $r['kind'] && true === ( $r['data']['success'] ?? null ) && $r['session'], $r['kind'] . ' ' . $r['status'] . ' ' . substr( $r['output'], 0, 200 ) );
$sent = (string) $r['output'];
$d    = $r['data']['data'] ?? array();
check( '… said to be a shop session, and Sam (not marked) may not change things', true === ( $d['shopFloor'] ?? null ) && false === ( $d['mayChange'] ?? null ) && 'today' === ( $d['screen'] ?? '' ) );
$kinds = array_column( (array) ( $d['items'] ?? array() ), 'kind' );
check( '… the ship-day line and the date are there', in_array( 'header', $kinds, true ) && in_array( 'date', $kinds, true ) );
foreach ( array( 'Invented Customer Person', 'Inventedville, ZZ', 'Invoices: Invented Customer Person owes $120.00' ) as $shown ) {
	check( 'sent with a PIN, as the Today page prints it: "' . $shown . '"', false !== strpos( $sent, $shown ) );
}
foreach ( array( '@', 'wp-admin', 'post.php', 'edit.php' ) as $secret ) {
	check( 'never sent to a PIN without the mark: "' . $secret . '"', false === strpos( $sent, $secret ) );
}
$date = null;
foreach ( (array) ( $d['items'] ?? array() ) as $item ) {
	if ( 'date' === $item['kind'] ) {
		$date = $item;
	}
}
check( 'a date: its title, its counts, "Needs attention" and the orders (as words)', $date && ! empty( $date['chips'] ) && ! empty( $date['orders'] ) && ! empty( $date['attention'] ) && null === $date['orders'][0]['link'] );
check( 'the other sections\' lines are there too (Customers)', in_array( 'customers', array_column( array_filter( (array) $d['items'], static function ( $i ) { return 'group' === $i['kind']; } ), 'group' ), true ) );
check( 'opening it wrote nothing: no option, no row', array() === $r['writes'] && array() === $r['sql'], array( $r['writes'], $r['sql'] ) );

$owner_pin = $jar;
fh_request( array( 'cookies' => $owner_pin ) );
Access::instance()->lock();
$owner_pin = fh_jar( $owner_pin );
fh_request( array( 'cookies' => $owner_pin ) );
Access::instance()->unlock( '7007' );
$owner_pin = fh_jar( $owner_pin );
$r = sc_ajax( array_merge( $owner_pin, $login ), 'fishotel_shopapp_today' );
check( 'the owner\'s OWN PIN: the full Today with the links (the owner is marked by default)', true === ( $r['data']['data']['shopFloor'] ?? null ) && true === ( $r['data']['data']['mayChange'] ?? null ) && false !== strpos( (string) $r['output'], 'Invented Customer Person' ) && false !== strpos( (string) $r['output'], 'post.php' ) );

/* ------------------------------------------------------------------ */
echo "3. Today with a WordPress login (no PIN): what the Today page shows that person\n";

sc_seed_today();
$r = sc_ajax( $login, 'fishotel_shopapp_today' );
$d = $r['data']['data'] ?? array();
check( 'answered, not the shop floor', 'json' === $r['kind'] && false === ( $d['shopFloor'] ?? null ) && false === $r['session'] );
check( '… the orders of the date, with the customer and the place, as on the page', false !== strpos( (string) $r['output'], 'Invented Customer Person' ) && false !== strpos( (string) $r['output'], 'Inventedville, ZZ' ) );
check( '… the other sections\' lines too', false !== strpos( (string) $r['output'], 'Invoices: Invented Customer Person owes $120.00' ) );
check( '… opening it wrote nothing', array() === $r['writes'] && array() === $r['sql'] );

fh_request( array( 'cookies' => array( 'wordpress_logged_in_test' => (string) fh_add_user( 'shopper', 'customer', 'Casey Customer' ) ) ) );
$customer_jar = $_COOKIE;
$r = sc_ajax( $customer_jar, 'fishotel_shopapp_today' );
check( 'a customer\'s login: refused, nothing sent', 'json' === $r['kind'] && false === ( $r['data']['success'] ?? null ) && false === strpos( (string) $r['output'], 'Invented Customer Person' ) );

$r = sc_ajax( $jar, 'fishotel_shopapp_today', array( 'app_header' => false ) );
check( 'without the app\'s header: refused, nothing sent', false === strpos( (string) $r['output'], 'items' ) && ( 'json' !== $r['kind'] || false === ( $r['data']['success'] ?? null ) ) );
$r = sc_ajax( array(), 'fishotel_shopapp_today' );
check( 'without a session or a login: "0", nothing sent', '0' === $r['data'] && false === strpos( (string) $r['output'], 'items' ) );

/* ------------------------------------------------------------------ */
echo "4. Links: the app's own screen where there is one\n";

$links = array(
	'list' => Shop_App::label_url( 0 ) . '&list=1',
	'tank' => Shop_App::label_url( 0 ),
	'board' => Shop_App::app_url() . '#board',
);
$screen = array(
	'fresh' => 'Cached just now',
	'items' => array(
		array( 'kind' => 'pull', 'title' => 'Pull today', 'text' => '8 fish from 3 tanks for 3 boxes', 'left' => '6 not shipped yet', 'unknown' => '', 'done' => false, 'url' => admin_url( 'admin.php?page=fishotel-misc-clean-room&tab=todo' ) ),
		array( 'kind' => 'header', 'text' => 'Today, Wed Dec 9 — ship day', 'shipDay' => true ),
		array(
			'kind'  => 'group',
			'group' => 'fish-room',
			'title' => 'Fish room',
			'lines' => array(
				array( 'key' => 'clean-room-todo', 'text' => 'Tanks: 3 things to do', 'detail' => '', 'tone' => 'todo', 'url' => admin_url( 'admin.php?page=fishotel-misc-clean-room&tab=todo' ), 'tank' => 0, 'links' => array() ),
				array( 'key' => 'clean-room-pastdue-41', 'text' => 'Action needed: Invented Goby, tank 521: move', 'detail' => '', 'tone' => 'bad', 'url' => admin_url( 'admin.php?page=fishotel-misc-clean-room&tab=stays&tank=521' ), 'tank' => 521, 'links' => array() ),
				array( 'key' => 'clean-room-pastdue-b6-finish', 'text' => 'Building 600 is due to be moved to the Clean Room (since 12-08-26)', 'detail' => '', 'tone' => 'bad', 'url' => admin_url( 'admin.php?page=fishotel-misc-clean-room&tab=stays&building=6&past_due=finish' ), 'tank' => 0, 'links' => array() ),
				array( 'key' => 'clean-room-pastdue-b5-ready_spa', 'text' => 'Building 500: 2 fish groups have reached their Ready to ship day (since 12-08-26)', 'detail' => '', 'tone' => 'bad', 'url' => admin_url( 'admin.php?page=fishotel-misc-clean-room&tab=stays&building=5&past_due=ready_spa' ), 'tank' => 522, 'links' => array() ),
				array( 'key' => 'clean-room-pastdue-record', 'text' => 'Action needed: 2 fish groups have no Finished QT day', 'detail' => '', 'tone' => 'bad', 'url' => admin_url( 'admin.php?page=fishotel-misc-clean-room&tab=stays&past_due=record' ), 'tank' => 0, 'links' => array() ),
				array( 'key' => 'lost-fish', 'text' => 'Lost fish: 1 case for Invented Customer Person', 'detail' => '', 'tone' => 'todo', 'url' => admin_url( 'admin.php?page=fishotel-misc-lost-fish' ), 'tank' => 0, 'links' => array() ),
			),
		),
		array(
			'kind'  => 'group',
			'group' => 'customers',
			'title' => 'Customers',
			'lines' => array(
				array( 'key' => 'requests', 'text' => 'Requests: Invented Customer Person', 'detail' => '', 'tone' => '', 'url' => admin_url( 'admin.php?page=fishotel-misc-requests' ), 'tank' => 0, 'links' => array( array( 'text' => '4x6 invoice #1201', 'url' => admin_url( 'admin.php?x=1' ) ) ) ),
				array( 'key' => 'outside', 'text' => 'A line that points away', 'detail' => '', 'tone' => '', 'url' => 'https://elsewhere.example/', 'tank' => 0, 'links' => array() ),
				array( 'key' => 'script', 'text' => 'A line with a script address', 'detail' => '', 'tone' => '', 'url' => 'javascript:alert(1)', 'tank' => 0, 'links' => array() ),
			),
		),
		array( 'kind' => 'date', 'date' => $tomorrow, 'title' => 'Deliver Thursday', 'sub' => 'Ship Wednesday', 'shipsToday' => true, 'chips' => array( array( 'key' => 'orders', 'label' => 'Orders', 'n' => 1, 'tone' => '' ) ), 'attention' => array( array( 'number' => '1201', 'reasons' => array( 'UPS Store pickup — customer email' ), 'url' => $dest['edit_url'] ) ), 'orders' => array( array( 'id' => 501, 'number' => '1201', 'customer' => 'Invented Customer Person', 'place' => 'Inventedville, ZZ', 'url' => $dest['edit_url'] ) ), 'links' => array( array( 'text' => 'Weather overview for this date', 'url' => admin_url( 'admin.php?page=fishotel-misc-weather&date=' . $tomorrow ) ), array( 'text' => 'Ship Day pick list', 'url' => 'https://elsewhere.example/ship-day' ) ) ),
		array( 'kind' => 'more', 'text' => 'Further out: Mon Dec 14 · 4 orders' ),
	),
);
$floor = call_user_func( array( $screens, 'today_for' ), $screen, false, $links, true ); // A PIN without the mark.
$desk  = call_user_func( array( $screens, 'today_for' ), $screen, true, $links );       // The links (the mark, or a WordPress login).
$by    = static function ( array $out ) {
	$lines = array();
	foreach ( $out['items'] as $item ) {
		if ( 'group' === $item['kind'] ) {
			foreach ( $item['lines'] as $line ) {
				$lines[ $line['key'] ] = $line;
			}
		}
	}
	return $lines;
};
$fl = $by( $floor );
$dl = $by( $desk );
function check_same_link( $label, $url, $pin, $desk ) {
	check( $label, array( 'url' => $url, 'app' => true ) === $pin && $pin === $desk, array( $pin, $desk ) );
}
check( 'Pull today opens the app\'s day\'s list (both)', $links['list'] === ( $floor['items'][0]['link']['url'] ?? '' ) && true === $floor['items'][0]['link']['app'] && $links['list'] === ( $desk['items'][0]['link']['url'] ?? '' ) );
check( '"Tanks: 3 things to do" opens the app\'s day\'s list (both)', $links['list'] === ( $fl['clean-room-todo']['link']['url'] ?? '' ) && $links['list'] === ( $dl['clean-room-todo']['link']['url'] ?? '' ) );
check( '"Action needed … tank 521" opens tank 521 in the app (both)', Shop_App::label_url( 521 ) === ( $fl['clean-room-pastdue-41']['link']['url'] ?? '' ) && true === $fl['clean-room-pastdue-41']['link']['app'] && Shop_App::label_url( 521 ) === ( $dl['clean-room-pastdue-41']['link']['url'] ?? '' ) );
check_same_link( 'a building\'s line (0.46.45) opens the app\'s Board at that building (both), never wp-admin', Shop_App::app_url() . '#board-b6', $fl['clean-room-pastdue-b6-finish']['link'] ?? null, $dl['clean-room-pastdue-b6-finish']['link'] ?? null );
check_same_link( '… its groups all in one tank: that tank', Shop_App::label_url( 522 ), $fl['clean-room-pastdue-b5-ready_spa']['link'] ?? null, $dl['clean-room-pastdue-b5-ready_spa']['link'] ?? null );
$no_board = call_user_func( array( $screens, 'line_link' ), array( 'key' => 'clean-room-pastdue-b6-finish', 'tank' => 0 ), false, array_merge( $links, array( 'board' => '' ) ) );
check( '… the Board not offered: the day\'s list, never a dead press', array( 'url' => $links['list'], 'app' => true ) === $no_board, $no_board );
check( '… the app\'s own links() name the Board\'s address', array( 'list', 'tank', 'board' ) === array_keys( call_user_func( array( $screens, 'links' ) ) ) );
check( 'a Systems line with no app screen: no link without the mark, its page with it', null === ( $fl['clean-room-pastdue-record']['link'] ?? null ) && array_key_exists( 'clean-room-pastdue-record', $fl ) && false !== strpos( (string) ( $dl['clean-room-pastdue-record']['link']['url'] ?? '' ), 'past_due=record' ) && false === $dl['clean-room-pastdue-record']['link']['app'] );
check( 'without the mark every line is kept, as words', array_keys( $dl ) === array_keys( $fl ) && null === $fl['lost-fish']['link'] && null === $fl['requests']['link'] && array() === $fl['requests']['links'] );
check( '… so the Customers heading is there too', array( 'pull', 'header', 'group', 'group', 'date', 'more' ) === array_column( $floor['items'], 'kind' ) );
check( 'with the links every line keeps its page and its small links', isset( $dl['lost-fish'], $dl['requests'] ) && 1 === count( $dl['requests']['links'] ) && null !== $dl['lost-fish']['link'] );
check( 'an address outside this site, or a script address, is never a link', null === ( $dl['outside']['link'] ?? null ) && null === ( $dl['script']['link'] ?? null ) );
$fd = array_values( array_filter( $floor['items'], static function ( $i ) { return 'date' === $i['kind']; } ) )[0];
$dd = array_values( array_filter( $desk['items'], static function ( $i ) { return 'date' === $i['kind']; } ) )[0];
check( 'a date without the mark: title, counts, "Needs attention" and the orders, the numbers as words', '1201' === $fd['attention'][0]['number'] && null === $fd['attention'][0]['link'] && 'Invented Customer Person' === $fd['orders'][0]['customer'] && null === $fd['orders'][0]['link'] && 1 === count( $fd['chips'] ) && 'Deliver Thursday' === $fd['title'] );
check( 'a date with the links: "Needs attention" and the orders, each to its order page', '1201' === $dd['attention'][0]['number'] && $dest['edit_url'] === $dd['attention'][0]['link']['url'] && 'Invented Customer Person' === $dd['orders'][0]['customer'] && $dest['edit_url'] === $dd['orders'][0]['link']['url'] );
check( 'a date\'s links (Weather overview, Ship Day pick list): none without the mark', array() === ( $fd['links'] ?? null ) );
check( '… with the links, those of this site, as on the page (never one that points away)', array( array( 'text' => 'Weather overview for this date', 'url' => admin_url( 'admin.php?page=fishotel-misc-weather&date=' . $tomorrow ) ) ) === ( $dd['links'] ?? null ), $dd['links'] ?? null );
check( 'without the mark, end to end: the customer as words, nothing of wp-admin', false !== strpos( (string) json_encode( $floor ), 'Invented Customer Person' ) && false === strpos( (string) json_encode( $floor ), 'wp-admin' ) );

/* ------------------------------------------------------------------ */
echo "5. Board\n";

$jar = $owner_pin; // The device's live session now (Olive unlocked it last).
$r   = sc_ajax( $jar, 'fishotel_shopapp_board' );
check( 'answered as JSON through the gate, with the shop session', 'json' === $r['kind'] && true === ( $r['data']['success'] ?? null ) && $r['session'], $r['kind'] . ' ' . $r['status'] . ' ' . substr( (string) $r['output'], 0, 300 ) );
check( '… the Board\'s screen (here: no tables, said plainly)', 'board' === ( $r['data']['data']['screen'] ?? '' ) && array_key_exists( 'areas', (array) $r['data']['data'] ) );
check( '… opening it wrote nothing', array() === $r['writes'] && array() === $r['sql'], array( $r['writes'], $r['sql'] ) );
$r = sc_ajax( $jar, 'fishotel_shopapp_board', array( 'uri' => '/wp-admin/admin-ajax.php?area=spa' ) );
check( 'with anything in the address: not a shop-floor request', '0' === $r['data'] && false === $r['session'] );

/* ------------------------------------------------------------------ */
echo "5b. The guards in front of the two requests\n";

foreach ( array( 'fishotel_shopapp_today', 'fishotel_shopapp_board' ) as $fh_action ) {
	sc_seed_today();
	$r = sc_ajax( $login, $fh_action, array( 'app_header' => false ) );
	check( $fh_action . ': a WordPress login WITHOUT the app\'s header (a page of another site posting with the owner\'s cookie) is refused, nothing sent', 'json' === $r['kind'] && 400 === $r['status'] && false === ( $r['data']['success'] ?? null ) && 'bad_request' === ( $r['data']['data']['code'] ?? '' ) && false === strpos( (string) $r['output'], 'items' ) && false === strpos( (string) $r['output'], 'areas' ), $r['kind'] . ' ' . $r['status'] . ' ' . substr( (string) $r['output'], 0, 200 ) );
}

sc_sections( array( 'shop-app', 'clean-room' ) );
sc_seed_today();
$r = sc_ajax( $login, 'fishotel_shopapp_today' );
check( 'Today switched off, its code still loaded: a WordPress login asking anyway is told "not switched on", nothing sent', 'json' === $r['kind'] && 404 === $r['status'] && 'off' === ( $r['data']['data']['code'] ?? '' ) && false === strpos( (string) $r['output'], 'items' ), $r['kind'] . ' ' . $r['status'] . ' ' . substr( (string) $r['output'], 0, 200 ) );
sc_sections( array( 'shop-app', 'clean-room', 'today' ) );

// Another section's Today line that counts how often it is worked out.
$GLOBALS['sc_other_asked'] = 0;
fh_boot_hooks(
	static function () {
		add_filter(
			'fishotel_today_lines',
			static function ( $lines ) {
				++$GLOBALS['sc_other_asked'];
				return $lines;
			}
		);
	}
);
sc_seed_today();
$r = sc_ajax( $owner_pin, 'fishotel_shopapp_today' );
check( 'with a PIN every section\'s Today line is worked out, as on the Today page', true === ( $r['data']['success'] ?? null ) && true === ( $r['data']['data']['shopFloor'] ?? null ) && $GLOBALS['sc_other_asked'] > 0, $GLOBALS['sc_other_asked'] );
sc_seed_today();
$r = sc_ajax( $login, 'fishotel_shopapp_today' );
check( '… and for a WordPress login too', true === ( $r['data']['success'] ?? null ) && $GLOBALS['sc_other_asked'] > 0 );

/* ------------------------------------------------------------------ */
echo "6. The app's words\n";

$i18n = App::i18n();
foreach ( array( 'today', 'board', 'refresh', 'home', 'allAreas', 'loading', 'screenOff', 'pullToday', 'openList' ) as $key ) {
	check( 'the app has the word "' . $key . '"', isset( $i18n[ $key ] ) && '' !== $i18n[ $key ] );
}
check( 'no "release" and no "Clean Room Board" in the new words', ! preg_match( '/releas|Clean Room Board/i', implode( ' ', array_map( 'strval', $i18n ) ) ) );
$config = App::shell_config();
check( 'the shell names the two requests (the same for everybody)', 'fishotel_shopapp_today' === ( $config['screens']['today'] ?? '' ) && 'fishotel_shopapp_board' === ( $config['screens']['board'] ?? '' ) );

fh_finish();
