<?php
/**
 * One FisHotel menu section — one "FisHotel" menu, sorted by job, in
 * place of FisHotel Tools, Group Orders, ShipTracker and FisHotel Theme,
 * with a "Where is it?" search box. Switched off by default; switched
 * off again, today's four menus are back on the next page.
 *
 * Nothing is moved for real: no page is registered again, so every page
 * keeps its address, its screen id, its capability and its hooks.
 *   admin_menu 9999  (after Batch Manager 20, the theme 20 and the
 *                    theme's Orders badge 999) the FisHotel Tools submenu
 *                    is rebuilt in job order (Builder), Misc's top menu is
 *                    labelled "FisHotel" and asks manage_woocommerce, and
 *                    Group Orders, ShipTracker and FisHotel Theme leave the
 *                    sidebar (remove_menu_page()). Only for people who can
 *                    manage the shop; everyone else keeps today's menus.
 *   parent_file /    the right FisHotel entry lights on another project's
 *   submenu_file     page and on post-type screens (after Batch Manager's
 *   9999             own priority-10 filter). WordPress reads the parent
 *                    back from $submenu right after the parent_file filter
 *                    (get_admin_page_parent()), so the page's own row under
 *                    its old, hidden parent is taken out for that moment
 *                    and put back on 'adminmenu', once the menu is drawn.
 *   admin_enqueue_scripts  the headings' CSS and the "Where is it?" box
 *                    with its word list (Where), filtered to the pages that
 *                    exist and that this person may open.
 *   fishotel_today_after_header / fishotel_misc_dashboard_after_header
 *                    the wide box on Today and Tools home, and on Tools
 *                    home the "Old place → new place" table.
 *
 * @package FisHotel\Misc\Sections\Menu
 */

namespace FisHotel\Misc\Sections\Menu;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-map.php';
require_once __DIR__ . '/class-builder.php';
require_once __DIR__ . '/class-where.php';

/**
 * Class Menu
 */
class Menu {

	/**
	 * Section slug (its folder and its switch).
	 *
	 * @var string
	 */
	const SLUG = 'menu';

	/**
	 * Whether this request's menu was rebuilt (the person can manage the shop).
	 *
	 * @var bool
	 */
	private static $active = false;

	/**
	 * Entries shown: key => the row address WordPress lights.
	 *
	 * @var array<string, string>
	 */
	private static $shown = array();

	/**
	 * Pages under the hidden menus that the map does not know (Builder::extras()).
	 *
	 * @var array
	 */
	private static $extras = array();

	/**
	 * The capability of each hidden top menu, read before it left $menu.
	 *
	 * @var array<string, string>
	 */
	private static $caps = array();

	/**
	 * The row address lit on this screen ('' = WordPress decides).
	 *
	 * @var string
	 */
	private static $lit = '';

	/**
	 * Rows taken out for the highlight, to put back.
	 *
	 * @var array
	 */
	private static $removed = array();

	/**
	 * Section base URL.
	 *
	 * @return string
	 */
	public static function url() {
		return FISHOTEL_MISC_URL . 'includes/sections/menu/';
	}

	/**
	 * Section metadata for the Section Manager.
	 *
	 * @return array{name: string, description: string, icon: string}
	 */
	public static function get_section_info() {
		return array(
			'name'        => __( 'One FisHotel menu', 'fishotel-misc-plugin' ),
			'description' => __( 'One "FisHotel" menu sorted by job, with a "Where is it?" search box, in place of FisHotel Tools, Group Orders, ShipTracker and FisHotel Theme.', 'fishotel-misc-plugin' ),
			'icon'        => 'dashicons-menu-alt',
		);
	}

