<?php
/**
 * Loss and the shop's stock (Loss_Stock): the switch in Systems →
 * Settings (off after the update), and with it on, every way a loss is
 * recorded — the phone's "−1 lost" / "Lost…" / voice (Front_Desk::perform
 * 'loss'), the Fish groups tab's "Lost" (Admin::stay_loss()), a fish dead
 * on arrival at a fish order's check-in — lowers the shop's stock of that
 * fish and size by the lost fish that were free for sale, counted over
 * EVERY tank of that fish and size, never below 0, never for a fish an
 * order already took off the shop, and says what it did. The Undo (the
 * phone's and the History tab's) gives back only what the loss took and
 * never more than the tanks can cover then. The stock box counts the
 * same way while the switch is on.
 *
 * Driven against the in-memory Fake_Store; WooCommerce is a stand-in
 * (Loss_Stock::$shop) that records every stock write.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/loss-stock-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Loss_Stock;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

/**
 * WooCommerce and the reservations, as Loss_Stock reads and writes them.
 */
class Test_Loss_Shop {
	public $reserving = true;
	public $failed    = false;
	public $counts    = array();   // stay id => { qty, orders, holds, on_invoice, on_invoices }.
	public $products  = array();   // product id => { name, status, rows: [ { target_id, size_slug, label } ] }.
	public $stock     = array();   // target id => int|null.
	public $writes    = array();   // [ target, qty, op ].
	public $notes     = array();   // [ product, text ].
	public $purged    = array();
	public $busy      = false;
	public $locks     = 0;
	public $lock_calls = 0;
	public $lock_targets = array(); // Every target a lock was asked for (0 = the memory of what each loss took).
	public $before_write = null;   // A callable run inside the lock, before the fresh read (another click, a checkout).

	public function reserving( array $settings ) {
		return $this->reserving;
	}
	public function counts( $store, array $settings, array $ids ) {
		return array(
			'counts' => $this->failed ? array() : $this->counts,
			'failed' => $this->failed,
		);
	}
	public function product( $id ) {
		if ( ! isset( $this->products[ (int) $id ] ) ) {
			return null;
		}
		$p    = $this->products[ (int) $id ];
		$rows = array();
		foreach ( $p['rows'] as $row ) {
			$rows[] = array_merge(
				array( 'product_id' => (int) $id ),
				$row,
				array( 'stock' => $this->stock[ (int) $row['target_id'] ] ?? 0 )
			);
		}
		return array(
			'name'   => $p['name'],
			'status' => $p['status'] ?? 'publish',
			'rows'   => $rows,
		);
	}
	public function stock( $target ) {
		return array_key_exists( (int) $target, $this->stock ) ? $this->stock[ (int) $target ] : null;
	}
	public function change( $target, $qty, $op ) {
		$before = $this->stock( $target );
		if ( null === $before ) {
			return array( 'ok' => false, 'before' => null, 'after' => null, 'error' => 'no stock' );
		}
		$after                          = 'decrease' === $op ? $before - $qty : $before + $qty;
		$this->stock[ (int) $target ]   = $after;
		$this->writes[]                 = array( (int) $target, (int) $qty, $op );
		return array( 'ok' => true, 'before' => $before, 'after' => $after, 'error' => '' );
	}
	public function note( $product, $text ) {
		$this->notes[] = array( (int) $product, (string) $text );
	}
	public function lock( $target ) {
		$this->lock_targets[] = (int) $target;
		if ( $this->busy ) {
			return false;
		}
		$this->locks++;
		$this->lock_calls++;
		if ( is_callable( $this->before_write ) ) {
			$run                = $this->before_write;
			$this->before_write = null;
			$run();
		}
		return true;
	}
	public function unlock( $target ) {
		$this->locks--;
	}
	public function purge( $product ) {
		$this->purged[] = (int) $product;
	}
	public function who( $user_id ) {
		return 8 === (int) $user_id ? 'Pat (staff)' : 'Owner';
	}
	public function stamp() {
		return '12-08-26';
	}
}

$today = Replay::date_in_zone( time(), wp_timezone() );

function fh_settings( $on, $reserve = true ) {
	$s                          = Settings::get();
	$s[ Loss_Stock::SETTING ]   = (bool) $on;
	$s[ Reserve::SETTING ]      = (bool) $reserve;
	return $s;
}

/** A fresh store and stand-in shop: product 12 "Blue Test Tang", one stock count on the product (target 12). */
function fh_world( $stock = 2, array $rows = null, $status = 'publish' ) {
	$store             = new Fake_Store( array( 12 => 'Blue Test Tang', 13 => 'Test Wrasse' ) );
	$shop              = new Test_Loss_Shop();
	$shop->products[12] = array(
		'name'   => 'Blue Test Tang',
		'status' => $status,
		'rows'   => null === $rows ? array( array( 'target_id' => 12, 'size_slug' => '', 'label' => 'Blue Test Tang' ) ) : $rows,
	);
	$shop->stock[12]   = $stock;
	Loss_Stock::$shop  = $shop;
	Loss_Stock::reset();
	return array( $store, $shop );
}

/** A group of $qty fish of product $product (size $size) standing in tank $tank. */
function fh_group( Fake_Store $store, $tank, $qty, $product = 12, $size = '2-3-5', $species = 'Blue Test Tang' ) {
	global $today;
	$t  = $store->tank_by_number( $tank );
	$id = $store->create_stay(
		array(
			'product_id'   => $product,
			'species'      => $species,
			'size_slug'    => '' === $size ? null : $size,
			'size_label'   => '' === $size ? null : '2-3.5"',
			'checkin_date' => $today,
			'tank_id'      => (int) $t['id'],
			'source'       => 'manual',
		)
	);
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => (int) $t['id'], 'actor_id' => 1, 'source' => 'manual', 'event_at' => gmdate( 'Y-m-d H:i:s', time() - 3600 ) ), $today, Settings::get() );
	return $id;
}

