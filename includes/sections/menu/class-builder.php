<?php
/**
 * One FisHotel menu — builds the FisHotel submenu from the map, and works
 * out which entry lights on a page. Pure: it takes WordPress's rows and
 * three small callbacks (does the page exist, which capability does it
 * ask, may this person use it) and gives rows back.
 *
 * Rules:
 *   - An entry shows only when its page exists and the person may open it
 *     (no "Sorry, you are not allowed…" links when Batch Manager,
 *     ShipTracker or the theme is off).
 *   - Misc's own rows are never dropped (WordPress would refuse the page):
 *     a row the map places gets its new label (a count bubble kept); a
 *     second row for the same entry stays, hidden (class fh-menu-hidden);
 *     a row the map does not know yet stays visible at the end of
 *     Settings & tools.
 *   - The first row of each group carries fh-g-first, where CSS draws the
 *     grey heading (a fake heading row would become the top menu's link).
 *
 * @package FisHotel\Misc\Sections\Menu
 */

namespace FisHotel\Misc\Sections\Menu;

defined( 'ABSPATH' ) || exit;

/**
 * Class Builder
 */
class Builder {

	/**
	 * The hidden-row class.
	 *
	 * @var string
	 */
	const HIDDEN = 'fh-menu-hidden';

	/**
	 * The new FisHotel submenu.
	 *
	 * @param array    $own    WordPress's rows for FisHotel Tools today (only
	 *                         those the person may open: WordPress leaves the
	 *                         others out).
	 * @param callable $exists fn( array $entry ): bool — for page / cpt entries.
	 * @param callable $cap_of fn( array $entry ): string — their capability.
	 * @param callable $can    fn( string $cap ): bool — the person may.
	 * @return array{rows: array, shown: array<string, string>} rows in menu
	 *         order; shown = entry key => the row address WordPress lights.
	 */
	public static function rows( array $own, $exists, $cap_of, $can ) {
		$own    = array_values( $own );
		$used   = array();
		$groups = array_fill_keys( array_keys( Map::groups() ), array() );
		$shown  = array();

		foreach ( Map::entries() as $e ) {
			$row = null;
			if ( 'own' === $e['kind'] ) {
				foreach ( array_merge( array( $e['slug'] ), $e['alt'] ) as $slug ) {
					foreach ( $own as $i => $r ) {
						if ( ! isset( $used[ $i ] ) && isset( $r[2] ) && $slug === $r[2] ) {
							$row        = $r;
							$used[ $i ] = true;
							$row[0]     = $e['label'] . self::bubble( (string) $r[0] );
							break 2;
						}
					}
				}
			} elseif ( call_user_func( $exists, $e ) ) {
				$cap = (string) call_user_func( $cap_of, $e );
				if ( '' !== $cap && call_user_func( $can, $cap ) ) {
					$row = array( $e['label'], $cap, Map::target( $e ), $e['label'] );
				}
			}
			if ( null === $row ) {
				continue;
			}
			$shown[ $e['key'] ]     = $row[2];
			$groups[ $e['group'] ][] = $row;
		}

		// Rows the map did not place: a second row for an entry already
		// shown stays hidden; anything else stays visible at the end.
		$hidden = array();
		foreach ( $own as $i => $r ) {
			if ( isset( $used[ $i ] ) ) {
				continue;
			}
			if ( self::is_duplicate( $r ) ) {
				$r[4]     = self::add_class( $r, self::HIDDEN );
				$hidden[] = $r;
			} else {
				$groups['tools'][] = $r;
			}
		}

		$out = array();
		foreach ( $groups as $group => $rows ) {
			$first = true;
			foreach ( $rows as $r ) {
				$r[4] = self::add_class( $r, 'fh-g fh-g-' . $group . ( $first ? ' fh-g-first' : '' ) );
				$out[] = $r;
				$first = false;
			}
		}

		return array(
			'rows'  => array_merge( $out, $hidden ),
			'shown' => $shown,
		);
	}

