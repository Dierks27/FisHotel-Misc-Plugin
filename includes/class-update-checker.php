<?php
/**
 * GitHub-based update checker for the plugin.
 *
 * Reads the plugin header from the main branch on GitHub to detect
 * newer versions. No releases or tags required — just push to main
 * with a bumped Version header.
 *
 * @package FisHotel\Misc
 */

namespace FisHotel\Misc;

defined( 'ABSPATH' ) || exit;

/**
 * Class Update_Checker
 */
class Update_Checker {

	/**
	 * GitHub repository in owner/repo format.
	 *
	 * Real slug casing (GitHub reports the old mixed-case name as "moved"),
	 * so the raw / zip URLs do not lean on the case-insensitive redirect.
	 *
	 * @var string
	 */
	private $github_repo = 'Dierks27/fishotel-misc-plugin';

	/**
	 * Branch to check for updates.
	 *
	 * @var string
	 */
	private $branch = 'main';

	/**
	 * Path to the main plugin file inside the repo.
	 *
	 * @var string
	 */
	private $plugin_file = 'fishotel-misc-plugin.php';

	/**
	 * Plugin basename (e.g. fishotel-misc-plugin/fishotel-misc-plugin.php).
	 *
	 * @var string
	 */
	private $plugin_basename;

	/**
	 * Plugin slug.
	 *
	 * @var string
	 */
	private $plugin_slug = 'fishotel-misc-plugin';

	/**
	 * Plugin version of the code in memory (FISHOTEL_MISC_VERSION).
	 *
	 * In the request that installs an update this is still the OLD number;
	 * check_for_update() prefers the version WordPress reports as installed.
	 *
	 * @var string
	 */
	private $current_version;

	/**
	 * Transient key for caching the update check.
	 *
	 * @var string
	 */
	const TRANSIENT_KEY = 'fishotel_misc_update_check';

