<?php
/**
 * One FisHotel menu — the "Where is it?" word list and its ranking.
 * Pure: the list is data, the ranking plain string work, and the filter
 * for "does this page exist and may this person open it" is a callback
 * the section hands in. assets/menu.js ranks the same way in the browser
 * (tests/where.test.js holds both to the same cases).
 *
 * A row: label (the page's own heading first, "Page > block" for a tab
 * or a block), url (inside wp-admin, relative), group (a FisHotel group
 * id, or the name of another menu), words, check:
 *   array( 'entry', key )         shown while that menu entry is shown;
 *   array( 'page', slug, parent ) while that page is registered and the
 *                                 person may open it;
 *   array( 'cpt', post type )     while the post type is there and the
 *                                 person may edit it;
 *   array( 'orders' )             WooCommerce's orders list;
 *   array( 'pickup' )             while Ship Day shows its pickups panel
 *                                 (Batch Manager's local pickup switched on);
 *   array( 'cap', capability )    rows other plugins add through the
 *                                 fishotel_where_is_it filter.
 *
 * @package FisHotel\Misc\Sections\Menu
 */

namespace FisHotel\Misc\Sections\Menu;

defined( 'ABSPATH' ) || exit;

/**
 * Class Where
 */
class Where {

	/**
	 * Results shown at most.
	 *
	 * @var int
	 */
	const MAX = 6;

