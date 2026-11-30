<?php
/**
 * The 4x6 invoice: a large-print invoice for a sticker-letter order, on
 * the 4x6 label printer (RX106HD).
 *
 * WHY: an order whose only FisHotel-shipped items are stickers (everything
 * else is medication the supplier drop-ships, Letter) goes out as a stamped
 * envelope. The shop's normal invoice (the "PDF Invoices & Packing Slips"
 * plugin) is letter size; shrunk to 4x6 it cannot be read. This one is made
 * for 4x6: body text 11pt, headings larger, black only, thick rules —
 * readable from a 203 dpi thermal printer. A long order flows onto a
 * second 4x6 page instead of shrinking.
 *
 * WHAT IT SAYS (document()): FisHotel, "Invoice", the order number and date
 * (MM-DD-YY), ship to; "In this envelope" — the stickers by design name,
 * as many as go in (a refunded sticker does not); "Shipped separately from
 * our supplier" — every other line; the totals as
 * the customer paid them, told the way the theme's invoice tells them
 * (inc/pdf-invoice.php: "Total before refunds", each refund with its date
 * and reason, "Total after refunds", "(REFUNDED)" when nothing is left);
 * a line's refunded quantity "(1 refunded)"; the payment method; the
 * customer's note; one closing line. Any order can be printed (the bulk
 * and order actions): an order that is not a sticker letter says "Shipped
 * from FisHotel" for what FisHotel ships, and a plain thank-you.
 *
 * HOW THE PDF IS MADE (render_pdf()): with dompdf, the PDF maker the site
 * already has — the FisHotel theme bundles dompdf 3.x (vendor/, loaded by
 * its functions.php, used for the EA packing slip), and the "PDF Invoices &
 * Packing Slips" plugin brings its own (reached through its public
 * wcpdf_get_pdf_maker()). Misc adds no library. dompdf lays the page out
 * from plain HTML, carries the DejaVu Sans font (every accent a name may
 * have) and breaks a long order onto the next page by itself. Without
 * either, the download says so in plain words.
 *
 * EVERY LABEL SAYS WHOSE IT IS: the "Order #N" line heads a table that holds
 * the rest of the order, so dompdf prints it again at the top of each next
 * label; nothing is ever a row taller than a label (a long note goes in
 * pieces), a group's heading shares its row with its first line, and the
 * totals, the payment method and the closing line stay on one label.
 *
 * THE FILE: RX106HD_sticker_<order number>.pdf (several orders:
 * RX106HD_sticker_<first>-<last>.pdf). The owner's Print Watcher prints a
 * file whose name starts with RX106HD_ on the label printer once it is in
 * its folder (Documents → FisHotel-PrintQueue) — the naming Batch Manager's
 * Ship Day paperwork uses (RX106HD_shipday_<date>.pdf). The buttons put it
 * there (js/invoice-4x6.js, with Batch Manager's own Print Watcher script).
 *
 * Pure parts (document(), html(), file_name(), parse_ids()) need no
 * WordPress; snapshot() reads a WC_Order. Tested headless:
 * tests/invoice-4x6-test.php. The buttons, the download and its checks are
 * Invoice_Screens.
 *
 * @package FisHotel\Misc\Sections\Sticker_Giveaway
 */

namespace FisHotel\Misc\Sections\Sticker_Giveaway;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Invoice_4x6
 */
class Invoice_4x6 {

	/**
	 * The admin-post action, the order action and the bulk action — one name.
	 *
	 * @var string
	 */
	const ACTION = 'fishotel_sticker_invoice';

	/**
	 * Who may print: whoever may edit the shop's orders.
	 *
	 * @var string
	 */
	const CAP = 'edit_shop_orders';

	/**
	 * The file name's start: the Print Watcher prints RX106HD_ on the label printer.
	 *
	 * @var string
	 */
	const PREFIX = 'RX106HD_sticker';

	/**
	 * At most this many orders in one file (a request that makes them all
	 * must not run out of time).
	 *
	 * @var int
	 */
	const MAX_ORDERS = 50;

	/**
	 * 4 x 6 inches portrait, in points (72 a inch), as dompdf takes a paper.
	 *
	 * @var int[]
	 */
	const PAPER = array( 0, 0, 288, 432 );

