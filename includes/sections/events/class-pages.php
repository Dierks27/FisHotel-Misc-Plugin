<?php
/**
 * The public pages:
 *
 *   /play/<slug>/        the event's game or wheel page (the old plugin's
 *                        file, its placeholders filled the same way);
 *                        /play/fishmas/ sends people on to /play/frenzy/
 *   /giveaways/          every event and record (also [fishotel_giveaways])
 *   /giveaways/<key>/    one record: a finished or archived drawing, or a
 *                        game's standings; an unknown key is a 404
 *   /giveaways/<event>/[<contest>/]  an event of events as modules and its
 *                        contests (Core\Event_Pages; asked first)
 *
 * Without pretty permalinks the same pages answer ?fhe_event=<slug> and
 * ?fhe_giveaways=list|<key>[&fhe_contest=<contest>]. Only screen names are printed, escaped.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Class Pages
 */
class Pages {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( self::class, 'rewrite' ) );
		add_filter( 'query_vars', array( self::class, 'query_vars' ) );
		add_filter( 'request', array( self::class, 'request' ) );
		add_action( 'template_redirect', array( self::class, 'serve' ) );
		add_shortcode( 'fishotel_giveaways', array( self::class, 'shortcode' ) );
	}

	/**
	 * The addresses (the old plugin's, then the Giveaways ones).
	 */
	public static function rewrite() {
		add_rewrite_rule( '^play/([a-z0-9-]+)/?$', 'index.php?fhe_event=$matches[1]', 'top' );
		add_rewrite_rule( '^giveaways/?$', 'index.php?fhe_giveaways=list', 'top' );
		add_rewrite_rule( '^giveaways/([a-z0-9-]+)/([a-z0-9-]+)/?$', 'index.php?fhe_giveaways=$matches[1]&fhe_contest=$matches[2]', 'top' );
		add_rewrite_rule( '^giveaways/([a-z0-9-]+)/?$', 'index.php?fhe_giveaways=$matches[1]', 'top' );
	}

	/**
	 * The query vars.
	 *
	 * @param array $v Vars.
	 * @return array
	 */
	public static function query_vars( $v ) {
		$v[] = 'fhe_event';
		$v[] = 'fhe_giveaways';
		$v[] = 'fhe_contest';
		return $v;
	}

	/**
	 * request: /giveaways/<x>/<y>/ where <x> is no event is left to
	 * WordPress as the page at that path (a page two levels under a
	 * "giveaways" page keeps working; with none, WordPress's own 404).
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function request( $vars ) {
		if ( ! is_array( $vars ) || ! isset( $vars['fhe_giveaways'], $vars['fhe_contest'] ) ) {
			return $vars;
		}
		$x = (string) $vars['fhe_giveaways'];
		$y = (string) $vars['fhe_contest'];
		if ( '' === $y || Core\Contest_Store::event_by_short( $x ) ) {
			return $vars;
		}
		unset( $vars['fhe_giveaways'], $vars['fhe_contest'] );
		$vars['pagename'] = 'giveaways/' . $x . '/' . $y;
		return $vars;
	}

	/**
	 * Whether pretty addresses are on.
	 *
	 * @return bool
	 */
	private static function pretty() {
		return (bool) get_option( 'permalink_structure' );
	}

	/**
	 * An event's page.
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	public static function play_url( $slug ) {
		return self::pretty() ? home_url( '/play/' . $slug . '/' ) : add_query_arg( 'fhe_event', $slug, home_url( '/' ) );
	}

	/**
	 * A record's page ('' = the list).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function record_url( $key = '' ) {
		if ( self::pretty() ) {
			return home_url( '/giveaways/' . ( '' !== $key ? $key . '/' : '' ) );
		}
		return add_query_arg( 'fhe_giveaways', '' !== $key ? $key : 'list', home_url( '/' ) );
	}

	/**
	 * An event's page (events as modules).
	 *
	 * @param string $short The event's web address word.
	 * @return string
	 */
	public static function event_url( $short ) {
		return self::record_url( (string) $short );
	}

	/**
	 * A contest's page (#watch replays its reveal).
	 *
	 * @param string $event_short   The event's word.
	 * @param string $contest_short The contest's word.
	 * @return string
	 */
	public static function contest_url( $event_short, $contest_short ) {
		if ( self::pretty() ) {
			return home_url( '/giveaways/' . $event_short . '/' . $contest_short . '/' );
		}
		return add_query_arg(
			array(
				'fhe_giveaways' => $event_short,
				'fhe_contest'   => $contest_short,
			),
			home_url( '/' )
		);
	}

	/**
	 * template_redirect: serve our pages.
	 */
	public static function serve() {
		$slug = get_query_var( 'fhe_event' );
		if ( $slug ) {
			self::serve_play( (string) $slug );
			return;
		}
		$key = get_query_var( 'fhe_giveaways' );
		if ( $key ) {
			self::serve_giveaways( (string) $key );
			return;
		}
		// A page holding [fishotel_giveaways] shows winners: never cached.
		$post = is_singular() ? get_post() : null;
		if ( $post && has_shortcode( (string) $post->post_content, 'fishotel_giveaways' ) ) {
			nocache_headers();
		}
	}

	/**
	 * A 404 the theme draws.
	 */
	private static function not_found() {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
	}

	/**
	 * /play/<slug>/ — exactly as the old plugin served it.
	 *
	 * @param string $slug Slug.
	 */
	public static function serve_play( $slug ) {
		if ( 'fishmas' === $slug && ! Catalog::get( 'fishmas' ) ) {
			wp_safe_redirect( home_url( '/play/frenzy/' ), 301 ); // The old link.
			exit;
		}
		$ev = Catalog::get( $slug );
		if ( ! $ev ) {
			self::not_found();
			return;
		}
		$path = Catalog::file_path( $ev );
		if ( '' === $path ) {
			wp_die( esc_html__( 'This event is not set up yet.', 'fishotel-misc-plugin' ) );
		}
		$html = self::fill( (string) file_get_contents( $path ), $slug, $ev ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a file shipped with the plugin.
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		status_header( 200 );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a static file shipped with the plugin; every value put in is escaped.
		exit;
	}

	/**
	 * Fill a game page's placeholders as the old plugin did.
	 *
	 * @param string $html Page.
	 * @param string $slug Slug.
	 * @param array  $ev   Event.
	 * @return string
	 */
	public static function fill( $html, $slug, array $ev ) {
		$can  = current_user_can( Events::CAP );
		$html = str_replace( '__FHE_API__', esc_url_raw( rest_url( Api::NS . '/' . $slug ) ), $html );
		$html = str_replace( '__FHE_NONCE__', $can ? wp_create_nonce( 'wp_rest' ) : '', $html );
		$html = str_replace( '__FHE_ADMIN__', $can ? '1' : '', $html );
		$html = str_replace( '__FHE_SERIES__', esc_html( Catalog::series() ), $html );
		$html = str_replace( '__FHE_TITLE__', esc_html( (string) $ev['title'] ), $html );
		$html = str_replace( '__FHE_PRIZE__', esc_html( (string) ( $ev['prize'] ?? '' ) ), $html );
		$html = str_replace( '__FHE_GIVEAWAYS__', esc_url( self::record_url() ), $html );
		if ( 'wheel' === Catalog::type( $ev ) ) {
			$words = Catalog::wheel_words( $ev );
			$html  = str_replace( '__FHE_KICKER__', esc_html( $words['kicker'] ), $html );
			$html  = str_replace( '__FHE_TAG__', esc_html( $words['tag'] ), $html );
			$html  = str_replace( '__FHE_CHEER__', esc_html( $words['cheer'] ), $html );
			$html  = str_replace( '__FHE_WHEN__', esc_js( $words['when'] ), $html );
		}
		return $html;
	}

	/**
	 * /giveaways/ and /giveaways/<key>/ inside the theme's header and footer.
	 *
	 * @param string $key 'list' or a record key.
	 */
	public static function serve_giveaways( $key ) {
		$contest = (string) get_query_var( 'fhe_contest' );
		$ev      = Core\Event_Pages::serve( $key, $contest );
		if ( null !== $ev || '' !== $contest ) {
			// An event's page (served by Event_Pages, which sends no-cache and its files), or a 404.
			if ( null === $ev || null === $ev['html'] ) {
				self::not_found();
				return;
			}
			self::output( (string) $ev['title'], (string) $ev['html'], 'fhe-gw-page fhe-ev-main' );
			return;
		}
		if ( 'list' === $key ) {
			$html  = self::list_html();
			$title = __( 'Giveaways', 'fishotel-misc-plugin' );
		} else {
			$html  = self::record_html( $key );
			$title = self::record_title( $key );
		}
		if ( null === $html ) {
			self::not_found();
			return;
		}
		self::enqueue();
		self::output( $title, $html, 'fhe-gw-page' );
	}

	/**
	 * The page for /giveaways/<key>/[<contest>/] without sending it: null
	 * = a 404, else [ title, html ]. The same answer serve_giveaways() sends.
	 *
	 * @param string $key     'list', a record key or an event's word.
	 * @param string $contest A contest's word ('' = none).
	 * @return array|null
	 */
	public static function page_for( $key, $contest = '' ) {
		$ev = Core\Event_Pages::page( (string) $key, (string) $contest );
		if ( null !== $ev ) {
			return null === $ev['html'] ? null : array(
				'title' => (string) $ev['title'],
				'html'  => (string) $ev['html'],
				'theme' => (string) $ev['theme'],
			);
		}
		if ( '' !== (string) $contest ) {
			return null;
		}
		$html = 'list' === $key ? self::list_html() : self::record_html( $key );
		return null === $html ? null : array(
			'title' => 'list' === $key ? __( 'Giveaways', 'fishotel-misc-plugin' ) : self::record_title( $key ),
			'html'  => $html,
		);
	}

	/**
	 * Send a page inside the theme's header and footer.
	 *
	 * @param string $title Title.
	 * @param string $html  HTML (built from escaped parts).
	 * @param string $main  The main element's classes.
	 */
	private static function output( $title, $html, $main ) {
		global $wp_query;
		$wp_query->is_404  = false;
		$wp_query->is_home = false;
		status_header( 200 );
		nocache_headers();
		add_filter(
			'pre_get_document_title',
			function () use ( $title ) {
				return $title . ' – ' . get_bloginfo( 'name' );
			}
		);
		get_header();
		echo '<main id="main" class="' . esc_attr( $main ) . '">' . $html . '</main>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
		get_footer();
		exit;
	}

	/**
	 * The stylesheet.
	 */
	public static function enqueue() {
		wp_enqueue_style( 'fishotel-giveaways', Events::url() . 'css/giveaways.css', array(), FISHOTEL_MISC_VERSION );
	}

	/**
	 * [fishotel_giveaways].
	 *
	 * @return string
	 */
	public static function shortcode() {
		self::enqueue();
		return self::list_html();
	}

	/**
	 * Names as a sentence-safe, escaped list.
	 *
	 * @param string[] $names Names.
	 * @return string
	 */
	private static function names( array $names ) {
		return implode( ', ', array_map( 'esc_html', $names ) );
	}

	/**
	 * A count in words.
	 *
	 * @param int    $n    Number.
	 * @param string $one  One.
	 * @param string $many Many.
	 * @return string
	 */
	private static function count( $n, $one, $many ) {
		return (int) $n . ' ' . ( 1 === (int) $n ? $one : $many );
	}

	/**
	 * The list page.
	 *
	 * @return string HTML.
	 */
	public static function list_html() {
		$groups = Giveaways::groups( Giveaways::cards() );
		$heads  = array(
			'open'  => __( 'Open now', 'fishotel-misc-plugin' ),
			'drawn' => __( 'Drawn', 'fishotel-misc-plugin' ),
			'past'  => __( 'Past', 'fishotel-misc-plugin' ),
		);
		$empty  = array(
			'open'  => __( 'Nothing is open right now. Check back soon.', 'fishotel-misc-plugin' ),
			'drawn' => __( 'No winners drawn yet.', 'fishotel-misc-plugin' ),
			'past'  => __( 'Nothing on record yet.', 'fishotel-misc-plugin' ),
		);
		$events = Core\Event_Pages::list_cards(); // Public events' cards, first in their group (none: today's HTML).
		if ( $events['open'] || $events['drawn'] || $events['past'] ) {
			// An event's winners are on its own card, which may sit under "Open now".
			$empty['drawn'] = __( 'No other drawing is drawn yet. Each event\'s winners are on its card.', 'fishotel-misc-plugin' );
		}
		$out    = '<div class="fhe-gw">';
		$out   .= '<header class="fhe-gw-head"><p class="fhe-gw-kicker">' . esc_html__( 'The FisHotel', 'fishotel-misc-plugin' ) . '</p><h1>' . esc_html__( 'Giveaways', 'fishotel-misc-plugin' ) . '</h1><p class="fhe-gw-lede">' . esc_html__( 'Every game, drawing and winner, kept here for good.', 'fishotel-misc-plugin' ) . '</p></header>';
		foreach ( $groups as $g => $cards ) {
			$out .= '<section class="fhe-gw-group fhe-gw-' . esc_attr( $g ) . '"><h2>' . esc_html( $heads[ $g ] ) . '</h2>';
			if ( ! $cards && ! $events[ $g ] ) {
				$out .= '<p class="fhe-gw-none">' . esc_html( $empty[ $g ] ) . '</p></section>';
				continue;
			}
			$out .= '<div class="fhe-gw-cards">' . implode( '', $events[ $g ] );
			foreach ( $cards as $c ) {
				$out .= self::card_html( $c );
			}
			$out .= '</div></section>';
		}
		return $out . '</div>';
	}

	/**
	 * One card.
	 *
	 * @param array $c Card.
	 * @return string
	 */
	private static function card_html( array $c ) {
		$kind = 'drawing' === $c['kind'] ? __( 'Drawing', 'fishotel-misc-plugin' ) : __( 'Game', 'fishotel-misc-plugin' );
		$out  = '<article class="fhe-gw-card"><p class="fhe-gw-kind">' . esc_html( $kind ) . '</p>';
		$out .= '<h3><a href="' . esc_url( 'open' === $c['group'] ? $c['url'] : ( '' !== $c['record'] ? $c['record'] : $c['url'] ) ) . '">' . esc_html( $c['title'] ) . '</a></h3>';
		if ( '' !== $c['prize'] ) {
			$out .= '<p class="fhe-gw-prize">' . esc_html__( 'Prize:', 'fishotel-misc-plugin' ) . ' ' . esc_html( $c['prize'] ) . '</p>';
		}
		if ( $c['winners'] ) {
			$out .= '<p class="fhe-gw-winner">' . esc_html( _n( 'Winner:', 'Winners:', count( $c['winners'] ), 'fishotel-misc-plugin' ) ) . ' <strong>' . self::names( $c['winners'] ) . '</strong></p>';
		}
		$meta = array();
		if ( '' !== $c['time'] ) {
			$meta[] = esc_html( \FisHotel\Misc\Dates::us( substr( $c['time'], 0, 10 ) ) );
		}
		if ( $c['people'] > 0 ) {
			$meta[] = esc_html(
				'drawing' === $c['kind']
					? self::count( $c['people'], __( 'person entered', 'fishotel-misc-plugin' ), __( 'people entered', 'fishotel-misc-plugin' ) )
					: self::count( $c['people'], __( 'player', 'fishotel-misc-plugin' ), __( 'players', 'fishotel-misc-plugin' ) )
			);
		}
		if ( $meta ) {
			$out .= '<p class="fhe-gw-meta">' . implode( ' · ', $meta ) . '</p>';
		}
		$links = array();
		if ( 'open' === $c['group'] ) {
			$links[] = '<a class="fhe-gw-go" href="' . esc_url( $c['url'] ) . '">' . esc_html( 'drawing' === $c['kind'] ? __( 'The drawing is live here', 'fishotel-misc-plugin' ) : __( 'Play now', 'fishotel-misc-plugin' ) ) . '</a>';
			if ( '' !== $c['record'] ) {
				$links[] = '<a href="' . esc_url( $c['record'] ) . '">' . esc_html__( 'Earlier winners on record', 'fishotel-misc-plugin' ) . '</a>';
			}
		} elseif ( '' !== $c['record'] ) {
			$links[] = '<a class="fhe-gw-go" href="' . esc_url( $c['record'] ) . '">' . esc_html__( 'See the record', 'fishotel-misc-plugin' ) . '</a>';
		}
		if ( $links ) {
			$out .= '<p class="fhe-gw-links">' . implode( ' ', $links ) . '</p>';
		}
		return $out . '</article>';
	}

	/**
	 * A record's title (for the browser tab).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function record_title( $key ) {
		$item = Store::archive_item( $key );
		if ( $item ) {
			return (string) $item['title'];
		}
		$ev = Catalog::get( $key );
		return $ev ? (string) $ev['title'] : __( 'Giveaways', 'fishotel-misc-plugin' );
	}

	/**
	 * A record page (null = no such record: a 404).
	 *
	 * @param string $key 'record-N' or an event slug.
	 * @return string|null HTML.
	 */
	public static function record_html( $key ) {
		$key = (string) $key;
		if ( '' === $key || ! preg_match( '/^[a-z0-9-]+$/', $key ) ) {
			return null;
		}
		$item = Store::archive_item( $key );
		if ( $item ) {
			return self::record_page( $item, true );
		}
		$ev = Catalog::get( $key );
		if ( ! $ev ) {
			return null;
		}
		if ( 'wheel' === Catalog::type( $ev ) ) {
			$w = Store::wheel( $key );
			if ( ! $w['history'] ) {
				return null;
			}
			$last = end( $w['history'] );
			return self::record_page(
				array(
					'kind'          => 'drawing',
					'slug'          => $key,
					'title'         => (string) $ev['title'],
					'prize'         => (string) ( $ev['prize'] ?? '' ),
					'drawn_at'      => (string) $last['time'],
					'people'        => count( $w['entries'] ),
					'entries_total' => Wheel::total( $w['entries'] ),
					'history'       => $w['history'],
					'winner'        => $w['result'] ? (string) $w['result']['winner'] : '',
				),
				false
			);
		}
		$rec  = Store::record( $key );
		$open = Store::is_open( $key );
		$top  = array();
		if ( $rec && ! $open ) {
			$top = (array) $rec['standings'];
		} else {
			foreach ( Store::standings( $key, Store::RECORD_TOP ) as $r ) {
				$top[] = array(
					'name'  => $r['name'],
					'score' => $r['score'],
				);
			}
		}
		return self::record_page(
			array(
				'kind'      => 'game',
				'slug'      => $key,
				'title'     => (string) $ev['title'],
				'prize'     => (string) ( $ev['prize'] ?? '' ),
				'closed_at' => $rec && ! $open ? (string) $rec['closed_at'] : '',
				'people'    => $rec && ! $open ? (int) ( $rec['players'] ?? count( $top ) ) : Store::players( $key ),
				'standings' => $top,
				'winners'   => $rec && ! $open ? (array) $rec['winners'] : array(),
				'how'       => $rec && ! $open ? (string) $rec['how'] : '',
				'open'      => $open,
			),
			false
		);
	}

	/**
	 * One record, drawn.
	 *
	 * @param array $r        Record.
	 * @param bool  $archived From the archive.
	 * @return string
	 */
	private static function record_page( array $r, $archived ) {
		$out  = '<div class="fhe-gw fhe-gw-record">';
		$out .= '<p class="fhe-gw-back"><a href="' . esc_url( self::record_url() ) . '">← ' . esc_html__( 'All giveaways', 'fishotel-misc-plugin' ) . '</a></p>';
		$out .= '<header class="fhe-gw-head"><p class="fhe-gw-kicker">' . esc_html( 'drawing' === $r['kind'] ? __( 'Drawing', 'fishotel-misc-plugin' ) : __( 'Game', 'fishotel-misc-plugin' ) ) . '</p><h1>' . esc_html( $r['title'] ) . '</h1>';
		if ( '' !== (string) ( $r['prize'] ?? '' ) ) {
			$out .= '<p class="fhe-gw-lede">' . esc_html__( 'Prize:', 'fishotel-misc-plugin' ) . ' ' . esc_html( $r['prize'] ) . '</p>';
		}
		$out .= '</header>';

		$facts = array();
		if ( 'drawing' === $r['kind'] ) {
			if ( '' !== (string) ( $r['drawn_at'] ?? '' ) ) {
				$facts[] = esc_html__( 'Drawn', 'fishotel-misc-plugin' ) . ' ' . esc_html( Wheel::shown_time( $r['drawn_at'] ) );
			}
			$facts[] = esc_html( self::count( (int) $r['people'], __( 'person', 'fishotel-misc-plugin' ), __( 'people', 'fishotel-misc-plugin' ) ) . ' ' . __( 'entered', 'fishotel-misc-plugin' ) . ', ' . self::count( (int) ( $r['entries_total'] ?? 0 ), __( 'entry', 'fishotel-misc-plugin' ), __( 'entries', 'fishotel-misc-plugin' ) ) );
		} else {
			if ( '' !== (string) ( $r['closed_at'] ?? '' ) ) {
				$facts[] = esc_html__( 'Scores closed', 'fishotel-misc-plugin' ) . ' ' . esc_html( \FisHotel\Misc\Dates::us( substr( $r['closed_at'], 0, 10 ) ) );
			} elseif ( ! empty( $r['open'] ) ) {
				$facts[] = '<a href="' . esc_url( self::play_url( $r['slug'] ) ) . '">' . esc_html__( 'Still open — play now', 'fishotel-misc-plugin' ) . '</a>';
			}
			$facts[] = esc_html( self::count( (int) $r['people'], __( 'player', 'fishotel-misc-plugin' ), __( 'players', 'fishotel-misc-plugin' ) ) );
		}
		if ( $archived && '' !== (string) ( $r['archived_at'] ?? '' ) ) {
			$facts[] = esc_html__( 'Kept on record', 'fishotel-misc-plugin' ) . ' ' . esc_html( \FisHotel\Misc\Dates::us( substr( $r['archived_at'], 0, 10 ) ) );
		}
		$out .= '<p class="fhe-gw-meta">' . implode( ' · ', $facts ) . '</p>';

		if ( 'drawing' === $r['kind'] ) {
			$lines = Wheel::lines( $r );
			if ( '' !== (string) ( $r['winner'] ?? '' ) ) {
				$out .= '<p class="fhe-gw-winner fhe-gw-big">' . esc_html__( 'Winner:', 'fishotel-misc-plugin' ) . ' <strong>' . esc_html( $r['winner'] ) . '</strong></p>';
			}
			$out .= '<h2>' . esc_html__( 'Every draw', 'fishotel-misc-plugin' ) . '</h2>';
			$out .= $lines ? '<ol class="fhe-gw-lines"><li>' . implode( '</li><li>', array_map( 'esc_html', $lines ) ) . '</li></ol>' : '<p class="fhe-gw-none">' . esc_html__( 'No winner was drawn.', 'fishotel-misc-plugin' ) . '</p>';
			if ( ! $archived ) {
				$out .= '<p class="fhe-gw-links"><a class="fhe-gw-go" href="' . esc_url( self::play_url( $r['slug'] ) ) . '">' . esc_html__( 'The drawing page', 'fishotel-misc-plugin' ) . '</a></p>';
			}
		} else {
			if ( ! empty( $r['winners'] ) ) {
				$out .= '<p class="fhe-gw-winner fhe-gw-big">' . esc_html( _n( 'Winner:', 'Winners:', count( $r['winners'] ), 'fishotel-misc-plugin' ) ) . ' <strong>' . self::names( (array) $r['winners'] ) . '</strong></p>';
			}
			if ( '' !== (string) ( $r['how'] ?? '' ) ) {
				$out .= '<p class="fhe-gw-how">' . esc_html__( 'How the winner was decided:', 'fishotel-misc-plugin' ) . ' ' . esc_html( $r['how'] ) . '</p>';
			}
			$out .= '<h2>' . esc_html( ! empty( $r['open'] ) ? __( 'Standings so far', 'fishotel-misc-plugin' ) : __( 'Final standings', 'fishotel-misc-plugin' ) ) . '</h2>';
			if ( ! $r['standings'] ) {
				$out .= '<p class="fhe-gw-none">' . esc_html__( 'No scores.', 'fishotel-misc-plugin' ) . '</p>';
			} else {
				$out .= '<ol class="fhe-gw-board">';
				foreach ( (array) $r['standings'] as $s ) {
					$out .= '<li><span>' . esc_html( $s['name'] ) . '</span><b>' . (int) $s['score'] . '</b></li>';
				}
				$out .= '</ol><p class="fhe-gw-note">' . esc_html__( 'Best score each, top 25.', 'fishotel-misc-plugin' ) . '</p>';
			}
		}
		return $out . '</div>';
	}
}
