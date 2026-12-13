<?php
/**
 * Events section — forum games, prize drawings and the public record of
 * every giveaway. It carries the whole job of the small standalone plugin
 * "FisHotel Events" (1.2.0): the same pages at /play/<slug>/, the same
 * REST routes (fishotel-events/v1/<slug>/board|start|submit|wheel|spin)
 * with the same guards, the same table ({prefix}fhe_scores) and the same
 * options (fhe_closed, fhe_wheel_<slug>), read in place. On top of that:
 * every spin is kept (a drawing's history), "Pick another winner" with a
 * reason, archived drawings, a closed game's final standings, drawings
 * the owner adds without code, and the public Giveaways page.
 *
 * NEVER TWO AT ONCE: while the old plugin is loaded (its fhe_events()
 * exists, or its plugin file is active) this section registers nothing on
 * the site — no route, no address, no rule, no shortcode — and shows one
 * notice on its own screen and on the Plugins screen. The moment the old
 * plugin is switched off it takes over; the rewrite rules are flushed once
 * on the next admin load (a stored marker, RULES_OPTION).
 *
 *   class-catalog.php    the events: two built in (filter fhe_events) + the owner's drawings
 *   class-store.php      the table and the options, adopted in place; records and the archive
 *   class-wheel.php      the drawing rules: entrants, draw, history, pick another (pure)
 *   class-giveaways.php  the Giveaways cards and their groups (pure)
 *   class-api.php        the REST routes and their guards
 *   class-pages.php      /play/<slug>/, /giveaways/, [fishotel_giveaways]
 *   class-admin.php      FisHotel Tools → Events
 *   games/               the two game pages, moved in as they were
 *   core/                events as modules: the kind interface, the record,
 *                        the writes (Contest_Store), the registry of the
 *                        kinds/, styles/ and themes/ folders, the public view
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Class Events
 */
class Events {

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const MENU_SLUG = 'fishotel-misc-events';

	/**
	 * Who runs the events (the old plugin's capability).
	 *
	 * @var string
	 */
	const CAP = 'manage_options';

	/**
	 * The old plugin's main file name (any folder).
	 *
	 * @var string
	 */
	const OLD_FILE = 'fishotel-events.php';

	/**
	 * The marker: which rules were flushed last.
	 *
	 * @var string
	 */
	const RULES_OPTION = 'fishotel_events_rules';

	/**
	 * Change when the section's addresses change, to flush once more.
	 *
	 * @var string
	 */
	const RULES_VERSION = 'events-2';

	/**
	 * Section path.
	 *
	 * @return string
	 */
	public static function path() {
		return FISHOTEL_MISC_PATH . 'includes/sections/events/';
	}

	/**
	 * Section URL.
	 *
	 * @return string
	 */
	public static function url() {
		return FISHOTEL_MISC_URL . 'includes/sections/events/';
	}

	/**
	 * Section metadata for the Section Manager.
	 *
	 * @return array{name: string, description: string, icon: string}
	 */
	public static function get_section_info() {
		return array(
			'name'        => __( 'Events', 'fishotel-misc-plugin' ),
			'description' => __( 'Forum games with a leaderboard, prize drawings on a wheel, and a public Giveaways page that keeps every winner on record.', 'fishotel-misc-plugin' ),
			'icon'        => 'dashicons-awards',
		);
	}

	/**
	 * Load the classes (no hooks).
	 */
	public static function load() {
		foreach ( array( 'catalog', 'wheel', 'store', 'giveaways', 'api', 'pages' ) as $f ) {
			require_once self::path() . 'class-' . $f . '.php';
		}
		// The core of events as modules (no hooks): the kind interface first.
		require_once self::path() . 'core/interface-kind.php';
		$core = glob( self::path() . 'core/*.php' );
		$core = is_array( $core ) ? $core : array();
		sort( $core );
		foreach ( $core as $file ) {
			require_once $file;
		}
	}