	/**
	 * WooCommerce's totals rows that are told again here (the total and the
	 * refunds, the theme's way) or on their own line (the payment method).
	 *
	 * @var string[]
	 */
	const OWN_ROWS = array( 'order_total', 'payment_method' );

	/**
	 * A customer note is printed in pieces of at most this many characters:
	 * a row of the order's table never splits, and a row taller than a
	 * label would be cut off (about 11 lines of 11pt text).
	 *
	 * @var int
	 */
	const NOTE_PIECE = 400;

	/* ============================================================== */
	/*  Words                                                          */
	/* ============================================================== */

	/**
	 * The closing line of a sticker letter.
	 *
	 * @return string
	 */
	public static function closing_letter() {
		return __( "Thank you! If your sticker hasn't arrived in 2 weeks, just let us know and we'll send another.", 'fishotel-misc-plugin' );
	}

	/**
	 * The closing line of any other order.
	 *
	 * @return string
	 */
	public static function closing_other() {
		return __( 'Thank you for your order!', 'fishotel-misc-plugin' );
	}

	/* ============================================================== */
	/*  The order, read                                                */
	/* ============================================================== */

	/**
	 * What the invoice needs from an order, as plain data (no markup, no
	 * objects): the number and day, the address, the lines (bought,
	 * refunded, sticker or not, from the supplier or not), WooCommerce's own
	 * totals rows, the total, the refunds, the payment method, the note.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array
	 */
	public static function snapshot( $order ) {
		$created = method_exists( $order, 'get_date_created' ) ? $order->get_date_created() : null;
		$refunds = array();

		foreach ( method_exists( $order, 'get_refunds' ) ? (array) $order->get_refunds() : array() as $refund ) {
			if ( ! is_object( $refund ) || (float) $refund->get_amount() <= 0 ) {
				continue;
			}
			$when      = $refund->get_date_created();
			$refunds[] = array(
				'date'   => is_object( $when ) && method_exists( $when, 'date' ) ? (string) $when->date( 'Y-m-d' ) : '',
				'reason' => self::plain( (string) $refund->get_reason() ),
				'amount' => (float) $refund->get_amount(),
			);
		}

		return array(
			'number'     => (string) $order->get_order_number(),
			'currency'   => method_exists( $order, 'get_currency' ) ? (string) $order->get_currency() : '',
			'date'       => is_object( $created ) && method_exists( $created, 'date' ) ? (string) $created->date( 'Y-m-d' ) : '',
			'letter'     => Letter::flagged( $order ),
			'status'     => method_exists( $order, 'get_status' ) ? (string) $order->get_status() : '',
			'ship_to'    => self::address( $order ),
			'lines'      => self::lines( $order ),
			'rows'       => self::rows( $order ),
			'total'      => (float) $order->get_total(),
			// The total as WooCommerce writes it, before refunds: with "(includes $2.87 tax)" when the shop shows prices with tax.
			'total_text' => method_exists( $order, 'get_formatted_order_total' ) ? self::plain( (string) $order->get_formatted_order_total( '', false ) ) : '',
			'refunded'   => $refunds && method_exists( $order, 'get_total_refunded' ) ? (float) $order->get_total_refunded() : 0.0,
			'refunds'    => $refunds,
			'payment'    => method_exists( $order, 'get_payment_method_title' ) ? self::plain( (string) $order->get_payment_method_title() ) : '',
			'note'       => method_exists( $order, 'get_customer_note' ) ? trim( str_replace( "\r", '', (string) $order->get_customer_note() ) ) : '',
		);
	}

