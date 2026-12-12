<?php
/**
 * Invoice holds — what the review of the invoice-holds / plain-words work
 * found, each kept from coming back:
 *
 *   1. fish promised more than once (one fish on two customers' invoices,
 *      an invoice for more fish than its group has left after a split, an
 *      invoiced fish logged as lost) are never hidden: every invoice keeps
 *      its own tag with its own count, and a plain warning says what is
 *      wrong and what to do — on the Board's line, the Fish groups tab,
 *      the product box and the phone; the box never tells anybody to raise
 *      the stock over a fish that another customer's invoice holds;
 *   2. the words never say trashed / withdrawn fish are "for sale again"
 *      (the shop's stock is never changed by this);
 *   3. the small ON INVOICE badge's tooltip is true for the group it is on,
 *      and never stands beside a full ON INVOICE badge;
 *   4. the product box counts its groups by the badge they show, as the
 *      Board does (never "in QT" for a group in a Clean Room tank);
 *   5. a group still standing in a Spa tank reads IN QT whether its fish
 *      are free, reserved or on an invoice;
 *   6. the guards no test caught: the holds read for one set of groups are
 *      never handed to another, rows with no fish are dropped, the
 *      "needs identifying" hint only when the tanks have more, and the
 *      holds are read from the Invoices section itself.
 *
 * The Invoices section's store is stood in for below (only what the
 * Clean Room asks of it): its stay_holds() answers from a list. Invented
 * fish and customers. No WordPress, no WooCommerce, no database.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/invoice-review-test.php
 */

namespace FisHotel\Misc\Sections\Invoices {
	/**
	 * A stand-in for the Invoices section's store: one row per tank group
	 * and published, unpaid invoice (Invoices\Store::stay_holds()).
	 */
	class Store {
		public static $rows  = array();
		public static $asked = array();
		public static function ready() {
			return true;
		}
		public function stay_holds( array $stay_ids ) {
			self::$asked[] = array_map( 'intval', $stay_ids );
			$out           = array();
			foreach ( self::$rows as $row ) {
				if ( in_array( (int) $row['stay_id'], array_map( 'intval', $stay_ids ), true ) ) {
					$out[] = $row;
				}
			}
			return $out;
		}
		public function stay_reservations( array $stay_ids, $exclude = 0 ) {
			return array();
		}
	}
}

namespace {
	require_once __DIR__ . '/wp-stubs.php';
	require_once __DIR__ . '/fake-shop-orders.php';

	use FisHotel\Misc\Sections\Clean_Room\Admin;
	use FisHotel\Misc\Sections\Clean_Room\Board_Lines;
	use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
	use FisHotel\Misc\Sections\Clean_Room\Replay;
	use FisHotel\Misc\Sections\Clean_Room\Reserve;
	use FisHotel\Misc\Sections\Clean_Room\Reserve_Shop;
	use FisHotel\Misc\Sections\Clean_Room\Settings;
	use FisHotel\Misc\Sections\Clean_Room\Ship_Lines;
	use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;
	use FisHotel\Misc\Sections\Invoices\Store as Invoice_Store;

