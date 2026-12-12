<?php
/**
 * One FisHotel menu — the map: the seven groups, the 33 entries in job
 * order with the page each opens and where it was before, which entry
 * lights for a page that has no entry of its own, and which top menus
 * leave the sidebar. Data only (pure): no WordPress call but the
 * translation helper.
 *
 * Kinds of entry:
 *   own   a row FisHotel Tools already has (Misc's own pages, Batch
 *         Manager's Ship Day): it keeps its row, only its label changes;
 *   page  another project's admin.php page: a plain link
 *         (admin.php?page=…), so WordPress keeps filing the page under
 *         its old parent and its screen id stays as it is;
 *   cpt   a post type's list (edit.php?post_type=…).
 *
 * @package FisHotel\Misc\Sections\Menu
 */

namespace FisHotel\Misc\Sections\Menu;

defined( 'ABSPATH' ) || exit;

/**
 * Class Map
 */
class Map {

	/**
	 * Misc's top menu, which becomes "FisHotel".
	 *
	 * @var string
	 */
	const PARENT = 'fishotel-misc';

	/**
	 * The capability the FisHotel top menu asks (shop managers too).
	 *
	 * @var string
	 */
	const TOP_CAP = 'manage_woocommerce';

	/**
	 * Tools home & on/off keeps the capability it has today.
	 *
	 * @var string
	 */
	const HOME_CAP = 'manage_options';

	/**
	 * The top menus that leave the sidebar (their pages stay reachable).
	 *
	 * @var string[]
	 */
	const HIDE = array( 'fishotel-batch-hq', 'fst-dashboard', 'fishotel-theme' );