	/**
	 * Cache duration in seconds (1 hour).
	 *
	 * @var int
	 */
	const CACHE_DURATION = HOUR_IN_SECONDS;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->plugin_basename = plugin_basename( FISHOTEL_MISC_FILE );
		$this->current_version = FISHOTEL_MISC_VERSION;
	}

	/**
	 * Register hooks.
	 */
	public function init() {
		add_filter( 'pre_set_site_transient_update_plugins', array( $this, 'check_for_update' ) );
		add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
		// GitHub's branch zip unpacks to fishotel-misc-plugin-main/; without
		// this core installs that folder, deletes ours and deactivates the plugin.
		add_filter( 'upgrader_source_selection', array( $this, 'fix_source_dir' ), 10, 4 );
		add_filter( 'plugin_row_meta', array( $this, 'add_check_update_link' ), 10, 2 );
		// Before core rebuilds the update list at priority 10 (wp_update_plugins).
		add_action( 'upgrader_process_complete', array( $this, 'forget_remote_after_upgrade' ), 9, 2 );
		add_action( 'admin_init', array( $this, 'handle_manual_check' ) );
		add_action( 'admin_notices', array( $this, 'show_update_notice' ) );
	}

	/**
	 * Add "Check for Updates" link to plugin row meta.
	 *
	 * @param array  $links Plugin row meta links.
	 * @param string $file  Plugin file path.
	 * @return array
	 */
	public function add_check_update_link( $links, $file ) {
		if ( $this->plugin_basename !== $file ) {
			return $links;
		}

		$url = wp_nonce_url(
			admin_url( 'plugins.php?fishotel_misc_check_update=1' ),
			'fishotel_misc_check_update'
		);

		$links[] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Check for Updates', 'fishotel-misc-plugin' ) . '</a>';

		return $links;
	}

	/**
	 * Handle the manual "Check for Updates" click.
	 */
	public function handle_manual_check() {
		if ( ! isset( $_GET['fishotel_misc_check_update'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		check_admin_referer( 'fishotel_misc_check_update' );

		// Clear caches so a fresh check runs.
		delete_transient( self::TRANSIENT_KEY );
		delete_site_transient( 'update_plugins' );

		$remote = $this->fetch_remote_version();

		if ( is_wp_error( $remote ) ) {
			set_transient( 'fishotel_misc_update_notice', array(
				'type'    => 'error',
				'message' => sprintf(
					/* translators: %s: error message */
					__( 'Update check failed: %s', 'fishotel-misc-plugin' ),
					$remote->get_error_message()
				),
			), 30 );
		} elseif ( version_compare( $remote['version'], $this->current_version, '>' ) ) {
			set_transient( 'fishotel_misc_update_notice', array(
				'type'    => 'success',
				'message' => sprintf(
					/* translators: %s: new version number */
					__( 'FisHotel Misc Plugin v%s is available! Update from the plugins page.', 'fishotel-misc-plugin' ),
					$remote['version']
				),
			), 30 );
		} else {
			set_transient( 'fishotel_misc_update_notice', array(
				'type'    => 'success',
				'message' => __( 'FisHotel Misc Plugin is up to date.', 'fishotel-misc-plugin' ),
			), 30 );
		}

		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * Display one-time admin notice after manual update check.
	 */
	public function show_update_notice() {
		$notice = get_transient( 'fishotel_misc_update_notice' );

		if ( ! $notice ) {
			return;
		}

		delete_transient( 'fishotel_misc_update_notice' );

		$class = 'success' === $notice['type'] ? 'notice-success' : 'notice-error';

		printf(
			'<div class="notice %s is-dismissible"><p>%s</p></div>',
			esc_attr( $class ),
			esc_html( $notice['message'] )
		);
	}

	/**
	 * Hook into the update_plugins transient to inject our update info.
	 *
	 * @param object $transient The update_plugins transient data.
	 * @return object
	 */
	public function check_for_update( $transient ) {
		if ( empty( $transient->checked ) ) {
			return $transient;
		}

		$remote = $this->get_cached_remote();

		if ( ! $remote || is_wp_error( $remote ) ) {
			return $transient;
		}

		$installed = $this->installed_version( $transient );

		if ( version_compare( $remote['version'], $installed, '>' ) ) {
			$transient->response[ $this->plugin_basename ] = (object) array(
				'slug'        => $this->plugin_slug,
				'plugin'      => $this->plugin_basename,
				'new_version' => $remote['version'],
				'url'         => 'https://github.com/' . $this->github_repo,
				'package'     => $remote['download_url'],
				'tested'      => '',
				'icons'       => array(),
			);
			unset( $transient->no_update[ $this->plugin_basename ] );
		} else {
			unset( $transient->response[ $this->plugin_basename ] );
			$transient->no_update[ $this->plugin_basename ] = (object) array(
				'slug'        => $this->plugin_slug,
				'plugin'      => $this->plugin_basename,
				'new_version' => $installed,
				'url'         => '',
				'package'     => '',
			);
		}

		return $transient;
	}

	/**
	 * The version installed right now.
	 *
	 * First the Version header of the plugin file on disk, read the way
	 * WordPress reads it (get_file_data(), as get_plugins() does): right
	 * after an update it already holds the NEW version while the constant
	 * in memory is still the old one, and it is never stale. The update
	 * list's ->checked entry is NOT enough on its own: wp_update_plugins()
	 * first re-saves the OLD list, and if api.wordpress.org then fails that
	 * old entry stays stored and is re-saved on every Plugins page load.
	 * Only when the file cannot be read: the ->checked entry (a string),
	 * then the constant.
	 *
	 * @param object $transient The update_plugins transient data.
	 * @return string
	 */
	private function installed_version( $transient ) {
		$on_disk = $this->version_on_disk();

		if ( '' !== $on_disk ) {
			return $on_disk;
		}

		if ( isset( $transient->checked ) && is_array( $transient->checked )
			&& isset( $transient->checked[ $this->plugin_basename ] )
			&& is_string( $transient->checked[ $this->plugin_basename ] ) ) {
			$checked = trim( $transient->checked[ $this->plugin_basename ] );

			if ( '' !== $checked ) {
				return $checked;
			}
		}

		return $this->current_version;
	}

	/**
	 * The Version header of this plugin's main file on disk, '' if unreadable.
	 *
	 * @return string
	 */
	private function version_on_disk() {
		if ( ! function_exists( 'get_file_data' ) || ! is_readable( FISHOTEL_MISC_FILE ) ) {
			return '';
		}

		$data = get_file_data( FISHOTEL_MISC_FILE, array( 'Version' => 'Version' ), 'plugin' );

		if ( ! is_array( $data ) || ! isset( $data['Version'] ) || ! is_string( $data['Version'] ) ) {
			return '';
		}

		return trim( $data['Version'] );
	}

	/**
	 * Drop the cached GitHub answer once THIS plugin was installed or updated.
	 *
	 * Runs on upgrader_process_complete before core rebuilds the update
	 * list, for a single update, a bulk update that includes this plugin
	 * and a zip upload that replaced it. Another plugin's, a theme's, core's
	 * or a translation's update leaves the cache alone.
	 *
	 * @param \WP_Upgrader|null $upgrader   Upgrader instance.
	 * @param array             $hook_extra Extra args: type, action, plugin / plugins.
	 */
	public function forget_remote_after_upgrade( $upgrader, $hook_extra ) {
		if ( ! is_array( $hook_extra ) || ! isset( $hook_extra['type'] ) || 'plugin' !== $hook_extra['type'] ) {
			return;
		}

		$plugins = array();

		if ( isset( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) ) {
			$plugins = $hook_extra['plugins'];
		}

		if ( isset( $hook_extra['plugin'] ) ) {
			$plugins[] = $hook_extra['plugin'];
		}

		if ( isset( $hook_extra['action'] ) && 'install' === $hook_extra['action']
			&& is_object( $upgrader ) && method_exists( $upgrader, 'plugin_info' ) ) {
			$plugins[] = $upgrader->plugin_info();
		}

		if ( in_array( $this->plugin_basename, $plugins, true ) ) {
			delete_transient( self::TRANSIENT_KEY );
		}
	}

	/**
	 * Rename the unpacked update folder to the installed plugin folder.
	 *
	 * The branch zip extracts to <repo>-<branch>/ (fishotel-misc-plugin-main),
	 * not fishotel-misc-plugin/. Left alone, core installs the new folder,
	 * removes the old one and active_plugins points at a missing file.
	 *
	 * @param string       $source        Path to the unpacked source folder.
	 * @param string       $remote_source Path to the unpack directory.
	 * @param \WP_Upgrader $upgrader      Upgrader instance.
	 * @param array        $hook_extra    Extra args; 'plugin' is the basename being updated.
	 * @return string
	 */
	public function fix_source_dir( $source, $remote_source, $upgrader, $hook_extra ) {
		unset( $upgrader );

		if ( ! isset( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $this->plugin_basename ) {
			return $source;
		}

		$expected = trailingslashit( $remote_source ) . dirname( $this->plugin_basename ) . '/';

		if ( untrailingslashit( $source ) === untrailingslashit( $expected ) ) {
			return $source;
		}

		global $wp_filesystem;

		if ( null === $wp_filesystem ) {
			return $source;
		}

		if ( $wp_filesystem->move( $source, $expected ) ) {
			return $expected;
		}

		return $source;
	}

	/**
	 * Provide plugin info for the WordPress "View Details" modal.
	 *
	 * @param false|object|array $result The result object or array.
	 * @param string             $action The API action being performed.
	 * @param object             $args   Plugin API arguments.
	 * @return false|object
	 */
	public function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action ) {
			return $result;
		}

		if ( ! isset( $args->slug ) || $this->plugin_slug !== $args->slug ) {
			return $result;
		}

		$remote = $this->get_cached_remote();

		if ( ! $remote || is_wp_error( $remote ) ) {
			return $result;
		}

		$info                = new \stdClass();
		$info->name          = 'FisHotel Misc Plugin';
		$info->slug          = $this->plugin_slug;
		$info->version       = $remote['version'];
		$info->author        = '<a href="https://github.com/Dierks27">FisHotel</a>';
		$info->homepage      = 'https://github.com/' . $this->github_repo;
		$info->download_link = $remote['download_url'];
		$info->sections      = array(
			'description' => 'A modular container plugin with a dark theme admin interface for FisHotel tools.',
			'changelog'   => '<p>Visit the <a href="https://github.com/' . esc_attr( $this->github_repo ) . '">GitHub repository</a> for the full changelog.</p>',
		);

		return $info;
	}

	/**
	 * Get remote version data with caching.
	 *
	 * @return array|false|\WP_Error
	 */
	private function get_cached_remote() {
		$cached = get_transient( self::TRANSIENT_KEY );

		if ( false !== $cached ) {
			return $cached;
		}

		$remote = $this->fetch_remote_version();

		if ( is_wp_error( $remote ) ) {
			// Cache errors briefly to avoid hammering GitHub.
			set_transient( self::TRANSIENT_KEY, false, 5 * MINUTE_IN_SECONDS );
			return $remote;
		}

		set_transient( self::TRANSIENT_KEY, $remote, self::CACHE_DURATION );

		return $remote;
	}

	/**
	 * Fetch the main plugin file from GitHub and parse the Version header.
	 *
	 * @return array|\WP_Error Remote version data or error.
	 */
	private function fetch_remote_version() {
		// Fetch the raw plugin file from GitHub.
		$raw_url = sprintf(
			'https://raw.githubusercontent.com/%s/%s/%s',
			$this->github_repo,
			$this->branch,
			$this->plugin_file
		);

		$response = wp_remote_get( $raw_url, array(
			'timeout' => 15,
		) );

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $code ) {
			return new \WP_Error(
				'github_fetch_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'GitHub returned status %d when fetching plugin file.', 'fishotel-misc-plugin' ),
					$code
				)
			);
		}

		$content = wp_remote_retrieve_body( $response );

		// Parse the Version header from the plugin file.
		if ( preg_match( '/^\s*\*?\s*Version:\s*(.+)$/mi', $content, $matches ) ) {
			$version = trim( $matches[1] );
		} else {
			return new \WP_Error( 'no_version', __( 'Could not parse version from remote plugin file.', 'fishotel-misc-plugin' ) );
		}

		// The download URL is a zip of the branch.
		$download_url = sprintf(
			'https://github.com/%s/archive/refs/heads/%s.zip',
			$this->github_repo,
			$this->branch
		);

		return array(
			'version'      => $version,
			'download_url' => $download_url,
		);
	}
}