	/**
	 * Whether the old standalone plugin is loaded or switched on.
	 *
	 * @return bool
	 */
	public static function old_plugin_active() {
		if ( function_exists( 'fhe_events' ) ) {
			return true;
		}
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( is_string( $file ) && self::OLD_FILE === basename( $file ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Boot when switched on.
	 */
	public static function boot() {
		if ( self::old_plugin_active() ) {
			// Stand down: only the notice. Clear the marker so the first
			// admin load without the old plugin flushes the rules once.
			if ( is_admin() ) {
				add_action( 'admin_notices', array( self::class, 'plugins_notice' ) );
				add_action( 'admin_init', array( self::class, 'forget_rules' ) );
			}
			return;
		}

		self::load();
		Api::init();
		Pages::init();
		Core\Registry::boot();

		if ( is_admin() ) {
			add_action( 'admin_init', array( self::class, 'admin_init' ) );
			require_once self::path() . 'class-admin.php';
			Admin::init();
		}
	}

	/**
	 * Switched off: the section's rules are flushed away once on the next
	 * admin load (so /play/ and /giveaways/ are an ordinary 404, not the
	 * front page) and the marker removed, so switching it on flushes again.
	 */
	public static function boot_disabled() {
		if ( is_admin() && false !== get_option( self::RULES_OPTION, false ) ) {
			add_action( 'admin_init', array( self::class, 'drop_rules' ) );
		}
	}

	/**
	 * Flush without the section's rules, once.
	 */
	public static function drop_rules() {
		if ( false === get_option( self::RULES_OPTION, false ) ) {
			return;
		}
		flush_rewrite_rules( false );
		delete_option( self::RULES_OPTION );
	}

	/**
	 * Admin load with the section in charge: the table if it is missing,
	 * and the rules flushed once (rules are added on init, before this).
	 * Both only while the marker is not current, so an ordinary admin
	 * load asks the database nothing.
	 */
	public static function admin_init() {
		if ( self::RULES_VERSION === get_option( self::RULES_OPTION ) ) {
			return;
		}
		Store::ensure_table();
		flush_rewrite_rules( false );
		update_option( self::RULES_OPTION, self::RULES_VERSION, true );
	}

	/**
	 * While the old plugin runs, the marker says the rules are not ours.
	 * The rules are flushed once then too, so the old plugin's own rules
	 * are saved without the section's (its activation may have saved ours).
	 */
	public static function forget_rules() {
		if ( 'old' !== get_option( self::RULES_OPTION ) ) {
			flush_rewrite_rules( false );
			update_option( self::RULES_OPTION, 'old', true );
		}
	}

	/**
	 * The one notice, in words.
	 *
	 * @return string HTML.
	 */
	public static function notice_html() {
		return '<p><strong>' . esc_html__( 'The built-in Events is ready.', 'fishotel-misc-plugin' ) . '</strong> '
			. esc_html__( 'The old "FisHotel Events" plugin is still switched on, so it keeps running the games and the wheel for now and this section does nothing.', 'fishotel-misc-plugin' ) . '</p>'
			. '<p>' . esc_html__( 'On the Plugins page, press Deactivate on "FisHotel Events". FisHotel Tools → Events takes over at once, at the same addresses, with every score and entrant kept (they stay in the same database table and settings).', 'fishotel-misc-plugin' ) . '</p>'
			. '<p>' . esc_html__( 'You may delete the old plugin afterwards: it has no clean-up step, so deleting it removes only its files — the scores, entrants and winners are kept.', 'fishotel-misc-plugin' ) . '</p>';
	}

	/**
	 * The notice on the Plugins screen while the old plugin runs.
	 */
	public static function plugins_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( self::CAP ) ) {
			return;
		}
		echo '<div class="notice notice-info">' . self::notice_html() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped strings.
	}

	/**
	 * The page under FisHotel Tools.
	 */
	public static function register_menu() {
		if ( self::old_plugin_active() ) {
			add_submenu_page( 'fishotel-misc', __( 'Events', 'fishotel-misc-plugin' ), __( 'Events', 'fishotel-misc-plugin' ), self::CAP, self::MENU_SLUG, array( self::class, 'render_standdown' ) );
			return;
		}
		self::load();
		require_once self::path() . 'class-admin.php';
		add_submenu_page( 'fishotel-misc', __( 'Events', 'fishotel-misc-plugin' ), __( 'Events', 'fishotel-misc-plugin' ), self::CAP, self::MENU_SLUG, array( Admin::class, 'render_page' ) );
	}

	/**
	 * The top of every owner screen: a FisHotel Tools page (its wrapper,
	 * the header card with the title and the version badge) whose
	 * WordPress elements the shared admin stylesheet paints in the Tools
	 * look (fishotel-misc-native), and the header end WordPress moves its
	 * notices below. Close it with '</div>'.
	 *
	 * @param string $classes More classes for the wrapper.
	 * @return string HTML.
	 */
	public static function page_open( $classes = '' ) {
		$classes = trim( 'wrap fishotel-misc-wrap fishotel-misc-native fishotel-events ' . $classes );
		return '<div class="' . esc_attr( $classes ) . '"><div class="fishotel-misc-header"><h1>' . esc_html__( 'Events', 'fishotel-misc-plugin' ) . '</h1><span class="version-badge">v' . esc_html( FISHOTEL_MISC_VERSION ) . '</span></div><hr class="wp-header-end">';
	}

	/**
	 * The screen while the old plugin runs: the notice only.
	 */
	public static function render_standdown() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		echo self::page_open() . '<div class="notice notice-info inline">' . self::notice_html() . '</div></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped strings.
	}
}