function fh_ctx( Fake_Store $store, $tank, array $settings, $actor = 8 ) {
	global $today;
	return array(
		'store'    => $store,
		'settings' => $settings,
		'today'    => $today,
		'tank'     => $store->tank_by_number( $tank ),
		'base'     => array(
			'actor_id' => $actor,
			'source'   => 'qr',
		),
	);
}

function fh_lose( Fake_Store $store, $tank, $stay, array $settings, $qty = 1, $actor = 8, $reason = '' ) {
	return Front_Desk::perform( 'loss', fh_ctx( $store, $tank, $settings, $actor ), array( 'stay_id' => $stay, 'qty' => $qty, 'reason' => $reason ) );
}

function fh_undo( Fake_Store $store, $tank, array $ids, array $settings, $actor = 8 ) {
	return Front_Desk::perform( 'undo', fh_ctx( $store, $tank, $settings, $actor ), array( 'event_ids' => $ids ) );
}

echo "1. The switch: off after the update, one plain help sentence that names who it applies to\n";
$s = Settings::get();
check( 'off by default', false === $s[ Loss_Stock::SETTING ] && false === Loss_Stock::on( $s ) );
check( 'a stored settings array that never heard of it: off', false === Settings::normalize( array() )[ Loss_Stock::SETTING ] );
check( 'kept on when saved on', true === Settings::normalize( array( Loss_Stock::SETTING => '1' ) )[ Loss_Stock::SETTING ] );
check( 'the Numbers form posts it', true === Settings::sanitize( array( Loss_Stock::SETTING => '1' ) )[ Loss_Stock::SETTING ] && false === Settings::sanitize( array() )[ Loss_Stock::SETTING ] );
$words = Loss_Stock::setting_text();
check_same( 'the label', 'When a fish is recorded as lost, also lower the shop\'s stock for it', $words['label'] );
check( 'one sentence, names the staff on the phone and the note on the product, never the banned word', 1 === substr_count( rtrim( $words['text'], '.' ), '. ' ) + 1 && false !== strpos( $words['text'], 'staff' ) && false !== strpos( $words['text'], 'product' ) && false === stripos( $words['text'], 'releas' ), $words['text'] );

echo "2. Switch OFF: the phone's message is what it was, nothing is written to the shop\n";
list( $store, $shop ) = fh_world( 2 );
$g     = fh_group( $store, 121, 4 );
$shop->counts = array( $g => array( 'qty' => 2, 'orders' => array( '34209' ), 'holds' => array() ) );
$r = fh_lose( $store, 121, $g, fh_settings( false ) );
check_same( 'a free fish: the message as in 0.46.30', '1 × Blue Test Tang lost', $r['message'] ?? json_encode( $r ) );
check( 'no stock write, no note, no lock', array() === $shop->writes && array() === $shop->notes && 0 === $shop->lock_calls );
$r = fh_undo( $store, 121, $r['event_ids'], fh_settings( false ) );
check_same( 'its Undo: as in 0.46.30', 'Undone', $r['message'] ?? '' );
check( 'still nothing written', array() === $shop->writes );

echo "3. Switch OFF: a fish promised to a paid order is lost — the message names the order that is now short\n";
list( $store, $shop ) = fh_world( 0 );
$g = fh_group( $store, 123, 2, 13, '3-5-5', 'Test Wrasse' );
$shop->products[13] = array( 'name' => 'Test Wrasse', 'rows' => array( array( 'target_id' => 13, 'size_slug' => '', 'label' => 'Test Wrasse' ) ) );
$shop->stock[13]    = 0;
$shop->counts       = array( $g => array( 'qty' => 2, 'orders' => array( '34209' ), 'holds' => array() ) );
$r = fh_lose( $store, 123, $g, fh_settings( false ) );
check_same( 'names the order and Lost Fish', '1 × Test Wrasse lost · Order #34209 is now 1 fish short — open a Lost Fish case', $r['message'] ?? json_encode( $r ) );
check( 'nothing written to the shop', array() === $shop->writes );
$shop->reserving = false;
$g2 = fh_group( $store, 122, 1, 13, '3-5-5', 'Test Wrasse' );
$r  = fh_lose( $store, 122, $g2, fh_settings( false ) );
check_same( 'reserving switched off and the switch off: the old message, nothing read', '1 × Test Wrasse lost · group closed', $r['message'] ?? '' );

echo "4. Switch ON: a free fish on sale, shop in step — stock goes down, the person reads it, the product notes it\n";
list( $store, $shop ) = fh_world( 2 );
$g = fh_group( $store, 121, 4 );
$shop->counts = array( $g => array( 'qty' => 2, 'orders' => array( '34209' ), 'holds' => array() ) );
$on = fh_settings( true );
$r  = fh_lose( $store, 121, $g, $on );
check_same( 'the message', '1 × Blue Test Tang lost · shop stock 2 → 1', $r['message'] ?? json_encode( $r ) );
check( 'one decrease of 1 on the product, under the lock, the lock given back', array( array( 12, 1, 'decrease' ) ) === $shop->writes && 0 === $shop->locks, json_encode( $shop->writes ) );
check( 'a note on the product: from → to, why, when, who', 1 === count( $shop->notes ) && 12 === $shop->notes[0][0] && 'Stock −1 (2 → 1): 1 × Blue Test Tang lost in Tank 121 (12-08-26, Pat (staff))' === $shop->notes[0][1], json_encode( $shop->notes ) );
check( 'its page cache is cleared', array( 12 ) === $shop->purged );
$loss_ids = $r['event_ids'];