	/**
	 * Whether a row the map did not use is a second row for one of its
	 * own entries (a slug or an alternate the map knows).
	 *
	 * @param array $row A menu row.
	 * @return bool
	 */
	private static function is_duplicate( array $row ) {
		foreach ( Map::entries() as $e ) {
			if ( 'own' === $e['kind'] && isset( $row[2] ) && in_array( $row[2], array_merge( array( $e['slug'] ), $e['alt'] ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The count bubble at the end of a label (Lost Fish's red number), or ''.
	 *
	 * @param string $label A menu label.
	 * @return string
	 */
	private static function bubble( $label ) {
		$at = strpos( $label, '<span' );
		return false === $at ? '' : ' ' . ltrim( substr( $label, $at ) );
	}

	/**
	 * A row's class list with more classes added.
	 *
	 * @param array  $row     A menu row.
	 * @param string $classes Classes to add.
	 * @return string
	 */
	private static function add_class( array $row, $classes ) {
		return trim( ( isset( $row[4] ) ? (string) $row[4] : '' ) . ' ' . $classes );
	}

	/**
	 * Which row lights on this screen, when WordPress would not light the
	 * right one by itself ('' = leave it to WordPress).
	 *
	 * @param string|null $plugin_page The admin.php page shown.
	 * @param string|null $typenow     The post type of the screen.
	 * @param array       $shown       Builder::rows()['shown'].
	 * @return string The row address (the submenu_file to use).
	 */
	public static function light( $plugin_page, $typenow, array $shown ) {
		$plugin_page = (string) $plugin_page;
		$typenow     = (string) $typenow;
		if ( '' !== $plugin_page ) {
			foreach ( Map::entries() as $e ) {
				if ( 'page' === $e['kind'] && $plugin_page === $e['slug'] ) {
					return isset( $shown[ $e['key'] ] ) ? $shown[ $e['key'] ] : '';
				}
			}
			$pages = Map::light_pages();
			if ( isset( $pages[ $plugin_page ], $shown[ $pages[ $plugin_page ] ] ) ) {
				return $shown[ $pages[ $plugin_page ] ];
			}
			return '';
		}
		$types = Map::light_types();
		if ( '' !== $typenow && isset( $types[ $typenow ], $shown[ $types[ $typenow ] ] ) ) {
			return $shown[ $types[ $typenow ] ];
		}
		return '';
	}

	/**
	 * Take a page's own row out of every other parent, so WordPress's
	 * get_admin_page_parent() (run right after the parent_file filter)
	 * cannot read the old, hidden parent back. For one request only:
	 * reattach() puts the rows back.
	 *
	 * @param array  $submenu WordPress's $submenu.
	 * @param string $page    The page slug shown.
	 * @param string $keep    The parent whose rows stay (FisHotel).
	 * @return array{0: array, 1: array} The submenu, and what was taken out.
	 */
	public static function detach( array $submenu, $page, $keep ) {
		$removed = array();
		foreach ( $submenu as $parent => $rows ) {
			if ( (string) $keep === (string) $parent || ! is_array( $rows ) ) {
				continue;
			}
			foreach ( $rows as $i => $r ) {
				if ( isset( $r[2] ) && (string) $page === (string) $r[2] ) {
					$removed[] = array(
						'parent' => $parent,
						'index'  => $i,
						'row'    => $r,
					);
					unset( $submenu[ $parent ][ $i ] );
				}
			}
		}
		return array( $submenu, $removed );
	}

	/**
	 * Put rows detach() took out back where they were.
	 *
	 * @param array $submenu WordPress's $submenu.
	 * @param array $removed What detach() returned.
	 * @return array
	 */
	public static function reattach( array $submenu, array $removed ) {
		foreach ( $removed as $r ) {
			$rows                  = isset( $submenu[ $r['parent'] ] ) ? $submenu[ $r['parent'] ] : array();
			$rows[ $r['index'] ]   = $r['row'];
			ksort( $rows );
			$submenu[ $r['parent'] ] = $rows;
		}
		return $submenu;
	}
}
