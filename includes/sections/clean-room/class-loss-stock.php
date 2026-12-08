<?php
/**
 * Loss and the shop's stock — one switch in Systems → Settings, off
 * after the update ("When a fish is recorded as lost, also lower the
 * shop's stock for it").
 *
 * With it on, every way a loss is recorded — the phone's "−1 lost",
 * "Lost…" and the voice command (Front_Desk), the Fish groups tab's
 * "Lost" (Admin::stay_loss()), a recount on either that finds fewer fish
 * than on record (recount_before()), and fish dead on arrival at a fish
 * order's check-in (Orders::check_in(), never the workbook import) —
 * lowers the shop's stock of that fish and size by the lost fish that
 * were free for sale, so the shop never offers more than the tanks can
 * cover. The change is made from those click handlers only, never from
 * the event hook (an Undo is written as a loss with a negative number).
 *
 * THE RULE. A stock row (Reserve_Shop::stock_rows(): the product as a
 * whole, or a size that counts its own stock) is compared with every
 * open group of that fish and size (cover()): the fish alive that
 * nothing holds, less every promise a group holds beyond its own fish
 * alive (an order, a hold by hand or an unpaid invoice whose fish died)
 * — so a promised fish that died takes a free fish elsewhere and the
 * shop stops selling that one too. Fish in the Spa are not for sale and
 * count only when the shop already sells more than the Clean Room tanks
 * cover ("selling ahead"). The loss lowers the stock by
 *
 *     max( 0, min( lost, stock, stock − what the tanks cover after it ) )
 *
 * worked out again under a short lock on that product (never the
 * Reserve lock) from a fresh read of the stock and of the tanks, so two
 * people at once cannot both lower it, and a checkout in between cannot
 * take it below 0. Nothing is written when reserving is off or the holds
 * cannot be read, for a product in the Trash, one that does not count
 * stock, a size the product has no stock count for, or a tank whose
 * count was already overdrawn.
 *
 * The person always reads what happened, and — switch on or off — which
 * order, hold or invoice is now short when a promised fish died.
 *
 * Every change is noted on the product (the "Stock changes" box: from →
 * to, why, when, who) and remembered by the loss's event id, so an Undo
 * (the phone's 15 minutes, or the History tab's at any time) gives back
 * only what that loss took, once, and never more than the tanks can
 * cover at that moment.
 *
 * WooCommerce is reached through one object (Loss_Stock_Shop; the tests
 * put a stand-in in Loss_Stock::$shop).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Loss_Stock
 */
class Loss_Stock {

	/**
	 * The switch (Settings): off after the update.
	 *
	 * @var string
	 */
	const SETTING = 'loss_lowers_stock';

	/**
	 * What each loss took from the shop, by its event id (not autoloaded).
	 *
	 * @var string
	 */
	const MEMORY_OPTION = 'fishotel_cleanroom_loss_stock';

	/**
	 * How many losses are remembered.
	 *
	 * @var int
	 */
	const MEMORY_KEEP = 300;

	/**
	 * The product's stock notes (the same box the cancelled-invoice code
	 * writes to: Invoices\Relist::PRODUCT_NOTES_META).
	 *
	 * @var string
	 */
	const NOTES_META = '_fh_stock_notes';

	/**
	 * WooCommerce, or the tests' stand-in.
	 *
	 * @var object|null
	 */
	public static $shop = null;

	/**
	 * Forget the shop object made for this request.
	 */
	public static function reset() {
		if ( ! self::$shop instanceof Loss_Stock_Shop && null !== self::$shop ) {
			return; // A test's stand-in stays.
		}
		self::$shop = null;
	}

	/**
	 * The shop object.
	 *
	 * @return object
	 */
	private static function shop() {
		if ( null === self::$shop ) {
			self::$shop = new Loss_Stock_Shop();
		}
		return self::$shop;
	}

	/**
	 * Whether the switch is on.
	 *
	 * @param array $settings Settings.
	 * @return bool
	 */
	public static function on( array $settings ) {
		return ! empty( $settings[ self::SETTING ] );
	}

