<?php
/**
 * Put the fish of a cancelled invoice back for sale — only when asked.
 *
 * WHY: the owner keeps invoiced fish at 0 stock on the shop on purpose, so
 * they are not sold twice. When the invoice is cancelled (withdrawn, moved
 * to the Trash, deleted) Systems shows its fish as ready again at once —
 * the hold is worked out live — but the shop's stock stays at 0 and
 * nothing ever raised it. The owner: "I would love something that would
 * ask me when I am cancelling the invoice if I want the fish to be listed.
 * And if so they get listed." And the standing rule: the shop's stock
 * never changes on its own.
 *
 * So at the moment of cancelling a dialog lists the invoice's fish lines
 * with a tick each (plan()), and only the click "Put the ticked fish back
 * for sale" raises the stock (put_back()), with WooCommerce's own
 * wc_update_product_stock() (Shop::stock_change()). Where the dialog did
 * not run, the question waits as a notice and a line on Today
 * (Relist_Site). Restoring an invoice whose fish were put back asks
 * whether to take them off sale again (take_off()).
 *
 * The tick of a line is ticked by default only when its fish are still in
 * their tank group, nobody else holds them (an order, a hold by hand,
 * another unpaid invoice) and the shop's stock does not already count
 * them. Otherwise it says why, in words that say what to do.
 *
 * Memory: one option per site, not autoloaded (OPTION): invoice id →
 * what was asked, answered and put back per line — so a line is never put
 * back twice. Its short twin PENDING_OPTION (autoloaded, usually empty)
 * lists the invoices waiting for an answer, so the notice costs no query
 * on an admin page while nothing waits.
 *
 * @package FisHotel\Misc\Sections\Invoices
 */

namespace FisHotel\Misc\Sections\Invoices;

defined( 'ABSPATH' ) || exit;

/**
 * Class Relist
 */
class Relist {

	/**
	 * The memory: invoice id → entry (see entry()). Not autoloaded.
	 *
	 * @var string
	 */
	const OPTION = 'fishotel_invoices_relist';

	/**
	 * The invoices waiting for an answer: invoice id → 'ask' | 'restore'.
	 * Autoloaded and small (empty while nothing waits).
	 *
	 * @var string
	 */
	const PENDING_OPTION = 'fishotel_invoices_relist_pending';

	/**
	 * Product meta: the short notes of the "Stock changes from invoices"
	 * box on a fish product.
	 *
	 * @var string
	 */
	const PRODUCT_NOTES_META = '_fh_stock_notes';

	/**
	 * How many log lines an invoice keeps, and how many invoices the
	 * memory keeps (the oldest that hold nothing put back go first).
	 */
	const MAX_LOG     = 30;
	const MAX_ENTRIES = 400;

	/**
	 * The nonce action of one invoice's answer.
	 *
	 * @param int $invoice_id Invoice id.
	 * @return string
	 */
	public static function nonce_action( $invoice_id ) {
		return 'fishotel_invoices_relist_' . (int) $invoice_id;
	}

	/* ============================================================== */
	/*  Memory                                                         */
	/* ============================================================== */