	/**
	 * The word list, in the order ties are shown.
	 *
	 * @param bool $batch_ids Whether Batch Manager gives the Holidays and
	 *                        Blocked Dates blocks their ids (10.41 on);
	 *                        before that a text link to the heading.
	 * @return array<int, array{label: string, url: string, group: string, words: string[], check: array}>
	 */
	public static function rows( $batch_ids = true ) {
		$holidays = $batch_ids ? '#fishotel-holidays' : '#:~:text=Holidays';
		$blocked  = $batch_ids ? '#fishotel-blocked-dates' : '#:~:text=Blocked%20Dates';
		$ship_day = array( 'page', 'fishotel-ship-day', Map::PARENT );
		$batch    = array( 'entry', 'batch' );

		$list = array(
			array( 'Today', 'admin.php?page=fishotel-misc-today', 'start', 'today, to do, waiting, next delivery, overview, what\'s on, fishotel tools today', array( 'entry', 'today' ) ),
			array( 'Tools home & on/off switches', 'admin.php?page=fishotel-misc', 'start', 'home, dashboard, fishotel tools, fishotel tools dashboard, tools home, switch on, switch off, sections, parts, versions, enable, disable, one fishotel menu, dark, dark admin, dark look, dark mode, colours, colors', array( 'entry', 'home' ) ),

			array( 'Ship Day (pick list, paperwork)', 'admin.php?page=fishotel-ship-day', 'shipday', 'ship day, pick list, picklist, paperwork, print, printer, print watcher, packing slip, brother, rx106hd, acclimation sheet, build ship day, weather overview, fishotel tools ship day, label, labels, shipping label, shipping labels, label printer', array( 'entry', 'ship-day' ) ),
			array( 'Ship Day > Paperwork settings', 'admin.php?page=fishotel-ship-day#:~:text=Paperwork%20settings', 'shipday', 'paperwork settings, label copies, acclimation pdf, shipping labels pdf', $ship_day ),
			array( 'Local pickups today', 'admin.php?page=fishotel-ship-day#fh-pickups', 'shipday', 'pickup, pickups, collect, collected, customer coming, local pickup list', array( 'pickup' ) ),
			array( 'Packing (bags and boxes)', 'admin.php?page=fishotel-misc-packing', 'shipday', 'packing, bag, bags, sizes, box, which box, 3rd bag, third bag, fishotel tools packing, fishotel tools packing boxes', array( 'entry', 'packing' ) ),
			array( 'Foam Cuts', 'admin.php?page=fishotel-misc-foam-cuts', 'shipday', 'foam, cut sheet, cut list, foam stock', array( 'entry', 'foam-cuts' ) ),
			array( 'Weather', 'admin.php?page=fishotel-misc-weather', 'shipday', 'weather, forecast, heat pack, cold pack, cooling, hold, temperature, freezing, hot', array( 'entry', 'weather' ) ),
			array( 'Scan Combinable (combine orders)', 'admin.php?page=fishotel-scan-combinable', 'shipday', 'scan combinable, scan for combinable orders, combine, combinable, combined box, fulfillment, merge orders, same customer, one box, fishotel theme scan combinable', array( 'entry', 'scan-combinable' ) ),

			array( 'Shipments (tracking)', 'admin.php?page=fst-dashboard', 'shipping', 'shipments, tracking, tracking number, in transit, exception, late, delivered, ups, usps, shiptracker, shiptracker shipments', array( 'entry', 'shipments' ) ),
			array( 'Delivery (days, holidays, pickup)', 'admin.php?page=fishotel-shipping', 'shipping', 'delivery, group orders delivery, delivery days, delivery date, checkout date, date picker, holiday, holidays, blocked dates, closed, vacation, orders per day, daily cap, lead time, days ahead, next 30 days, calendar', array( 'entry', 'delivery' ) ),
			array( 'Delivery > UPS holidays', 'admin.php?page=fishotel-shipping' . $holidays, 'shipping', 'holiday, holidays, ups holidays, christmas, thanksgiving, new year, july 4, memorial day, labor day, closed', array( 'entry', 'delivery' ) ),
			array( 'Delivery > Blocked dates', 'admin.php?page=fishotel-shipping' . $blocked, 'shipping', 'blocked, blocked dates, vacation, day off, closed, holiday', array( 'entry', 'delivery' ) ),
			array( 'Delivery > Local pickup', 'admin.php?page=fishotel-shipping#fishotel-local-pickup', 'shipping', 'pickup, local pickup, pickup on, pickup off, pickup days, pickup hours, collect, group orders delivery pickup, holidays', array( 'entry', 'delivery' ) ),
			array( 'Analytics (shipping)', 'admin.php?page=fst-analytics', 'shipping', 'analytics, shipping reports, shiptracker analytics, reports, delivery time, box costs, supplies cost, late shipments, success rate', array( 'entry', 'analytics' ) ),
			array( 'ShipTracker settings', 'admin.php?page=fst-settings', 'shipping', 'carriers, ups keys, usps keys, easypost, status actions, auto complete, polling, debug log, shiptracker settings general, shiptracker settings carriers, general', array( 'entry', 'st-settings' ) ),
			array( 'ShipTracker settings > Boxes & label costs', 'admin.php?page=fst-settings&tab=boxes', 'shipping', 'boxes, standard boxes, label cost, label sources, supplies, reorder, purchases, stock log, shiptracker settings boxes', array( 'entry', 'st-settings' ) ),
			array( 'ShipTracker settings > Letters', 'admin.php?page=fst-settings&tab=letters', 'shipping', 'letter, usps letter, imb, barcode, sticker letter, iv-mtr, shiptracker settings letters', array( 'entry', 'st-settings' ) ),
			array( 'ShipTracker settings > Email designer', 'admin.php?page=fst-settings&tab=email', 'shipping', 'shipping email, tracking email, email text, notification, test email', array( 'entry', 'st-settings' ) ),

			array( 'Invoices', 'admin.php?page=fishotel-misc-invoices', 'customers', 'invoice, invoices, bill, new invoice, forum list, pay link', array( 'entry', 'invoices' ) ),
			array( 'Requests', 'admin.php?page=fishotel-misc-requests', 'customers', 'request, requests, wish list, ask, private link, demand, request fee', array( 'entry', 'requests' ) ),
			array( 'Lost Fish', 'admin.php?page=fishotel-misc-lost-fish', 'customers', 'lost, lost fish, doa, dead on arrival, doa refund, lost fish refund, credit, retry, case', array( 'entry', 'lost-fish' ) ),
			array( 'Sticker Giveaway', 'admin.php?page=fishotel-misc-sticker-giveaway', 'customers', 'sticker, stickers, giveaway, free sticker, 4x6, letter', array( 'entry', 'sticker-giveaway' ) ),
			array( 'Lottery Draw', 'admin.php?page=fishotel-misc-lottery-draw', 'customers', 'lottery, draw, raffle, scarce fish', array( 'entry', 'lottery-draw' ) ),
			array( 'Events (games, drawings, giveaways)', 'admin.php?page=fishotel-misc-events', 'customers', 'events, fishotel events, giveaway, giveaways, prize, prize drawing, drawing, wheel, spin, winner, pick another winner, game, games, feeding frenzy, leaderboard, scores, contest, forum event', array( 'entry', 'events' ) ),
			array( 'House Account (customer balances)', 'admin.php?page=fishotel-wallets', 'customers', 'wallet, wallets, house account, balance, store credit, credit, deposit, customer wallets', array( 'entry', 'house-account' ) ),

			array( 'Systems (Spa + Clean Room tanks)', 'admin.php?page=fishotel-misc-clean-room', 'fish', 'systems, clean room, spa, quarantine, qt, tanks, buildings, stays, fish groups, board, to do, feeding, front desk', array( 'entry', 'clean-room' ) ),
			array( 'Systems > Species', 'admin.php?page=fishotel-misc-clean-room&tab=species', 'fish', 'species, fish species, species list, clean room species, systems species', array( 'entry', 'clean-room' ) ),
			array( 'Systems > Fish orders (import lines)', 'admin.php?page=fishotel-misc-clean-room&tab=arrivals', 'fish', 'import, import order, import lines, supplier, supplier order, fish orders, arrivals, incoming', array( 'entry', 'clean-room' ) ),
			array( 'Systems > Settings (workbook import)', 'admin.php?page=fishotel-misc-clean-room&tab=settings', 'fish', 'workbook, spreadsheet, xlsx, import workbook, clean room settings, systems settings', array( 'entry', 'clean-room' ) ),
			array( 'Coming Soon', 'admin.php?page=fishotel-misc-coming-soon', 'fish', 'coming soon, release, countdown, preorder', array( 'entry', 'coming-soon' ) ),
			array( 'Product checks', 'admin.php?page=fishotel-misc-product-checks', 'fish', 'product checks, to fix, missing photo, missing facts, missing price, missing bag', array( 'entry', 'product-checks' ) ),
			array( 'Product Archive', 'admin.php?page=fishotel-misc-product-archive', 'fish', 'archive, hide product, old products, unarchive', array( 'entry', 'product-archive' ) ),
			array( 'Fish for sale at $0.00 (Master Fish Library)', 'edit.php?post_type=fish_master', 'fish', 'master fish, master fish library, fish library, master prices, $0, $0.00, zero price, free fish, group orders supplier stock master fish library, species, fish species', array( 'entry', 'zero-price' ) ),
			array( 'Medication Store', 'admin.php?page=fishotel-medication-store', 'fish', 'medication, meds, ea, amazon, affiliate, disclaimer, med shipping, free shipping threshold, fishotel theme medication store', array( 'entry', 'medication-store' ) ),
			array( 'Selling Price (follows Regular price)', 'edit.php?post_type=product', 'fish', 'selling price, price, regular price, product price', array( 'cpt', 'product' ) ),

			// The theme pages' names are not on the hub row, so typing a page's name finds that page first.
			array( 'FisHotel Theme (website look)', 'admin.php?page=fishotel-theme', 'website', 'fishotel theme, theme home, theme, look, website, website look, theme pages', array( 'entry', 'theme' ) ),
			array( 'FisHotel Theme > Homepage', 'admin.php?page=fishotel-homepage', 'website', 'homepage, home page, testimonials, available now', array( 'page', 'fishotel-homepage', 'fishotel-theme' ) ),
			array( 'FisHotel Theme > Shop Page', 'admin.php?page=fishotel-shop', 'website', 'shop page, shop, catalog, catalogue, category page', array( 'page', 'fishotel-shop', 'fishotel-theme' ) ),
			array( 'FisHotel Theme > Product page', 'admin.php?page=fishotel-product', 'website', 'product page, qt certificate, trust strip, pharmacy badge, care notes', array( 'page', 'fishotel-product', 'fishotel-theme' ) ),
			array( 'FisHotel Theme > Cart Page', 'admin.php?page=fishotel-cart', 'website', 'cart, cart page, basket, empty cart, cart presets', array( 'page', 'fishotel-cart', 'fishotel-theme' ) ),
			array( 'FisHotel Theme > Checkout page', 'admin.php?page=fishotel-checkout', 'website', 'checkout page, checkout text, delivery date heading, button text, place order button', array( 'page', 'fishotel-checkout', 'fishotel-theme' ) ),
			array( 'FisHotel Theme > My Account', 'admin.php?page=fishotel-account', 'website', 'my account, account page, customer account, account', array( 'page', 'fishotel-account', 'fishotel-theme' ) ),
			array( 'FisHotel Theme > FAQ Page', 'admin.php?page=fishotel-faq', 'website', 'faq, faq page, questions, frequently asked', array( 'page', 'fishotel-faq', 'fishotel-theme' ) ),
			array( 'FisHotel Theme > About Page', 'admin.php?page=fishotel-about', 'website', 'about, about page, about us', array( 'page', 'fishotel-about', 'fishotel-theme' ) ),
			array( 'FisHotel Theme > Contacts Page', 'admin.php?page=fishotel-contacts', 'website', 'contacts, contact, contact page, contact us', array( 'page', 'fishotel-contacts', 'fishotel-theme' ) ),
			array( 'FisHotel Theme > Newsletter Page', 'admin.php?page=fishotel-newsletter', 'website', 'newsletter, newsletter page, sign up, signup, mailing list', array( 'page', 'fishotel-newsletter', 'fishotel-theme' ) ),
			array( 'FisHotel Theme > Branding', 'admin.php?page=fishotel-branding', 'website', 'branding, tagline, logo text', array( 'page', 'fishotel-branding', 'fishotel-theme' ) ),
			array( 'FisHotel Theme > Placeholders', 'admin.php?page=fishotel-placeholders', 'website', 'placeholder, stand-in picture, no photo', array( 'page', 'fishotel-placeholders', 'fishotel-theme' ) ),
			array( 'Announcer (announcements)', 'edit.php?post_type=fishotel_announce', 'website', 'announcer, announcement, announcements, notice bar, banner, holiday banner', array( 'entry', 'announcer' ) ),
			array( 'Visitor Stats', 'admin.php?page=fishotel-misc-visitor-stats', 'website', 'visitors, page views, traffic, who is online, stats', array( 'entry', 'visitor-stats' ) ),
			array( 'FisHotel Snippets', 'admin.php?page=fishotel-misc-snippets', 'website', 'snippets, code, php snippet, custom code', array( 'entry', 'snippets' ) ),

			array( 'Health (error log)', 'admin.php?page=fishotel-misc-health', 'tools', 'health, errors, error log, checkout alarm, broken, versions', array( 'entry', 'health' ) ),
			array( 'Shop App (phones and tablets)', 'admin.php?page=fishotel-misc-shop-app', 'tools', 'app, phone, tablet, pin, device, fish room screen', array( 'entry', 'shop-app' ) ),
			array( 'FisHotel Theme > Theme tools (one-time jobs)', 'admin.php?page=fishotel-tools', 'tools', 'theme update, check for updates, backfill, migrate descriptions, compat categories, fish lines, fishotel theme tools', array( 'entry', 'theme-tools' ) ),
			array( 'Med listings (clean-up)', 'admin.php?page=fishotel-misc-med-listings', 'tools', 'med listings, medication clean-up, redirects', array( 'entry', 'med-listings' ) ),
			array( 'Batch Manager (old group orders, price import)', 'admin.php?page=fishotel-batch-hq', 'tools', 'batch, batches, batch hq, batch manager, group order, group orders, group orders batches, deposits, casino, arcade, postcards, supplier stock, sourcing, north star, sdc, batch guide', $batch ),
			// Both settings sit in the Batch page's folded "Advanced Settings" panel: the link opens at its button.
			array( 'Batch Manager > Advanced Settings > Import Master Prices', 'admin.php?page=fishotel-batch-hq#:~:text=Advanced%20Settings', 'tools', 'import prices, import master prices, price import, price file, price csv', $batch ),
			array( 'Batch Manager > Advanced Settings > Deposit product (Requests fee fallback)', 'admin.php?page=fishotel-batch-hq#:~:text=Advanced%20Settings', 'tools', 'deposit product, wallet deposit, request fee product', $batch ),
			array( 'Batch Manager > Supplier Stock (North Star, SDC)', 'admin.php?page=fishotel-sourcing', 'tools', 'supplier stock, sourcing, north star, sdc, batch fish, sync', array( 'page', 'fishotel-sourcing', 'fishotel-batch-hq' ) ),
			array( 'Batch Manager > Group-order fish care', 'admin.php?page=fishotel-arrival-entry', 'tools', 'group-order fish care, counting, graduation, last call', array( 'page', 'fishotel-arrival-entry', 'fishotel-batch-hq' ) ),
			array( 'Batch Manager > Group-order invoices', 'admin.php?page=fishotel-invoicing', 'tools', 'group-order invoices, unpaid invoices', array( 'page', 'fishotel-invoicing', 'fishotel-batch-hq' ) ),
			array( 'Batch Manager > Postcards', 'admin.php?page=fishotel-hotel-program', 'tools', 'postcards, postcard, hotel program', array( 'page', 'fishotel-hotel-program', 'fishotel-batch-hq' ) ),
			array( 'Batch Manager > Casino', 'admin.php?page=fishotel-casino', 'tools', 'casino, chips, prizes, badges', array( 'page', 'fishotel-casino', 'fishotel-batch-hq' ) ),
			array( 'Batch Manager > Batch Guide', 'admin.php?page=fishotel-guide', 'tools', 'batch guide', array( 'page', 'fishotel-guide', 'fishotel-batch-hq' ) ),

			array( 'Orders (WooCommerce)', 'edit.php?post_type=shop_order', 'WooCommerce', 'orders, open orders, order, delivery date on an order, pickup tick, refund, refunds, refund an order', array( 'orders' ) ),
			array( 'Customers (WooCommerce)', 'admin.php?page=wc-admin&path=/customers', 'WooCommerce', 'customers, customer, customer list, customer details', array( 'page', 'wc-admin&path=/customers', 'woocommerce' ) ),
			array( 'Products (WooCommerce)', 'edit.php?post_type=product', 'Products', 'products, all products, product list, add product, new product', array( 'cpt', 'product' ) ),
			array( 'Coupons (WooCommerce)', 'edit.php?post_type=shop_coupon', 'Marketing', 'coupon, coupons, discount code, discount codes', array( 'cpt', 'shop_coupon' ) ),
			array( 'Code Snippets', 'admin.php?page=snippets', 'Snippets', 'snippets, code snippets, snippet', array( 'page', 'snippets', 'snippets' ) ),
			array( 'Email sending (FisHotel SMTP)', 'options-general.php?page=fishotel-smtp', 'Settings', 'smtp, email sending, mail log, failed email', array( 'page', 'fishotel-smtp', 'options-general.php' ) ),
		);

		$out = array();
		foreach ( $list as $r ) {
			$out[] = array(
				'label' => $r[0],
				'url'   => $r[1],
				'group' => $r[2],
				'words' => self::words( $r[3] ),
				'check' => $r[4],
			);
		}
		return $out;
	}

