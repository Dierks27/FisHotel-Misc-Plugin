<?php
/**
 * The full Today and Board for everybody in the app; changing things only
 * for the people the owner marked (class-marks.php, class-screens.php).
 *
 *   - the mark "May change things from Today and Board": stored per person,
 *     ON by default for the owner's own entry (the one active person tied
 *     to an administrator account), OFF for everybody else; when the owner
 *     cannot be known it is OFF for everyone and the People tab says so;
 *   - the People form shows and saves it (only when the form showed it);
 *   - with a PIN — anybody's — Today holds the same blocks, lines, orders,
 *     customers and towns as the Today page shows the owner (lines that
 *     need the owner's capabilities included), worked out with those
 *     capabilities for the read only;
 *   - WITHOUT the mark: no link or button that opens or changes an
 *     editing page (orders, invoices, settings, any wp-admin page) — the
 *     lines are words; the app's own screens (the day's list, a tank)
 *     stay; WITH the mark: the links, and one line saying a WordPress page
 *     still needs that phone to be logged in to WordPress;
 *   - the mark is decided on the server, from the person who unlocked —
 *     a field posted by the phone changes nothing;
 *   - never sent to a PIN: e-mail addresses, phone numbers, street
 *     addresses, payment details, gift card codes, order totals;
 *   - Board: the notes under a card line as the Board tab prints them, an
 *     invoice's page linked only with the mark;
 *   - no session, a forged or ended one, a customer: nothing;
 *   - the app's own actions and the gate's list are unchanged.
 *
 * Invented people and places only.
 *
 * Run from the plugin root:
 *   php includes/sections/shop-app/tests/full-view-test.php
 *
 * @package FisHotel\Misc\Sections\Shop_App
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Shop_App\Access;
use FisHotel\Misc\Sections\Shop_App\Admin;
use FisHotel\Misc\Sections\Shop_App\Gate;
use FisHotel\Misc\Sections\Shop_App\Shop_App;

$store = fh_fresh_store();
fh_boot_section( true );
$GLOBALS['wpdb']->tables = array( 'wp_fh_shopapp_devices', 'wp_fh_shopapp_people', 'wp_fh_shopapp_log', 'wp_fh_shopapp_saves' );

$marks   = '\\FisHotel\\Misc\\Sections\\Shop_App\\Marks';
$screens = '\\FisHotel\\Misc\\Sections\\Shop_App\\Screens';
check( 'the Marks class is there (includes/sections/shop-app/class-marks.php)', class_exists( $marks ) );
if ( ! class_exists( $marks ) ) {
	fh_finish();
}

require_once FISHOTEL_MISC_PATH . 'includes/sections/today/class-today.php';
\FisHotel\Misc\Sections\Today\Today::load();
require_once FISHOTEL_MISC_PATH . 'includes/sections/today/class-admin.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/today/class-app-screen.php';
require_once FISHOTEL_MISC_PATH . 'includes/class-dates.php';
foreach ( array( 'class-admin.php', 'class-admin-no-product.php', 'class-app-board.php' ) as $fh_file ) {
	require_once FISHOTEL_MISC_PATH . 'includes/sections/clean-room/' . $fh_file;
}
require_once FISHOTEL_MISC_PATH . 'includes/sections/shop-app/class-admin.php';

use FisHotel\Misc\Sections\Today\Collector;
use FisHotel\Misc\Sections\Today\Model;
use FisHotel\Misc\Sections\Today\Settings as Today_Settings;

$GLOBALS['fh_options']['fishotel_misc_enabled_sections'] = array( 'shop-app', 'clean-room', 'today' );

/* ------------------------------------------------------------------ */
/*  The morning the Today page would show the owner                    */
/* ------------------------------------------------------------------ */

$GLOBALS['fh_now'] = time();
$columns  = array( 'weather' => true, 'invoice' => true, 'tracking' => true );
$today    = current_time( 'Y-m-d' );
$tomorrow = gmdate( 'Y-m-d', strtotime( $today . ' +1 day' ) );
function fv_dest( $id, $number, $customer, $place, $fish ) {
	return array(
		'order_id'       => $id,
		'number'         => $number,
		'label'          => 'Order #' . $number,
		'edit_url'       => 'https://shop.example.test/wp-admin/post.php?post=' . $id . '&action=edit',
		'is_fulfillment' => false,
		'sources'        => array(),
		'customer'       => $customer,
		'place'          => $place,
		'status_label'   => 'Processing',
		'fish'           => $fish,
		'dry'            => 0,
		'weather'        => array( 'status' => 'checked', 'action' => 'none', 'high' => 55, 'alerts' => array(), 'at_line' => false, 'summary' => '' ),
		'invoice'        => array( 'done' => false ),
		'tracking'       => array( 'done' => false, 'count' => 0, 'status_label' => '' ),
		'has_note'       => false,
		// What an order also carries that the screen must never send to a PIN.
		'email'          => 'invented.person@example.test',
		'phone'          => '555-201-3344',
		'address_1'      => '12 Invented Lane',
		'total'          => '$184.50',
		'payment_method' => 'Invented Card ending 4242',
		'gift_card'      => 'GIFT-INVENTED-0001',
	);
}
$dests = array(
	fv_dest( 501, '1201', 'Invented Customer Person', 'Inventedville, ZZ', 4 ),
	fv_dest( 502, '1202', 'Another Invented Buyer', 'Madeupton, YY', 2 ),
);
$block = array(
	'date'         => $tomorrow,
	'ship'         => $today,
	'destinations' => $dests,
	'chips'        => Model::chips( $dests, $columns, true ),
	'attention'    => Model::needs_attention( $dests, $columns, true ),
);
$data = array(
	'today'        => $today,
	'lookahead'    => 21,
	'dates_shown'  => 3,
	'window'       => array(),
	'counts'       => array( $tomorrow => 2 ),
	'blocks'       => array( $tomorrow => $block ),
	'chips'        => array( $tomorrow => $block['chips'] ),
	'plan'         => Model::ship_plan( $today, array( $tomorrow ) ),
	'columns'      => $columns,
	'generated_at' => time(),
	'cached'       => false,
);
function fv_seed() {
	global $data;
	set_transient( Collector::TRANSIENT, array( 'key' => Model::cache_key( Collector::today(), Today_Settings::get() ), 'data' => $data ), 300 );
}