	/**
	 * Boot the section when it is switched on.
	 */
	public static function boot() {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'rebuild' ), 9999 );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ), 9999 );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ), 9999 );
		add_action( 'adminmenu', array( __CLASS__, 'restore' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'fishotel_today_after_header', array( __CLASS__, 'today_box' ) );
		add_action( 'fishotel_misc_dashboard_after_header', array( __CLASS__, 'dashboard_box' ) );
	}

	/**
	 * admin_menu 9999: the one FisHotel menu.
	 */
	public static function rebuild() {
		global $menu, $submenu;

		self::$active  = false;
		self::$shown   = array();
		self::$caps    = array();
		self::$lit     = '';
		self::$removed = array();
		self::$extras  = array();

		if ( ! is_array( $menu ) || ! current_user_can( Map::TOP_CAP ) ) {
			return;
		}
		$top = null;
		foreach ( $menu as $k => $item ) {
			if ( isset( $item[2] ) && Map::PARENT === $item[2] ) {
				$top = $k;
				break;
			}
		}
		if ( null === $top ) {
			return;
		}

		$own    = isset( $submenu[ Map::PARENT ] ) && is_array( $submenu[ Map::PARENT ] ) ? $submenu[ Map::PARENT ] : array();
		$extras = Builder::extras( is_array( $submenu ) ? $submenu : array() );
		$out    = Builder::rows( $own, array( __CLASS__, 'entry_exists' ), array( __CLASS__, 'entry_cap' ), 'current_user_can', $extras );
		if ( ! $out['shown'] ) {
			return; // Nothing this person may open: today's menus stay.
		}

		$submenu[ Map::PARENT ] = $out['rows']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the point of the section.
		self::$shown            = $out['shown'];
		self::$extras           = $extras;

		$menu[ $top ][0] = __( 'FisHotel', 'fishotel-misc-plugin' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$menu[ $top ][1] = Map::TOP_CAP;
		$menu[ $top ][6] = 'dashicons-palmtree';

		foreach ( Map::HIDE as $slug ) {
			foreach ( $menu as $item ) {
				if ( isset( $item[2] ) && $slug === $item[2] ) {
					self::$caps[ $slug ] = (string) $item[1];
				}
			}
			remove_menu_page( $slug );
		}
		self::$active = true;
	}

	/**
	 * Whether an entry's page (or post type) is there.
	 *
	 * @param array $entry A Map entry (page or cpt).
	 * @return bool
	 */
	public static function entry_exists( array $entry ) {
		if ( 'cpt' === $entry['kind'] ) {
			$type = post_type_exists( $entry['slug'] ) ? get_post_type_object( $entry['slug'] ) : null;
			return $type && ! empty( $type->show_ui );
		}
		return self::page_exists( $entry['slug'], $entry['parent'] );
	}

	/**
	 * The capability an entry's page asks.
	 *
	 * @param array $entry A Map entry (page or cpt).
	 * @return string
	 */
	public static function entry_cap( array $entry ) {
		if ( 'cpt' === $entry['kind'] ) {
			$type = get_post_type_object( $entry['slug'] );
			return $type && isset( $type->cap->edit_posts ) ? (string) $type->cap->edit_posts : '';
		}
		return self::page_cap( $entry['slug'], $entry['parent'] );
	}

	/**
	 * Whether WordPress registered a page for this request (it registers a
	 * submenu page only for people who may open it).
	 *
	 * A hidden page (no parent, like Batch Manager's House Account) is named
	 * by WordPress after the parent of the page being shown —
	 * dashboard_page_fishotel-wallets on the Dashboard, woocommerce_page_… on
	 * Orders, admin_page_… on Today — so any "<prefix>_page_<slug>" counts.
	 *
	 * @param string $slug   Page slug.
	 * @param string $parent Old parent ('' = hidden page).
	 * @return bool
	 */
	public static function page_exists( $slug, $parent ) {
		global $admin_page_hooks, $_registered_pages;
		if ( ! is_array( $_registered_pages ) ) {
			return false;
		}
		$hooks = is_array( $admin_page_hooks ) ? $admin_page_hooks : array();
		if ( isset( $_registered_pages[ Map::hook_name( $slug, $parent, $hooks ) ] ) ) {
			return true;
		}
		if ( '' !== (string) $parent ) {
			return false;
		}
		$end = '_page_' . $slug;
		foreach ( array_keys( $_registered_pages ) as $hook ) {
			$hook = (string) $hook;
			if ( strlen( $hook ) > strlen( $end ) && substr( $hook, -strlen( $end ) ) === $end && false === strpos( substr( $hook, 0, -strlen( $end ) ), '_page_' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The capability a page was registered with: its row under the old
	 * parent, else its top menu, else manage_options.
	 *
	 * @param string $slug   Page slug.
	 * @param string $parent Old parent.
	 * @return string
	 */
	public static function page_cap( $slug, $parent ) {
		global $menu, $submenu;
		foreach ( array( (string) $parent, $slug ) as $p ) {
			if ( isset( $submenu[ $p ] ) && is_array( $submenu[ $p ] ) ) {
				foreach ( $submenu[ $p ] as $row ) {
					if ( isset( $row[2] ) && $slug === $row[2] ) {
						return (string) $row[1];
					}
				}
			}
		}
		foreach ( (array) $menu as $item ) {
			if ( isset( $item[2] ) && $slug === $item[2] ) {
				return (string) $item[1];
			}
		}
		return isset( self::$caps[ $slug ] ) ? self::$caps[ $slug ] : 'manage_options';
	}

	/**
	 * The FisHotel menu's parent key as WordPress holds it.
	 *
	 * @return string
	 */
	private static function real_parent() {
		global $_wp_real_parent_file;
		return isset( $_wp_real_parent_file[ Map::PARENT ] ) ? (string) $_wp_real_parent_file[ Map::PARENT ] : Map::PARENT;
	}

	/**
	 * parent_file 9999: FisHotel, on a page or post-type screen it lights.
	 *
	 * @param string $parent_file The parent WordPress would light.
	 * @return string
	 */
	public static function parent_file( $parent_file ) {
		global $plugin_page, $typenow;

		self::$lit = '';
		if ( ! self::$active ) {
			return $parent_file;
		}
		$target = Builder::light( isset( $plugin_page ) ? $plugin_page : '', isset( $typenow ) ? $typenow : '', self::$shown );
		if ( '' === $target ) {
			return $parent_file;
		}
		self::$lit = $target;
		if ( ! empty( $plugin_page ) && isset( $GLOBALS['submenu'] ) && is_array( $GLOBALS['submenu'] ) ) {
			list( $GLOBALS['submenu'], $removed ) = Builder::detach( $GLOBALS['submenu'], $plugin_page, self::real_parent() );
			self::$removed = array_merge( self::$removed, $removed );
		}
		return self::real_parent();
	}

	/**
	 * submenu_file 9999: the entry to light.
	 *
	 * @param string|null $submenu_file The entry WordPress would light.
	 * @return string|null
	 */
	public static function submenu_file( $submenu_file ) {
		return '' !== self::$lit ? self::$lit : $submenu_file;
	}

	/**
	 * adminmenu: the menu is drawn — put the rows taken out back.
	 */
	public static function restore() {
		if ( self::$removed && isset( $GLOBALS['submenu'] ) && is_array( $GLOBALS['submenu'] ) ) {
			$GLOBALS['submenu'] = Builder::reattach( $GLOBALS['submenu'], self::$removed ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
		self::$removed = array();
	}

	/**
	 * admin_enqueue_scripts: headings, the box and its word list.
	 *
	 * @param string $hook_suffix The screen.
	 */
	public static function enqueue( $hook_suffix = '' ) {
		unset( $hook_suffix );
		if ( ! self::$active ) {
			return;
		}
		wp_enqueue_style( 'fishotel-menu', self::url() . 'assets/menu.css', array(), FISHOTEL_MISC_VERSION );
		wp_add_inline_style( 'fishotel-menu', self::heading_css() );
		wp_enqueue_script( 'fishotel-menu', self::url() . 'assets/menu.js', array(), FISHOTEL_MISC_VERSION, true );
		$data = array(
			'rows' => Where::for_page( self::where_rows(), admin_url() ),
			'text' => array(
				'placeholder' => __( 'Where is it?', 'fishotel-misc-plugin' ),
				'label'       => __( 'Where is it? Find a FisHotel page by a word', 'fishotel-misc-plugin' ),
				'heading'     => __( 'Where is it?', 'fishotel-misc-plugin' ),
				'none'        => __( 'Nothing found. Try another word. WooCommerce\'s own menus (Orders, Customers, Products, Coupons) did not move.', 'fishotel-misc-plugin' ),
			),
		);
		wp_add_inline_script( 'fishotel-menu', 'window.fhWhere = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * One CSS rule per group heading.
	 *
	 * @return string
	 */
	private static function heading_css() {
		$css = '';
		foreach ( Map::groups() as $id => $title ) {
			$css .= '#adminmenu .wp-submenu li.fh-g-first.fh-g-' . $id . '::before{content:"' . addcslashes( self::css_text( $title ), "\"\\\n" ) . '"}' . "\n";
		}
		return $css;
	}

	/**
	 * The word list this person gets.
	 *
	 * @return array
	 */
	public static function where_rows() {
		$batch_ids = defined( 'FISHOTEL_VERSION' ) && version_compare( (string) FISHOTEL_VERSION, '10.41', '>=' );
		/**
		 * Filters the "Where is it?" word list. Add a row as
		 * array( 'label' => 'Gift cards', 'url' => 'admin.php?page=…',
		 * 'group' => 'WooCommerce', 'words' => 'gift, gift card',
		 * 'cap' => 'manage_woocommerce' ). The url is inside wp-admin.
		 *
		 * @param array $rows The rows.
		 */
		$rows    = apply_filters( 'fishotel_where_is_it', Where::rows( $batch_ids ) );
		$rows = is_array( $rows ) ? $rows : array();
		foreach ( self::$extras as $x ) {
			$name = trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) preg_replace( '#<span.*#s', '', $x['label'] ) ) ) );
			if ( '' !== $name ) {
				$rows[] = array(
					'label' => $name,
					'url'   => $x['target'],
					'group' => 'tools',
					'words' => array( $name, wp_strip_all_tags( $x['title'] ) ),
					'check' => array( 'entry', 'extra:' . $x['slug'] ),
				);
			}
		}
		$visible = Where::visible( $rows, array( __CLASS__, 'check_ok' ) );
		foreach ( $visible as $i => $r ) {
			if ( array( 'entry', 'ship-day' ) === $r['check'] && isset( self::$shown['ship-day'] ) && false !== strpos( self::$shown['ship-day'], '.php' ) ) {
				$visible[ $i ]['url'] = self::$shown['ship-day']; // Misc's old Ship Day link (Batch before 10.34).
			}
			if ( array( 'orders' ) === $r['check'] && self::page_exists( 'wc-orders', 'woocommerce' ) ) {
				$visible[ $i ]['url'] = 'admin.php?page=wc-orders'; // WooCommerce's order tables (HPOS).
			}
		}
		return $visible;
	}

	/**
	 * Whether a word-list row's page is there for this person.
	 *
	 * @param array $check The row's check.
	 * @return bool
	 */
	public static function check_ok( array $check ) {
		switch ( isset( $check[0] ) ? $check[0] : '' ) {
			case 'entry':
				return isset( $check[1] ) && isset( self::$shown[ $check[1] ] );
			case 'page':
				return isset( $check[1], $check[2] ) && self::page_exists( $check[1], $check[2] ) && current_user_can( self::page_cap( $check[1], $check[2] ) );
			case 'cpt':
				$type = isset( $check[1] ) && post_type_exists( $check[1] ) ? get_post_type_object( $check[1] ) : null;
				return $type && ! empty( $type->show_ui ) && current_user_can( $type->cap->edit_posts );
			case 'orders':
				return post_type_exists( 'shop_order' ) && current_user_can( 'edit_shop_orders' );
			case 'cap':
				return isset( $check[1] ) && is_string( $check[1] ) && '' !== $check[1] && current_user_can( $check[1] );
			case 'pickup':
				// Ship Day shows its pickups panel while Batch Manager's local pickup is switched on.
				return self::check_ok( array( 'page', 'fishotel-ship-day', Map::PARENT ) ) && class_exists( '\FisHotel_Pickup' ) && is_callable( array( '\FisHotel_Pickup', 'enabled' ) ) && (bool) \FisHotel_Pickup::enabled();
		}
		return false;
	}

	/**
	 * The wide box under the Today page's title.
	 */
	public static function today_box() {
		if ( self::$active ) {
			self::box( 'fh-where-today' );
		}
	}

	/**
	 * Tools home & on/off: the box, and the "Old place → new place" table.
	 */
	public static function dashboard_box() {
		if ( ! self::$active ) {
			return;
		}
		self::box( 'fh-where-home' );

		$tools  = __( 'FisHotel Tools', 'fishotel-misc-plugin' );
		$groups = Map::groups();
		$rows   = array();
		foreach ( Map::entries() as $e ) {
			if ( ! isset( self::$shown[ $e['key'] ] ) || $tools . ' → ' . $e['label'] === $e['old'] ) {
				continue; // Not in the menu, or the same name as before.
			}
			$rows[] = array( $e['old'], $groups[ $e['group'] ], $e['label'], Map::url( $e ) );
			if ( 'theme' === $e['key'] ) {
				$rows[] = array( __( 'FisHotel Theme → Homepage, Shop Page, Product Page, Cart Page, Checkout Page, My Account, FAQ, About, Contacts, Newsletter, Placeholders, Branding', 'fishotel-misc-plugin' ), $groups[ $e['group'] ], $e['label'] . ' ' . __( '(open its card)', 'fishotel-misc-plugin' ), Map::url( $e ) );
			}
			if ( 'batch' === $e['key'] ) {
				$rows[] = array( __( 'Group Orders → Group-order fish care, Group-order invoices, Supplier Stock, Postcards, Casino, Batch Guide, Arcade', 'fishotel-misc-plugin' ), $groups[ $e['group'] ], $e['label'] . ' ' . __( '(or type its name in "Where is it?")', 'fishotel-misc-plugin' ), Map::url( $e ) );
			}
		}
		?>
		<div class="fh-oldnew">
			<h2><?php esc_html_e( 'Menus moved: old place → new place', 'fishotel-misc-plugin' ); ?></h2>
			<p><?php esc_html_e( 'One FisHotel menu is on. Every page keeps its address. Steps that name an old menu still lead to the same page: find it here or type a word in "Where is it?". On any other page, point at FisHotel in the sidebar, then type in the "Where is it?" box at the top of the list that opens. Switch "One FisHotel menu" off below (last group, SITE) to get the old menus back.', 'fishotel-misc-plugin' ); ?></p>
			<table>
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Old place', 'fishotel-misc-plugin' ); ?></th>
						<th scope="col"><?php esc_html_e( 'New place', 'fishotel-misc-plugin' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $r ) : ?>
						<tr>
							<td><?php echo esc_html( $r[0] ); ?></td>
							<td><a href="<?php echo esc_url( admin_url( $r[3] ) ); ?>"><?php echo esc_html( 'FisHotel › ' . $r[1] . ' › ' . $r[2] ); ?></a></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="fh-oldnew-note"><?php esc_html_e( 'Every other FisHotel Tools page keeps its name; it is now under FisHotel.', 'fishotel-misc-plugin' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Plain words for a CSS string (the headings are plain words; this
	 * only guards against a translation with markup in it).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function css_text( $text ) {
		return trim( (string) preg_replace( '/[<>{}]/', '', (string) $text ) );
	}

	/**
	 * A wide "Where is it?" box.
	 *
	 * @param string $id The input's id.
	 */
	private static function box( $id ) {
		?>
		<div class="fh-where-page">
			<label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Where is it?', 'fishotel-misc-plugin' ); ?></label>
			<input type="search" id="<?php echo esc_attr( $id ); ?>" class="fh-where-input" autocomplete="off" placeholder="<?php echo esc_attr__( 'Type a word, e.g. holidays, pickup, sticker', 'fishotel-misc-plugin' ); ?>">
		</div>
		<?php
	}
}