	/**
	 * Words as a list: "a, b" or an array, each one normalised.
	 *
	 * @param mixed $words Words.
	 * @return string[]
	 */
	public static function words( $words ) {
		$list = is_array( $words ) ? $words : explode( ',', (string) $words );
		$out  = array();
		foreach ( $list as $w ) {
			$w = self::norm( is_scalar( $w ) ? (string) $w : '' );
			if ( '' !== $w && ! in_array( $w, $out, true ) ) {
				$out[] = $w;
			}
		}
		return $out;
	}

	/**
	 * Lower case, the arrows of an old menu path ("ShipTracker > Settings
	 * → Letters") as spaces, one space between words.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function norm( $text ) {
		$text = strtolower( (string) $text );
		$text = str_replace( array( '›', '→', '»', '>' ), ' ', $text );
		return trim( (string) preg_replace( '/\s+/', ' ', $text ) );
	}

	/**
	 * How well a row answers a query: the start of the page name 100, an
	 * exact word 90, the name containing it 80, the start of a word 70, a
	 * word containing it 40, else 0.
	 *
	 * @param array  $row A row (label, words).
	 * @param string $q   The query, normalised.
	 * @return int
	 */
	public static function score( array $row, $q ) {
		if ( strlen( $q ) < 2 ) {
			return 0;
		}
		$label = self::norm( $row['label'] );
		$score = 0;
		$at    = strpos( $label, $q );
		if ( 0 === $at ) {
			$score = 100;
		} elseif ( false !== $at ) {
			$score = 80;
		}
		foreach ( (array) $row['words'] as $w ) {
			if ( $w === $q ) {
				$score = max( $score, 90 );
			} elseif ( 0 === strpos( $w, $q ) ) {
				$score = max( $score, 70 );
			} elseif ( false !== strpos( $w, $q ) ) {
				$score = max( $score, 40 );
			}
		}
		return $score;
	}