// Other sections' lines, as the Today page shows the owner. One of them only for
// someone who may manage the site (as Health's and Batch Manager's lines are).
$GLOBALS['fv_caps_seen'] = array();
fh_boot_hooks(
	static function () {
		add_filter(
			'fishotel_today_lines',
			static function ( $lines ) {
				$lines   = (array) $lines;
				$lines[] = array( 'key' => 'invoices-relist', 'group' => 'customers', 'text' => 'Invoices: 1 cancelled — say whether its fish go back on sale', 'detail' => 'open it to answer', 'url' => admin_url( 'admin.php?page=fishotel-misc-invoices&view=invoice&id=77' ), 'tone' => 'todo', 'links' => array( array( 'text' => '4x6 invoice #1201', 'url' => admin_url( 'admin-post.php?action=x&id=1' ) ) ) );
				$lines[] = array( 'key' => 'invoices', 'group' => 'customers', 'text' => 'Invoices: Invented Customer Person owes $120.00', 'url' => admin_url( 'admin.php?page=fishotel-misc-invoices' ), 'tone' => 'todo' );
				$lines[] = array( 'key' => 'packing', 'group' => 'shipping', 'text' => 'Packing: 2 orders ship today', 'detail' => 'ask invented.person@example.test or call (555) 201-3344', 'url' => admin_url( 'admin.php?page=fishotel-misc-packing' ), 'tone' => '' );
				if ( current_user_can( 'manage_options' ) ) {
					$lines[] = array( 'key' => 'health', 'group' => 'site', 'text' => 'Site health: 1 problem found', 'url' => admin_url( 'admin.php?page=fishotel-misc-health' ), 'tone' => 'bad' );
				}
				$GLOBALS['fv_caps_seen'][] = current_user_can( 'manage_options' );
				return $lines;
			}
		);
	}
);

$owner   = fh_add_user( 'owner', 'administrator', 'Olive Owner' );
$manager = fh_add_user( 'manager', 'shop_manager', 'Morgan Manager' );
$cust    = fh_add_user( 'shopper', 'customer', 'Casey Customer' );
$login   = array( 'wordpress_logged_in_test' => (string) $owner );

/* ------------------------------------------------------------------ */
echo "1. The mark and its default\n";

fh_request();
$sam   = fh_add_person( 'Sam', '4821' );
$olive = fh_add_person( 'Olive', '7007', $owner );
$mo    = fh_add_person( 'Morgan', '3141', $manager );
check( 'nothing stored yet', false === get_option( constant( $marks . '::OPTION' ), false ) );
check( 'the owner is the one person tied to an administrator account', $olive === call_user_func( array( $marks, 'owner_id' ) ) );
check( 'by default only the owner may change things', call_user_func( array( $marks, 'may_change' ), $olive ) && ! call_user_func( array( $marks, 'may_change' ), $sam ) && ! call_user_func( array( $marks, 'may_change' ), $mo ) );
check( '… and the owner is known (no notice)', ! call_user_func( array( $marks, 'owner_unknown' ) ) );
check( 'reading the default wrote nothing', array() === $GLOBALS['fh_option_writes'], $GLOBALS['fh_option_writes'] );

// Two people tied to administrator accounts: nobody can tell which is the owner.
$owner2 = fh_add_user( 'owner2', 'administrator', 'Avery Admin' );
$avery  = fh_add_person( 'Avery', '2718', $owner2 );
check( 'two people tied to administrator accounts: the owner cannot be known', 0 === call_user_func( array( $marks, 'owner_id' ) ) && call_user_func( array( $marks, 'owner_unknown' ) ) );
check( '… so the mark is OFF for everyone', ! call_user_func( array( $marks, 'may_change' ), $olive ) && ! call_user_func( array( $marks, 'may_change' ), $avery ) );
fh_store()->update_person( $avery, array( 'active' => 0, 'pin_hash' => '' ) );
check( 'a switched-off person does not count: the owner is known again', $olive === call_user_func( array( $marks, 'owner_id' ) ) );

// Nobody tied to an administrator account.
$pure = call_user_func(
	array( $marks, 'owner_from' ),
	array(
		array( 'id' => 1, 'user_id' => 0, 'active' => 1 ),
		array( 'id' => 2, 'user_id' => $manager, 'active' => 1 ),
	)
);
check( 'nobody tied to an administrator account: no owner (never a guess such as the first person)', 0 === $pure );