	/**
	 * The whole memory, read fresh (another request may have answered).
	 *
	 * @return array<int, array>
	 */
	private static function all() {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( self::OPTION, 'options' );
		}
		$all = get_option( self::OPTION, array() );
		return is_array( $all ) ? $all : array();
	}

	/**
	 * One invoice's entry: title, state ('' | ask | answered | restore),
	 * answer (put | leave), how (trash | delete | withdraw), at, lines
	 * (line id → net put back, target, parent, label, at), log.
	 *
	 * @param int $invoice_id Invoice id.
	 * @return array
	 */
	public static function entry( $invoice_id ) {
		$all   = self::all();
		$entry = isset( $all[ (int) $invoice_id ] ) && is_array( $all[ (int) $invoice_id ] ) ? $all[ (int) $invoice_id ] : array();
		return array_merge(
			array(
				'title'  => '',
				'state'  => '',
				'answer' => '',
				'how'    => '',
				'at'     => 0,
				'lines'  => array(),
				'log'    => array(),
			),
			$entry
		);
	}

	/**
	 * Fish an entry has put back and not taken off again.
	 *
	 * @param array $entry entry().
	 * @return int
	 */
	public static function net( array $entry ) {
		$n = 0;
		foreach ( (array) $entry['lines'] as $line ) {
			$n += max( 0, (int) ( $line['net'] ?? 0 ) );
		}
		return $n;
	}

	/**
	 * Write one entry, and the waiting list with it — under the memory's
	 * own lock (Store::lock_relist_memory(), waiting a few seconds), so two
	 * answers for two invoices at the same moment never lose one: each
	 * reads the memory afresh inside the lock and changes only its own
	 * entry.
	 *
	 * @param object $store      Store.
	 * @param int    $invoice_id Invoice id.
	 * @param array  $entry      entry().
	 */
	private static function save( $store, $invoice_id, array $entry ) {
		$locked = is_object( $store ) && method_exists( $store, 'lock_relist_memory' ) && $store->lock_relist_memory();
		try {
			self::write( $invoice_id, $entry );
		} finally {
			if ( $locked ) {
				$store->unlock_relist_memory();
			}
		}
	}

	/**
	 * save() inside the lock.
	 *
	 * @param int   $invoice_id Invoice id.
	 * @param array $entry      entry().
	 */
	private static function write( $invoice_id, array $entry ) {
		$all                       = self::all();
		$entry['log']              = array_slice( array_values( (array) $entry['log'] ), -self::MAX_LOG );
		$all[ (int) $invoice_id ] = $entry;

		if ( count( $all ) > self::MAX_ENTRIES ) {
			uasort(
				$all,
				static function ( $a, $b ) {
					return (int) ( $a['at'] ?? 0 ) <=> (int) ( $b['at'] ?? 0 );
				}
			);
			foreach ( $all as $id => $old ) {
				if ( count( $all ) <= self::MAX_ENTRIES ) {
					break;
				}
				if ( (int) $id !== (int) $invoice_id && in_array( (string) ( $old['state'] ?? '' ), array( '', 'answered' ), true ) && 0 === self::net( self::entry_shape( $old ) ) ) {
					unset( $all[ $id ] );
				}
			}
		}
		update_option( self::OPTION, $all, false );

		$pending = self::pending();
		if ( in_array( $entry['state'], array( 'ask', 'restore' ), true ) ) {
			$pending[ (int) $invoice_id ] = $entry['state'];
		} else {
			unset( $pending[ (int) $invoice_id ] );
		}
		update_option( self::PENDING_OPTION, $pending, true );
	}

	/**
	 * An entry with every key.
	 *
	 * @param mixed $entry Stored entry.
	 * @return array
	 */
	private static function entry_shape( $entry ) {
		return array_merge(
			array(
				'lines' => array(),
				'state' => '',
				'at'    => 0,
			),
			is_array( $entry ) ? $entry : array()
		);
	}

	/**
	 * The invoices waiting for an answer: id → 'ask' | 'restore'.
	 *
	 * @return array<int, string>
	 */
	public static function pending() {
		$pending = get_option( self::PENDING_OPTION, array() );
		$out     = array();
		foreach ( is_array( $pending ) ? $pending : array() as $id => $state ) {
			if ( (int) $id > 0 && in_array( $state, array( 'ask', 'restore' ), true ) ) {
				$out[ (int) $id ] = (string) $state;
			}
		}
		return $out;
	}

	/**
	 * A log line: the moment, who, what.
	 *
	 * @param array  $entry   entry().
	 * @param int    $user_id Who.
	 * @param string $text    What.
	 * @return array The entry.
	 */
	private static function log( array $entry, $user_id, $text ) {
		$name           = '';
		$user           = (int) $user_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( (int) $user_id ) : null;
		$name           = $user && ! empty( $user->display_name ) ? (string) $user->display_name : '';
		$entry['log'][] = array(
			'at'   => time(),
			'who'  => $name,
			'text' => (string) $text,
		);
		return $entry;
	}

	/**
	 * Whether an invoice is cancelled NOW: withdrawn (a draft), or its
	 * product is in the Trash or gone. A restored invoice is live again —
	 * whatever its stored state still says until a screen catches up — and
	 * a draft never published is still a draft. Every answer checks this
	 * again when it is applied: a page left open is never trusted.
	 *
	 * @param object $shop    Shop.
	 * @param array  $invoice The stored invoice.
	 * @return bool
	 */
	public static function is_cancelled( $shop, array $invoice ) {
		if ( 'cancelled' === (string) ( $invoice['state'] ?? '' ) ) {
			return true;
		}
		$product_id = (int) ( $invoice['product_id'] ?? 0 );
		if ( $product_id <= 0 ) {
			return false;
		}
		$product = is_object( $shop ) && method_exists( $shop, 'product' ) ? $shop->product( $product_id ) : null;
		return ! is_array( $product ) || 'trash' === (string) ( $product['status'] ?? '' );
	}

	/**
	 * What an answer from a page left open says when the invoice changed
	 * since (restored, or cancelled again).
	 *
	 * @return array
	 */
	private static function stale() {
		return self::refuse( __( 'This invoice was restored (or cancelled again) since this page opened. Nothing was changed: reload the page.', 'fishotel-misc-plugin' ) );
	}

	/**
	 * Drop from the waiting list what nobody can answer any more — an
	 * invoice that is gone, paid after it was cancelled (its order holds
	 * the fish), with no fish, restored meanwhile (asked to put back), or
	 * cancelled again (asked to take off) — with a line on its page saying
	 * why. Runs only while something waits.
	 *
	 * @param object $store Store.
	 * @param object $shop  Shop.
	 * @return array<int, string> pending() after.
	 */
	public static function prune( $store, $shop ) {
		foreach ( self::pending() as $invoice_id => $state ) {
			$invoice = $store->invoice( (int) $invoice_id );
			$why     = '';
			if ( ! $invoice ) {
				$why = __( 'The invoice no longer exists: nothing to ask.', 'fishotel-misc-plugin' );
			} elseif ( 'paid' === (string) $invoice['state'] ) {
				$why = __( 'Not asked any more: the invoice was paid after it was cancelled — its order holds the fish, so nothing goes back on sale here.', 'fishotel-misc-plugin' );
			} elseif ( ! self::fish_lines( $store->lines( (int) $invoice_id ) ) ) {
				$why = __( 'The invoice has no fish on it any more: nothing to ask.', 'fishotel-misc-plugin' );
			} elseif ( 'ask' === $state && ! self::is_cancelled( $shop, $invoice ) ) {
				$why = __( 'Not asked any more: the invoice is live again.', 'fishotel-misc-plugin' );
			}
			// Cancelled again while "take them off again?" stood: its own cancel asks (cancelled()).
			if ( '' === $why ) {
				continue;
			}
			$entry          = self::entry( (int) $invoice_id );
			$entry['state'] = '';
			$entry['at']    = time();
			$entry          = self::log( $entry, 0, $why );
			self::save( $store, (int) $invoice_id, $entry );
		}
		return self::pending();
	}

	/* ============================================================== */
	/*  The facts                                                      */
	/* ============================================================== */

	/**
	 * The fish lines of an invoice (no credit, note, discount or
	 * Adjustment: money, not fish).
	 *
	 * @param array[] $lines Stored lines.
	 * @return array[]
	 */
	public static function fish_lines( array $lines ) {
		$out = array();
		foreach ( $lines as $line ) {
			if ( is_array( $line ) && 'fish' === (string) ( $line['kind'] ?? '' ) && ! Invoices::is_adjustment( $line['name'] ?? '' ) && (int) ( $line['id'] ?? 0 ) > 0 ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * What plan() needs to know, read from the shop and the tanks: for
	 * each fish line where its stock is counted (Shop::stock_target()) and
	 * its tank group (alive, open, tank, the fish others hold: orders and
	 * holds by hand while Systems reserves sold fish, and other invoices a
	 * customer can still pay), and per stock the fish in the tanks nobody
	 * else holds. This invoice's own fish are never counted as held: it is
	 * the one being cancelled.
	 *
	 * @param object $store   Store.
	 * @param object $shop    Shop.
	 * @param object $tanks   Tanks.
	 * @param array  $invoice The stored invoice.
	 * @param array  $lines   Its lines.
	 * @return array{tanks: bool, reserving: bool, paid: bool, draft: bool, lines: array, free: array}
	 */
	public static function facts( $store, $shop, $tanks, array $invoice, array $lines ) {
		$invoice_id = (int) ( $invoice['id'] ?? 0 );
		$tanks_on   = $tanks && method_exists( $tanks, 'available' ) && $tanks->available();
		$reserving  = $tanks_on && method_exists( $tanks, 'reserving' ) && $tanks->reserving();
		$out        = array(
			'tanks'     => $tanks_on,
			'reserving' => $reserving,
			'paid'      => 'paid' === (string) ( $invoice['state'] ?? '' ),
			// A draft never published: never sent, so its fish most likely never came off sale for it.
			'draft'     => (int) ( $invoice['product_id'] ?? 0 ) <= 0,
			'lines'     => array(),
			'free'      => array(),
		);

		$groups  = array(); // stay id => group.
		$targets = array(); // target id => array( parent id, size key ('' = the whole product), stays of the lines ).
		foreach ( self::fish_lines( $lines ) as $line ) {
			$id    = (int) $line['id'];
			$stay  = (int) ( $line['stay_id'] ?? 0 );
			$group = null;
			if ( $tanks_on && $stay > 0 ) {
				$group = $tanks->group_by_id( $stay );
				if ( is_array( $group ) ) {
					$groups[ $stay ] = $group;
				}
			}
			$product = (int) ( $line['product_id'] ?? 0 );
			$size    = isset( $line['size_slug'] ) && '' !== (string) $line['size_slug'] ? (string) $line['size_slug'] : null;
			if ( $product <= 0 && is_array( $group ) ) {
				$product = (int) ( $group['product_id'] ?? 0 );
			}
			if ( null === $size && is_array( $group ) && ! empty( $group['size_slug'] ) ) {
				$size = (string) $group['size_slug'];
			}
			$target = $shop->stock_target( $product, (int) ( $line['variation_id'] ?? 0 ), $size );

			$out['lines'][ $id ] = array(
				'target' => $target,
				'stay'   => null,
				'gone'   => $tanks_on && $stay > 0 && ! is_array( $group ),
			);
			if ( ! empty( $target['ok'] ) ) {
				$key = (int) $target['id'];
				if ( ! isset( $targets[ $key ] ) ) {
					$targets[ $key ] = array(
						'parent' => (int) $target['parent_id'],
						'size'   => (int) $target['id'] === (int) $target['parent_id'] ? '' : Shop::size_key( (string) $size ),
						'stays'  => array(),
					);
				}
				if ( is_array( $group ) ) {
					$targets[ $key ]['stays'][] = $stay;
				}
			}
		}

		if ( $tanks_on ) {
			// Every open group of each product whose stock a line counts on.
			$of_target = array();
			foreach ( $targets as $key => $target ) {
				$ids = $target['stays'];
				if ( method_exists( $tanks, 'groups_of_product' ) ) {
					foreach ( (array) $tanks->groups_of_product( $target['parent'] ) as $group ) {
						if ( ! is_array( $group ) || (int) ( $group['stay_id'] ?? 0 ) <= 0 ) {
							continue;
						}
						if ( '' !== $target['size'] && Shop::size_key( (string) ( $group['size_slug'] ?? '' ) ) !== $target['size'] ) {
							continue;
						}
						$groups[ (int) $group['stay_id'] ] = $group;
						$ids[]                              = (int) $group['stay_id'];
					}
				}
				$of_target[ $key ] = array_values( array_unique( array_map( 'intval', $ids ) ) );
			}

			$stay_ids = array_keys( $groups );
			$counts   = $reserving && $stay_ids && method_exists( $tanks, 'reserved' ) ? (array) $tanks->reserved( $stay_ids ) : array();
			$holds    = $stay_ids && method_exists( $store, 'stay_holds' ) ? (array) $store->stay_holds( $stay_ids ) : array();
			$other    = array();
			$who      = array();
			foreach ( $holds as $row ) {
				if ( ! is_array( $row ) || (int) ( $row['invoice_id'] ?? 0 ) === $invoice_id ) {
					continue;
				}
				$s           = (int) ( $row['stay_id'] ?? 0 );
				$other[ $s ] = ( $other[ $s ] ?? 0 ) + max( 0, (int) ( $row['qty'] ?? 0 ) );
				if ( '' !== trim( (string) ( $row['who'] ?? '' ) ) ) {
					$who[ $s ][] = trim( (string) $row['who'] );
				}
			}

			$held = array();
			foreach ( $groups as $s => $group ) {
				$count    = isset( $counts[ $s ] ) && is_array( $counts[ $s ] ) ? $counts[ $s ] : array();
				$by_order = max( 0, (int) ( $count['invoice'] ?? 0 ) ); // Held by an order of an invoice not paid yet (On hold).
				$orders   = max( 0, (int) ( $count['qty'] ?? 0 ) - $by_order );
				$invoices = (int) ( $other[ $s ] ?? 0 );
				// An On-hold order of an invoice and that invoice hold the same fish: counted once.
				$held[ $s ] = array(
					'orders'   => $orders + max( 0, $by_order - $invoices ),
					'invoices' => $invoices,
				);
			}

			foreach ( $out['lines'] as $id => $facts ) {
				$line = null;
				foreach ( $lines as $candidate ) {
					if ( (int) ( $candidate['id'] ?? 0 ) === (int) $id ) {
						$line = $candidate;
						break;
					}
				}
				$s = (int) ( $line['stay_id'] ?? 0 );
				if ( $s > 0 && isset( $groups[ $s ] ) ) {
					$group                         = $groups[ $s ];
					$out['lines'][ $id ]['stay'] = array(
						'id'       => $s,
						'alive'    => max( 0, (int) ( $group['alive'] ?? 0 ) ),
						'open'     => ! empty( $group['open'] ),
						'tank'     => ! empty( $group['tank'] ) ? (int) $group['tank'] : null,
						'where'    => (string) ( $group['where'] ?? '' ), // clean | spa | '' (Tanks::group()).
						'orders'   => $held[ $s ]['orders'],
						'invoices' => $held[ $s ]['invoices'],
						'who'      => implode( ', ', array_values( array_unique( $who[ $s ] ?? array() ) ) ),
					);
				}
			}

			foreach ( $of_target as $key => $ids ) {
				$free = 0;
				foreach ( $ids as $s ) {
					if ( ! isset( $groups[ $s ] ) || empty( $groups[ $s ]['open'] ) ) {
						continue;
					}
					$free += max( 0, (int) ( $groups[ $s ]['alive'] ?? 0 ) - $held[ $s ]['orders'] - $held[ $s ]['invoices'] );
				}
				$out['free'][ $key ] = $free;
			}
		}

		return $out;
	}

	/* ============================================================== */
	/*  The dialog's lines (pure)                                      */
	/* ============================================================== */

	/**
	 * The dialog's lines (pure): for each fish line how many can go back,
	 * whether it is ticked by default, whether it can be ticked at all,
	 * and why not, in words that say what to do.
	 *
	 *   back      what "Put back" adds for this line (ticked or not).
	 *   ticked    by default: all its fish are still here, nobody else
	 *             holds them, the shop does not count them yet.
	 *   can_tick  there is something to add, on one known stock.
	 *   done      put back already (never twice).
	 *
	 * Fish in a tank group cannot go back for more than the shop is short
	 * of: the fish in the tanks of that stock nobody else holds, less the
	 * shop's stock now — two lines on one stock share it, in order.
	 *
	 * @param array[] $lines The invoice's lines.
	 * @param array   $facts facts().
	 * @param array   $entry entry() (what was put back already).
	 * @return array{rows: array[], notes: string[], default_fish: int}
	 */
	public static function plan( array $lines, array $facts, array $entry ) {
		$rows      = array();
		$room      = array(); // Target id => what the shop is short of, still to share.
		$stay_left = array(); // Stay id => fish nobody else holds, still to share.
		$tanks_on  = ! empty( $facts['tanks'] );
		$done      = isset( $entry['lines'] ) && is_array( $entry['lines'] ) ? $entry['lines'] : array();

		foreach ( self::fish_lines( $lines ) as $line ) {
			$id     = (int) $line['id'];
			$qty    = max( 1, (int) ( $line['qty'] ?? 1 ) );
			$lf     = isset( $facts['lines'][ $id ] ) ? $facts['lines'][ $id ] : array();
			$target = isset( $lf['target'] ) && is_array( $lf['target'] ) ? $lf['target'] : array( 'ok' => false );
			$stay   = isset( $lf['stay'] ) && is_array( $lf['stay'] ) ? $lf['stay'] : null;
			$why    = array();
			$row    = array(
				'line_id'      => $id,
				'name'         => (string) ( $line['name'] ?? '' ),
				'size'         => isset( $line['size_label'] ) && null !== $line['size_label'] ? (string) $line['size_label'] : '',
				'qty'          => $qty,
				'tank'         => $stay ? $stay['tank'] : null,
				'back'         => 0,
				'ticked'       => false,
				'can_tick'     => false,
				'done'         => false,
				'by_hand'      => empty( $target['ok'] ), // Only these link to the product: set the stock there by hand.
				'why'          => '',
				'target_id'    => (int) ( $target['id'] ?? 0 ),
				'parent_id'    => (int) ( $target['parent_id'] ?? 0 ),
				'target_label' => (string) ( $target['label'] ?? '' ),
				'stock'        => isset( $target['stock'] ) ? $target['stock'] : null,
				'edit_url'     => (string) ( $target['edit_url'] ?? '' ),
			);

			$put = isset( $done[ $id ] ) ? max( 0, (int) ( $done[ $id ]['net'] ?? 0 ) ) : 0;
			if ( $put > 0 ) {
				$row['done'] = true;
				$when        = ! empty( $done[ $id ]['at'] ) ? gmdate( 'n/j/y', (int) $done[ $id ]['at'] ) : '';
				/* translators: 1: fish put back, 2: date */
				$row['why'] = sprintf( __( 'Already put back for sale (+%1$d on %2$s) — it is never added twice.', 'fishotel-misc-plugin' ), $put, $when );
				$rows[]     = $row;
				continue;
			}

			if ( empty( $target['ok'] ) ) {
				$row['why'] = (string) ( $target['why'] ?? __( 'Not linked to a shop product — set the stock on the product that sells it by hand.', 'fishotel-misc-plugin' ) );
				$rows[]     = $row;
				continue;
			}

			if ( ! empty( $line['take_stock'] ) && empty( $facts['paid'] ) ) {
				$row['why'] = __( 'Already for sale: this line was to come off the shop\'s stock only when paid, and it was never paid — nothing to put back.', 'fishotel-misc-plugin' );
				$rows[]     = $row;
				continue;
			}

			$key = (int) $target['id'];
			if ( $tanks_on && null !== $stay ) {
				$s = (int) $stay['id'];
				if ( ! isset( $stay_left[ $s ] ) ) {
					$stay_left[ $s ] = $stay['open'] ? max( 0, (int) $stay['alive'] - (int) $stay['orders'] - (int) $stay['invoices'] ) : 0;
				}
				if ( ! array_key_exists( $key, $room ) ) {
					$free         = isset( $facts['free'][ $key ] ) ? (int) $facts['free'][ $key ] : null;
					$room[ $key ] = null === $free ? null : max( 0, $free - max( 0, (int) $target['stock'] ) );
				}

				if ( 'spa' === (string) ( $stay['where'] ?? '' ) && $stay['open'] && (int) $stay['alive'] > 0 ) {
					// The owner: fish are never for sale while in QT — only once they land in the Clean Room (no true head
					// count before the move). Never ticked, never tickable, nothing counted against the stock.
					$row['why'] = null !== $stay['tank']
						/* translators: %d: tank number */
						? sprintf( __( 'Still in quarantine (tank %d) — it goes on sale when it moves to the Clean Room.', 'fishotel-misc-plugin' ), (int) $stay['tank'] )
						: __( 'Still in quarantine — it goes on sale when it moves to the Clean Room.', 'fishotel-misc-plugin' );
					$rows[] = $row;
					continue;
				}
				$alive   = $stay['open'] ? (int) $stay['alive'] : 0;
				$here    = min( $qty, $alive );
				$missing = $qty - $here;
				$avail   = min( $here, $stay_left[ $s ] );
				$held    = $here - $avail;
				$back    = null === $room[ $key ] ? $avail : min( $avail, $room[ $key ] );
				$listed  = $avail - $back;

				$stay_left[ $s ] -= $avail;
				if ( null !== $room[ $key ] ) {
					$room[ $key ] -= $back;
				}

				if ( $missing > 0 ) {
					$where = null !== $stay['tank']
						/* translators: %d: tank number */
						? sprintf( __( 'tank %d', 'fishotel-misc-plugin' ), (int) $stay['tank'] )
						: __( 'their tank group', 'fishotel-misc-plugin' );
					$why[] = 0 === $here
						/* translators: %s: "tank 12" */
						? sprintf( __( 'None of these are in %s any more (they died or moved) — nothing to put back; if they moved, put the stock back by hand on the product.', 'fishotel-misc-plugin' ), $where )
						/* translators: 1: fish, 2: "tank 12" */
						: sprintf( _n( '%1$d of these died or left %2$s — only the fish still there can go back.', '%1$d of these died or left %2$s — only the fish still there can go back.', $missing, 'fishotel-misc-plugin' ), $missing, $where );
				}
				if ( $held > 0 ) {
					if ( (int) $stay['invoices'] > 0 ) {
						$who   = '' !== (string) $stay['who'] ? ' (' . $stay['who'] . ')' : '';
						/* translators: 1: fish, 2: " (customer)" */
						$why[] = sprintf( _n( '%1$d held for another invoice%2$s — leave it off sale until that invoice is paid or cancelled.', '%1$d held for another invoice%2$s — leave them off sale until that invoice is paid or cancelled.', $held, 'fishotel-misc-plugin' ), $held, $who );
					} else {
						/* translators: %d: fish */
						$why[] = sprintf( _n( '%d reserved for an order or held by hand — leave it off sale.', '%d reserved for an order or held by hand — leave them off sale.', $held, 'fishotel-misc-plugin' ), $held );
					}
				}
				if ( $listed > 0 ) {
					$why[] = 0 === $back
						/* translators: %d: shop stock */
						? sprintf( __( 'Already for sale: the shop\'s stock (%d) already counts the fish in the tanks — no need to raise it.', 'fishotel-misc-plugin' ), (int) $target['stock'] )
						/* translators: 1: fish, 2: shop stock */
						: sprintf( __( '%1$d already for sale: the shop\'s stock (%2$d) already counts them.', 'fishotel-misc-plugin' ), $listed, (int) $target['stock'] );
				}

				$row['back']     = $back;
				$row['can_tick'] = $back > 0;
				$row['ticked']   = $back === $qty && ! $why;
				if ( $row['can_tick'] && $back < $qty ) {
					/* translators: 1: fish that go back, 2: fish on the invoice */
					$why[] = sprintf( __( 'Ticked, it puts %1$d of the %2$d back.', 'fishotel-misc-plugin' ), $back, $qty );
				}
				$row['why'] = implode( ' ', $why );
				$rows[]     = $row;
				continue;
			}

			// Not linked to a tank group (or Systems cannot be read): the person decides.
			$row['back']     = $qty;
			$row['can_tick'] = true;
			if ( ! $tanks_on ) {
				$row['why'] = __( 'Systems is switched off, so the tanks cannot be checked — tick it only if these fish are still here.', 'fishotel-misc-plugin' );
			} elseif ( ! empty( $lf['gone'] ) ) {
				$row['why'] = __( 'Its tank group is gone from Systems, so it cannot be checked that these fish are still here — tick it only if they are.', 'fishotel-misc-plugin' );
			} else {
				$row['why'] = __( 'Not picked from a tank, so it cannot be checked that these fish are still here — tick it only if they are.', 'fishotel-misc-plugin' );
			}
			$rows[] = $row;
		}

		$notes = array();
		if ( $tanks_on && empty( $facts['reserving'] ) ) {
			$notes[] = __( 'Systems is not reserving sold fish (Systems → Settings, "Reserve sold fish…" is off), so fish sold on orders or held by hand are not counted here. Nothing is ticked for you: check the tank, then tick a fish yourself.', 'fishotel-misc-plugin' );
		}
		if ( ! empty( $facts['draft'] ) ) {
			$notes[] = __( 'This draft was never sent, so its fish most likely never came off sale for it. Nothing is ticked: tick a line only if you lowered its stock for this draft.', 'fishotel-misc-plugin' );
		}
		if ( ( $tanks_on && empty( $facts['reserving'] ) ) || ! empty( $facts['draft'] ) ) {
			foreach ( $rows as $i => $row ) {
				$rows[ $i ]['ticked'] = false; // Never one click for what nobody could check.
			}
		}

		$fish = 0;
		foreach ( $rows as $row ) {
			if ( $row['ticked'] ) {
				$fish += $row['back'];
			}
		}

		return array(
			'rows'         => $rows,
			'notes'        => $notes,
			'default_fish' => $fish,
		);
	}

	/**
	 * The lines ticked by default.
	 *
	 * @param array $plan plan() or ask().
	 * @return int[]
	 */
	public static function default_ids( array $plan ) {
		$out = array();
		foreach ( (array) ( $plan['rows'] ?? array() ) as $row ) {
			if ( ! empty( $row['ticked'] ) ) {
				$out[] = (int) $row['line_id'];
			}
		}
		return $out;
	}

	/* ============================================================== */
	/*  Asking and answering                                           */
	/* ============================================================== */

	/**
	 * What the dialog (and the notice) shows for one invoice.
	 *
	 * @param object $store      Store.
	 * @param object $shop       Shop.
	 * @param object $tanks      Tanks.
	 * @param int    $invoice_id Invoice id.
	 * @return array{ask: bool, why: string, invoice_id: int, title: string, state: string, rows: array[], notes: string[], default_fish: int, waiting: string}
	 */
	public static function ask( $store, $shop, $tanks, $invoice_id ) {
		$out     = array(
			'ask'          => false,
			'why'          => '',
			'invoice_id'   => (int) $invoice_id,
			'title'        => '',
			'state'        => '',
			'rows'         => array(),
			'notes'        => array(),
			'default_fish' => 0,
			'waiting'      => '',
		);
		$invoice = (int) $invoice_id > 0 ? $store->invoice( (int) $invoice_id ) : null;
		if ( ! $invoice ) {
			$out['why'] = __( 'This invoice no longer exists.', 'fishotel-misc-plugin' );
			return $out;
		}
		$out['title'] = (string) $invoice['title'];
		$out['state'] = (string) $invoice['state'];
		if ( 'paid' === $invoice['state'] ) {
			$out['why'] = __( 'This invoice is paid: its order holds the fish, so nothing goes back on sale here.', 'fishotel-misc-plugin' );
			return $out;
		}

		$lines = $store->lines( (int) $invoice['id'] );
		if ( ! self::fish_lines( $lines ) ) {
			$out['why'] = __( 'This invoice has no fish on it.', 'fishotel-misc-plugin' );
			return $out;
		}

		$entry = self::entry( (int) $invoice['id'] );
		$plan  = self::plan( $lines, self::facts( $store, $shop, $tanks, $invoice, $lines ), $entry );
		$wait  = self::pending();

		return array_merge(
			$out,
			$plan,
			array(
				'ask'     => true,
				'waiting' => (string) ( $wait[ (int) $invoice['id'] ] ?? '' ),
			)
		);
	}

	/**
	 * An invoice was cancelled (withdrawn, moved to the Trash, deleted)
	 * and nobody answered yet: the question waits. Not for a paid invoice
	 * (its order holds the fish), not for one without fish, and not again
	 * for one already answered (a Trash, then Delete permanently).
	 *
	 * @param object      $store      Store.
	 * @param int         $invoice_id Invoice id.
	 * @param string      $how        trash | delete | withdraw.
	 * @param object|null $shop       Shop: then only an invoice cancelled now waits (a Trash or a Withdraw that
	 *                                failed asks nothing); a delete is asked before the product goes.
	 * @return bool Whether the question waits now.
	 */
	public static function cancelled( $store, $invoice_id, $how, $shop = null ) {
		$invoice = (int) $invoice_id > 0 ? $store->invoice( (int) $invoice_id ) : null;
		if ( ! $invoice || 'paid' === (string) $invoice['state'] || ! self::fish_lines( $store->lines( (int) $invoice_id ) ) ) {
			return false;
		}
		if ( null !== $shop && 'delete' !== (string) $how && ! self::is_cancelled( $shop, $invoice ) ) {
			return false;
		}
		$entry = self::entry( (int) $invoice_id );
		if ( 'answered' === $entry['state'] || 'ask' === $entry['state'] ) {
			return 'ask' === $entry['state'];
		}
		$entry['title'] = (string) $invoice['title'];
		$entry['state'] = 'ask';
		$entry['how']   = (string) $how;
		$entry['at']    = time();
		self::save( $store, (int) $invoice_id, $entry );
		return true;
	}

	/**
	 * An invoice came back from the Trash: if fish were put back for sale
	 * for it, ask whether to take them off sale again; otherwise it is as
	 * if it had never been cancelled (a new cancel asks again).
	 *
	 * @param object $store      Store.
	 * @param int    $invoice_id Invoice id.
	 * @return bool Whether the question waits now.
	 */
	public static function restored( $store, $invoice_id ) {
		$invoice = (int) $invoice_id > 0 ? $store->invoice( (int) $invoice_id ) : null;
		if ( ! $invoice ) {
			return false;
		}
		$entry          = self::entry( (int) $invoice_id );
		$entry['title'] = (string) $invoice['title'];
		$entry['state'] = self::net( $entry ) > 0 ? 'restore' : '';
		$entry['at']    = time();
		self::save( $store, (int) $invoice_id, $entry );
		return 'restore' === $entry['state'];
	}

	/**
	 * A refusal.
	 *
	 * @param string $message Why.
	 * @return array
	 */
	private static function refuse( $message ) {
		return array(
			'ok'      => false,
			'message' => (string) $message,
			'added'   => 0,
		);
	}

	/**
	 * The date and who, for a note: "12/3/26, Shop Keeper".
	 *
	 * @param int $user_id Who.
	 * @return string
	 */
	private static function stamp( $user_id ) {
		$user = (int) $user_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( (int) $user_id ) : null;
		$date = (string) current_time( 'n/j/y' );
		return $user && ! empty( $user->display_name ) ? $date . ', ' . $user->display_name : $date;
	}

	/**
	 * "Put the ticked fish back for sale": raise the shop's stock of each
	 * ticked line by what it can put back (plan()'s back, worked out again
	 * here, never trusted from the page), with WooCommerce's own stock
	 * function — once per line, ever. A note on the invoice and on each
	 * product. The question is answered.
	 *
	 * @param object $store      Store.
	 * @param object $shop       Shop.
	 * @param object $tanks      Tanks.
	 * @param int    $invoice_id Invoice id.
	 * @param int[]  $ticked     The ticked lines (invoice line ids).
	 * @param int    $user_id    Who clicked.
	 * @param bool   $cancelling This request IS the cancel (its hook): the invoice is being cancelled now.
	 * @return array{ok: bool, message: string, added: int}
	 */
	public static function put_back( $store, $shop, $tanks, $invoice_id, array $ticked, $user_id, $cancelling = false ) {
		$invoice_id = (int) $invoice_id;
		if ( ! method_exists( $store, 'lock_relist' ) || ! $store->lock_relist( $invoice_id ) ) {
			return self::refuse( __( 'This invoice\'s fish are being put back in another window at this very moment. Nothing was done here: reload the page to see how it stands.', 'fishotel-misc-plugin' ) );
		}
		try {
			$ask = self::ask( $store, $shop, $tanks, $invoice_id );
			if ( empty( $ask['ask'] ) ) {
				return self::refuse( $ask['why'] . ' ' . __( 'The shop\'s stock was not changed.', 'fishotel-misc-plugin' ) );
			}
			$invoice = $store->invoice( $invoice_id );
			if ( ! $cancelling && ( ! $invoice || ! self::is_cancelled( $shop, $invoice ) ) ) {
				return self::stale(); // A page left open: the invoice is live again.
			}
			$title = self::title( $ask['title'], $invoice_id, $invoice );

			$ticked  = array_values( array_unique( array_filter( array_map( 'intval', $ticked ) ) ) );
			$entry   = self::entry( $invoice_id );
			$put     = array();
			$already = array();
			$not     = array();
			$added   = 0;

			foreach ( $ask['rows'] as $row ) {
				if ( ! in_array( (int) $row['line_id'], $ticked, true ) ) {
					continue;
				}
				$name = self::row_name( $row );
				if ( $row['done'] ) {
					$already[] = $name;
					continue;
				}
				if ( ! $row['can_tick'] || $row['back'] <= 0 ) {
					$not[] = $name . ': ' . $row['why'];
					continue;
				}
				$change = $shop->stock_change( (int) $row['target_id'], (int) $row['back'], 'increase' );
				if ( empty( $change['ok'] ) ) {
					$not[] = $name . ': ' . $change['error'];
					continue;
				}
				$entry['lines'][ (int) $row['line_id'] ] = array(
					'net'    => (int) $row['back'],
					'target' => (int) $row['target_id'],
					'parent' => (int) $row['parent_id'],
					'label'  => (string) $row['target_label'],
					'at'     => time(),
				);
				$added += (int) $row['back'];
				/* translators: 1: fish and size, 2: fish added, 3: stock before, 4: stock after */
				$put[] = sprintf( __( '%1$s +%2$d (shop stock %3$d → %4$d)', 'fishotel-misc-plugin' ), $name, (int) $row['back'], (int) $change['before'], (int) $change['after'] );
				/* translators: 1: fish added, 2: invoice title, 3: fish and size, 4: "12/3/26, who" */
				$shop->stock_note( (int) $row['parent_id'], sprintf( __( 'Stock +%1$d from cancelled invoice "%2$s": %3$s (%4$s)', 'fishotel-misc-plugin' ), (int) $row['back'], $title, (string) $row['target_label'], self::stamp( $user_id ) ) );
			}

			$parts = array();
			if ( $put ) {
				$parts[] = __( 'Put back for sale:', 'fishotel-misc-plugin' ) . ' ' . implode( '; ', $put ) . '.';
			}
			if ( $already ) {
				$parts[] = __( 'Already put back before, so not added again:', 'fishotel-misc-plugin' ) . ' ' . implode( ', ', $already ) . '.';
			}
			if ( $not ) {
				$parts[] = __( 'Not put back:', 'fishotel-misc-plugin' ) . ' ' . implode( ' ', $not );
			}
			if ( ! $parts ) {
				$parts[] = __( 'Nothing was ticked, so the shop\'s stock was left as it is.', 'fishotel-misc-plugin' );
			}
			$message = implode( ' ', $parts );

			$entry['title']  = $title;
			$entry['state']  = 'answered';
			$entry['answer'] = 'put';
			$entry['at']     = time();
			$entry           = self::log( $entry, $user_id, $message );
			self::save( $store, $invoice_id, $entry );

			Invoices::log(
				'info',
				sprintf( 'Invoice #%1$d (%2$s): %3$s', $invoice_id, $title, $message ),
				array(
					'invoice_id' => $invoice_id,
					'user_id'    => (int) $user_id,
					'added'      => $added,
				)
			);

			return array(
				'ok'      => true,
				'message' => $message,
				'added'   => $added,
			);
		} finally {
			$store->unlock_relist( $invoice_id );
		}
	}

	/**
	 * "Leave the shop stock as it is" (the notice's "No"): the question is
	 * answered, nothing else changes.
	 *
	 * @param object      $store      Store.
	 * @param int         $invoice_id Invoice id.
	 * @param int         $user_id    Who.
	 * @param object|null $shop       Shop (to check the invoice is cancelled now; null refuses unless cancelling).
	 * @param bool        $cancelling This request IS the cancel (its hook).
	 * @return array{ok: bool, message: string, added: int}
	 */
	public static function leave( $store, $invoice_id, $user_id, $shop = null, $cancelling = false ) {
		$invoice = (int) $invoice_id > 0 ? $store->invoice( (int) $invoice_id ) : null;
		if ( ! $invoice ) {
			return self::refuse( __( 'This invoice no longer exists.', 'fishotel-misc-plugin' ) );
		}
		if ( ! $cancelling && ( null === $shop || ! self::is_cancelled( $shop, $invoice ) ) ) {
			return self::stale(); // Never marks a live invoice answered: its next cancel must ask.
		}
		$message         = __( 'The shop\'s stock was left as it is.', 'fishotel-misc-plugin' );
		$entry           = self::entry( (int) $invoice_id );
		$entry['title']  = self::title( (string) $invoice['title'], (int) $invoice_id, $invoice );
		$entry['state']  = 'answered';
		$entry['answer'] = 'leave';
		$entry['at']     = time();
		$entry           = self::log( $entry, $user_id, $message );
		self::save( $store, (int) $invoice_id, $entry );
		return array(
			'ok'      => true,
			'message' => $message,
			'added'   => 0,
		);
	}

	/**
	 * "Take these fish off sale again" after a restore: lower each stock by
	 * what was put back for this invoice — never below 0. Fewer in stock
	 * than were put back means some were sold (or the stock was changed by
	 * hand) meanwhile: it says so.
	 *
	 * @param object $store      Store.
	 * @param object $shop       Shop.
	 * @param int    $invoice_id Invoice id.
	 * @param int    $user_id    Who clicked.
	 * @return array{ok: bool, message: string, added: int}
	 */
	public static function take_off( $store, $shop, $invoice_id, $user_id ) {
		$invoice_id = (int) $invoice_id;
		$invoice    = $invoice_id > 0 ? $store->invoice( $invoice_id ) : null;
		if ( ! $invoice ) {
			return self::refuse( __( 'This invoice no longer exists.', 'fishotel-misc-plugin' ) );
		}
		if ( ! method_exists( $store, 'lock_relist' ) || ! $store->lock_relist( $invoice_id ) ) {
			return self::refuse( __( 'This invoice\'s fish are being changed in another window at this very moment. Nothing was done here: reload the page to see how it stands.', 'fishotel-misc-plugin' ) );
		}
		try {
			$entry = self::entry( $invoice_id );
			if ( 'restore' !== $entry['state'] || self::is_cancelled( $shop, $invoice ) ) {
				return self::stale(); // Only while the question "take them off again?" stands and the invoice is live.
			}
			$live = true;
			$names = array();
			foreach ( $store->lines( $invoice_id ) as $line ) {
				$names[ (int) $line['id'] ] = self::row_name(
					array(
						'name' => (string) $line['name'],
						'size' => (string) ( $line['size_label'] ?? '' ),
					)
				);
			}
			$taken = array();
			$sold  = array();
			$off   = 0;
			foreach ( $entry['lines'] as $line_id => $line ) {
				$net = max( 0, (int) ( $line['net'] ?? 0 ) );
				if ( $net <= 0 ) {
					continue;
				}
				$name = $names[ (int) $line_id ] ?? (string) ( $line['label'] ?? '' );
				$now  = $shop->stock_now( (int) $line['target'] );
				$take = min( $net, max( 0, (int) $now ) );
				if ( $take > 0 ) {
					$change = $shop->stock_change( (int) $line['target'], $take, 'decrease' );
					if ( empty( $change['ok'] ) ) {
						$sold[] = $name . ': ' . $change['error'];
						continue;
					}
					$off += $take;
					/* translators: 1: fish and size, 2: fish taken off, 3: stock before, 4: stock after */
					$taken[] = sprintf( __( '%1$s -%2$d (shop stock %3$d → %4$d)', 'fishotel-misc-plugin' ), $name, $take, (int) $change['before'], (int) $change['after'] );
					/* translators: 1: fish taken off, 2: invoice title, 3: fish and size, 4: "12/3/26, who" */
					$shop->stock_note( (int) ( $line['parent'] ?? 0 ), sprintf( __( 'Stock -%1$d: invoice "%2$s" was restored from the Trash: %3$s (%4$s)', 'fishotel-misc-plugin' ), $take, (string) $invoice['title'], (string) ( $line['label'] ?? '' ), self::stamp( $user_id ) ) );
				}
				if ( $take < $net ) {
					$left = max( 0, (int) $now - $take );
					$sold[] = $live
						/* translators: 1: fish, 2: fish and size, 3: shop stock now */
						? sprintf( _n( '%1$d %2$s was no longer in the shop\'s stock (now %3$d) — it may have been sold since. The invoice is live again and still asks for it: check the orders, then edit the invoice or move it to the Trash.', '%1$d %2$s were no longer in the shop\'s stock (now %3$d) — they may have been sold since. The invoice is live again and still asks for them: check the orders, then edit the invoice or move it to the Trash.', $net - $take, 'fishotel-misc-plugin' ), $net - $take, $name, $left )
						/* translators: 1: fish, 2: fish and size, 3: shop stock now */
						: sprintf( _n( '%1$d %2$s was no longer in the shop\'s stock (now %3$d) — it may have been sold since: check the orders.', '%1$d %2$s were no longer in the shop\'s stock (now %3$d) — they may have been sold since: check the orders.', $net - $take, 'fishotel-misc-plugin' ), $net - $take, $name, $left );
				}
				$entry['lines'][ $line_id ]['net'] = 0;
			}

			$parts = array();
			if ( $taken ) {
				$parts[] = __( 'Taken off sale again:', 'fishotel-misc-plugin' ) . ' ' . implode( '; ', $taken ) . '.';
			}
			if ( $sold ) {
				$parts[] = implode( ' ', $sold );
			}
			if ( ! $parts ) {
				$parts[] = __( 'No fish had been put back for sale for this invoice, so nothing was taken off.', 'fishotel-misc-plugin' );
			}
			$message = implode( ' ', $parts );

			$entry['title'] = (string) $invoice['title'];
			$entry['state'] = '';
			$entry['at']    = time();
			$entry          = self::log( $entry, $user_id, $message );
			self::save( $store, $invoice_id, $entry );

			Invoices::log(
				'info',
				sprintf( 'Invoice #%1$d (%2$s): %3$s', $invoice_id, (string) $invoice['title'], $message ),
				array(
					'invoice_id' => $invoice_id,
					'user_id'    => (int) $user_id,
					'taken'      => $off,
				)
			);

			return array(
				'ok'      => true,
				'message' => $message,
				'added'   => -$off,
			);
		} finally {
			$store->unlock_relist( $invoice_id );
		}
	}

	/**
	 * "No, leave the stock" after a restore.
	 *
	 * @param object      $store      Store.
	 * @param int         $invoice_id Invoice id.
	 * @param int         $user_id    Who.
	 * @param object|null $shop       Shop (to check the invoice is live again; null refuses).
	 * @return array{ok: bool, message: string, added: int}
	 */
	public static function keep( $store, $invoice_id, $user_id, $shop = null ) {
		$invoice = (int) $invoice_id > 0 ? $store->invoice( (int) $invoice_id ) : null;
		if ( ! $invoice ) {
			return self::refuse( __( 'This invoice no longer exists.', 'fishotel-misc-plugin' ) );
		}
		if ( null === $shop || 'restore' !== self::entry( (int) $invoice_id )['state'] || self::is_cancelled( $shop, $invoice ) ) {
			return self::stale();
		}
		$message        = __( 'Restored from the Trash; the fish put back for sale stay for sale.', 'fishotel-misc-plugin' );
		$entry          = self::entry( (int) $invoice_id );
		$entry['title'] = (string) $invoice['title'];
		$entry['state'] = '';
		$entry['at']    = time();
		$entry          = self::log( $entry, $user_id, $message );
		self::save( $store, (int) $invoice_id, $entry );
		return array(
			'ok'      => true,
			'message' => $message,
			'added'   => 0,
		);
	}

	/**
	 * An invoice's name for a note: its title, else "draft #12" (a draft
	 * has no title yet), else "#12" — never "".
	 *
	 * @param string     $title      Title.
	 * @param int        $invoice_id Invoice id.
	 * @param array|null $invoice    The stored invoice.
	 * @return string
	 */
	public static function title( $title, $invoice_id, $invoice = null ) {
		$title = trim( (string) $title );
		if ( '' !== $title ) {
			return $title;
		}
		$draft = is_array( $invoice ) && (int) ( $invoice['product_id'] ?? 0 ) <= 0;
		/* translators: %d: invoice id */
		return $draft ? sprintf( __( 'draft #%d', 'fishotel-misc-plugin' ), (int) $invoice_id ) : '#' . (int) $invoice_id;
	}

	/**
	 * A line's fish with its size: 'Clown Tang 2-3"' (the size only when
	 * the name does not carry it already).
	 *
	 * @param array $row name, size.
	 * @return string
	 */
	public static function row_name( array $row ) {
		$name = trim( (string) ( $row['name'] ?? '' ) );
		$size = trim( (string) ( $row['size'] ?? '' ) );
		if ( '' !== $size && false === stripos( $name, $size ) ) {
			$name .= ' ' . $size;
		}
		return $name;
	}
}