	/**
	 * The best rows for a query, best first; ties keep the list order.
	 *
	 * @param array  $rows  Rows.
	 * @param string $query What the person typed.
	 * @param int    $max   At most this many.
	 * @return array
	 */
	public static function search( array $rows, $query, $max = self::MAX ) {
		$q      = self::norm( $query );
		$scored = array();
		foreach ( array_values( $rows ) as $i => $row ) {
			$s = self::score( $row, $q );
			if ( $s > 0 ) {
				$scored[] = array( $s, $i, $row );
			}
		}
		usort(
			$scored,
			function ( $a, $b ) {
				return $a[0] === $b[0] ? $a[1] - $b[1] : $b[0] - $a[0];
			}
		);
		return array_slice( array_column( $scored, 2 ), 0, $max );
	}

	/**
	 * The rows this person gets: well-formed, inside wp-admin, and whose
	 * check passes. A row without a check (added through the filter) asks
	 * its 'cap', else manage_woocommerce.
	 *
	 * @param array    $rows Rows (the filter's output: anything).
	 * @param callable $ok   fn( array $check ): bool.
	 * @return array
	 */
	public static function visible( array $rows, $ok ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['label'], $row['url'], $row['words'] ) || ! is_scalar( $row['label'] ) || ! is_scalar( $row['url'] ) || ( isset( $row['group'] ) && ! is_scalar( $row['group'] ) ) ) {
				continue; // A badly formed row from the filter: nothing to show, and no PHP warning.
			}
			$label = trim( (string) $row['label'] );
			$url   = (string) $row['url'];
			$words = self::words( $row['words'] );
			if ( '' === $label || ! $words || ! preg_match( '#^[a-z0-9-]+\.php([?\#].*)?$#', $url ) ) {
				continue;
			}
			$check = isset( $row['check'] ) && is_array( $row['check'] ) && $row['check']
				? $row['check']
				: array( 'cap', isset( $row['cap'] ) ? (string) $row['cap'] : Map::TOP_CAP );
			if ( ! call_user_func( $ok, $check ) ) {
				continue;
			}
			$out[] = array(
				'label' => $label,
				'url'   => $url,
				'group' => isset( $row['group'] ) ? (string) $row['group'] : '',
				'words' => $words,
				'check' => $check,
			);
		}
		return $out;
	}

	/**
	 * Where a result lives, in words: "FisHotel › Shipping", or the other
	 * menu ("WooCommerce menu").
	 *
	 * @param string $group A group id or another menu's name.
	 * @return string
	 */
	public static function place( $group ) {
		$groups = Map::groups();
		if ( isset( $groups[ $group ] ) ) {
			/* translators: %s: a group of the FisHotel menu, e.g. "Shipping". */
			return sprintf( __( 'FisHotel › %s', 'fishotel-misc-plugin' ), $groups[ $group ] );
		}
		/* translators: %s: another wp-admin menu, e.g. "WooCommerce". */
		return '' !== (string) $group ? sprintf( __( '%s menu', 'fishotel-misc-plugin' ), $group ) : __( 'wp-admin', 'fishotel-misc-plugin' );
	}

	/**
	 * The rows as the page gets them (short keys, full addresses).
	 *
	 * @param array  $rows  Visible rows.
	 * @param string $admin The wp-admin address, ending in "/".
	 * @return array<int, array{l: string, u: string, p: string, w: string[]}>
	 */
	public static function for_page( array $rows, $admin ) {
		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'l' => $r['label'],
				'u' => $admin . $r['url'],
				'p' => self::place( $r['group'] ),
				'w' => $r['words'],
			);
		}
		return $out;
	}
}