	/**
	 * The address the envelope goes to: the shipping address, else the
	 * billing one (a guest who left shipping blank), one line each —
	 * name, company, street lines, "City, ST ZIP", and the country when it
	 * is not the US.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return string[]
	 */
	public static function address( $order ) {
		$type = method_exists( $order, 'has_shipping_address' ) && $order->has_shipping_address() ? 'shipping' : 'billing';
		$get  = static function ( $field ) use ( $order, $type ) {
			$method = 'get_' . $type . '_' . $field;
			return trim( self::plain( (string) $order->$method() ) );
		};

		$state   = trim( $get( 'state' ) . ' ' . $get( 'postcode' ) );
		$city    = $get( 'city' );
		$country = $get( 'country' );

		$lines = array(
			trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) ),
			$get( 'company' ),
			$get( 'address_1' ),
			$get( 'address_2' ),
			'' !== $city && '' !== $state ? $city . ', ' . $state : $city . $state,
			'' !== $country && 'US' !== $country ? self::country( $country ) : '',
		);

		return array_values(
			array_filter(
				$lines,
				static function ( $line ) {
					return '' !== $line;
				}
			)
		);
	}

	/**
	 * A country's name as WooCommerce has it, else its code.
	 *
	 * @param string $code Country code.
	 * @return string
	 */
	private static function country( $code ) {
		if ( function_exists( 'WC' ) && is_object( WC() ) && isset( WC()->countries ) && is_object( WC()->countries ) ) {
			$names = (array) WC()->countries->get_countries();
			if ( isset( $names[ $code ] ) ) {
				return self::plain( (string) $names[ $code ] );
			}
		}
		return $code;
	}

	/**
	 * The order's product lines: name, quantity bought, quantity refunded,
	 * sticker kind ('free' / 'extra' / '') and whether the supplier ships it.
	 * A picker sticker is named as the picker names its design ("Night
	 * Glow"), with "sticker" after it.
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array[]
	 */
	public static function lines( $order ) {
		$out = array();

		foreach ( method_exists( $order, 'get_items' ) ? (array) $order->get_items() : array() as $id => $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_product_id' ) ) {
				continue;
			}

			$kind = Cart::kind( array( Sticker_Giveaway::ITEM_KEY => $item->get_meta( '_fh_sticker' ) ) );
			$name = self::plain( (string) $item->get_name() );

			if ( '' !== $kind ) {
				$product = method_exists( $item, 'get_product' ) ? $item->get_product() : null;
				if ( $product instanceof \WC_Product ) {
					$name = self::plain( Designs::name( $product ) );
				}
				if ( false === stripos( $name, 'sticker' ) ) {
					$name .= ' ' . __( 'sticker', 'fishotel-misc-plugin' );
				}
			}

			$out[] = array(
				'name'     => $name,
				'qty'      => (int) $item->get_quantity(),
				'refunded' => method_exists( $order, 'get_qty_refunded_for_item' ) ? abs( (int) $order->get_qty_refunded_for_item( $id ) ) : 0,
				'kind'     => $kind,
				'ea'       => '' === $kind && Letter::is_ea_line( (int) $item->get_product_id(), (int) $item->get_variation_id() ),
			);
		}

		return $out;
	}

	/**
	 * WooCommerce's own totals rows (subtotal, discount, shipping, fees,
	 * tax — as the order emails and the letter-size invoice show them), in
	 * plain words (shipping without "via <method name>"); the total and the
	 * refunds are told by document().
	 *
	 * @param \WC_Order|object $order Order.
	 * @return array[] [ 'label' => string, 'value' => string ].
	 */
	public static function rows( $order ) {
		$out = array();

		foreach ( method_exists( $order, 'get_order_item_totals' ) ? (array) $order->get_order_item_totals() : array() as $key => $row ) {
			if ( ! is_array( $row ) || in_array( (string) $key, self::OWN_ROWS, true ) || 0 === strpos( (string) $key, 'refund_' ) ) {
				continue;
			}
			// Shipping reads "$12.50 via <method name>": the method's name means nothing on the
			// customer's invoice and a long one would push the amounts off the label.
			$value = (string) preg_replace( '#<small[^>]*class="[^"]*shipped_via[^"]*"[^>]*>.*?</small>#is', '', (string) ( $row['value'] ?? '' ) );
			$out[] = array(
				'label' => rtrim( self::plain( (string) ( $row['label'] ?? '' ) ), ': ' ),
				'value' => self::plain( $value ),
			);
		}

		return $out;
	}

	/* ============================================================== */
	/*  The document (pure)                                            */
	/* ============================================================== */

	/**
	 * What the 4x6 invoice says, in order, from snapshot().
	 *
	 * @param array $snap snapshot().
	 * @return array
	 */
	public static function document( array $snap ) {
		$letter = (int) ( $snap['letter'] ?? 0 ) > 0;
		$ours   = array();
		$theirs = array();

		foreach ( (array) ( $snap['lines'] ?? array() ) as $line ) {
			$name = (string) ( $line['name'] ?? '' );
			if ( Rules::KIND_FREE === ( $line['kind'] ?? '' ) ) {
				$name .= ' ' . __( '(free)', 'fishotel-misc-plugin' );
			}
			$refunded = (int) ( $line['refunded'] ?? 0 );
			$qty      = (int) ( $line['qty'] ?? 0 );
			$row      = array(
				'name' => $name,
				'qty'  => '× ' . $qty,
				/* translators: %d: units refunded */
				'note' => $refunded > 0 ? sprintf( __( '(%d refunded)', 'fishotel-misc-plugin' ), $refunded ) : '',
			);
			// What goes in the envelope is what is left after a refund.
			if ( $letter && empty( $line['ea'] ) && $refunded > 0 ) {
				$row['qty'] = '× ' . max( 0, $qty - $refunded );
				/* translators: %d: units refunded */
				$row['note'] = sprintf( __( '(%d refunded, not in this envelope)', 'fishotel-misc-plugin' ), $refunded );
			}
			if ( ! empty( $line['ea'] ) ) {
				$theirs[] = $row;
			} else {
				$ours[] = $row;
			}
		}

		$groups = array();
		if ( $ours ) {
			$groups[] = array(
				'title' => $letter ? __( 'In this envelope', 'fishotel-misc-plugin' ) : __( 'Shipped from FisHotel', 'fishotel-misc-plugin' ),
				'lines' => $ours,
			);
		}
		if ( $theirs ) {
			$groups[] = array(
				'title' => __( 'Shipped separately from our supplier', 'fishotel-misc-plugin' ),
				'lines' => $theirs,
			);
		}

		$ship_to = array_values( array_filter( array_map( 'strval', (array) ( $snap['ship_to'] ?? array() ) ), 'strlen' ) );

		return array(
			'shop'    => 'FisHotel',
			'title'   => __( 'Invoice', 'fishotel-misc-plugin' ),
			/* translators: %s: order number */
			'order'   => sprintf( __( 'Order #%s', 'fishotel-misc-plugin' ), (string) ( $snap['number'] ?? '' ) ),
			'date'    => Dates::us( (string) ( $snap['date'] ?? '' ) ),
			'ship_to' => $ship_to ? $ship_to : array( __( 'No address on this order', 'fishotel-misc-plugin' ) ),
			'groups'  => $groups,
			'totals'  => self::totals( $snap ),
			'payment' => (string) ( $snap['payment'] ?? '' ),
			'note'    => (string) ( $snap['note'] ?? '' ),
			'closing' => $letter ? self::closing_letter() : self::closing_other(),
		);
	}

	/**
	 * The totals, the theme's way (inc/pdf-invoice.php): WooCommerce's rows,
	 * then "Total" — or, after a refund, "Total before refunds", one row per
	 * refund ("Refund 11-29-26 – reason", minus the amount) and "Total after
	 * refunds" (the net, "(REFUNDED)" when nothing is left). The last row is
	 * the one in bold. A refund of 0 (a restock) changes nothing. The total
	 * before refunds is WooCommerce's own words for it (with "(includes $X
	 * tax)" when prices are shown with tax); every amount is in the order's
	 * currency.
	 *
	 * @param array $snap snapshot().
	 * @return array[] [ 'label', 'value', 'strong' ].
	 */
	public static function totals( array $snap ) {
		$out = array();
		foreach ( (array) ( $snap['rows'] ?? array() ) as $row ) {
			$out[] = array(
				'label'  => (string) ( $row['label'] ?? '' ),
				'value'  => (string) ( $row['value'] ?? '' ),
				'strong' => false,
			);
		}

		$total    = (float) ( $snap['total'] ?? 0 );
		$refunded = (float) ( $snap['refunded'] ?? 0 );
		$refunds  = (array) ( $snap['refunds'] ?? array() );
		$currency = (string) ( $snap['currency'] ?? '' );
		$text     = (string) ( $snap['total_text'] ?? '' );
		$gross    = '' !== $text ? $text : self::money( $total, $currency );

		if ( ! $refunds || $refunded <= 0 ) {
			$out[] = array(
				'label'  => __( 'Total', 'fishotel-misc-plugin' ),
				'value'  => $gross,
				'strong' => true,
			);
			return $out;
		}

		$out[] = array(
			'label'  => __( 'Total before refunds', 'fishotel-misc-plugin' ),
			'value'  => $gross,
			'strong' => false,
		);
		foreach ( $refunds as $refund ) {
			$label  = __( 'Refund', 'fishotel-misc-plugin' );
			$date   = Dates::us( (string) ( $refund['date'] ?? '' ) );
			$reason = trim( (string) ( $refund['reason'] ?? '' ) );
			$label .= '' !== $date ? ' ' . $date : '';
			$label .= '' !== $reason ? ' – ' . $reason : '';
			$out[]  = array(
				'label'  => $label,
				'value'  => self::money( -1 * (float) ( $refund['amount'] ?? 0 ), $currency ),
				'strong' => false,
			);
		}

		$net   = round( $total - $refunded, 2 );
		$out[] = array(
			'label'  => $net <= 0 || 'refunded' === (string) ( $snap['status'] ?? '' ) ? __( 'Total after refunds (REFUNDED)', 'fishotel-misc-plugin' ) : __( 'Total after refunds', 'fishotel-misc-plugin' ),
			'value'  => self::money( max( 0.0, $net ), $currency ),
			'strong' => true,
		);

		return $out;
	}

	/**
	 * The document(s) as the HTML dompdf lays out: one order after another,
	 * each starting on a new page. Every text is escaped.
	 *
	 * @param array[] $docs document() of each order.
	 * @return string
	 */
	public static function html( array $docs ) {
		$body  = '';
		$first = true;

		foreach ( $docs as $doc ) {
			if ( ! is_array( $doc ) ) {
				continue;
			}
			$body .= self::order_html( $doc, $first );
			$first = false;
		}

		return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . esc_html__( 'Invoice', 'fishotel-misc-plugin' ) . '</title><style>' . self::css() . '</style></head><body>' . $body . '</body></html>';
	}

	/**
	 * The layout. dompdf-safe (tables, no flex or grid). Black on white
	 * only; rules 2pt and more (about 6 dots at 203 dpi); text 10pt and
	 * more, body 11pt. A row of the order's table never splits across
	 * labels, and its heading (the "Order #N" line) is printed again at the
	 * top of each next label.
	 *
	 * @return string
	 */
	public static function css() {
		return '@page{margin:10pt 15pt 10pt 15pt}'
			. 'body{font-family:"DejaVu Sans",sans-serif;font-size:11pt;line-height:1;color:#000;background:#fff;margin:0}'
			. '.next{page-break-before:always}'
			. 'table{width:100%;border-collapse:collapse}'
			. 'td,th{vertical-align:top;padding:0;text-align:left;font-weight:normal}'
			. 'tr{page-break-inside:avoid}'
			. '.head{border-bottom:3pt solid #000}'
			. '.shop{font-size:20pt;font-weight:bold}'
			. '.title{font-size:14pt;font-weight:bold;text-align:right;vertical-align:bottom}'
			. '.meta td{font-size:12pt;font-weight:bold;padding:3pt 0 0 0}'
			. '.meta td.r{text-align:right;white-space:nowrap;padding-left:6pt}'
			. '.h{font-size:12pt;font-weight:bold;margin:4pt 0 2pt 0;padding:0 0 1pt 0;border-bottom:2pt solid #000}'
			. '.addr{font-size:11pt}'
			. 'tr.line td{padding:1pt 0}'
			. 'td.name{word-wrap:break-word}'
			. 'td.qty{width:46pt;text-align:right;white-space:nowrap;font-weight:bold;padding-left:6pt}'
			. '.sub{font-size:10pt}'
			. '.totals td{padding:1pt 0}'
			. '.totals td.amt{text-align:right;padding-left:6pt}'
			. '.totals tr.strong td{font-size:13pt;font-weight:bold;border-top:2pt solid #000;padding-top:3pt}'
			. '.pay{margin:4pt 0 0 0}'
			. '.note{border-left:2pt solid #000;border-right:2pt solid #000;padding:0 5pt;word-wrap:break-word}'
			. '.note.first{border-top:2pt solid #000;padding-top:3pt;margin-top:6pt}'
			. '.note.last{border-bottom:2pt solid #000;padding-bottom:3pt}'
			. '.nt{font-weight:bold}'
			. '.thanks{font-size:10pt;font-weight:bold;margin:5pt 0 0 0}';
	}

	/**
	 * One order's pages: the top, then one table whose heading is the
	 * "Order #N" line — dompdf prints a table's heading again on each
	 * label the table goes on to, so every label says whose it is. Its
	 * rows: ship to; each group (its heading with its first line, then a
	 * row per line); the totals with the payment method (and the closing
	 * line when there is no note); the note in pieces, the closing line
	 * with the last piece.
	 *
	 * @param array $doc   document().
	 * @param bool  $first Whether it is the first order of the file.
	 * @return string
	 */
	private static function order_html( array $doc, $first ) {
		$e    = static function ( $text ) {
			return esc_html( (string) $text );
		};
		$line = static function ( array $line ) use ( $e ) {
			$out = '<tr class="line"><td class="name">' . $e( $line['name'] ?? '' );
			if ( '' !== (string) ( $line['note'] ?? '' ) ) {
				$out .= '<div class="sub">' . $e( $line['note'] ) . '</div>';
			}
			return $out . '</td><td class="qty">' . $e( $line['qty'] ?? '' ) . '</td></tr>';
		};

		$out  = '<div class="order' . ( $first ? ' first' : ' next' ) . '">';
		$out .= '<table class="head"><tr><td class="shop">' . $e( $doc['shop'] ?? '' ) . '</td><td class="title">' . $e( $doc['title'] ?? '' ) . '</td></tr></table>';
		$out .= '<table class="body"><thead><tr><th colspan="2"><table class="meta"><tr><td>' . $e( $doc['order'] ?? '' ) . '</td><td class="r">' . $e( $doc['date'] ?? '' ) . '</td></tr></table></th></tr></thead><tbody>';

		$out .= '<tr class="to"><td colspan="2"><div class="h">' . esc_html__( 'Ship to', 'fishotel-misc-plugin' ) . '</div>';
		$out .= '<div class="addr">' . implode( '<br />', array_map( $e, (array) ( $doc['ship_to'] ?? array() ) ) ) . '</div></td></tr>';

		foreach ( (array) ( $doc['groups'] ?? array() ) as $group ) {
			$lines = array_values( array_filter( (array) ( $group['lines'] ?? array() ), 'is_array' ) );
			$out  .= '<tr class="grp"><td colspan="2"><div class="h">' . $e( $group['title'] ?? '' ) . '</div>';
			$out  .= $lines ? '<table class="lines">' . $line( $lines[0] ) . '</table>' : '';
			$out  .= '</td></tr>';
			foreach ( array_slice( $lines, 1 ) as $more ) {
				$out .= $line( $more );
			}
		}

		$pieces  = self::note_pieces( (string) ( $doc['note'] ?? '' ) );
		$closing = '<p class="thanks">' . $e( $doc['closing'] ?? '' ) . '</p>';

		$out .= '<tr class="' . ( $pieces ? 'tot' : 'end' ) . '"><td colspan="2"><div class="h">' . esc_html__( 'Totals', 'fishotel-misc-plugin' ) . '</div><table class="totals">';
		foreach ( (array) ( $doc['totals'] ?? array() ) as $row ) {
			$out .= '<tr class="tot' . ( ! empty( $row['strong'] ) ? ' strong' : '' ) . '"><td>' . $e( $row['label'] ?? '' ) . '</td><td class="amt">' . $e( $row['value'] ?? '' ) . '</td></tr>';
		}
		$out .= '</table>';
		if ( '' !== (string) ( $doc['payment'] ?? '' ) ) {
			/* translators: %s: payment method */
			$out .= '<p class="pay">' . $e( sprintf( __( 'Payment: %s', 'fishotel-misc-plugin' ), $doc['payment'] ) ) . '</p>';
		}
		$out .= ( $pieces ? '' : $closing ) . '</td></tr>';

		$count = count( $pieces );
		foreach ( $pieces as $i => $piece ) {
			$last  = $i === $count - 1;
			$class = 'note' . ( 0 === $i ? ' first' : '' ) . ( $last ? ' last' : '' );
			$out  .= '<tr class="' . ( $last ? 'end' : 'nte' ) . '"><td colspan="2"><div class="' . $class . '">';
			$out  .= 0 === $i ? '<div class="nt">' . esc_html__( 'Your note', 'fishotel-misc-plugin' ) . '</div>' : '';
			$out  .= nl2br( $e( $piece ) ) . '</div>' . ( $last ? $closing : '' ) . '</td></tr>';
		}

		return $out . '</tbody></table></div>';
	}

	/**
	 * A customer note in pieces of at most NOTE_PIECE characters: its lines
	 * kept (several short lines share a piece), a long line cut at spaces.
	 *
	 * @param string $note The note.
	 * @return string[] None when there is no note.
	 */
	public static function note_pieces( $note ) {
		$note = trim( str_replace( "\r", '', (string) $note ) );
		if ( '' === $note ) {
			return array();
		}

		$pieces = array();
		$now    = null;
		foreach ( explode( "\n", $note ) as $text ) {
			foreach ( self::word_pieces( $text, self::NOTE_PIECE ) as $part ) {
				if ( null !== $now && self::length( $now ) + 1 + self::length( $part ) <= self::NOTE_PIECE ) {
					$now .= "\n" . $part;
					continue;
				}
				if ( null !== $now ) {
					$pieces[] = $now;
				}
				$now = $part;
			}
		}
		$pieces[] = (string) $now;

		return $pieces;
	}

	/**
	 * Text cut at spaces into parts of at most $max characters; a word
	 * longer than that is cut where it reaches $max.
	 *
	 * @param string $text Text (one line).
	 * @param int    $max  Characters a part may have.
	 * @return string[] At least one part ('' for no text).
	 */
	public static function word_pieces( $text, $max ) {
		$max   = max( 1, (int) $max );
		$parts = array();
		$now   = '';
		foreach ( preg_split( '/ +/u', trim( (string) $text ) ) as $word ) {
			while ( self::length( $word ) > $max ) {
				if ( '' !== $now ) {
					$parts[] = $now;
					$now     = '';
				}
				preg_match( '/^.{' . $max . '}/us', $word, $head );
				$parts[] = $head[0];
				$word    = (string) substr( $word, strlen( $head[0] ) );
			}
			if ( '' === $now ) {
				$now = $word;
			} elseif ( self::length( $now ) + 1 + self::length( $word ) <= $max ) {
				$now .= ' ' . $word;
			} else {
				$parts[] = $now;
				$now     = $word;
			}
		}
		if ( '' !== $now || ! $parts ) {
			$parts[] = $now;
		}
		return $parts;
	}

	/**
	 * Characters in a text (not bytes).
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return (int) preg_match_all( '/./us', (string) $text );
	}

	/* ============================================================== */
	/*  File, link, PDF                                                */
	/* ============================================================== */

	/**
	 * The file name: RX106HD_sticker_<number>.pdf, several orders
	 * RX106HD_sticker_<first>-<last>.pdf. An order number keeps only
	 * letters, digits and dashes.
	 *
	 * @param string[] $numbers Order numbers, in the file's order.
	 * @return string
	 */
	public static function file_name( array $numbers ) {
		$safe = array();
		foreach ( $numbers as $number ) {
			$number = trim( (string) preg_replace( '/[^A-Za-z0-9-]+/', '-', (string) $number ), '-' );
			if ( '' !== $number ) {
				$safe[] = $number;
			}
		}

		if ( ! $safe ) {
			return self::PREFIX . '.pdf';
		}

		$first = reset( $safe );
		$last  = end( $safe );

		return self::PREFIX . '_' . $first . ( $last !== $first ? '-' . $last : '' ) . '.pdf';
	}

	/**
	 * Order ids from a link or a list: whole numbers above 0, each once,
	 * oldest (lowest) first.
	 *
	 * @param mixed $raw "12,7,3" or an array.
	 * @return int[]
	 */
	public static function parse_ids( $raw ) {
		$parts = is_array( $raw ) ? $raw : explode( ',', is_scalar( $raw ) ? (string) $raw : '' );
		$ids   = array();
		foreach ( $parts as $part ) {
			if ( is_scalar( $part ) && preg_match( '/^\s*\d+\s*$/', (string) $part ) && (int) $part > 0 ) {
				$ids[ (int) $part ] = (int) $part;
			}
		}
		ksort( $ids );
		return array_values( $ids );
	}

	/**
	 * The nonce action of a download: tied to exactly these orders.
	 *
	 * @param int[] $ids parse_ids().
	 * @return string
	 */
	public static function nonce_action( array $ids ) {
		return self::ACTION . ':' . implode( ',', $ids );
	}

	/**
	 * The download link of one or more orders (admin-post, with a nonce).
	 *
	 * @param int[]|int $ids Order ids.
	 * @return string
	 */
	public static function download_url( $ids ) {
		$ids = self::parse_ids( is_array( $ids ) ? $ids : array( $ids ) );

		return add_query_arg(
			array(
				'action'   => self::ACTION,
				'orders'   => implode( ',', $ids ),
				'_wpnonce' => wp_create_nonce( self::nonce_action( $ids ) ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * The PDF: dompdf as the theme bundles it (or as another plugin loaded
	 * it), else through the "PDF Invoices & Packing Slips" plugin's public
	 * PDF maker; null when the site has neither or it fails.
	 *
	 * @param string $html html().
	 * @return string|null
	 */
	public static function render_pdf( $html ) {
		try {
			if ( class_exists( '\Dompdf\Dompdf' ) ) {
				$dompdf = new \Dompdf\Dompdf(
					array(
						'isRemoteEnabled'         => false,
						'isPhpEnabled'            => false,
						'isJavascriptEnabled'     => false,
						'isFontSubsettingEnabled' => true,
						'defaultFont'             => 'DejaVu Sans',
						'defaultMediaType'        => 'print',
					)
				);
				$dompdf->loadHtml( (string) $html, 'UTF-8' );
				$dompdf->setPaper( self::PAPER, 'portrait' );
				$dompdf->render();
				$pdf = $dompdf->output();
				return is_string( $pdf ) && '' !== $pdf ? $pdf : null;
			}

			if ( function_exists( 'wcpdf_get_pdf_maker' ) ) {
				$maker = wcpdf_get_pdf_maker(
					(string) $html,
					array(
						'paper_size'        => self::PAPER,
						'paper_orientation' => 'portrait',
						'font_subsetting'   => true,
					)
				);
				$pdf   = is_object( $maker ) && method_exists( $maker, 'output' ) ? $maker->output() : null;
				return is_string( $pdf ) && '' !== $pdf ? $pdf : null;
			}
		} catch ( \Throwable $e ) {
			return null;
		}

		return null;
	}

	/* ============================================================== */
	/*  Helpers                                                        */
	/* ============================================================== */

	/**
	 * Plain words from WooCommerce's markup: no tags, entities read, one
	 * space between words (a no-break space too).
	 *
	 * @param string $html Text or markup.
	 * @return string
	 */
	public static function plain( $html ) {
		$text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
		$text = str_replace( "\xC2\xA0", ' ', $text );
		return trim( (string) preg_replace( '/[ \t]+/', ' ', $text ) );
	}

	/**
	 * An amount as the shop writes it ("$1.99", "-$1.07"), in the order's
	 * currency.
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency The order's currency ('' = the shop's).
	 * @return string
	 */
	public static function money( $amount, $currency = '' ) {
		$amount = round( (float) $amount, 2 );
		if ( function_exists( 'wc_price' ) ) {
			return self::plain( wc_price( $amount, '' !== (string) $currency ? array( 'currency' => (string) $currency ) : array() ) );
		}
		return ( $amount < 0 ? '-' : '' ) . '$' . number_format( abs( $amount ), 2 );
	}
}