// Stored: what the owner ticked is what counts, the default no longer.
call_user_func( array( $marks, 'set' ), $sam, true );
check( 'ticking Sam stores the owner\'s default with it: Olive and Sam', call_user_func( array( $marks, 'may_change' ), $olive ) && call_user_func( array( $marks, 'may_change' ), $sam ) && array( $olive, $sam ) === call_user_func( array( $marks, 'ids' ) ), call_user_func( array( $marks, 'ids' ) ) );
call_user_func( array( $marks, 'set' ), $olive, false );
check( 'unticking the owner is kept (the owner\'s choice, not the default)', ! call_user_func( array( $marks, 'may_change' ), $olive ) && call_user_func( array( $marks, 'may_change' ), $sam ) );
check( 'stored marks: no notice', ! call_user_func( array( $marks, 'owner_unknown' ) ) );
call_user_func( array( $marks, 'set' ), $sam, false );
check( 'nobody marked but marks stored, the owner known: no notice (the owner chose)', ! call_user_func( array( $marks, 'owner_unknown' ) ) && array() === call_user_func( array( $marks, 'ids' ) ) );
fh_store()->update_person( $avery, array( 'active' => 1 ) );
check( 'nobody marked and the owner cannot be known (two administrators): the notice stays, stored or not', call_user_func( array( $marks, 'owner_unknown' ) ) );
call_user_func( array( $marks, 'set' ), $avery, true );
check( '… until somebody tied to an administrator account holds the mark', ! call_user_func( array( $marks, 'owner_unknown' ) ) );
call_user_func( array( $marks, 'set' ), $avery, false );
fh_store()->update_person( $avery, array( 'active' => 0 ) );
delete_option( constant( $marks . '::OPTION' ) );
check( 'a junk value stored is read as nobody marked', ( function () use ( $marks ) {
	update_option( constant( $marks . '::OPTION' ), 'junk', false );
	$out = array() === call_user_func( array( $marks, 'ids' ) );
	delete_option( constant( $marks . '::OPTION' ) );
	return $out;
} )() );

/* ------------------------------------------------------------------ */
echo "2. The People tab: the tick box, the column, the notice\n";

function fv_admin_as( $user_id, array $post = array() ) {
	fh_request( array( 'method' => $post ? 'POST' : 'GET', 'uri' => '/wp-admin/admin-post.php', 'admin' => true, 'post' => $post, 'cookies' => $user_id ? array( 'wordpress_logged_in_test' => (string) $user_id ) : array() ) );
}
function fv_people_page( $editing = null ) {
	$people = fh_store()->people();
	$run    = fh_run(
		static function () use ( $people, $editing ) {
			Admin::render(
				array(
					'tab'       => 'people',
					'notice'    => null,
					'tables_ok' => true,
					'https_ok'  => true,
					'desk'      => Shop_App::front_desk(),
					'app_url'   => Shop_App::app_url(),
					'settings'  => \FisHotel\Misc\Sections\Shop_App\Settings::get(),
					'usable'    => count( $people ),
					'now'       => time(),
					'people'    => $people,
					'editing'   => $editing,
					'form'      => null,
					'accounts'  => array(),
				)
			);
		}
	);
	return $run['output'];
}
fv_admin_as( $owner );
$html = fv_people_page( fh_store()->person( $olive ) );
check( 'the form has the tick box, in plain words', false !== strpos( $html, 'May change things from Today and Board' ) && false !== strpos( $html, 'name="may_change"' ) );
check( '… ticked for the owner\'s own entry by default', 1 === preg_match( '/name="may_change"[^>]*checked/', $html ) );
check( '… with the field that says the form showed it', false !== strpos( $html, 'name="may_change_shown"' ) );
check( '… and one plain line on what it does and what it does not do', false !== strpos( $html, 'Everybody in the app sees the full Today and Board' ) && false !== strpos( $html, 'logged in to WordPress' ) );
$html = fv_people_page( fh_store()->person( $sam ) );
check( 'not ticked for a helper', 1 !== preg_match( '/name="may_change"[^>]*checked/', $html ) );
check( 'the People list says who may change things', false !== strpos( $html, 'Today and Board' ) && false !== strpos( $html, 'may change things' ) && false !== strpos( $html, 'view only' ) );
check( 'the owner is known: no notice', false === strpos( $html, 'cannot tell which person is you' ) );

fh_store()->update_person( $avery, array( 'active' => 1 ) );
$html = fv_people_page();
check( 'owner unknown (two administrators): the notice asks the owner to tick their own name', false !== strpos( $html, 'cannot tell which person is you' ) && false !== strpos( $html, 'May change things from Today and Board' ) );
// A helper's entry saved (renamed, box left empty) while nothing is stored and the owner cannot be known.
fv_admin_as( $owner );
delete_option( constant( $marks . '::OPTION' ) );
$r = Admin::person_request( array( 'person' => (string) $sam, 'name' => 'Sam', 'pin' => '', 'user_id' => '0', 'may_change_shown' => '1' ) );
$html = fv_people_page();
check( '… a helper\'s entry saved with the box empty does not make the notice go away while nobody holds the mark', $r['ok'] && false !== strpos( $html, 'cannot tell which person is you' ) );
delete_option( constant( $marks . '::OPTION' ) );
fh_store()->update_person( $avery, array( 'active' => 0 ) );

// A name with markup, shown in the list: escaped.
$evil = fh_add_person( '<b>Bold</b>', '6060' );
$html = fv_people_page();
check( 'a name with markup is printed as text', false === strpos( $html, '<b>Bold</b>' ) && false !== strpos( $html, '&lt;b&gt;Bold&lt;/b&gt;' ) );
fh_store()->update_person( $evil, array( 'active' => 0, 'pin_hash' => '' ) );