echo "5. Undo gives back exactly what the loss took, once; an Undo is never a loss (the phone's line keeps the stock part short)\n";
$r = fh_undo( $store, 121, $loss_ids, $on );
check_same( 'the phone\'s Undo', 'Undone · shop stock 1 → 2', $r['message'] ?? json_encode( $r ) );
check( 'one increase of 1 — the undo did not lower anything', array( array( 12, 1, 'decrease' ), array( 12, 1, 'increase' ) ) === $shop->writes, json_encode( $shop->writes ) );
check( 'noted', 'Stock +1 (1 → 2): Undo of 1 × Blue Test Tang lost in Tank 121 (12-08-26, Pat (staff))' === $shop->notes[1][1], json_encode( $shop->notes ) );
$r = fh_undo( $store, 121, $loss_ids, $on );
check( 'a second Undo gives nothing back', 2 === count( $shop->writes ) );

echo "6. History tab Undo a day later, after the stock was set by hand: clamped to what the tanks can cover\n";
list( $store, $shop ) = fh_world( 2 );
$g = fh_group( $store, 121, 4 );
$shop->counts = array( $g => array( 'qty' => 2, 'orders' => array( '34209' ), 'holds' => array() ) );
$r  = fh_lose( $store, 121, $g, $on );
check( 'lowered 2 → 1', 1 === $shop->stock[12] );
$shop->stock[12] = 2; // The owner set it by hand.
$event = $store->event( $r['event_ids'][0] );
$out   = Admin::stay_undo( $store, $store->stay( $g, $today, $on ), $event, array( 'actor_id' => 1, 'source' => 'manual', 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $on );
check_same( 'the History tab\'s words', 'Undone. The history keeps both the entry and its undo. Shop stock for Blue Test Tang left at 2: the shop already sells the 2 free fish; the other 2 are sold, held or on an invoice.', $out['message'] ?? json_encode( $out ) );
check( 'nothing raised', 1 === count( $shop->writes ) && 2 === $shop->stock[12] );
check( 'shown after the reload', true === ( $out['flash'] ?? null ) );

echo "7. A fish reserved for a paid order dies, another tank has a free one of the same size: stock goes down, the order is pointed there\n";
list( $store, $shop ) = fh_world( 1 );
$a = fh_group( $store, 123, 1 );
$b = fh_group( $store, 122, 1 );
$shop->counts = array( $a => array( 'qty' => 1, 'orders' => array( '34209' ), 'holds' => array() ) );
$r = fh_lose( $store, 123, $a, $on );
check_same( 'the message', '1 × Blue Test Tang lost · group closed · shop stock 1 → 0 · Order #34209 now needs 1 fish from Tank 122', $r['message'] ?? json_encode( $r ) );
check( 'lowered by 1', array( array( 12, 1, 'decrease' ) ) === $shop->writes );

echo "8. A reserved fish dies and no free fish is left: stock not changed, the order is short\n";
list( $store, $shop ) = fh_world( 0 );
$a = fh_group( $store, 123, 2 );
$shop->counts = array( $a => array( 'qty' => 2, 'orders' => array( '34209' ), 'holds' => array() ) );
$r = fh_lose( $store, 123, $a, $on );
check_same( 'the message', '1 × Blue Test Tang lost · Shop stock not changed: this fish was sold, and the order already took it off the shop · Order #34209 is now 1 fish short — open a Lost Fish case', $r['message'] ?? json_encode( $r ) );
check( 'nothing written', array() === $shop->writes );
// The copy's case B: shop 1 more than the tanks, both reserved, a free fish of the same size in the Spa.
list( $store, $shop ) = fh_world( 1 );
$a = fh_group( $store, 123, 2 );
$q = fh_group( $store, 521, 1 );
$shop->counts = array( $a => array( 'qty' => 2, 'orders' => array( '34209' ), 'holds' => array() ) );
$r = fh_lose( $store, 123, $a, $on );
check_same( 'the copy\'s case B (shop 1 ahead, both reserved, a free fish of that size only in the Spa): the order now needs that Spa fish, so the shop stops selling it', '1 × Blue Test Tang lost · shop stock 1 → 0 · Order #34209 is now 1 fish short — open a Lost Fish case', $r['message'] ?? '' );

echo "9. Held by hand, and on an unpaid invoice: not for sale, so the stock stays; the person is told whose\n";
list( $store, $shop ) = fh_world( 1 );
$a = fh_group( $store, 121, 1 );
$shop->counts = array( $a => array( 'qty' => 1, 'orders' => array(), 'holds' => array( array( 'id' => 3, 'who' => 'Mike S.', 'qty' => 1, 'at' => time() ) ) ) );
$shop->stock[12] = 0;
$r = fh_lose( $store, 121, $a, $on );
check_same( 'held by hand', '1 × Blue Test Tang lost · group closed · Shop stock not changed: this fish was held by hand, so it was not for sale · The hold by hand for Mike S. now has 1 fish too few', $r['message'] ?? json_encode( $r ) );
list( $store, $shop ) = fh_world( 0 );
$a = fh_group( $store, 121, 2 );
$shop->counts = array( $a => array( 'qty' => 0, 'orders' => array(), 'holds' => array(), 'on_invoice' => 2, 'on_invoices' => array( array( 'invoice_id' => 555, 'qty' => 2, 'who' => 'Otto S.' ) ) ) );
$r = fh_lose( $store, 121, $a, $on );
check_same( 'on an unpaid invoice', '1 × Blue Test Tang lost · Shop stock not changed: this fish is on an unpaid invoice, so it was not for sale · Otto S.\'s unpaid invoice #555 now has 1 fish too few — take it off the invoice and tell the customer', $r['message'] ?? json_encode( $r ) );

echo "10. The Spa: not for sale, unless the shop sells ahead\n";
list( $store, $shop ) = fh_world( 0 );
$q = fh_group( $store, 521, 3 );
$r = fh_lose( $store, 521, $q, $on );
check_same( 'not on sale', '1 × Blue Test Tang lost · Shop stock not changed: this fish was still in quarantine, and fish in quarantine are not for sale', $r['message'] ?? json_encode( $r ) );
list( $store, $shop ) = fh_world( 3 );
$q = fh_group( $store, 521, 3 );
$r = fh_lose( $store, 521, $q, $on );
check_same( 'sold ahead from the Spa (3 for sale, 3 in the Spa)', '1 × Blue Test Tang lost · shop stock 3 → 2 (sold ahead from the Spa)', $r['message'] ?? json_encode( $r ) );
list( $store, $shop ) = fh_world( 4 );
$c = fh_group( $store, 121, 2 );
$q = fh_group( $store, 521, 3 );
$r = fh_lose( $store, 121, $c, $on );
check_same( 'a Clean Room loss while selling 4 of 5 ahead: left at 4', '1 × Blue Test Tang lost · Shop stock not changed: the shop sells 4 and the tanks still have 4 — 1 free, 3 still in quarantine', $r['message'] ?? json_encode( $r ) );
check( 'nothing written', array() === $shop->writes );
list( $store, $shop ) = fh_world( 5 );
$c = fh_group( $store, 121, 2 );
$q = fh_group( $store, 521, 3 );
fh_lose( $store, 121, $c, $on );
check( 'selling all 5 ahead: 5 → 4', array( array( 12, 1, 'decrease' ) ) === $shop->writes );
list( $store, $shop ) = fh_world( 1 );
$c = fh_group( $store, 121, 3 );
$r = fh_lose( $store, 121, $c, $on );
check_same( 'the shop sells fewer than the tanks have', '1 × Blue Test Tang lost · Shop stock not changed: the shop sells 1 and the tanks still have 2 free', $r['message'] ?? json_encode( $r ) );

echo "11. Nothing can be read or nothing fits: change nothing and say so\n";
list( $store, $shop ) = fh_world( 2 );
$c = fh_group( $store, 121, 2 );
$shop->reserving = false;
$r = fh_lose( $store, 121, $c, $on );
check_same( 'reserving off', '1 × Blue Test Tang lost · Shop stock not changed: "Reserve sold fish in their tank" is switched off, so who holds these fish is not known — check the product\'s stock', $r['message'] ?? '' );
$shop->reserving = true;
$shop->failed    = true;
$r = fh_lose( $store, 121, $c, $on );
check_same( 'the holds could not be read', '1 × Blue Test Tang lost · group closed · Shop stock not changed: who holds these fish could not be read — check the product\'s stock', $r['message'] ?? '' );
check( 'neither wrote', array() === $shop->writes );
list( $store, $shop ) = fh_world( 2, null, 'trash' );
$c = fh_group( $store, 121, 2 );
$r = fh_lose( $store, 121, $c, $on );
check_same( 'in the Trash', '1 × Blue Test Tang lost · Shop stock not changed: Blue Test Tang is in the Trash', $r['message'] ?? '' );
list( $store, $shop ) = fh_world( 2, null, 'draft' );
$c = fh_group( $store, 121, 2 );
$r = fh_lose( $store, 121, $c, $on );
check_same( 'not published yet: lowered, and said', '1 × Blue Test Tang lost · shop stock 2 → 1 (not published yet)', $r['message'] ?? '' );
list( $store, $shop ) = fh_world( 2, array() );
$c = fh_group( $store, 121, 2 );
$r = fh_lose( $store, 121, $c, $on );
check_same( 'does not count stock', '1 × Blue Test Tang lost · Shop stock not changed: Blue Test Tang does not count stock (Manage stock is off)', $r['message'] ?? '' );
list( $store, $shop ) = fh_world( 2 );
$c = fh_group( $store, 121, 2, null );
$r = fh_lose( $store, 121, $c, $on );
check_same( 'no product linked', '1 × Blue Test Tang lost · Shop stock not changed: no shop product is linked to this fish — link it on the "Fish with no product yet" list', $r['message'] ?? '' );
list( $store, $shop ) = fh_world( 2 );
unset( $shop->products[12] );
$c = fh_group( $store, 121, 2 );
$r = fh_lose( $store, 121, $c, $on );
check( 'a linked product that is gone: no product', false !== strpos( $r['message'] ?? '', 'no shop product is linked' ) );
list( $store, $shop ) = fh_world( 0 );
$c = fh_group( $store, 121, 2 );
$r = fh_lose( $store, 121, $c, $on );
check_same( 'already 0', '1 × Blue Test Tang lost · Shop stock not changed: it is already 0', $r['message'] ?? '' );
list( $store, $shop ) = fh_world( -2 );
$c = fh_group( $store, 121, 2 );
$r = fh_lose( $store, 121, $c, $on );
check( 'below 0 (backorders): never lowered', array() === $shop->writes && false !== strpos( $r['message'] ?? '', 'it is already 0 or below' ) );
list( $store, $shop ) = fh_world( 2 );
$c = fh_group( $store, 121, 2 );
$shop->busy = true;
$r = fh_lose( $store, 121, $c, $on );
check_same( 'someone else changing the stock right then', '1 × Blue Test Tang lost · Shop stock not changed: someone else was changing this product\'s stock at the same moment — check the product', $r['message'] ?? '' );

echo "12. Sizes: the size's own stock when it counts one, else the product's; never a size counted twice\n";
$rows = array(
	array( 'target_id' => 12, 'size_slug' => '', 'label' => 'Blue Test Tang' ),
	array( 'target_id' => 1201, 'size_slug' => '3-5-5', 'label' => 'Blue Test Tang · 3.5-5"' ),
);
list( $store, $shop ) = fh_world( 2, $rows );
$shop->stock[1201] = 1;
$small = fh_group( $store, 121, 2, 12, '2-3-5' );
$large = fh_group( $store, 122, 1, 12, '3-5-5' );
$r = fh_lose( $store, 122, $large, $on );
check_same( 'the size that counts its own stock', '1 × Blue Test Tang lost · group closed · shop stock 1 → 0', $r['message'] ?? '' );
check( 'written on the size, noted on the product', array( array( 1201, 1, 'decrease' ) ) === $shop->writes && 12 === $shop->notes[0][0] );
$r = fh_lose( $store, 121, $small, $on );
check( 'the other size: the product\'s own count, which does not count the 3.5-5" tank twice', array( 12, 1, 'decrease' ) === $shop->writes[1] && false !== strpos( $r['message'] ?? '', 'shop stock 2 → 1' ), $r['message'] ?? '' );
list( $store, $shop ) = fh_world( 2, array( array( 'target_id' => 1201, 'size_slug' => '3-5-5', 'label' => 'Blue Test Tang · 3.5-5"' ) ) );
$c = fh_group( $store, 121, 2, 12, '2-3-5' );
$r = fh_lose( $store, 121, $c, $on );
check_same( 'a size the product has no stock count for', '1 × Blue Test Tang lost · Shop stock not changed: Blue Test Tang has no size "2-3.5"" that counts stock — change it by hand', $r['message'] ?? '' );
check( 'Loss_Stock::pick_row: own size first, else the product', 1201 === Loss_Stock::pick_row( $rows, '3-5-5' )['row']['target_id'] && 12 === Loss_Stock::pick_row( $rows, '2-3-5' )['row']['target_id'] && 'no_stock' === Loss_Stock::pick_row( array(), '' )['why'] );

echo "13. Two people at once, a checkout in between, a tank already overdrawn\n";
list( $store, $shop ) = fh_world( 3 );
$c     = fh_group( $store, 121, 2 );
$d     = fh_group( $store, 122, 1 );
$snapb = Loss_Stock::before( $store, $on, $store->stay( $d, $today, $on ), $today ); // The second phone read here, before either wrote.
$evb   = 0;
// The second phone's loss lands while the first holds the lock.
$shop->before_write = function () use ( $store, $d, &$evb ) {
	global $today;
	$evb = $store->append_only( $d, array( 'type' => 'loss', 'qty' => 1, 'actor_id' => 9, 'source' => 'qr', 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) );
	$store->replay( $d, $today, Settings::get() );
};
$r = fh_lose( $store, 121, $c, $on );
check( 'S 3 in step with 3 free, two lost at once: the first sees both inside the lock — 3 → 2', array( array( 12, 1, 'decrease' ) ) === $shop->writes && 2 === $shop->stock[12], json_encode( array( $shop->writes, $r ) ) );
$part = Loss_Stock::after_loss( $store, $on, $snapb, array( 'event_id' => $evb, 'overdrawn' => false ), 1, 9, $today );
check( 'the second, from its own early read: 2 → 1 — the right answer, not 3 → 2 twice or nothing', 1 === $shop->stock[12] && 2 === count( $shop->writes ), json_encode( array( $part, $shop->writes ) ) );
list( $store, $shop ) = fh_world( 1 );
$c = fh_group( $store, 121, 1 );
$shop->before_write = function () use ( $shop ) {
	$shop->stock[12] = 0; // A checkout took the last one.
};
$r = fh_lose( $store, 121, $c, $on );
check( 'a checkout between the read and the write: never below 0', array() === $shop->writes && 0 === $shop->stock[12] && false !== strpos( $r['message'] ?? '', 'it is already 0' ), $r['message'] ?? '' );
list( $store, $shop ) = fh_world( 2 );
$c = fh_group( $store, 121, 1 );
$store->append_only( $c, array( 'type' => 'loss', 'qty' => 1, 'actor_id' => 9, 'source' => 'qr', 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) ); // Another phone, not replayed yet.
$r = fh_lose( $store, 121, $c, $on );
check( 'an overdrawn loss changes nothing', array() === $shop->writes && false !== strpos( $r['message'] ?? '', 'recount it' ), $r['message'] ?? '' );

echo "14. A recount that finds fewer fish is a loss for the shop's stock (switch on); a recount up, a shipped fish, a move never touch it\n";
list( $store, $shop ) = fh_world( 2 );
$c = fh_group( $store, 121, 2 );
$r = Front_Desk::perform( 'count', fh_ctx( $store, 121, $on ), array( 'stay_id' => $c, 'count' => 1 ) );
check_same( 'recount 2 → 1, both were free and on sale: the phone says so', 'Count: 1 × Blue Test Tang · shop stock 2 → 1', $r['message'] ?? json_encode( $r ) );
check( 'one decrease of 1', array( array( 12, 1, 'decrease' ) ) === $shop->writes, json_encode( $shop->writes ) );
check_same( 'the product note says it was a recount', 'Stock −1 (2 → 1): 1 × Blue Test Tang fewer on a recount of Tank 121 (12-08-26, Pat (staff))', $shop->notes[0][1] ?? '' );
$u = fh_undo( $store, 121, $r['event_ids'], $on );
check_same( 'its Undo gives it back', 'Undone · shop stock 1 → 2', $u['message'] ?? json_encode( $u ) );
$r = Front_Desk::perform( 'count', fh_ctx( $store, 121, $on ), array( 'stay_id' => $c, 'count' => 5 ) );
check( 'a recount that finds more never raises the stock', 2 === count( $shop->writes ) && 2 === $shop->stock[12], json_encode( $shop->writes ) );
check_same( 'and its message is the plain count', 'Count: 5 × Blue Test Tang', $r['message'] ?? json_encode( $r ) );
list( $store, $shop ) = fh_world( 2 );
$c = fh_group( $store, 121, 2 );
$r = Front_Desk::perform( 'count', fh_ctx( $store, 121, fh_settings( false ) ), array( 'stay_id' => $c, 'count' => 1 ) );
check_same( 'switch off: the recount message as in 0.46.30', 'Count: 1 × Blue Test Tang', $r['message'] ?? json_encode( $r ) );
check( 'switch off: nothing written, nothing locked', array() === $shop->writes && 0 === $shop->lock_calls );
list( $store, $shop ) = fh_world( 2 );
$c = fh_group( $store, 121, 3 );
Front_Desk::perform( 'sold', fh_ctx( $store, 121, $on ), array( 'stay_id' => $c, 'qty' => 1 ) );
check( 'a shipped fish: nothing written', array() === $shop->writes );
list( $store, $shop ) = fh_world( 2 );
$c   = fh_group( $store, 121, 2 );
$out = Admin::stay_count( $store, $store->stay( $c, $today, $on ), 1, array( 'actor_id' => 1, 'source' => 'manual', 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $on );
check_same( 'the Fish groups tab\'s Count: the same rule, said after the reload', 'Count set. Shop stock for Blue Test Tang went from 2 to 1.', $out['message'] ?? json_encode( $out ) );
check( 'shown after the reload, one write', true === ( $out['flash'] ?? null ) && array( array( 12, 1, 'decrease' ) ) === $shop->writes );
list( $store, $shop ) = fh_world( 2 );
$c   = fh_group( $store, 121, 2 );
$out = Admin::stay_count( $store, $store->stay( $c, $today, fh_settings( false ) ), 1, array( 'actor_id' => 1, 'source' => 'manual', 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, fh_settings( false ) );
check( 'Fish groups Count, switch off: "Count set." as before, nothing written', 'Count set.' === ( $out['message'] ?? '' ) && false === $out['flash'] && array() === $shop->writes );

echo "15. The Fish groups tab's Lost: the same rule, and its message is shown after the reload\n";
list( $store, $shop ) = fh_world( 2 );
$g = fh_group( $store, 121, 2 );
$base = array( 'actor_id' => 1, 'source' => 'manual', 'event_at' => gmdate( 'Y-m-d H:i:s' ) );
$out  = Admin::stay_loss( $store, $store->stay( $g, $today, $on ), 1, 'disease', $base, $today, $on );
check_same( 'the words', 'Loss recorded. Shop stock for Blue Test Tang went from 2 to 1.', $out['message'] ?? json_encode( $out ) );
check( 'shown after the reload', true === $out['flash'] && array( array( 12, 1, 'decrease' ) ) === $shop->writes );
check( 'the product note names the person', false !== strpos( $shop->notes[0][1], 'Owner' ) );
list( $store, $shop ) = fh_world( 2 );
$g   = fh_group( $store, 121, 2 );
$off = fh_settings( false );
$out = Admin::stay_loss( $store, $store->stay( $g, $today, $off ), 1, '', $base, $today, $off );
check( 'switch off, a free fish: "Loss recorded." and no notice, as in 0.46.30', 'Loss recorded.' === $out['message'] && false === $out['flash'] && array() === $shop->writes );
$shop->counts = array( $g => array( 'qty' => 1, 'orders' => array( '34300' ), 'holds' => array() ) );
Admin::$lost_fish_url = 'https://example.test/lost-fish-new';
$out = Admin::stay_loss( $store, $store->stay( $g, $today, $off ), 1, '', $base, $today, $off );
check_same( 'switch off, the reserved one: the order named, shown, linked', 'Loss recorded. Order #34300 is now 1 fish short — open a Lost Fish case.', $out['message'] );
check( 'shown, with the link', true === $out['flash'] && 'https://example.test/lost-fish-new' === ( $out['link']['url'] ?? '' ) && 'Open a Lost Fish case' === ( $out['link']['text'] ?? '' ) );

echo "16. A fish dead on arrival at a fish order's check-in\n";
list( $store, $shop ) = fh_world( 5 );
$order_id = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-9', 'supplier' => 'Test Supplier', 'status' => 'ordered' ) ) );
$store->save_order_lines( $order_id, array( Orders::normalize_line( array( 'species' => 'Blue Test Tang', 'qty_ordered' => 5, 'qty_received' => 5, 'qty_doa' => 1, 'unit_price' => 1, 'worth' => 5 ) ) ) );
$res = Orders::check_in( $store, $store->order( $order_id ), $today, $on, array( 'actor_id' => 1, 'source' => 'order' ) );
check( 'listed 5 ahead from the supplier list, 1 dead on arrival: 5 → 4', array( array( 12, 1, 'decrease' ) ) === $shop->writes, json_encode( array( $res, $shop->writes ) ) );
check( 'said on the check-in result', false !== strpos( Orders::check_in_message( $res ), 'Blue Test Tang: Shop stock for Blue Test Tang went from 5 to 4 (sold ahead from the Spa)' ), Orders::check_in_message( $res ) );
list( $store, $shop ) = fh_world( 5 );
$order_id = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-9', 'supplier' => 'Test Supplier', 'status' => 'ordered' ) ) );
$store->save_order_lines( $order_id, array( Orders::normalize_line( array( 'species' => 'Blue Test Tang', 'qty_ordered' => 5, 'qty_received' => 5, 'qty_doa' => 1, 'unit_price' => 1, 'worth' => 5 ) ) ) );
$res = Orders::check_in( $store, $store->order( $order_id ), $today, fh_settings( false ), array( 'actor_id' => 1, 'source' => 'order' ) );
check( 'switch off: nothing written, the result as before', array() === $shop->writes && false === strpos( Orders::check_in_message( $res ), 'Shop stock' ) );
list( $store, $shop ) = fh_world( 5 );
$order_id = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-9', 'supplier' => 'Test Supplier', 'status' => 'ordered' ) ) );
$store->save_order_lines( $order_id, array( Orders::normalize_line( array( 'species' => 'Blue Test Tang', 'qty_ordered' => 5, 'qty_received' => 5, 'qty_doa' => 1, 'unit_price' => 1, 'worth' => 5 ) ) ) );
Orders::check_in( $store, $store->order( $order_id ), $today, $on, array( 'actor_id' => 1, 'source' => 'import' ) );
check( 'the workbook import (history) never changes stock', array() === $shop->writes );

echo "17. The rule itself (pure)\n";
$grp = static function ( $id, $where, $alive, $reserved = 0, $inv = 0, $tank = 121 ) {
	return array( 'id' => $id, 'tank' => $tank, 'where' => $where, 'alive' => $alive, 'reserved' => $reserved, 'orders' => $reserved ? array( '1' ) : array(), 'holds' => array(), 'on_invoice' => $inv, 'on_invoices' => array() );
};
check( 'cover: free fish less every promise beyond its own group, Spa apart', array( 'clean' => 1, 'quarantine' => 3 ) === Loss_Stock::cover( array( $grp( 1, 'clean', 0, 1 ), $grp( 2, 'clean', 2 ), $grp( 3, 'spa', 3 ) ) ) );
check( 'give back: never more than taken, never more than the tanks cover', 1 === Loss_Stock::give_back( 1, 3, 2 ) && 0 === Loss_Stock::give_back( 1, 2, 2 ) && 1 === Loss_Stock::give_back( 2, 3, 2 ) && 0 === Loss_Stock::give_back( 0, 9, 0 ) );
$snap = array( 'on' => true, 'why' => '', 'row_why' => '', 'stay_id' => 1, 'where' => 'clean', 'row' => array( 'target_id' => 12, 'product_id' => 12, 'label' => 'X', 'stock' => 3 ), 'product' => array( 'name' => 'X', 'status' => 'publish' ), 'groups' => array( $grp( 1, 'clean', 3 ) ) );
check( 'three free lost of three, stock 3: lowered by 3 to 0', 3 === Loss_Stock::decide( $snap, 3 )['lower'] );
check( 'never more than the stock', 3 === Loss_Stock::decide( array_merge( $snap, array( 'groups' => array( $grp( 1, 'clean', 5 ) ) ) ), 5 )['lower'] );

echo "18. The stock box counts the same way while the switch is on (and as before while it is off)\n";
$stock  = array( array( 'product_id' => 12, 'size_slug' => '', 'label' => 'X', 'stock' => 1 ) );
$stays  = array(
	array( 'id' => 1, 'product_id' => 12, 'size_slug' => '2-3-5', 'qty_live' => 0 + 1, 'status' => 'cleared', 'sale_ready' => true, 'area' => 'clean' ),
	array( 'id' => 2, 'product_id' => 12, 'size_slug' => '2-3-5', 'qty_live' => 1, 'status' => 'cleared', 'sale_ready' => true, 'area' => 'clean' ),
);
$counts = array( 1 => array( 'qty' => 2, 'on_invoice' => 0 ) ); // An order wants 2 from tank 1, 1 is left there.
check( 'off: as in 0.46.30 (the shop is in step by the old count)', array() === Reserve::stock_warnings( $stock, $stays, $counts ) );
$w = Reserve::stock_warnings( $stock, $stays, $counts, true );
check( 'on: the order\'s missing fish comes off the free one — "the shop has 1 more for sale than the tanks can cover"', 1 === count( $w ) && 'over' === $w[0]['kind'] && 0 === $w[0]['free'], json_encode( $w ) );
$two = array( $stock[0], array( 'product_id' => 12, 'size_slug' => '2-3-5', 'label' => 'X · 2-3.5"', 'stock' => 2 ) );
$w   = Reserve::stock_warnings( $two, $stays, array(), true );
check( 'on: a size with its own count is not counted again on the product', 1 === count( $w ) && '' === $w[0]['size_slug'] && 0 === $w[0]['free'], json_encode( $w ) );

echo "19. Cancelled-invoice words: a fish may also have died (switch on only)\n";
check( 'off: nothing added', '' === Loss_Stock::died_hint( fh_settings( false ) ) );
check_same( 'on', ' If a fish died, the product\'s stock changes say so.', Loss_Stock::died_hint( $on ) );

echo "20. A Clean Room loss in step lowers the stock even when the Spa has fish of that size (the Spa counts only when selling ahead)\n";
list( $store, $shop ) = fh_world( 2 );
$c = fh_group( $store, 121, 2 );
$q = fh_group( $store, 521, 3 );
$r = fh_lose( $store, 121, $c, $on );
check_same( 'shop 2 in step with 2 free in the Clean Room, 3 in the Spa: 2 → 1', '1 × Blue Test Tang lost · shop stock 2 → 1', $r['message'] ?? json_encode( $r ) );

echo "21. A Spa fish sold ahead, nothing given: the words say how many are still in quarantine (as the Board does)\n";
list( $store, $shop ) = fh_world( 2 );
$q = fh_group( $store, 521, 3 );
$r = fh_lose( $store, 521, $q, $on );
check_same( 'shop 2, 3 in the Spa, 1 lost', '1 × Blue Test Tang lost · Shop stock not changed: the shop sells 2 and the tanks still have 2 — 0 free, 2 still in quarantine', $r['message'] ?? json_encode( $r ) );

echo "22. A product counting stock on the product AND on one size: the product's count leaves that size out\n";
$rows2 = array(
	array( 'target_id' => 12, 'size_slug' => '', 'label' => 'Blue Test Tang' ),
	array( 'target_id' => 1201, 'size_slug' => '3-5-5', 'label' => 'Blue Test Tang · 3.5-5"' ),
);
list( $store, $shop ) = fh_world( 2, $rows2 );
$shop->stock[1201] = 5;
$small = fh_group( $store, 121, 2, 12, '2-3-5' );
$large = fh_group( $store, 122, 5, 12, '3-5-5' );
$r = fh_lose( $store, 121, $small, $on );
check_same( 'a small one lost while 5 large stand in Tank 122: the product\'s count 2 → 1', '1 × Blue Test Tang lost · shop stock 2 → 1', $r['message'] ?? json_encode( $r ) );
check( 'written on the product, the size untouched', array( array( 12, 1, 'decrease' ) ) === $shop->writes && 5 === $shop->stock[1201] );

echo "23. Undo: once, never for an undo entry, retried when the stock was busy, never into the Trash\n";
list( $store, $shop ) = fh_world( 2 );
$g = fh_group( $store, 121, 4 );
$shop->counts = array( $g => array( 'qty' => 2, 'orders' => array( '34209' ), 'holds' => array() ) );
$r  = fh_lose( $store, 121, $g, $on );
$ev = $store->event( $r['event_ids'][0] );
check_same( 'an undo entry (a loss of −1) gives nothing back', '', Loss_Stock::after_undo( $store, $on, array_merge( $ev, array( 'qty' => -1 ) ), $today, 8, true ) );
$store->undo_event( $store->stay( $g, $today, $on ), $ev, array( 'actor_id' => 8, 'source' => 'qr', 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $on ); // The Undo entry itself, as the phone writes it first.
$shop->busy = true;
$busy = Loss_Stock::after_undo( $store, $on, $ev, $today, 8, true );
check( 'the stock busy at that moment: said, nothing written', false !== strpos( $busy, 'someone else was changing' ) && 1 === count( $shop->writes ), $busy );
$shop->busy = false;
check_same( 'tried again: given back then', 'shop stock 1 → 2', Loss_Stock::after_undo( $store, $on, $ev, $today, 8, true ) );
check_same( 'a second time: nothing', '', Loss_Stock::after_undo( $store, $on, $ev, $today, 8, true ) );
check( 'one decrease, one increase', array( array( 12, 1, 'decrease' ), array( 12, 1, 'increase' ) ) === $shop->writes, json_encode( $shop->writes ) );
check( 'what each loss took is written under its own lock', in_array( 0, $shop->lock_targets, true ) && 0 === $shop->locks );
list( $store, $shop ) = fh_world( 2 );
$g = fh_group( $store, 121, 4 );
$shop->counts = array( $g => array( 'qty' => 2, 'orders' => array( '34209' ), 'holds' => array() ) );
$r = fh_lose( $store, 121, $g, $on );
$shop->products[12]['status'] = 'trash';
$u = fh_undo( $store, 121, $r['event_ids'], $on );
check_same( 'the product went to the Trash since: nothing raised, said', 'Undone · Shop stock not changed: Blue Test Tang is in the Trash', $u['message'] ?? json_encode( $u ) );
check( 'no increase', 1 === count( $shop->writes ) );
list( $store, $shop ) = fh_world( 1 );
$g = fh_group( $store, 121, 1 );
$r = fh_lose( $store, 121, $g, $on ); // 1 → 0.
$shop->counts = array( $g => array( 'qty' => 1, 'orders' => array( '34209' ), 'holds' => array() ) ); // An order took that fish since.
$u = fh_undo( $store, 121, $r['event_ids'], $on );
check_same( 'nothing free and one fish left that is sold: plain words, no "all 0 free fish"', 'Undone · shop stock left at 0: no fish is free — the 1 left is sold, held or on an invoice', $u['message'] ?? json_encode( $u ) );

echo "24. A group with no size, a product that counts stock only by size: plain words\n";
check_same( 'no size', 'Shop stock not changed: Blue Test Tang counts stock only by size, and this fish has no size — change it by hand', Loss_Stock::why_words( array( 'why' => 'no_size', 'stock' => 0, 'cap' => 0 ), array( 'product' => array( 'name' => 'Blue Test Tang' ), 'size_label' => '' ) ) );

fh_finish();