	/**
	 * The groups, in menu order (id => heading).
	 *
	 * @return array<string, string>
	 */
	public static function groups() {
		return array(
			'start'     => __( 'Start', 'fishotel-misc-plugin' ),
			'shipday'   => __( 'Ship Day & pickups', 'fishotel-misc-plugin' ),
			'shipping'  => __( 'Shipping', 'fishotel-misc-plugin' ),
			'customers' => __( 'Customers & invoices', 'fishotel-misc-plugin' ),
			'fish'      => __( 'Fish room & stock', 'fishotel-misc-plugin' ),
			'website'   => __( 'Website', 'fishotel-misc-plugin' ),
			'tools'     => __( 'Settings & tools', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * The entries, in menu order. Each label starts with the heading the
	 * page itself shows (plan part 2, [changed]).
	 *
	 * @return array<int, array{key: string, group: string, label: string, kind: string, slug: string, parent: string, alt: string[], old: string, cap: string}>
	 */
	public static function entries() {
		$tools = __( 'FisHotel Tools', 'fishotel-misc-plugin' );
		$rows  = array(
			// key, group, label, kind, slug, old parent, old place.
			array( 'today', 'start', __( 'Today', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-today', self::PARENT, $tools . ' → Today' ),
			array( 'home', 'start', __( 'Tools home & on/off', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc', self::PARENT, $tools . ' → Dashboard' ),

			array( 'ship-day', 'shipday', __( 'Ship Day', 'fishotel-misc-plugin' ), 'own', 'fishotel-ship-day', self::PARENT, $tools . ' → Ship Day' ),
			array( 'packing', 'shipday', __( 'Packing', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-packing', self::PARENT, $tools . ' → Packing' ),
			array( 'foam-cuts', 'shipday', __( 'Foam Cuts', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-foam-cuts', self::PARENT, $tools . ' → Foam Cuts' ),
			array( 'weather', 'shipday', __( 'Weather', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-weather', self::PARENT, $tools . ' → Weather' ),
			array( 'scan-combinable', 'shipday', __( 'Scan Combinable (combine orders)', 'fishotel-misc-plugin' ), 'page', 'fishotel-scan-combinable', 'fishotel-theme', 'FisHotel Theme → Scan Combinable' ),

			array( 'shipments', 'shipping', __( 'Shipments', 'fishotel-misc-plugin' ), 'page', 'fst-dashboard', 'fst-dashboard', 'ShipTracker → Shipments' ),
			array( 'delivery', 'shipping', __( 'Delivery (days, holidays, pickup)', 'fishotel-misc-plugin' ), 'page', 'fishotel-shipping', 'fishotel-batch-hq', 'Group Orders → Delivery' ),
			array( 'analytics', 'shipping', __( 'Analytics (shipping)', 'fishotel-misc-plugin' ), 'page', 'fst-analytics', 'fst-dashboard', 'ShipTracker → Analytics' ),
			array( 'st-settings', 'shipping', __( 'ShipTracker settings', 'fishotel-misc-plugin' ), 'page', 'fst-settings', 'fst-dashboard', 'ShipTracker → Settings' ),

			array( 'invoices', 'customers', __( 'Invoices', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-invoices', self::PARENT, $tools . ' → Invoices' ),
			array( 'requests', 'customers', __( 'Requests', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-requests', self::PARENT, $tools . ' → Requests' ),
			array( 'lost-fish', 'customers', __( 'Lost Fish', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-lost-fish', self::PARENT, $tools . ' → Lost Fish' ),
			array( 'sticker-giveaway', 'customers', __( 'Sticker Giveaway', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-sticker-giveaway', self::PARENT, $tools . ' → Sticker Giveaway' ),
			array( 'lottery-draw', 'customers', __( 'Lottery Draw', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-lottery-draw', self::PARENT, $tools . ' → Lottery Draw' ),
			array( 'events', 'customers', __( 'Events (games, drawings, giveaways)', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-events', self::PARENT, 'Tools → FisHotel Events (the old plugin)' ),
			array( 'house-account', 'customers', __( 'House Account', 'fishotel-misc-plugin' ), 'page', 'fishotel-wallets', '', 'Group Orders → Batches → Wallets tab' ),

			array( 'clean-room', 'fish', __( 'Systems', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-clean-room', self::PARENT, $tools . ' → Clean Room' ),
			array( 'coming-soon', 'fish', __( 'Coming Soon', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-coming-soon', self::PARENT, $tools . ' → Coming Soon' ),
			array( 'product-checks', 'fish', __( 'Product checks', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-product-checks', self::PARENT, $tools . ' → Product checks' ),
			array( 'product-archive', 'fish', __( 'Product Archive', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-product-archive', self::PARENT, $tools . ' → Product Archive' ),
			array( 'zero-price', 'fish', __( 'Fish for sale at $0.00 (Master Fish Library)', 'fishotel-misc-plugin' ), 'cpt', 'fish_master', '', 'Group Orders → Supplier Stock → Fish Library' ),
			array( 'medication-store', 'fish', __( 'Medication Store', 'fishotel-misc-plugin' ), 'page', 'fishotel-medication-store', 'fishotel-theme', 'FisHotel Theme → Medication Store' ),

			array( 'theme', 'website', __( 'FisHotel Theme (website look)', 'fishotel-misc-plugin' ), 'page', 'fishotel-theme', 'fishotel-theme', 'FisHotel Theme → Theme home' ),
			array( 'announcer', 'website', __( 'Announcer (announcements)', 'fishotel-misc-plugin' ), 'own', 'edit.php?post_type=fishotel_announce', self::PARENT, $tools . ' → Announcer' ),
			array( 'visitor-stats', 'website', __( 'Visitor Stats', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-visitor-stats', self::PARENT, $tools . ' → Visitor Stats' ),
			array( 'snippets', 'website', __( 'FisHotel Snippets', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-snippets', self::PARENT, $tools . ' → FisHotel Snippets' ),

			array( 'health', 'tools', __( 'Health', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-health', self::PARENT, $tools . ' → Health' ),
			array( 'shop-app', 'tools', __( 'Shop App', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-shop-app', self::PARENT, $tools . ' → Shop App' ),
			array( 'theme-tools', 'tools', __( 'Theme tools', 'fishotel-misc-plugin' ), 'page', 'fishotel-tools', 'fishotel-theme', 'FisHotel Theme → Tools' ),
			array( 'med-listings', 'tools', __( 'Med listings (clean-up)', 'fishotel-misc-plugin' ), 'own', 'fishotel-misc-med-listings', self::PARENT, $tools . ' → Med listings' ),
			array( 'batch', 'tools', __( 'Batch Manager (old group orders, price import)', 'fishotel-misc-plugin' ), 'page', 'fishotel-batch-hq', 'fishotel-batch-hq', 'Group Orders → Batches' ),
		);

		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'key'    => $r[0],
				'group'  => $r[1],
				'label'  => $r[2],
				'kind'   => $r[3],
				'slug'   => $r[4],
				'parent' => $r[5],
				// Misc's own "Ship Day" link for a Batch Manager before 10.34 (Today, class-today.php) is the Ship Day row.
				'alt'    => 'ship-day' === $r[0] ? array( 'admin.php?page=fishotel-invoicing&tab=ship-day' ) : array(),
				'old'    => $r[6],
				// The entry's own capability on top of its page's. The Master Fish Library opens for anyone who
				// may edit posts, but its "Fish for sale at $0.00" list shows to admins only, so the entry is
				// theirs (shop managers can still open the library by its address, as today).
				'cap'    => 'zero-price' === $r[0] ? 'manage_options' : '',
			);
		}
		return $out;
	}

	/**
	 * One entry by key (null when there is none).
	 *
	 * @param string $key Entry key.
	 * @return array|null
	 */
	public static function entry( $key ) {
		foreach ( self::entries() as $e ) {
			if ( $key === $e['key'] ) {
				return $e;
			}
		}
		return null;
	}

	/**
	 * What the entry's menu row holds as its address (the row's [2]).
	 *
	 * @param array $entry An entry.
	 * @return string
	 */
	public static function target( array $entry ) {
		if ( 'cpt' === $entry['kind'] ) {
			return 'edit.php?post_type=' . $entry['slug'];
		}
		if ( 'page' === $entry['kind'] ) {
			return 'admin.php?page=' . $entry['slug'];
		}
		return $entry['slug'];
	}

	/**
	 * The address an entry opens, relative to wp-admin.
	 *
	 * @param array $entry An entry.
	 * @return string
	 */
	public static function url( array $entry ) {
		$target = self::target( $entry );
		return false !== strpos( $target, '.php' ) ? $target : 'admin.php?page=' . $target;
	}

	/**
	 * Pages with no entry of their own, and the entry that lights for them.
	 *
	 * @return array<string, string> Page slug => entry key.
	 */
	public static function light_pages() {
		$out = array();
		foreach ( array( 'fishotel-homepage', 'fishotel-shop', 'fishotel-product', 'fishotel-cart', 'fishotel-checkout', 'fishotel-account', 'fishotel-faq', 'fishotel-about', 'fishotel-contacts', 'fishotel-newsletter', 'fishotel-placeholders', 'fishotel-branding' ) as $slug ) {
			$out[ $slug ] = 'theme';
		}
		foreach ( array( 'fishotel-arrival-entry', 'fishotel-invoicing', 'fishotel-sourcing', 'fishotel-hotel-program', 'fishotel-casino', 'fishotel-guide', 'fishotel-arcade', 'fishotel-batch-settings', 'fishotel-batch-orders', 'fishotel-order-summary', 'fishotel-sync', 'fishotel-northstar' ) as $slug ) {
			$out[ $slug ] = 'batch';
		}
		return $out;
	}

	/**
	 * Every page slug the map knows under the three hidden menus (an entry,
	 * a page that lights an entry, or a hidden menu itself). A page a later
	 * release adds there is not in this list (Builder::extras()).
	 *
	 * @return string[]
	 */
	public static function known_slugs() {
		$out = array_merge( self::HIDE, array_keys( self::light_pages() ) );
		foreach ( self::entries() as $e ) {
			$out[] = $e['slug'];
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Post-type screens (list, new, edit) and the entry that lights.
	 *
	 * @return array<string, string> Post type => entry key.
	 */
	public static function light_types() {
		return array(
			'fish_master'       => 'zero-price',
			'fish_batch'        => 'batch',
			'fish_request'      => 'batch',
			'fishotel_sticker'  => 'batch',
			'fishotel_announce' => 'announcer',
		);
	}

	/**
	 * The page-hook name WordPress registered a page under — the name
	 * get_plugin_page_hookname() gives, worked out from the old parent
	 * without asking the current request (which a hidden page would
	 * make depend on the screen being shown).
	 *
	 * @param string $slug             Page slug.
	 * @param string $parent           Old parent slug ('' = hidden page).
	 * @param array  $admin_page_hooks WordPress's $admin_page_hooks.
	 * @return string
	 */
	public static function hook_name( $slug, $parent, array $admin_page_hooks ) {
		if ( isset( $admin_page_hooks[ $slug ] ) ) {
			return 'toplevel_page_' . $slug;
		}
		if ( '' !== (string) $parent && isset( $admin_page_hooks[ $parent ] ) ) {
			return $admin_page_hooks[ $parent ] . '_page_' . $slug;
		}
		return 'admin_page_' . $slug;
	}
}