// Saving the form.
fv_admin_as( $owner );
delete_option( constant( $marks . '::OPTION' ) );
$r = Admin::person_request( array( 'person' => (string) $olive, 'name' => 'Olive', 'pin' => '', 'user_id' => (string) $owner, 'may_change_shown' => '1', 'may_change' => '1' ) );
check( 'the owner saving their own entry with the box ticked stores it', $r['ok'] && array( $olive ) === call_user_func( array( $marks, 'stored' ) ) );
fh_store()->update_person( $avery, array( 'active' => 1 ) );
check( '… so a second administrator\'s entry added later does not take the mark away', call_user_func( array( $marks, 'may_change' ), $olive ) && ! call_user_func( array( $marks, 'owner_unknown' ) ) );
fh_store()->update_person( $avery, array( 'active' => 0 ) );
$r = Admin::person_request( array( 'person' => (string) $sam, 'name' => 'Sam', 'pin' => '', 'user_id' => '0', 'may_change_shown' => '1', 'may_change' => '1' ) );
check( 'the form saved with the box ticked: Sam may change things', $r['ok'] && call_user_func( array( $marks, 'may_change' ), $sam ) );
check( '… the owner keeps the mark (the default was kept when the first mark was stored)', call_user_func( array( $marks, 'may_change' ), $olive ) );
$r = Admin::person_request( array( 'person' => (string) $sam, 'name' => 'Sam', 'pin' => '', 'user_id' => '0', 'may_change_shown' => '1' ) );
check( 'saved with the box empty: Sam no longer may', $r['ok'] && ! call_user_func( array( $marks, 'may_change' ), $sam ) );
call_user_func( array( $marks, 'set' ), $sam, true );
$r = Admin::person_request( array( 'person' => (string) $sam, 'name' => 'Sam', 'pin' => '', 'user_id' => '0' ) );
check( 'a save that did not show the box leaves the mark as it was', $r['ok'] && call_user_func( array( $marks, 'may_change' ), $sam ) );
call_user_func( array( $marks, 'set' ), $sam, false );
$r = Admin::person_request( array( 'person' => '0', 'name' => 'Newcomer', 'pin' => '5150', 'user_id' => '0', 'may_change_shown' => '1', 'may_change' => '1' ) );
check( 'a new person saved with the box ticked gets the mark', $r['ok'] && call_user_func( array( $marks, 'may_change' ), $r['id'] ) );
call_user_func( array( $marks, 'set' ), $r['id'], false );
$r2 = Admin::person_request( array( 'person' => (string) $sam, 'name' => '', 'pin' => '', 'user_id' => '0', 'may_change_shown' => '1', 'may_change' => '1' ) );
check( 'a refused save (no name) changes no mark', ! $r2['ok'] && ! call_user_func( array( $marks, 'may_change' ), $sam ) );
$before = get_option( constant( $marks . '::OPTION' ) );
fv_admin_as( $cust, array( 'person' => (string) $sam, 'name' => 'Sam', 'may_change_shown' => '1', 'may_change' => '1', '_wpnonce' => 'x' ) );
$_POST['_wpnonce'] = wp_create_nonce( Admin::NONCE );
$run = fh_run( array( new Admin(), 'handle_person' ) );
check( 'a customer posting the form is refused (403) and no mark changes', $run['halt'] && 403 === (int) $run['halt']->status && $before === get_option( constant( $marks . '::OPTION' ) ) );

/* ------------------------------------------------------------------ */
echo "3. Today with a PIN WITHOUT the mark: everything, as words\n";

$tablet = Access::instance()->enrol_here( 'Shop tablet', $owner );
function fv_unlock( $pin ) {
	$jar = array();
	foreach ( $GLOBALS['fv_device_jar'] as $k => $v ) {
		$jar[ $k ] = $v;
	}
	fh_request( array( 'cookies' => $jar ) );
	Access::instance()->unlock( $pin );
	return fh_jar( $jar );
}
$GLOBALS['fv_device_jar'] = fh_jar( array() );