	if ( ! function_exists( 'esc_html_e' ) ) {
		function esc_html_e( $text, $domain = null ) {
			echo esc_html( $text );
		}
	}
	if ( ! function_exists( 'esc_attr_e' ) ) {
		function esc_attr_e( $text, $domain = null ) {
			echo esc_attr( $text );
		}
	}
	if ( ! function_exists( 'wp_nonce_field' ) ) {
		function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
		}
	}

	$now = 1800000000;

	/** A finished-QT group in a Clean Room tank, as the Board hydrates it. */
	function ir_stay( array $more = array() ) {
		return array_merge(
			array(
				'id'              => 1,
				'species'         => 'Invented Lionfish',
				'product_id'      => 7,
				'qty_arrived'     => 1,
				'day'             => 32,
				'checkin_date'    => '2026-11-01',
				'cleared_date'    => '2026-11-16',
				'status'          => 'cleared',
				'state_label'     => 'cleared',
				'sale_ready'      => true,
				'qty_live'        => 1,
				'area'            => 'clean',
				'reserved'        => 0,
				'reserved_orders' => array(),
				'reserved_holds'  => array(),
			),
			$more
		);
	}

	/** One published, unpaid invoice holding fish of a group. */
	function ir_inv( $stay, $invoice, $qty, $who, $date = '2026-12-01' ) {
		return array(
			'stay_id'    => (int) $stay,
			'invoice_id' => (int) $invoice,
			'qty'        => (int) $qty,
			'who'        => (string) $who,
			'date'       => (string) $date,
			'url'        => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-invoices&view=invoice&id=' . (int) $invoice,
		);
	}

	/** A group given its holds the way every screen does (with_invoice_holds() → with_counts()). */
	function ir_held( array $stay, array $rows ) {
		$base = array();
		if ( ! empty( $stay['reserved'] ) ) {
			$base[ (int) $stay['id'] ] = array(
				'qty'    => (int) $stay['reserved'],
				'orders' => (array) ( $stay['reserved_orders'] ?? array() ),
				'holds'  => array(),
			);
		}
		return Reserve::with_counts( array( $stay ), Reserve::with_invoice_holds( $base, $rows ) )[0];
	}

	function ir_over( array $stays ) {
		return method_exists( Reserve::class, 'over_text' ) ? Reserve::over_text( $stays ) : '';
	}

	/* ------------------------------------------------------------------ */
	echo "1. Fish promised more than once are never hidden\n";

	// One fish, on Maria's invoice and on Otto's.
	$lion = ir_held( ir_stay( array( 'id' => 51 ) ), array( ir_inv( 51, 801, 1, 'Maria Testwell' ), ir_inv( 51, 802, 1, 'Otto Samplefin', '2026-12-02' ) ) );
	check_same( 'one fish on two invoices: both customers keep their own tag', array( "1 held for Maria Testwell's invoice (12/1/26), not paid yet", "1 held for Otto Samplefin's invoice (12/2/26), not paid yet" ), array_column( Reserve::invoice_texts( $lion ), 'text' ) );
	check_same( '… the badge and the counts still count the one fish alive once (ON INVOICE, 1 held)', array( 'invoiced', 1, 0 ), array( Reserve::state( $lion )['key'], Reserve::state( $lion )['invoiced'], Reserve::state( $lion )['free'] ) );
	check_same( '… 1 fish too many', 1, method_exists( Reserve::class, 'over_promised' ) ? Reserve::over_promised( $lion ) : -1 );
	check_same( '… and a warning in plain words, with what to do', 'More fish on invoices than are here: unpaid invoices hold 2 of these fish, and only 1 here is not sold. If a fish moved to another tank, change its invoice line to that tank\'s group. If it died or was sold, take it off one invoice and tell that customer.', ir_over( array( $lion ) ) );
	check( '… the tags as HTML: both invoices linked', 2 === preg_match_all( '/<a class="fh-cr-oninvoice" href="[^"]*id=80[12]">1 held for /', Admin::invoice_html( $lion ) ) );

	// A 2-fish invoice on a group of 3; 2 of them split off into another tank: 1 left in the group.
	$puffer_a = ir_held( ir_stay( array( 'id' => 61, 'species' => 'Invented Puffer' ) ), array( ir_inv( 61, 811, 2, 'Maria Testwell' ) ) );
	$puffer_b = ir_held( ir_stay( array( 'id' => 62, 'species' => 'Invented Puffer', 'qty_live' => 2, 'qty_arrived' => 2 ) ), array() );
	check_same( 'a split after the invoice: the tag keeps its 2 (not "1 held")', array( "2 held for Maria Testwell's invoice (12/1/26), not paid yet" ), array_column( Reserve::invoice_texts( $puffer_a ), 'text' ) );
	check_same( '… and the group warns: 2 on the invoice, 1 here', 'More fish on invoices than are here: unpaid invoices hold 2 of these fish, and only 1 here is not sold. If a fish moved to another tank, change its invoice line to that tank\'s group. If it died or was sold, take it off one invoice and tell that customer.', ir_over( array( $puffer_a ) ) );
	check_same( '… the group the fish moved to has nothing to warn about', '', ir_over( array( $puffer_b ) ) );
	$row     = array(
		'product_id' => 7,
		'size_slug'  => '',
		'label'      => 'Invented Puffer',
		'stock'      => 1,
	);
	$p_stays = array( ir_stay( array( 'id' => 61 ) ), ir_stay( array( 'id' => 62, 'qty_live' => 2 ) ) );
	$p_count = Reserve::with_invoice_holds( array(), array( ir_inv( 61, 811, 2, 'Maria Testwell' ) ) );
	check_same( '… shop stock 1 (3 fish, 2 invoiced): no stock warning — never "raise the stock" over the invoiced fish that moved', array(), Reserve::stock_warnings( array( $row ), $p_stays, $p_count ) );
	$w = Reserve::stock_warnings( array( array_merge( $row, array( 'stock' => 2 ) ) ), $p_stays, $p_count );
	check_same( '… shop stock 2 (one too many): it warns that the shop has 1 more', 'The shop has 1 more for sale than the tanks can cover (shop stock 2; fish in the tanks that are neither reserved nor on an invoice: 1). Lower the stock on the product to match, or check that every fish of this kind is logged in its tank under this product.', $w[0]['text'] ?? '' );

	// The invoiced fish was logged as lost: its group is closed, the invoice still open.
	$card_c = ir_held( ir_stay( array( 'id' => 71, 'species' => 'Invented Cardinal', 'status' => 'closed', 'sale_ready' => false, 'qty_live' => 0 ) ), array( ir_inv( 71, 821, 1, 'Otto Samplefin' ) ) );
	check_same( 'an invoiced fish lost: the closed group still warns, with what to do', 'More fish on invoices than are here: unpaid invoices hold 1 of these fish, and none is left here to fill them. If a fish moved to another tank, change its invoice line to that tank\'s group. If it died or was sold, take it off one invoice and tell that customer.', ir_over( array( $card_c ) ) );
	check_same( '… and its tag still names the customer', array( "1 held for Otto Samplefin's invoice (12/1/26), not paid yet" ), array_column( Reserve::invoice_texts( $card_c ), 'text' ) );
	check_same( '… while the badge stays CLOSED, holding nothing', array( 'closed', 0 ), array( Reserve::state( $card_c )['key'], Reserve::state( $card_c )['invoiced'] ) );

	// A fish already sold to a paid order, and on an invoice too.
	$both = ir_held( ir_stay( array( 'id' => 72, 'qty_live' => 2, 'qty_arrived' => 2, 'reserved' => 2, 'reserved_orders' => array( '34301' ) ) ), array( ir_inv( 72, 822, 1, 'Maria Testwell' ) ) );
	check_same( 'a fish on an invoice that a paid order already holds: 1 too many, said', array( 1, true ), array( method_exists( Reserve::class, 'over_promised' ) ? Reserve::over_promised( $both ) : -1, 0 === strpos( ir_over( array( $both ) ), 'More fish on invoices than are here: unpaid invoices hold 1 of these fish, and none is left here to fill them.' ) ) );

	// Nothing to say where the invoices fit.
	$fit = ir_held( ir_stay( array( 'id' => 73, 'qty_live' => 3, 'qty_arrived' => 3 ) ), array( ir_inv( 73, 823, 2, 'Maria Testwell' ), ir_inv( 73, 824, 1, 'Otto Samplefin' ) ) );
	check_same( 'two invoices that fit the group: no warning', array( 0, '' ), array( method_exists( Reserve::class, 'over_promised' ) ? Reserve::over_promised( $fit ) : -1, ir_over( array( $fit ) ) ) );

	// Where a person sees it.
	$line  = array(
		'stays'   => array( $lion ),
		'species' => 'Invented Lionfish',
	);
	$short = method_exists( Admin::class, 'over_html' ) ? Admin::over_html( array( $lion ), true ) : '';
	check( 'the Board line: a short warning tag, the whole sentence as its tooltip', 1 === preg_match( '/^<span class="fh-cr-warn fh-cr-overpromised" title="More fish on invoices than are here: unpaid invoices hold 2 of these fish[^"]*">1 more on invoices than here<\/span>$/', $short ), $short );
	$long = method_exists( Admin::class, 'over_html' ) ? Admin::over_html( array( $lion ) ) : '';
	check( 'the Fish groups tab and the product box: the whole sentence', false !== strpos( $long, 'fh-cr-overpromised' ) && false !== strpos( $long, '>More fish on invoices than are here: unpaid invoices hold 2 of these fish' ) );
	check_same( 'nothing for a group whose invoices fit', '', method_exists( Admin::class, 'over_html' ) ? Admin::over_html( array( $fit ) ) : 'missing' );
	$o = Front_Desk::occupant( $lion );
	check_same( 'the phone: each invoice its own tag, and the warning', array( array( "1 held for Maria Testwell's invoice (12/1/26), not paid yet", "1 held for Otto Samplefin's invoice (12/2/26), not paid yet" ), ir_over( array( $lion ) ) ), array( $o['invoiceTexts'] ?? null, $o['overText'] ?? null ) );
	$js = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/js/front-desk.js' );
	check( 'the phone\'s script draws each invoice as its own tag and the warning (never one pill joined with " · ")', 2 <= preg_match_all( '/\(o\.invoiceTexts \|\| \[\]\)\.map\(/', $js ) && 2 <= preg_match_all( '/o\.overText \? el\(\'span\', \{ class: \'fh-fd-warn\'/', $js ) );

	/* ------------------------------------------------------------------ */
	echo "2. Plain words that are true\n";

	$help = Reserve::state_words( 'invoiced' )['help'];
	check( 'ON INVOICE (UNPAID) never says trashed fish are "for sale again", nor "withdrawn"', false === stripos( $help, 'for sale again' ) && false === stripos( $help, 'withdrawn' ) );
	check_same( '… it says what happens when the invoice is cancelled: you are asked, and the shop\'s stock changes only on a yes', 'Every fish is on an invoice the customer has not paid yet. Once it is paid they show as RESERVED. If the invoice is cancelled (moved to the Trash) you are asked whether its fish go back for sale: the shop\'s stock changes only when you say yes.', $help );
	$board_view = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board.php' );
	check( 'the Board\'s counter tooltip neither', false === stripos( $board_view, 'for sale again' ) && false === stripos( $board_view, 'withdrawn' ) );
	check( 'the legend no longer says "checked in"', false === stripos( $board_view, 'checked in)' ) );
	// The counters' words live in Admin::summary_counts() (the one list the Board tab and the Shop App draw).
	$fh_rm       = new ReflectionMethod( Admin::class, 'summary_counts' );
	$fh_counters = implode( '', array_slice( file( $fh_rm->getFileName() ), $fh_rm->getStartLine() - 1, $fh_rm->getEndLine() - $fh_rm->getStartLine() + 1 ) );
	check( 'the counters say "1 group", "2 groups" (never "1 groups")', false === strpos( $board_view . $fh_counters, "esc_html_e( 'groups in QT'" ) && false === strpos( $board_view . $fh_counters, "esc_html_e( 'groups reserved'" ) && false === strpos( $board_view . $fh_counters, "esc_html_e( 'groups on invoice (unpaid)'" ) && false === strpos( $fh_counters, "__( 'groups" ) && 5 <= preg_match_all( "/_n\( 'group [^']*', 'groups /", $fh_counters ) );
	check_same( 'where a group came from, in words: added by hand, imported, on the phone, by voice, from a fish order, already here', array( 'added by hand', 'imported from the workbook', 'added on the phone', 'added by voice', 'from a fish order', 'already here' ), array( Admin::source_label( 'manual' ), Admin::source_label( 'import' ), Admin::source_label( 'qr' ), Admin::source_label( 'voice' ), Admin::source_label( 'order' ), Admin::source_label( 'existing' ) ) );
	$req = '';
	foreach ( array( 'requests/class-follow.php', 'requests/class-settings.php', 'requests/views/admin-settings.php' ) as $f ) {
		$req .= (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/' . $f );
	}
	check( 'the Requests section speaks of "ready to ship", never "goes on sale", "sale date", "not on sale" or "Checked in"', false === stripos( $req, 'goes on sale' ) && false === stripos( $req, 'The sale date of its tank group' ) && false === stripos( $req, 'not on sale' ) && false === strpos( $req, 'Checked in from fish order' ) );
	$stats = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/stats.php' ) . (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/import.php' );
	check( 'Stats and Import say "fish orders", not "batches"', ! preg_match( '/__\(\s*\'[^\']*\bbatches\b/i', $stats ) && ! preg_match( '/_e\(\s*\'[^\']*\b[Bb]atches\b/', $stats ) );

	// The small badge says what is true for its group.
	$cw   = ir_held( ir_stay( array( 'id' => 81, 'qty_live' => 2, 'qty_arrived' => 2 ) ), array( ir_inv( 81, 831, 1, 'Maria Testwell' ) ) );
	$pipe = ir_held( ir_stay( array( 'id' => 82, 'species' => 'Invented Pipefish', 'status' => 'in_qt', 'sale_ready' => false, 'area' => 'spa', 'cleared_date' => null ) ), array( ir_inv( 82, 832, 1, 'Otto Samplefin' ) ) );
	check( 'the small badge on a group with 1 of 2 on an invoice: "1 of these 2 fish is on an invoice…"', false !== strpos( Admin::second_badge_html( $cw ), 'title="1 of these 2 fish is on an invoice the customer has not paid yet. The tag beside it says whose."' ), Admin::second_badge_html( $cw ) );
	check( 'the small badge beside IN QT with every fish on an invoice: "Every fish of this group…", never "some (not all)"', false !== strpos( Admin::second_badge_html( $pipe ), 'title="Every fish of this group is on an invoice the customer has not paid yet. The tag beside it says whose."' ) && false === stripos( Admin::badge_html( $pipe ), 'not all' ), Admin::second_badge_html( $pipe ) );
	check_same( 'never a small badge beside a full ON INVOICE (UNPAID) badge', '', Admin::second_badge_html( $lion ) );
	check( '… nor in the badge HTML of such a group', false === strpos( Admin::badge_html( $lion ), 'fh-cr-badge--second' ) );

	/* ------------------------------------------------------------------ */
	echo "3. The badge follows where the fish stand, the counts follow the badge\n";

	// In a Spa tank, its ready date passed, on an invoice: IN QT (with the warning and the small badge), counted in QT.
	$squirrel = ir_held( ir_stay( array( 'id' => 91, 'species' => 'Invented Squirrelfish', 'status' => 'in_qt', 'area' => 'spa', 'ready_in_spa' => true, 'cleared_date' => null ) ), array( ir_inv( 91, 841, 1, 'Maria Testwell' ) ) );
	check_same( 'Spa tank, ready date passed, on an invoice: the badge reads IN QT (as a free one does)', 'in_qt', Reserve::state( $squirrel )['shown'] );
	check( '… with the small ON INVOICE badge beside it', false !== strpos( Admin::badge_html( $squirrel ), 'fh-cr-badge--second' ) );
	$res_spa = ir_held( ir_stay( array( 'id' => 92, 'status' => 'in_qt', 'area' => 'spa', 'ready_in_spa' => true, 'cleared_date' => null, 'reserved' => 1, 'reserved_orders' => array( '34302' ) ) ), array() );
	check_same( 'Spa tank, ready date passed, every fish reserved: IN QT too, its tag says it is sold', array( 'in_qt', 'all 1 reserved (#34302)' ), array( Reserve::state( $res_spa )['shown'], Reserve::stage_text( $res_spa, $now ) ) );
	$totals = Admin::totals( array( array( 'status' => 'active', 'occupants' => array( $squirrel, $pipe, $res_spa ) ) ) );
	check_same( 'the counters: all three in QT, none "on invoice" or "reserved"', array( 3, 0, 0 ), array( $totals['in_qt'], $totals['on_invoice'], $totals['reserved'] ) );

	// The product box counts groups as the Board shows them.
	$grouper = ir_stay( array( 'id' => 93, 'species' => 'Invented Grouper', 'status' => 'in_qt', 'cleared_date' => null ) ); // Clean Room tank, no finished-QT day, ready.
	$goby    = ir_stay( array( 'id' => 94, 'species' => 'Invented Goby' ) ); // READY in a Clean Room tank.
	$waiting = ir_stay( array( 'id' => 95, 'species' => 'Invented Goby', 'sale_ready' => false ) ); // FINISHED QT, not ready yet.
	$here    = ir_stay( array( 'id' => 96, 'species' => 'Invented Goby', 'status' => 'in_qt', 'sale_ready' => false, 'cleared_date' => null ) ); // Clean Room tank, status still "in QT": FINISHED QT, day not recorded.
	$box     = Admin::product_box_counts( array( $grouper, $goby, $waiting, $here ) );
	check_same( 'the product box counts its groups by their badge: 0 in QT (none stands in a Spa tank), 2 finished QT, 2 ready', array( 0, 2, 2 ), array( $box['groups']['in_qt'] ?? -1, $box['groups']['cleared'] ?? -1, $box['groups']['ready'] ?? -1 ) );
	$mb = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/meta-box.php' );
	check( '… and the box prints those counts (not the stored status)', false === strpos( $mb, "count( \$facts['in_qt'] )" ) && false === strpos( $mb, "count( \$facts['cleared'] )" ) && false !== strpos( $mb, "\$fh_box['groups']['in_qt']" ) );

	/* ------------------------------------------------------------------ */
	echo "4. Guards no test caught before\n";

	// Holds read from the Invoices section itself (no filter here): its stay_holds() answers.
	Invoice_Store::$rows = array( ir_inv( 101, 851, 1, 'Maria Testwell' ), ir_inv( 102, 852, 1, 'Otto Samplefin' ) );
	Reserve_Shop::reset();
	$got = Reserve_Shop::invoice_holds( array( 101 ) );
	check_same( 'the holds come from the Invoices section\'s own lookup', array( 851 ), array_column( $got, 'invoice_id' ) );
	$got = Reserve_Shop::invoice_holds( array( 102 ) );
	check_same( 'another set of groups in the same request gets its own holds (never the first set\'s)', array( 852 ), array_column( $got, 'invoice_id' ) );
	$asked = count( Invoice_Store::$asked );
	Reserve_Shop::invoice_holds( array( 102 ) );
	check_same( '… the same set again is read once per request', $asked, count( Invoice_Store::$asked ) );

	// Rows with no fish, no group, or less than none are dropped.
	$c = Reserve::with_invoice_holds(
		array(),
		array(
			ir_inv( 111, 861, 0, 'Maria Testwell' ),
			ir_inv( 112, 862, -1, 'Otto Samplefin' ),
			ir_inv( 0, 863, 1, 'Otto Samplefin' ),
		)
	);
	check_same( 'rows of 0 fish, of less than none, or of no group hold nothing (no count is made for them)', array(), $c );

	// The "needs identifying" hint only when the tanks have more.
	$t = Reserve::stock_text( 5, 3, 0, 1 );
	check( 'the shop has more: no "needs identifying" hint (it cannot explain a shop that has more)', '' !== $t && false === stripos( $t, 'identif' ), $t );

	// The legend shows every badge, ON INVOICE (UNPAID) included.
	check( 'the Board\'s legend lists ON INVOICE (UNPAID)', 1 === preg_match( "/array\( 'in_qt', 'cleared', 'ready', 'reserved', 'invoiced', 'closed' \) as \\\$fh_key/", $board_view ) );

	/* ------------------------------------------------------------------ */
	echo "5. As the screens render: the Board line and the product box warn\n";

	class FST_Shipment {
		public static function get_by_order( $order_id ) {
			return array();
		}
	}
	add_filter( 'fishotel_cleanroom_batch_present', '__return_true' );
	$GLOBALS['fh_now'] = '2026-12-02 09:00:00';
	$today             = (string) current_time( 'Y-m-d' );
	$settings          = Settings::get();
	$store             = new Fake_Store();
	$tank              = $store->tank_by_number( 121 );
	$date              = Replay::add_days( $today, -40 );
	$lion_id           = $store->create_stay( array( 'species' => 'Invented Lionfish', 'checkin_date' => $date, 'tank_id' => (int) $tank['id'], 'product_id' => 961, 'size_slug' => 'small', 'size_label' => 'Small' ) );
	$store->record_event( $lion_id, array( 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => (int) $tank['id'], 'event_at' => Front_Desk::event_at_for_date( $date, $today ) ), $today, $settings );
	$store->record_event( $lion_id, array( 'type' => 'clear', 'note' => Replay::NOTE_CLEARED . Replay::add_days( $today, -20 ), 'event_at' => Front_Desk::event_at_for_date( Replay::add_days( $today, -20 ), $today ) ), $today, $settings );
	$store->record_event( $lion_id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . Replay::add_days( $today, -15 ), 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
	new Fh_Shop_Product( 961, 'Invented Lionfish', array( 'quarantined-fish' ) );
	Invoice_Store::$rows = array( ir_inv( $lion_id, 871, 1, 'Maria Testwell' ), ir_inv( $lion_id, 872, 1, 'Otto Samplefin', '2026-12-02' ) );
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
	$room  = $store->room( $today, $settings, Settings::protocols() );
	$lines = '';
	foreach ( $room['tanks'] as $fh_tank ) {
		if ( 121 !== (int) $fh_tank['number'] ) {
			continue;
		}
		$fh_card    = Board_Lines::card( $fh_tank['occupants'] );
		$fh_species = '';
		$fh_qt      = false;
		$fh_hold_on = false;
		$sizes      = array();
		$origins    = array();
		ob_start();
		include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/board-lines.php';
		$lines = (string) ob_get_clean();
	}
	check( 'the Board line (as rendered): both customers\' tags and the short warning "1 more on invoices than here"', 1 === preg_match( '/id=871">1 held for Maria Testwell&#039;s invoice.*?id=872">1 held for Otto Samplefin&#039;s invoice.*?<span class="fh-cr-warn fh-cr-overpromised" title="More fish on invoices than are here[^"]*">1 more on invoices than here<\/span>/s', $lines ), substr( $lines, 0, 300 ) );
	check( '… and the whole sentence under the opened line', false !== strpos( $lines, 'fh-cr-overpromised--long">More fish on invoices than are here: unpaid invoices hold 2 of these fish, and only 1 here is not sold.' ) );
	$stays        = Admin::product_stays( $store, 961, $today, $settings );
	$facts        = $store->product_facts( 961, $today, $settings );
	$board_url    = 'https://example.test/stays';
	$stock_notes  = Reserve_Shop::stock_warnings( $store, $settings, $stays );
	$release_ts   = 0;
	$nonce_action = 'fh-test-961';
	$fish_page    = '';
	ob_start();
	include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/meta-box.php';
	$box_html = (string) ob_get_clean();
	check( 'the product box (as rendered): a warning that names the fish and the tank, says what to do, and links both invoices', 1 === preg_match( '/<p class="fh-cr-metabox__warn">\s*<strong>Invented Lionfish · Tank 121:<\/strong>\s*More fish on invoices than are here: unpaid invoices hold 2 of these fish, and only 1 here is not sold\. If a fish moved to another tank, change its invoice line to that tank&#039;s group\. If it died or was sold, take it off one invoice and tell that customer\.\s*<a class="fh-cr-oninvoice" href="[^"]*id=871">.*?id=872">/s', $box_html ), $box_html );
	check( '… and no stock warning on top (the shop\'s 0 is right: the fish is on an invoice)', array() === $stock_notes );

	fh_finish();
}