	/**
	 * Whether the switch is on now (for other sections).
	 *
	 * @return bool
	 */
	public static function on_now() {
		try {
			return class_exists( Settings::class, false ) && self::on( Settings::get() );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * The switch in Settings.
	 *
	 * @return array{label: string, text: string}
	 */
	public static function setting_text() {
		return array(
			'label' => __( 'When a fish is recorded as lost, also lower the shop\'s stock for it', 'fishotel-misc-plugin' ),
			'text'  => __( 'On: whoever records a loss or a recount that finds fewer fish — you, a shop manager, or staff on the phone — also lowers the shop\'s stock of that fish and size by the missing fish that were free for sale (never a fish sold, held or on an unpaid invoice, never below 0), the message says what changed, Undo puts it back, and the product\'s "Stock changes" box notes who did it.', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * What the cancelled-invoice words add while the switch is on: a fish
	 * may have died, not been sold.
	 *
	 * @param array|null $settings Settings (null = read them).
	 * @return string
	 */
	public static function died_hint( $settings = null ) {
		$on = is_array( $settings ) ? self::on( $settings ) : self::on_now();
		return $on ? ' ' . __( 'If a fish died, the product\'s stock changes say so.', 'fishotel-misc-plugin' ) : '';
	}

	/* ============================================================== */
	/*  Pure                                                           */
	/* ============================================================== */

	/**
	 * The stock row a group of a size counts against: the size's own row
	 * when it counts its own stock, else the product's (pure).
	 *
	 * @param array[] $rows Rows: target_id, product_id, size_slug, label, stock.
	 * @param string  $size The group's size slug.
	 * @return array{row: array|null, why: string} why: '' | no_stock (no row at all) | no_size.
	 */
	public static function pick_row( array $rows, $size ) {
		$size   = Sizes::slug( (string) $size );
		$parent = null;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$slug = (string) ( $row['size_slug'] ?? '' );
			if ( '' === $slug ) {
				$parent = $row;
			} elseif ( '' !== $size && Sizes::slug( $slug ) === $size ) {
				return array(
					'row' => $row,
					'why' => '',
				);
			}
		}
		if ( $parent ) {
			return array(
				'row' => $parent,
				'why' => '',
			);
		}
		return array(
			'row' => null,
			'why' => array_filter( $rows, 'is_array' ) ? 'no_size' : 'no_stock',
		);
	}

	/**
	 * The groups a stock row counts (pure): a size's row its own size; the
	 * product's row every group whose size has no row of its own — never a
	 * size counted twice.
	 *
	 * @param array   $row    The row.
	 * @param array[] $rows   Every row of the product.
	 * @param array[] $groups Normalised groups (size_slug).
	 * @return array[]
	 */
	public static function row_groups( array $row, array $rows, array $groups ) {
		$own = array();
		foreach ( $rows as $r ) {
			if ( is_array( $r ) && '' !== (string) ( $r['size_slug'] ?? '' ) ) {
				$own[ Sizes::slug( (string) $r['size_slug'] ) ] = true;
			}
		}
		$slug = Sizes::slug( (string) ( $row['size_slug'] ?? '' ) );
		$out  = array();
		foreach ( $groups as $group ) {
			$g = Sizes::slug( (string) ( $group['size_slug'] ?? '' ) );
			if ( '' !== $slug ? $g === $slug : ! isset( $own[ $g ] ) || '' === $g ) {
				$out[] = $group;
			}
		}
		return $out;
	}

	/**
	 * What the tanks of one stock row can cover (pure): per room, the fish
	 * alive nothing holds, less every promise a group holds beyond its own
	 * fish (taken off the Clean Room first, as the stock box does).
	 *
	 * @param array[] $groups Normalised groups: where, alive, reserved, on_invoice.
	 * @return array{clean: int, quarantine: int}
	 */
	public static function cover( array $groups ) {
		$clean = 0;
		$qt    = 0;
		$over  = 0;
		foreach ( $groups as $g ) {
			if ( ! is_array( $g ) ) {
				continue;
			}
			$alive    = max( 0, (int) ( $g['alive'] ?? 0 ) );
			$promised = max( 0, (int) ( $g['reserved'] ?? 0 ) ) + max( 0, (int) ( $g['on_invoice'] ?? 0 ) );
			$free     = max( 0, $alive - $promised );
			$over    += max( 0, $promised - $alive );
			if ( 'clean' === (string) ( $g['where'] ?? '' ) ) {
				$clean += $free;
			} else {
				$qt += $free;
			}
		}
		$off_clean = min( $clean, $over );
		return array(
			'clean'      => $clean - $off_clean,
			'quarantine' => max( 0, $qt - ( $over - $off_clean ) ),
		);
	}

	/**
	 * What an Undo gives back (pure): never more than the loss took, never
	 * more than the tanks can cover above the stock now.
	 *
	 * @param int $taken What the loss took.
	 * @param int $cap   What the tanks cover now.
	 * @param int $stock The stock now.
	 * @return int
	 */
	public static function give_back( $taken, $cap, $stock ) {
		return max( 0, min( (int) $taken, (int) $cap - max( 0, (int) $stock ) ) );
	}

	/**
	 * Whose the lost fish were (pure): free first, then on an unpaid
	 * invoice, then held by hand, then for orders — Reserve::state()'s
	 * order, so the person reads the same thing as the badge.
	 *
	 * @param array $own The lost group (normalised).
	 * @param int   $n   Fish lost.
	 * @return array{free: int, invoice: int, hand: int, orders: int}
	 */
	public static function split( array $own, $n ) {
		$n     = max( 0, (int) $n );
		$alive = max( 0, (int) ( $own['alive'] ?? 0 ) );
		$res   = min( $alive, max( 0, (int) ( $own['reserved'] ?? 0 ) ) );
		$inv   = min( $alive - $res, max( 0, (int) ( $own['on_invoice'] ?? 0 ) ) );
		$free  = $alive - $res - $inv;
		$hand  = min( $res, Reserve::hand_total( (array) ( $own['holds'] ?? array() ) ) );
		$out   = array();
		$out['free']    = min( $n, $free );
		$left           = $n - $out['free'];
		$out['invoice'] = min( $left, $inv );
		$left          -= $out['invoice'];
		$out['hand']    = min( $left, $hand );
		$left          -= $out['hand'];
		$out['orders']  = min( $left, $res - $hand );
		return $out;
	}

	/**
	 * The groups with one group's fish fewer (pure).
	 *
	 * @param array[] $groups Groups.
	 * @param int     $id     The lost group.
	 * @param int     $n      Fish lost.
	 * @return array[]
	 */
	private static function minus( array $groups, $id, $n ) {
		foreach ( $groups as $i => $g ) {
			if ( (int) ( $g['id'] ?? 0 ) === (int) $id ) {
				$groups[ $i ]['alive'] = max( 0, (int) ( $g['alive'] ?? 0 ) - (int) $n );
			}
		}
		return $groups;
	}

	/**
	 * Free fish in the OTHER Clean Room tanks of the row (pure) — where a
	 * promise that died can be filled from.
	 *
	 * @param array[] $groups Groups after the loss.
	 * @param int     $id     The lost group.
	 * @return array{free: int, tanks: int[]}
	 */
	private static function refill( array $groups, $id ) {
		$free  = 0;
		$tanks = array();
		foreach ( $groups as $g ) {
			if ( (int) ( $g['id'] ?? 0 ) === (int) $id || 'clean' !== (string) ( $g['where'] ?? '' ) ) {
				continue;
			}
			$f = max( 0, (int) ( $g['alive'] ?? 0 ) - (int) ( $g['reserved'] ?? 0 ) - (int) ( $g['on_invoice'] ?? 0 ) );
			if ( $f > 0 ) {
				$free   += $f;
				$tanks[] = (int) ( $g['tank'] ?? 0 );
			}
		}
		$tanks = array_values( array_unique( array_filter( $tanks ) ) );
		sort( $tanks );
		return array(
			'free'  => $free,
			'tanks' => $tanks,
		);
	}

	/**
	 * What a loss does to the shop's stock (pure).
	 *
	 * @param array      $snap      before(): on, why, row_why, stay_id, where, row, product, groups, own.
	 * @param int        $n         Fish lost.
	 * @param bool       $overdrawn The tank's count was already used up.
	 * @param array|null $after     The groups as read after the loss (null = worked out from $snap).
	 * @param int|null   $stock     The stock as read now (null = $snap's).
	 * @return array{lower: int, why: string, ahead: bool, cap: int, stock: int, split: array, refill: array}
	 */
	public static function decide( array $snap, $n, $overdrawn = false, $after = null, $stock = null ) {
		$n      = max( 0, (int) $n );
		$groups = (array) ( $snap['groups'] ?? array() );
		$own    = isset( $snap['own'] ) && is_array( $snap['own'] ) ? $snap['own'] : array();
		if ( ! $own ) {
			foreach ( $groups as $g ) {
				if ( (int) ( $g['id'] ?? 0 ) === (int) ( $snap['stay_id'] ?? 0 ) ) {
					$own = $g;
				}
			}
		}
		$after_groups = is_array( $after ) ? $after : self::minus( $groups, (int) ( $snap['stay_id'] ?? 0 ), $n );
		$out          = array(
			'lower'  => 0,
			'why'    => '',
			'ahead'  => false,
			'cap'    => 0,
			'cap_qt' => 0,
			'stock'  => null === $stock ? (int) ( $snap['row']['stock'] ?? 0 ) : (int) $stock,
			'split'  => self::split( $own, $n ),
			'refill' => self::refill( $after_groups, (int) ( $snap['stay_id'] ?? 0 ) ),
		);
		if ( empty( $snap['on'] ) ) {
			$out['why'] = 'off';
			return $out;
		}
		if ( '' !== (string) ( $snap['why'] ?? '' ) ) {
			$out['why'] = (string) $snap['why'];
			return $out;
		}
		if ( '' !== (string) ( $snap['row_why'] ?? '' ) || empty( $snap['row'] ) ) {
			$out['why'] = '' !== (string) ( $snap['row_why'] ?? '' ) ? (string) $snap['row_why'] : 'no_product';
			return $out;
		}
		if ( $overdrawn ) {
			$out['why'] = 'overdrawn';
			return $out;
		}
		$s            = $out['stock'];
		$before       = self::cover( $groups );
		$out['ahead'] = $s > $before['clean'];
		$now          = self::cover( $after_groups );
		$out['cap']    = $out['ahead'] ? $now['clean'] + $now['quarantine'] : $now['clean'];
		$out['cap_qt'] = $out['ahead'] ? $now['quarantine'] : 0;
		$out['lower'] = $s > 0 ? max( 0, min( $n, $s, $s - $out['cap'] ) ) : 0;
		if ( $out['lower'] > 0 ) {
			return $out;
		}
		$split    = $out['split'];
		$promised = $split['invoice'] + $split['hand'] + $split['orders'];
		if ( 0 === $split['free'] && $promised > 0 && $out['refill']['free'] < $promised ) {
			$out['why'] = $split['orders'] > 0 ? 'sold' : ( $split['hand'] > 0 ? 'held' : 'invoice' );
		} elseif ( 'clean' !== (string) ( $snap['where'] ?? '' ) && ! $out['ahead'] ) {
			$out['why'] = 'quarantine';
		} elseif ( $s <= 0 ) {
			$out['why'] = 'zero';
		} else {
			$out['why'] = 'covered';
		}
		return $out;
	}

	/**
	 * Who is now short, in words (pure) — '' pieces left out.
	 *
	 * @param array $d    decide().
	 * @param array $snap before().
	 * @return string[]
	 */
	public static function promise_words( array $d, array $snap ) {
		$own      = isset( $snap['own'] ) && is_array( $snap['own'] ) ? $snap['own'] : array();
		$split    = $d['split'];
		$promised = $split['invoice'] + $split['hand'] + $split['orders'];
		$refill   = $promised > 0 && $d['refill']['free'] >= $promised && $d['refill']['tanks'];
		$tanks    = implode( ', ', $d['refill']['tanks'] );
		$out      = array();
		if ( $split['orders'] > 0 ) {
			$orders = array_values( array_unique( array_filter( array_map( 'strval', (array) ( $own['orders'] ?? array() ) ), 'strlen' ) ) );
			$which  = $orders ? '#' . implode( ' or #', $orders ) : '';
			if ( $refill ) {
				/* translators: 1: order number(s), 2: fish, 3: tank number(s) */
				$out[] = sprintf( _n( 'Order %1$s now needs %2$d fish from Tank %3$s', 'Order %1$s now needs %2$d fish from Tank %3$s', $split['orders'], 'fishotel-misc-plugin' ), $which, $split['orders'], $tanks );
			} else {
				/* translators: 1: order number(s), 2: fish */
				$out[] = sprintf( _n( 'Order %1$s is now %2$d fish short — open a Lost Fish case', 'Order %1$s is now %2$d fish short — open a Lost Fish case', $split['orders'], 'fishotel-misc-plugin' ), $which, $split['orders'] );
			}
		}
		if ( $split['hand'] > 0 ) {
			$who = Feeding::sentence_list( array_values( array_unique( array_filter( array_map( static function ( $h ) { return is_array( $h ) ? trim( (string) ( $h['who'] ?? '' ) ) : ''; }, (array) ( $own['holds'] ?? array() ) ), 'strlen' ) ) ) );
			/* translators: 1: who the fish are held for, 2: fish */
			$out[] = sprintf( __( 'The hold by hand for %1$s now has %2$d fish too few', 'fishotel-misc-plugin' ), '' !== $who ? $who : __( 'somebody', 'fishotel-misc-plugin' ), $split['hand'] ) . ( $refill ? ' — ' . sprintf( /* translators: %s: tank number(s) */ __( 'Tank %s has free ones', 'fishotel-misc-plugin' ), $tanks ) : '' );
		}
		if ( $split['invoice'] > 0 ) {
			$list = array_values( array_filter( (array) ( $own['on_invoices'] ?? array() ), 'is_array' ) );
			$inv  = $list ? $list[0] : array();
			$who  = trim( (string) ( $inv['who'] ?? '' ) );
			$what = $refill
				/* translators: %s: tank number(s) */
				? sprintf( __( 'move its line to Tank %s, or take it off the invoice and tell the customer', 'fishotel-misc-plugin' ), $tanks )
				: __( 'take it off the invoice and tell the customer', 'fishotel-misc-plugin' );
			/* translators: 1: customer, 2: invoice number, 3: fish, 4: what to do */
			$out[] = sprintf( __( '%1$s\'s unpaid invoice #%2$d now has %3$d fish too few — %4$s', 'fishotel-misc-plugin' ), '' !== $who ? $who : __( 'A customer', 'fishotel-misc-plugin' ), (int) ( $inv['invoice_id'] ?? 0 ), $split['invoice'], $what );
		}
		return $out;
	}

	/**
	 * Why the stock was not changed, in words (pure).
	 *
	 * @param array $d    decide() (why, stock, cap).
	 * @param array $snap before() (product, size_label).
	 * @return string
	 */
	public static function why_words( array $d, array $snap ) {
		$name = (string) ( $snap['product']['name'] ?? '' );
		switch ( (string) $d['why'] ) {
			case 'reserve_off':
				$why = __( '"Reserve sold fish in their tank" is switched off, so who holds these fish is not known — check the product\'s stock', 'fishotel-misc-plugin' );
				break;
			case 'read_failed':
				$why = __( 'who holds these fish could not be read — check the product\'s stock', 'fishotel-misc-plugin' );
				break;
			case 'no_product':
				$why = __( 'no shop product is linked to this fish — link it on the "Fish with no product yet" list', 'fishotel-misc-plugin' );
				break;
			case 'no_stock':
				/* translators: %s: product */
				$why = sprintf( __( '%s does not count stock (Manage stock is off)', 'fishotel-misc-plugin' ), $name );
				break;
			case 'no_size':
				$size = trim( (string) ( $snap['size_label'] ?? '' ) );
				$why  = '' === $size
					/* translators: %s: product */
					? sprintf( __( '%s counts stock only by size, and this fish has no size — change it by hand', 'fishotel-misc-plugin' ), $name )
					/* translators: 1: product, 2: size */
					: sprintf( __( '%1$s has no size "%2$s" that counts stock — change it by hand', 'fishotel-misc-plugin' ), $name, $size );
				break;
			case 'trash':
				/* translators: %s: product */
				$why = sprintf( __( '%s is in the Trash', 'fishotel-misc-plugin' ), $name );
				break;
			case 'overdrawn':
				$why = __( 'the tank had fewer fish on record than were taken out — recount it, then check the product\'s stock', 'fishotel-misc-plugin' );
				break;
			case 'busy':
				$why = __( 'someone else was changing this product\'s stock at the same moment — check the product', 'fishotel-misc-plugin' );
				break;
			case 'failed':
				$why = __( 'WooCommerce did not change it — check the product', 'fishotel-misc-plugin' );
				break;
			case 'sold':
				$why = __( 'this fish was sold, and the order already took it off the shop', 'fishotel-misc-plugin' );
				break;
			case 'held':
				$why = __( 'this fish was held by hand, so it was not for sale', 'fishotel-misc-plugin' );
				break;
			case 'invoice':
				$why = __( 'this fish is on an unpaid invoice, so it was not for sale', 'fishotel-misc-plugin' );
				break;
			case 'quarantine':
				$why = __( 'this fish was still in quarantine, and fish in quarantine are not for sale', 'fishotel-misc-plugin' );
				break;
			case 'zero':
				$why = (int) $d['stock'] < 0 ? __( 'it is already 0 or below', 'fishotel-misc-plugin' ) : __( 'it is already 0', 'fishotel-misc-plugin' );
				break;
			default:
				if ( (int) ( $d['cap_qt'] ?? 0 ) > 0 ) {
					// Selling ahead: say how many of those are still in the Spa, as the Board does ("free 0 · 2 in quarantine").
					/* translators: 1: shop stock, 2: fish the tanks still cover, 3: of them free now, 4: of them still in quarantine */
					$why = sprintf( __( 'the shop sells %1$d and the tanks still have %2$d — %3$d free, %4$d still in quarantine', 'fishotel-misc-plugin' ), (int) $d['stock'], (int) $d['cap'], max( 0, (int) $d['cap'] - (int) $d['cap_qt'] ), (int) $d['cap_qt'] );
					break;
				}
				/* translators: 1: shop stock, 2: fish the tanks still cover */
				$why = sprintf( __( 'the shop sells %1$d and the tanks still have %2$d free', 'fishotel-misc-plugin' ), (int) $d['stock'], (int) $d['cap'] );
		}
		/* translators: %s: why */
		return sprintf( __( 'Shop stock not changed: %s', 'fishotel-misc-plugin' ), $why );
	}

	/**
	 * "Shop stock for X went from 2 to 1" (pure).
	 *
	 * @param array $snap   before().
	 * @param int   $before Stock before.
	 * @param int   $after  Stock after.
	 * @param bool  $ahead  Selling ahead.
	 * @param bool  $short  The phone's line: "shop stock 2 → 1" (the fish is named just before it).
	 * @return string
	 */
	public static function changed_words( array $snap, $before, $after, $ahead, $short = false ) {
		$text = $short
			/* translators: 1: stock before, 2: stock after */
			? sprintf( __( 'shop stock %1$d → %2$d', 'fishotel-misc-plugin' ), (int) $before, (int) $after )
			/* translators: 1: product (and size), 2: stock before, 3: stock after */
			: sprintf( __( 'Shop stock for %1$s went from %2$d to %3$d', 'fishotel-misc-plugin' ), (string) ( $snap['row']['label'] ?? '' ), (int) $before, (int) $after );
		if ( $ahead && 'clean' !== (string) ( $snap['where'] ?? '' ) ) {
			$text .= ' ' . __( '(sold ahead from the Spa)', 'fishotel-misc-plugin' );
		}
		if ( 'publish' !== (string) ( $snap['product']['status'] ?? 'publish' ) ) {
			$text .= ' ' . __( '(not published yet)', 'fishotel-misc-plugin' );
		}
		return $text;
	}

	/* ============================================================== */
	/*  Edge                                                           */
	/* ============================================================== */

	/**
	 * One group as the rule reads it.
	 *
	 * @param array $stay A hydrated group with its counts (Reserve::with_counts()).
	 * @return array
	 */
	private static function group( array $stay ) {
		return array(
			'id'          => (int) ( $stay['id'] ?? 0 ),
			'tank'        => (int) ( $stay['tank_number'] ?? 0 ),
			'where'       => Reserve::where( $stay ),
			'alive'       => 'closed' === (string) ( $stay['status'] ?? '' ) ? 0 : max( 0, (int) ( $stay['qty_live'] ?? 0 ) ),
			'size_slug'   => Sizes::slug( (string) ( $stay['size_slug'] ?? '' ) ),
			'reserved'    => max( 0, (int) ( $stay['reserved'] ?? 0 ) ),
			'orders'      => (array) ( $stay['reserved_orders'] ?? array() ),
			'holds'       => (array) ( $stay['reserved_holds'] ?? array() ),
			'on_invoice'  => max( 0, (int) ( $stay['on_invoice'] ?? 0 ) ),
			'on_invoices' => (array) ( $stay['on_invoices'] ?? array() ),
		);
	}

	/**
	 * The groups of a product as they stand now, with their counts — plus
	 * the groups named by id that are no longer open (their promises still
	 * stand).
	 *
	 * @param object $store    Store.
	 * @param array  $settings Settings.
	 * @param int    $product  Product id.
	 * @param int[]  $ids      Groups that must be there.
	 * @param array  $counts   The counts.
	 * @param string $today    Site day.
	 * @return array[] Normalised groups.
	 */
	private static function groups_now( $store, array $settings, $product, array $ids, array $counts, $today ) {
		$stays = (int) $product > 0 ? (array) $store->open_stays( array( 'product_id' => (int) $product ), $today, $settings ) : array();
		$have  = array_map( 'intval', array_column( $stays, 'id' ) );
		$gone  = array_values( array_diff( array_map( 'intval', $ids ), $have ) );
		if ( $gone && method_exists( $store, 'stays_by_ids' ) ) {
			foreach ( (array) $store->stays_by_ids( $gone, $today, $settings ) as $stay ) {
				if ( is_array( $stay ) ) {
					$stays[] = $stay;
				}
			}
		}
		$stays = Past_Due::placed_from_store( $store, $stays ); // A temporary tank reads as what it is set up as.
		$out   = array();
		foreach ( Reserve::with_counts( $stays, $counts ) as $stay ) {
			$out[] = self::group( $stay );
		}
		return $out;
	}

	/**
	 * Read everything a loss needs BEFORE it is written: the group, whose
	 * its fish are, and (switch on) the product's stock row and every
	 * group that row counts.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $settings Settings.
	 * @param array  $stay     The group (hydrated).
	 * @param string $today    Site day.
	 * @return array The snapshot.
	 */
	public static function before( $store, array $settings, array $stay, $today ) {
		$snap = array(
			'on'         => self::on( $settings ),
			'why'        => '',
			'row_why'    => '',
			'stay_id'    => (int) ( $stay['id'] ?? 0 ),
			'species'    => (string) ( $stay['species'] ?? '' ),
			'tank'       => (int) ( $stay['tank_number'] ?? 0 ),
			'where'      => '',
			'size_label' => (string) ( '' !== (string) ( $stay['size_label'] ?? '' ) ? $stay['size_label'] : ( $stay['size_slug'] ?? '' ) ),
			'product'    => null,
			'row'        => null,
			'rows'       => array(),
			'groups'     => array(),
			'own'        => array(),
			'counts'     => array(),
			'read'       => false,
		);
		try {
			$shop = self::shop();
			if ( ! $shop->reserving( $settings ) ) {
				$snap['why'] = 'reserve_off';
				return $snap;
			}
			$product = (int) ( $stay['product_id'] ?? 0 );
			if ( $snap['on'] ) {
				$info = $product > 0 ? $shop->product( $product ) : null;
				if ( ! is_array( $info ) ) {
					$snap['row_why'] = 'no_product';
				} else {
					$snap['product'] = array(
						'id'     => $product,
						'name'   => (string) ( $info['name'] ?? '' ),
						'status' => (string) ( $info['status'] ?? 'publish' ),
					);
					$snap['rows'] = array_values( array_filter( (array) ( $info['rows'] ?? array() ), 'is_array' ) );
					if ( 'trash' === $snap['product']['status'] ) {
						$snap['row_why'] = 'trash';
					} else {
						$pick            = self::pick_row( $snap['rows'], (string) ( $stay['size_slug'] ?? '' ) );
						$snap['row']     = $pick['row'];
						$snap['row_why'] = $pick['why'];
					}
				}
			}
			$stays = $snap['row'] ? (array) $store->open_stays( array( 'product_id' => $product ), $today, $settings ) : array();
			if ( ! in_array( $snap['stay_id'], array_map( 'intval', array_column( $stays, 'id' ) ), true ) ) {
				$stays[] = $stay;
			}
			$stays = Past_Due::placed_from_store( $store, $stays );
			$read  = $shop->counts( $store, $settings, array_map( 'intval', array_column( $stays, 'id' ) ) );
			if ( ! empty( $read['failed'] ) ) {
				$snap['why'] = 'read_failed';
				return $snap;
			}
			$snap['counts'] = (array) ( $read['counts'] ?? array() );
			$snap['read']   = true;
			$groups         = array();
			foreach ( Reserve::with_counts( $stays, $snap['counts'] ) as $one ) {
				$group = self::group( $one );
				if ( $group['id'] === $snap['stay_id'] ) {
					$snap['own']   = $group;
					$snap['where'] = $group['where'];
				}
				$groups[] = $group;
			}
			$snap['groups'] = $snap['row'] ? self::row_groups( $snap['row'], $snap['rows'], $groups ) : array( $snap['own'] );
		} catch ( \Throwable $e ) {
			$snap['why'] = 'read_failed';
		}
		return $snap;
	}

	/**
	 * After the loss is written: lower the stock where the rule says,
	 * under the product's lock, from a fresh read; note it; remember it.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $settings Settings.
	 * @param array  $snap     before().
	 * @param array  $written  The store's answer (event_id, overdrawn).
	 * @param int    $n        Fish lost.
	 * @param int    $actor    Who recorded it.
	 * @param string $today    Site day.
	 * @param bool   $phone    The phone's line: the stock part kept short ("shop stock 2 → 1").
	 * @return array{parts: string[], short: bool, changed: bool}
	 */
	public static function after_loss( $store, array $settings, array $snap, array $written, $n, $actor, $today, $phone = false ) {
		$out = array(
			'parts'   => array(),
			'short'   => false,
			'changed' => false,
		);
		if ( ! $snap || ( empty( $snap['on'] ) && empty( $snap['read'] ) ) ) {
			return $out;
		}
		$n         = max( 0, (int) $n );
		$overdrawn = ! empty( $written['overdrawn'] );
		$d         = self::decide( $snap, $n, $overdrawn );

		if ( ! empty( $snap['on'] ) && in_array( $d['why'], array( '', 'sold', 'held', 'invoice', 'quarantine', 'zero', 'covered' ), true ) ) {
			// No reason to stay away: the stock and the tanks are read again under the lock, and the rule decides there.
			$d = self::locked_lower( $store, $settings, $snap, $n, (int) ( $written['event_id'] ?? 0 ), (int) $actor, $today, $d );
		}

		if ( ! empty( $snap['on'] ) ) {
			$out['parts'][] = ! empty( $d['done'] )
				? self::changed_words( $snap, $d['before'], $d['after'], $d['ahead'], $phone )
				: self::why_words( array_merge( $d, array( 'why' => '' === $d['why'] ? 'covered' : $d['why'] ) ), $snap );
			$out['changed'] = ! empty( $d['done'] );
		}
		if ( ! empty( $snap['read'] ) && ! $overdrawn ) {
			$out['parts'] = array_merge( $out['parts'], self::promise_words( $d, $snap ) );
			// An order is short and no free fish is left to fill it: the Fish groups tab links to Lost Fish.
			$out['short'] = $d['split']['orders'] > 0 && $d['refill']['free'] < $d['split']['invoice'] + $d['split']['hand'] + $d['split']['orders'];
		}
		return $out;
	}

	/**
	 * The write itself: under the product's lock, the stock and the tanks
	 * read again, the rule worked out again, the stock lowered.
	 *
	 * @param object $store    Store.
	 * @param array  $settings Settings.
	 * @param array  $snap     before().
	 * @param int    $n        Fish lost.
	 * @param int    $event_id The loss.
	 * @param int    $actor    Who.
	 * @param string $today    Site day.
	 * @param array  $d        decide() from the snapshot.
	 * @return array decide(), with done, before, after.
	 */
	private static function locked_lower( $store, array $settings, array $snap, $n, $event_id, $actor, $today, array $d ) {
		$shop   = self::shop();
		$target = (int) ( $snap['row']['target_id'] ?? 0 );
		if ( $target <= 0 ) {
			return $d;
		}
		if ( ! $shop->lock( $target ) ) {
			$d['lower'] = 0;
			$d['why']   = 'busy';
			return $d;
		}
		try {
			$stock = $shop->stock( $target );
			if ( null === $stock ) {
				$d['lower'] = 0;
				$d['why']   = 'no_stock';
				return $d;
			}
			$fresh = self::row_groups( $snap['row'], $snap['rows'], self::groups_now( $store, $settings, (int) ( $snap['product']['id'] ?? 0 ), array_column( $snap['groups'], 'id' ), (array) $snap['counts'], $today ) );
			$d     = self::decide( $snap, $n, false, $fresh, (int) $stock );
			if ( $d['lower'] <= 0 ) {
				return $d;
			}
			$res = $shop->change( $target, $d['lower'], 'decrease' );
			if ( empty( $res['ok'] ) ) {
				$d['lower'] = 0;
				$d['why']   = 'failed';
				return $d;
			}
			$d['done']   = true;
			$d['before'] = (int) $res['before'];
			$d['after']  = (int) $res['after'];
			$product     = (int) ( $snap['product']['id'] ?? 0 );
			$recount     = ! empty( $snap['recount'] );
			$shop->note( $product, self::note_text( '−', $d['lower'], $d['before'], $d['after'], '', $n, $snap['species'], $snap['tank'], $shop, $actor, $recount ) );
			self::remember(
				$event_id,
				array(
					'target'  => $target,
					'product' => $product,
					'row'     => $snap['row'],
					'rows'    => $snap['rows'],
					'ids'     => array_values( array_map( 'intval', array_column( $snap['groups'], 'id' ) ) ),
					'label'   => (string) ( $snap['row']['label'] ?? '' ),
					'species' => (string) $snap['species'],
					'tank'    => (int) $snap['tank'],
					'qty'     => (int) $n,
					'recount' => $recount,
					'taken'   => (int) $d['lower'],
					'ahead'   => (bool) $d['ahead'],
					'given'   => false,
					'at'      => time(),
					'by'      => (int) $actor,
				)
			);
			$shop->purge( $product );
		} finally {
			$shop->unlock( $target );
		}
		return $d;
	}

	/**
	 * A product note (pure but for the shop's stamp and name).
	 *
	 * @param string $sign    − or +.
	 * @param int    $qty     Stock changed by.
	 * @param int    $before  Stock before.
	 * @param int    $after   Stock after.
	 * @param string $undo    '' or 'undo'.
	 * @param int    $n       Fish.
	 * @param string $species Fish.
	 * @param int    $tank    Tank number.
	 * @param object $shop    Shop.
	 * @param int    $actor   Who.
	 * @param bool   $recount Found missing on a recount, not recorded as lost.
	 * @return string
	 */
	private static function note_text( $sign, $qty, $before, $after, $undo, $n, $species, $tank, $shop, $actor, $recount = false ) {
		$who   = trim( (string) $shop->who( (int) $actor ) );
		$stamp = (string) $shop->stamp() . ( '' !== $who ? ', ' . $who : '' );
		$what  = $recount
			/* translators: 1: fish, 2: species, 3: tank number */
			? sprintf( __( '%1$d × %2$s fewer on a recount of Tank %3$d', 'fishotel-misc-plugin' ), (int) $n, (string) $species, (int) $tank )
			/* translators: 1: fish, 2: species, 3: tank number */
			: sprintf( __( '%1$d × %2$s lost in Tank %3$d', 'fishotel-misc-plugin' ), (int) $n, (string) $species, (int) $tank );
		if ( 'undo' === $undo ) {
			/* translators: %s: "1 × Blue Tang lost in Tank 121" */
			$what = sprintf( __( 'Undo of %s', 'fishotel-misc-plugin' ), $what );
		}
		/* translators: 1: − or +, 2: by how many, 3: before, 4: after, 5: why, 6: date and who */
		return sprintf( __( 'Stock %1$s%2$d (%3$d → %4$d): %5$s (%6$s)', 'fishotel-misc-plugin' ), $sign, (int) $qty, (int) $before, (int) $after, $what, $stamp );
	}

	/**
	 * Change the memory of what each loss took, under its own short lock
	 * (target 0), so two losses on different products at the same moment
	 * never overwrite each other's entry. Waits up to about a second for
	 * the lock, then writes anyway (a lost entry only means an Undo gives
	 * nothing back).
	 *
	 * @param callable $change Gets the memory by reference; returns whether to save it.
	 * @return mixed What $change returned.
	 */
	private static function with_memory( callable $change ) {
		$shop = self::shop();
		$got  = false;
		for ( $i = 0; $i < 20; $i++ ) {
			$got = (bool) $shop->lock( 0 );
			if ( $got ) {
				break;
			}
			usleep( 50000 );
		}
		try {
			if ( function_exists( 'wp_cache_delete' ) ) {
				wp_cache_delete( self::MEMORY_OPTION, 'options' ); // Read what another request just wrote.
			}
			$memory = get_option( self::MEMORY_OPTION, array() );
			$memory = is_array( $memory ) ? $memory : array();
			$result = $change( $memory );
			if ( $result ) {
				update_option( self::MEMORY_OPTION, $memory, false );
			}
			return $result;
		} finally {
			if ( $got ) {
				$shop->unlock( 0 );
			}
		}
	}

	/**
	 * Remember what a loss took.
	 *
	 * @param int   $event_id The loss.
	 * @param array $entry    What it took.
	 */
	private static function remember( $event_id, array $entry ) {
		if ( (int) $event_id <= 0 ) {
			return;
		}
		self::with_memory(
			static function ( array &$memory ) use ( $event_id, $entry ) {
				$memory[ (int) $event_id ] = $entry;
				if ( count( $memory ) > self::MEMORY_KEEP ) {
					ksort( $memory );
					$memory = array_slice( $memory, -self::MEMORY_KEEP, null, true );
				}
				return true;
			}
		);
	}

	/**
	 * Mark a loss's stock as given back — true only for the one request
	 * that does it first.
	 *
	 * @param int $event_id The loss.
	 * @return bool
	 */
	private static function claim( $event_id ) {
		return (bool) self::with_memory(
			static function ( array &$memory ) use ( $event_id ) {
				$id = (int) $event_id;
				if ( ! isset( $memory[ $id ] ) || ! is_array( $memory[ $id ] ) || ! empty( $memory[ $id ]['given'] ) ) {
					return false;
				}
				$memory[ $id ]['given'] = true;
				return true;
			}
		);
	}

	/**
	 * After an Undo of a loss is written: give back what that loss took,
	 * once, never more than the tanks can cover now.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $settings Settings.
	 * @param array  $event    The loss that was undone (id, type, qty).
	 * @param string $today    Site day.
	 * @param int    $actor    Who.
	 * @param bool   $phone    The phone's line: kept short ("shop stock 1 → 2").
	 * @return string '' when that loss took nothing.
	 */
	public static function after_undo( $store, array $settings, array $event, $today, $actor, $phone = false ) {
		$type = (string) ( $event['type'] ?? '' );
		if ( ! in_array( $type, array( 'loss', 'count' ), true ) || ( 'loss' === $type && (int) ( $event['qty'] ?? 0 ) <= 0 ) ) {
			return ''; // Only a loss, or a recount that found fewer; never an undo entry (a loss of a negative number).
		}
		$id     = (int) ( $event['id'] ?? 0 );
		$memory = get_option( self::MEMORY_OPTION, array() );
		$mem    = is_array( $memory ) && isset( $memory[ $id ] ) && is_array( $memory[ $id ] ) ? $memory[ $id ] : null;
		if ( ! $mem || ! empty( $mem['given'] ) || (int) ( $mem['taken'] ?? 0 ) <= 0 ) {
			return '';
		}

		$shop  = self::shop();
		$snap  = array(
			'product'    => array( 'name' => (string) ( $mem['label'] ?? '' ) ),
			'size_label' => '',
		);
		$label  = (string) ( $mem['label'] ?? '' );
		$target = (int) ( $mem['target'] ?? 0 );
		try {
			if ( ! $shop->reserving( $settings ) ) {
				return self::why_words( array( 'why' => 'reserve_off', 'stock' => 0, 'cap' => 0 ), $snap );
			}
			$info = $shop->product( (int) ( $mem['product'] ?? 0 ) );
			if ( is_array( $info ) && 'trash' === (string) ( $info['status'] ?? '' ) ) {
				return self::why_words( array( 'why' => 'trash', 'stock' => 0, 'cap' => 0 ), $snap );
			}
			$read = $shop->counts( $store, $settings, (array) ( $mem['ids'] ?? array() ) );
			if ( ! empty( $read['failed'] ) ) {
				return self::why_words( array( 'why' => 'read_failed', 'stock' => 0, 'cap' => 0 ), $snap );
			}
			if ( ! $shop->lock( $target ) ) {
				return self::why_words( array( 'why' => 'busy', 'stock' => 0, 'cap' => 0 ), $snap );
			}
			try {
				if ( ! self::claim( $id ) ) {
					return ''; // Given back already (once, whoever was first).
				}
				$stock = $shop->stock( $target );
				if ( null === $stock ) {
					return self::why_words( array( 'why' => 'no_stock', 'stock' => 0, 'cap' => 0 ), $snap );
				}
				$groups = self::row_groups( (array) $mem['row'], (array) ( $mem['rows'] ?? array() ), self::groups_now( $store, $settings, (int) $mem['product'], (array) ( $mem['ids'] ?? array() ), (array) ( $read['counts'] ?? array() ), $today ) );
				$cover  = self::cover( $groups );
				$ahead  = ! empty( $mem['ahead'] );
				$cap    = $ahead ? $cover['clean'] + $cover['quarantine'] : $cover['clean'];
				$give   = self::give_back( (int) $mem['taken'], $cap, (int) $stock );
				if ( $give <= 0 ) {
					// The fish still standing that the shop cannot sell: sold, held or on an invoice.
					$alive = 0;
					foreach ( $groups as $g ) {
						if ( $ahead || 'clean' === (string) ( $g['where'] ?? '' ) ) {
							$alive += max( 0, (int) ( $g['alive'] ?? 0 ) );
						}
					}
					$rest = max( 0, $alive - $cap );
					if ( $rest > 0 ) {
						$why = $cap > 0
							/* translators: 1: free fish, 2: fish sold, held or on an invoice */
							? sprintf( _n( 'the shop already sells the %1$d free fish; the other %2$d is sold, held or on an invoice', 'the shop already sells the %1$d free fish; the other %2$d are sold, held or on an invoice', $rest, 'fishotel-misc-plugin' ), (int) $cap, $rest )
							/* translators: %d: fish sold, held or on an invoice */
							: sprintf( _n( 'no fish is free — the %d left is sold, held or on an invoice', 'no fish is free — the %d left are sold, held or on an invoice', $rest, 'fishotel-misc-plugin' ), $rest );
						return $phone
							/* translators: 1: stock now, 2: why */
							? sprintf( __( 'shop stock left at %1$d: %2$s', 'fishotel-misc-plugin' ), (int) $stock, $why )
							/* translators: 1: product (and size), 2: stock now, 3: why */
							: sprintf( __( 'Shop stock for %1$s left at %2$d: %3$s', 'fishotel-misc-plugin' ), $label, (int) $stock, $why );
					}
					return $phone
						/* translators: %d: stock now */
						? sprintf( __( 'shop stock left at %d: the shop already sells as many as the tanks have', 'fishotel-misc-plugin' ), (int) $stock )
						/* translators: 1: product (and size), 2: stock now */
						: sprintf( __( 'Shop stock for %1$s left at %2$d: the shop already sells as many as the tanks have', 'fishotel-misc-plugin' ), $label, (int) $stock );
				}
				$res = $shop->change( $target, $give, 'increase' );
				if ( empty( $res['ok'] ) ) {
					return self::why_words( array( 'why' => 'failed', 'stock' => 0, 'cap' => 0 ), $snap );
				}
				$shop->note( (int) $mem['product'], self::note_text( '+', $give, (int) $res['before'], (int) $res['after'], 'undo', (int) $mem['qty'], (string) $mem['species'], (int) $mem['tank'], $shop, $actor, ! empty( $mem['recount'] ) ) );
				$shop->purge( (int) $mem['product'] );
				return $phone
					/* translators: 1: stock before, 2: stock after */
					? sprintf( __( 'shop stock %1$d → %2$d', 'fishotel-misc-plugin' ), (int) $res['before'], (int) $res['after'] )
					/* translators: 1: product (and size), 2: stock before, 3: stock after */
					: sprintf( __( 'Shop stock for %1$s back from %2$d to %3$d', 'fishotel-misc-plugin' ), $label, (int) $res['before'], (int) $res['after'] );
			} finally {
				$shop->unlock( $target );
			}
		} catch ( \Throwable $e ) {
			return self::why_words( array( 'why' => 'read_failed', 'stock' => 0, 'cap' => 0 ), $snap );
		}
	}

	/**
	 * Before a recount is written: when the switch is on and the count is
	 * lower than the fish on record, the missing fish are a loss for the
	 * shop's stock (never a raise when it is higher) — the snapshot, with
	 * how many fewer; null otherwise.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $settings Settings.
	 * @param array  $stay     The group (hydrated).
	 * @param int    $count    The new count.
	 * @param string $today    Site day.
	 * @return array|null
	 */
	public static function recount_before( $store, array $settings, array $stay, $count, $today ) {
		$fewer = max( 0, (int) ( $stay['qty_live'] ?? 0 ) ) - max( 0, (int) $count );
		if ( ! self::on( $settings ) || $fewer <= 0 ) {
			return null;
		}
		$snap            = self::before( $store, $settings, $stay, $today );
		$snap['recount'] = true;
		$snap['fewer']   = $fewer;
		return $snap;
	}

	/**
	 * A piece as a sentence of its own (the Fish groups tab's words).
	 *
	 * @param string $part A piece.
	 * @return string
	 */
	public static function sentence( $part ) {
		$part = trim( (string) $part );
		return '' === $part ? '' : rtrim( $part, '.' ) . '.';
	}

	/**
	 * What the box says under its notes.
	 *
	 * @return string
	 */
	public static function box_words() {
		return __( 'Changed only by a click: when an invoice was cancelled or restored, or when a fish was recorded as lost (Systems). The stock itself is in Inventory.', 'fishotel-misc-plugin' );
	}
}