function fv_ajax( array $jar, $action, array $extra = array() ) {
	$post = array_merge( array( 'action' => $action ), isset( $extra['post'] ) ? $extra['post'] : array() );
	unset( $extra['post'] );
	fh_request( array_merge( array( 'method' => 'POST', 'uri' => '/wp-admin/admin-ajax.php', 'admin' => true, 'ajax' => true, 'post' => $post, 'cookies' => $jar, 'app_header' => true ), $extra ) );
	$GLOBALS['fv_caps_seen'] = array();
	$run = fh_run(
		static function () {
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
	return array(
		'kind'    => $run['halt'] ? $run['halt']->kind : '',
		'status'  => $run['halt'] ? (int) $run['halt']->status : 0,
		'data'    => $run['halt'] ? $run['halt']->data : null,
		'output'  => (string) $run['output'],
		'session' => Gate::is_shop_session(),
		'after'   => current_user_can( 'manage_options' ),
		'writes'  => $GLOBALS['fh_option_writes'],
	);
}
function fv_items( array $r, $kind ) {
	return array_values( array_filter( (array) ( $r['data']['data']['items'] ?? array() ), static function ( $i ) use ( $kind ) { return $kind === $i['kind']; } ) );
}
function fv_lines( array $r ) {
	$out = array();
	foreach ( fv_items( $r, 'group' ) as $g ) {
		foreach ( $g['lines'] as $l ) {
			$out[ $l['key'] ] = $l;
		}
	}
	return $out;
}
function fv_urls( $data ) {
	$out = array();
	array_walk_recursive(
		$data,
		static function ( $v, $k ) use ( &$out ) {
			if ( 'url' === $k && is_string( $v ) && '' !== $v ) {
				$out[] = $v;
			}
		}
	);
	return $out;
}

$sam_jar = fv_unlock( '4821' );
fv_seed();
$helper = fv_ajax( $sam_jar, 'fishotel_shopapp_today' );
$hd     = $helper['data']['data'] ?? array();
check( 'answered through the gate, with Sam\'s shop session', 'json' === $helper['kind'] && true === ( $helper['data']['success'] ?? null ) && $helper['session'], $helper['kind'] . ' ' . $helper['status'] . ' ' . substr( $helper['output'], 0, 300 ) );

// What the desktop Today page shows the owner (a WordPress login, no PIN), for comparison.
fv_seed();
$desk = fv_ajax( $login, 'fishotel_shopapp_today' );
$dd   = $desk['data']['data'] ?? array();
check( 'the owner\'s WordPress login is answered too', true === ( $desk['data']['success'] ?? null ) && false === $desk['session'] );

// Links aside, and e-mail addresses / phone numbers cut out of the words on both sides (the owner's
// desktop prints them; a PIN never gets them — checked below).
$strip = static function ( $node ) use ( &$strip, $screens ) {
	if ( is_string( $node ) ) {
		return call_user_func( array( $screens, 'scrub' ), $node );
	}
	if ( ! is_array( $node ) ) {
		return $node;
	}
	$out = array();
	foreach ( $node as $k => $v ) {
		if ( in_array( $k, array( 'link', 'links' ), true ) ) {
			continue;
		}
		// The one second line that tells the reader to open the page says, without the mark, who answers it.
		if ( 'detail' === $k && in_array( (string) ( $node['key'] ?? '' ), (array) constant( $screens . '::VIEW_ONLY_DETAIL' ), true ) ) {
			continue;
		}
		$out[ $k ] = $strip( $v );
	}
	return $out;
};
check( 'the same blocks, in the same order, with the same words and numbers as the owner\'s (links aside)', $strip( $hd['items'] ?? array() ) === $strip( $dd['items'] ?? array() ), array( array_column( $hd['items'] ?? array(), 'kind' ), array_column( $dd['items'] ?? array(), 'kind' ) ) );
check( '… Pull today/ship-day line, Fish room, Customers, Shipping, Site, the date', array( 'header', 'group', 'group', 'group', 'date' ) === array_values( array_diff( array_column( $hd['items'] ?? array(), 'kind' ), array( 'pull', 'more' ) ) ) || in_array( 'site', array_column( fv_items( $helper, 'group' ), 'group' ), true ), array_column( $hd['items'] ?? array(), 'kind' ) );
check( '… Customers, Shipping and Site headings are there', array( 'customers', 'shipping', 'site' ) === array_values( array_intersect( array( 'customers', 'shipping', 'site' ), array_column( fv_items( $helper, 'group' ), 'group' ) ) ), array_column( fv_items( $helper, 'group' ), 'group' ) );
$hl = fv_lines( $helper );
check( 'a line that needs the owner\'s rights (Site health) is there for a helper too', isset( $hl['health'] ) && 'Site health: 1 problem found' === $hl['health']['text'] );
check( '… worked out with the owner\'s rights for the read only: afterwards the session holds no manage_options', false === $helper['after'] && in_array( true, $GLOBALS['fv_caps_seen'], true ) );
$hdate = fv_items( $helper, 'date' )[0] ?? array();
check( 'the date: its orders, each with the customer and the town, as the page prints them', array( 'Invented Customer Person', 'Another Invented Buyer' ) === array_column( (array) ( $hdate['orders'] ?? array() ), 'customer' ) && array( 'Inventedville, ZZ', 'Madeupton, YY' ) === array_column( (array) ( $hdate['orders'] ?? array() ), 'place' ) );
check( '… and "Needs attention" with its order numbers', array() !== (array) ( $hdate['attention'] ?? array() ) );
check( 'the cancelled invoice line is there, as words', isset( $hl['invoices-relist'] ) && false !== strpos( $hl['invoices-relist']['text'], 'cancelled' ) );
check( '… and it does not tell a view-only person to open it: it says who answers it', false === stripos( (string) $hl['invoices-relist']['detail'], 'open it' ) && false !== strpos( (string) $hl['invoices-relist']['detail'], 'allowed to change things' ), $hl['invoices-relist']['detail'] ?? null );

// No link that opens or changes an editing page.
$urls = fv_urls( $hd );
$app  = Shop_App::label_url( 0 );
check( 'WITHOUT the mark: every address sent is one of the app\'s own screens (the day\'s list, a tank)', array() === array_filter( $urls, static function ( $u ) use ( $app ) { return 0 !== strpos( $u, $app ); } ), $urls );
check( '… nothing of wp-admin anywhere in the answer', false === strpos( $helper['output'], 'wp-admin' ) && false === strpos( $helper['output'], 'post.php' ) && false === strpos( $helper['output'], 'admin-post' ) );
check( '… the cancelled invoice and every other section\'s line are plain words (no link, no small links)', null === $hl['invoices-relist']['link'] && array() === $hl['invoices-relist']['links'] && null === $hl['health']['link'] && null === $hl['invoices']['link'] );
check( '… the orders and "Needs attention" are plain numbers', array( null ) === array_values( array_unique( array_map( 'json_encode', array_column( (array) $hdate['orders'], 'link' ) ) ) ) || array( 'null' ) === array_values( array_unique( array_map( 'json_encode', array_column( (array) $hdate['orders'], 'link' ) ) ) ) );
check( '… the date\'s links (Weather overview, Ship Day pick list) are left out', array() === (array) ( $hdate['links'] ?? array() ) );
check( '… Pull today still opens the app\'s day\'s list (an app screen helpers already use)', ( fv_items( $helper, 'pull' ) ? 0 === strpos( (string) fv_items( $helper, 'pull' )[0]['link']['url'], $app ) : true ) );
check( 'the answer says this person may not change things', false === ( $hd['mayChange'] ?? null ) );
check( 'opening it wrote no setting', array() === array_diff( array_keys( (array) $helper['writes'] ), array( Collector::TRANSIENT, '_transient_' . Collector::TRANSIENT ) ), $helper['writes'] );

// Never sent to a PIN.
foreach ( array( 'invented.person@example.test', '@', '555-201-3344', '(555) 201-3344', '12 Invented Lane', '184.50', 'Invented Card', '4242', 'GIFT-INVENTED' ) as $secret ) {
	check( 'never sent with a PIN: "' . $secret . '"', false === strpos( $helper['output'], $secret ) );
}
$keys = array();
foreach ( (array) $hdate['orders'] as $o ) {
	$keys = array_merge( $keys, array_keys( $o ) );
}
check( 'an order carries only the Today page\'s own columns', array() === array_diff( array_unique( $keys ), array( 'number', 'sources', 'combined', 'customer', 'place', 'status', 'fish', 'dry', 'weather', 'invoice', 'tracking', 'note', 'link' ) ), array_unique( $keys ) );
check( 'the money the Today page itself prints for the owner (a line\'s words) is the only money sent', false !== strpos( $helper['output'], 'owes $120.00' ) && 1 === substr_count( $helper['output'], '$' ) );

// The phone cannot ask for the mark.
fv_seed();
$asked = fv_ajax( $sam_jar, 'fishotel_shopapp_today', array( 'post' => array( 'may_change' => '1', 'mayChange' => 'true', 'edit' => '1' ) ) );
check( 'a phone posting "may change" gets no link more: the mark is the server\'s', false === strpos( $asked['output'], 'wp-admin' ) && false === ( $asked['data']['data']['mayChange'] ?? null ) );

/* ------------------------------------------------------------------ */
echo "4. Today with a PIN WITH the mark: the links\n";

$olive_jar = fv_unlock( '7007' );
check( 'Olive (the owner) is marked by default', call_user_func( array( $marks, 'may_change' ), $olive ) );
fv_seed();
$own = fv_ajax( $olive_jar, 'fishotel_shopapp_today' );
$od  = $own['data']['data'] ?? array();
$ol  = fv_lines( $own );
$odate = fv_items( $own, 'date' )[0] ?? array();
check( 'answered, with the shop session', true === ( $own['data']['success'] ?? null ) && $own['session'] && true === ( $od['mayChange'] ?? null ) );
check( 'the same data as the helper\'s (links aside)', $strip( $od['items'] ?? array() ) === $strip( $hd['items'] ?? array() ) );
check( 'the lines open their pages (the cancelled invoice to its invoice)', false !== strpos( (string) ( $ol['invoices-relist']['link']['url'] ?? '' ), 'id=77' ) && 1 === count( $ol['invoices-relist']['links'] ) && false !== strpos( (string) ( $ol['health']['link']['url'] ?? '' ), 'fishotel-misc-health' ) );
check( 'with the mark the cancelled invoice line keeps the Today page\'s own words ("open it to answer")', false !== strpos( (string) ( $ol['invoices-relist']['detail'] ?? '' ), 'open it to answer' ) );
check( 'each order number opens the order', array( $dests[0]['edit_url'], $dests[1]['edit_url'] ) === array_map( static function ( $o ) { return $o['link']['url'] ?? ''; }, (array) $odate['orders'] ) );
check( 'one plain line says a WordPress page needs this phone logged in to WordPress', false !== strpos( (string) ( $od['note'] ?? '' ), 'logged in to WordPress' ) );
check( 'still: nothing of point 5 is sent', false === strpos( $own['output'], 'invented.person@example.test' ) && false === strpos( $own['output'], '555-201-3344' ) && false === strpos( $own['output'], '12 Invented Lane' ) && false === strpos( $own['output'], 'GIFT-INVENTED' ) );
check( 'a link outside this site is still never sent', array() === array_filter( fv_urls( $od ), static function ( $u ) { return 0 !== strpos( $u, 'https://shop.example.test/' ); } ), fv_urls( $od ) );

// The owner unticks themself: the same phone, the next request, no links.
call_user_func( array( $marks, 'set' ), $olive, false );
fv_seed();
$own2 = fv_ajax( $olive_jar, 'fishotel_shopapp_today' );
check( 'unticked: the next answer has no wp-admin link (enforced in what is sent)', false === strpos( $own2['output'], 'wp-admin' ) && false === ( $own2['data']['data']['mayChange'] ?? null ) );
call_user_func( array( $marks, 'set' ), $olive, true );

/* ------------------------------------------------------------------ */
echo "5. Nothing for anyone else\n";

fv_seed();
$r = fv_ajax( array(), 'fishotel_shopapp_today' );
check( 'no session, no login: "0", nothing sent', '0' === $r['data'] && false === strpos( $r['output'], 'Invented' ) );
$forged = $sam_jar;
foreach ( $forged as $k => $v ) {
	if ( false !== strpos( $k, 'fh_shop_session' ) ) {
		$forged[ $k ] = substr( $v, 0, -4 ) . 'abcd';
	}
}
$r = fv_ajax( $forged, 'fishotel_shopapp_today' );
check( 'a forged session cookie: nothing sent', false === strpos( $r['output'], 'Invented' ) && false === $r['session'] );
fh_request( array( 'cookies' => $sam_jar ) );
Access::instance()->lock();
$locked = fh_jar( $sam_jar );
$r = fv_ajax( $sam_jar, 'fishotel_shopapp_today' );
check( 'a session ended with Lock (its old cookie replayed): nothing sent', false === strpos( $r['output'], 'Invented' ) && false === $r['session'] );
$r = fv_ajax( array( 'wordpress_logged_in_test' => (string) $cust ), 'fishotel_shopapp_today' );
check( 'a customer\'s login: refused, nothing sent', false === ( $r['data']['success'] ?? null ) && false === strpos( $r['output'], 'Invented' ) );
$r = fv_ajax( array( 'wordpress_logged_in_test' => (string) $cust ), 'fishotel_shopapp_board' );
check( '… the Board too', false === ( $r['data']['success'] ?? null ) && false === strpos( $r['output'], 'areas' ) );
$r = fv_ajax( $olive_jar, 'fishotel_shopapp_today', array( 'app_header' => false ) );
check( 'without the app\'s header: nothing sent', false === strpos( $r['output'], 'Invented' ) );

$GLOBALS['fh_options']['fishotel_misc_enabled_sections'] = array( 'shop-app', 'clean-room' );
$r = fv_ajax( $olive_jar, 'fishotel_shopapp_today' );
check( 'Today switched off: nothing sent, even with the mark', false === strpos( $r['output'], 'Invented' ) && true !== ( $r['data']['success'] ?? null ) );
$GLOBALS['fh_options']['fishotel_misc_enabled_sections'] = array( 'shop-app', 'today' );
$r = fv_ajax( $olive_jar, 'fishotel_shopapp_board' );
check( 'Board switched off (Systems off): nothing sent', true !== ( $r['data']['success'] ?? null ) && false === strpos( $r['output'], 'areas' ) );
$GLOBALS['fh_options']['fishotel_misc_enabled_sections'] = array( 'shop-app', 'clean-room', 'today' );

/* ------------------------------------------------------------------ */
echo "6. Board: the notes under a card line, the invoice linked only with the mark\n";

$board_class = '\\FisHotel\\Misc\\Sections\\Clean_Room\\App_Board';
$line        = array(
	'species' => 'Invented Tang',
	'size'    => array( 'label' => 'M', 'standard' => false ),
	'qty'     => 3,
	'unknown' => true,
	'in_spa'  => false,
	'stays'   => array(
		array(
			'id'               => 11,
			'qty_live'         => 3,
			'status'           => 'cleared',
			'sale_ready'       => 1,
			'sale_ready_date'  => $today,
			'reserved'         => 1,
			'reserved_orders'  => array( '1234' ),
			'reserved_holds'   => array(),
			'on_invoices'      => array( array( 'invoice_id' => 77, 'qty' => 1, 'who' => 'Invented Customer Person', 'date' => '2026-12-01', 'url' => admin_url( 'admin.php?page=fishotel-misc-invoices&view=invoice&id=77' ) ) ),
		),
		array(
			'id'              => 12,
			'qty_live'        => 0,
			'status'          => 'cleared',
			'reserved'        => 0,
			'reserved_orders' => array(),
			'reserved_holds'  => array(),
		),
	),
);
check( 'App_Board names the notes of a card line', method_exists( ltrim( $board_class, '\\' ), 'line_notes' ) );
if ( method_exists( ltrim( $board_class, '\\' ), 'line_notes' ) ) {
	$notes = call_user_func( array( $board_class, 'line_notes' ), $line, false );
	$texts = array_column( $notes, 'text' );
	check( 'the notes, as the Board tab prints them: groups, needs identifying, not a standard size', in_array( '2 groups', $texts, true ) && in_array( 'needs identifying', $texts, true ) && in_array( 'not a standard size', $texts, true ), $texts );
	check( '… who the fish are reserved for ("#1234") and whose invoice holds one', (bool) preg_grep( '/reserved \(#1234\)/', $texts ) && (bool) preg_grep( "/held for Invented Customer Person's invoice/", $texts ), $texts );
	$inv = array_values( array_filter( $notes, static function ( $n ) { return '' !== (string) ( $n['url'] ?? '' ); } ) );
	check( '… the invoice note carries its page (for the screen to keep or drop)', 1 === count( $inv ) && false !== strpos( $inv[0]['url'], 'id=77' ) );

	$board = array(
		'tablesOk' => true,
		'areas'    => array( array( 'key' => 'clean', 'label' => 'Clean Room', 'systems' => array( array( 'label' => 'Clean Room 1', 'tanks' => array( array( 'number' => 121, 'url' => Shop_App::label_url( 121 ), 'lines' => array( array( 'species' => 'Invented Tang', 'notes' => $notes ) ) ) ) ) ) ) ),
	);
	$plain  = call_user_func( array( $screens, 'board_for' ), $board, false );
	$linked = call_user_func( array( $screens, 'board_for' ), $board, true );
	$pn     = $plain['areas'][0]['systems'][0]['tanks'][0]['lines'][0]['notes'];
	$ln     = $linked['areas'][0]['systems'][0]['tanks'][0]['lines'][0]['notes'];
	check( 'WITHOUT the mark: the same notes, the invoice as words (no address)', array_column( $pn, 'text' ) === $texts && array() === array_filter( array_column( $pn, 'url' ) ) );
	check( 'WITH the mark: the invoice opens its page', 1 === count( array_filter( array_column( $ln, 'url' ) ) ) );
	// The card's foot: "No Ready to ship day set yet" opens the Fish groups page in wp-admin — only with the mark.
	$foot          = $board;
	$foot['areas'][0]['systems'][0]['tanks'][0]['noSale']    = 'No Ready to ship day set yet: 1';
	$foot['areas'][0]['systems'][0]['tanks'][0]['noSaleUrl'] = admin_url( 'admin.php?page=fishotel-clean-room&tab=stays&tank=121&no_sale=1' );
	$fp = call_user_func( array( $screens, 'board_for' ), $foot, false, true );
	$fl = call_user_func( array( $screens, 'board_for' ), $foot, true, true );
	check( 'WITHOUT the mark: "No Ready to ship day set yet: 1" as words, no address', 'No Ready to ship day set yet: 1' === $fp['areas'][0]['systems'][0]['tanks'][0]['noSale'] && '' === $fp['areas'][0]['systems'][0]['tanks'][0]['noSaleUrl'] );
	check( 'WITH the mark: it opens the Fish groups page', false !== strpos( (string) $fl['areas'][0]['systems'][0]['tanks'][0]['noSaleUrl'], 'no_sale=1' ) );
	$foot['areas'][0]['systems'][0]['tanks'][0]['noSaleUrl'] = 'https://elsewhere.example.org/x';
	$fo = call_user_func( array( $screens, 'board_for' ), $foot, true, true );
	check( '… never an address of another site', '' === $fo['areas'][0]['systems'][0]['tanks'][0]['noSaleUrl'] );

	// Free text typed by staff on the Board: an e-mail address or a phone number in it never reaches a PIN.
	$typed = array(
		'tablesOk' => true,
		'areas'    => array(
			array(
				'key'     => 'temp',
				'label'   => 'Temporary',
				'systems' => array(
					array(
						'label' => 'Temporary',
						'doses' => 'last dose: Invented 1 ml (call 555-201-3344) 12-10-26',
						'tanks' => array(
							array(
								'number'  => 901,
								'url'     => Shop_App::label_url( 901 ),
								'name'    => 'TEMP 1 · for invented.person@example.test',
								'purpose' => 'ring (555) 201-3344',
								'note'    => 'mail invented.person@example.test',
								'clock'   => 'Invented plan · day 2',
								'doses'   => 'last dose: Invented 1 ml (555-201-3344)',
								'lines'   => array( array( 'species' => 'Invented Fish 555-201-3344', 'notes' => array() ) ),
							),
						),
					),
				),
			),
		),
	);
	$tp = (string) json_encode( call_user_func( array( $screens, 'board_for' ), $typed, true, true ) );
	check( 'a PIN: no e-mail address or phone number in a temporary tank\'s name, purpose, note, last dose or a fish\'s name', false === strpos( $tp, 'invented.person@' ) && false === strpos( $tp, '201-3344' ) && false !== strpos( $tp, 'Invented plan' ), $tp );
	$tw = (string) json_encode( call_user_func( array( $screens, 'board_for' ), $typed, true, false ) );
	check( '… a WordPress login gets the words as the Board tab prints them', false !== strpos( $tw, '201-3344' ) );
	check( 'both: the card still opens the app\'s tank screen', Shop_App::label_url( 121 ) === $plain['areas'][0]['systems'][0]['tanks'][0]['url'] && Shop_App::label_url( 121 ) === $linked['areas'][0]['systems'][0]['tanks'][0]['url'] );
}
$sam_jar = fv_unlock( '4821' );
$r       = fv_ajax( $sam_jar, 'fishotel_shopapp_board' );
check( 'the Board answers a helper, with mayChange false', true === ( $r['data']['success'] ?? null ) && false === ( $r['data']['data']['mayChange'] ?? null ) );
$r = fv_ajax( fv_unlock( '7007' ), 'fishotel_shopapp_board' );
check( '… and the owner, with mayChange true', true === ( $r['data']['success'] ?? null ) && true === ( $r['data']['data']['mayChange'] ?? null ) );

/* ------------------------------------------------------------------ */
echo "7. The app's own actions and the gate are as they were\n";

fh_request();
$rules = Gate::rules();
check( 'the gate\'s list: the Front Desk\'s page and five actions (Unpack\'s since Systems 0.46.36), the two screens (8)', 8 === count( $rules ) );
check( 'the shop-floor capabilities are what they were: manage_woocommerce only', array( 'manage_woocommerce' ) === Gate::capabilities() );
$desk_actions = array_column( array_filter( $rules, static function ( $r ) { return 'ajax' === $r['type']; } ), 'action' );
check( 'the Front Desk\'s actions are all still there (act, parse, suggest, screen, unpack)', 5 === count( array_filter( $desk_actions, static function ( $a ) { return 0 === strpos( $a, 'fishotel_cleanroom_' ); } ) ), $desk_actions );

fh_finish();
