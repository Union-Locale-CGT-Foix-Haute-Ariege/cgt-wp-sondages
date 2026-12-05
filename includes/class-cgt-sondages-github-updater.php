<?php
/**
 * Auto-mise à jour GitHub (branche `main`) avec vérification manuelle dans les Réglages
 * et directement sur la ligne de l'extension dans Extensions > Extensions installées.
 *
 * Dépôt cible : https://github.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages.git
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_GitHub_Updater {

	public const REPO_OWNER      = 'Union-Locale-CGT-Foix-Haute-Ariege';
	public const REPO_NAME       = 'cgt-wp-sondages';
	public const BRANCH          = 'main';
	public const REPO_URL        = 'https://github.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages';
	public const RAW_PLUGIN_URL  = 'https://raw.githubusercontent.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages/main/cgt-wp-sondages.php';
	public const RAW_README_URL  = 'https://raw.githubusercontent.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages/main/README.md';
	public const ZIP_PACKAGE_URL = 'https://github.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages/archive/refs/heads/main.zip';

	public const CACHE_TRANSIENT   = 'cgt_sondages_github_update_check';
	public const ERROR_TRANSIENT   = 'cgt_sondages_github_update_error';
	public const README_TRANSIENT  = 'cgt_sondages_github_readme_html';
	public const LAST_CHECK_OPTION = 'cgt_sondages_github_last_check';
	public const CACHE_TTL         = 6 * HOUR_IN_SECONDS;

	/** @var array<string, mixed>|null */
	private static ?array $runtime_release = null;
	private static bool $runtime_fetched   = false;

	/**
	 * Enregistre les hooks WordPress de mise à jour et les actions manuelles.
	 */
	public static function init(): void {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'filter_update_uri' ), 10, 4 );
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'check_for_update' ) );
		add_filter( 'site_transient_update_plugins', array( __CLASS__, 'inject_cached_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 20, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'fix_extracted_folder_name' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'purge_cache_after_upgrade' ), 10, 2 );
		add_action( 'load-update-core.php', array( __CLASS__, 'maybe_bypass_core_throttle' ), 1 );
		add_filter( 'http_request_args', array( __CLASS__, 'maybe_inject_github_token' ), 10, 2 );

		add_action( 'admin_post_cgt_sondages_check_update', array( __CLASS__, 'handle_manual_check' ) );
		add_filter( 'plugin_action_links_' . CGT_SONDAGES_BASENAME, array( __CLASS__, 'add_plugin_action_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_manual_check_notice' ) );
	}

	/**
	 * Retourne le slug dossier de l'extension (ex. `cgt-wp-sondages`).
	 */
	public static function get_plugin_slug(): string {
		$dir = dirname( CGT_SONDAGES_BASENAME );
		return '.' !== $dir && '' !== $dir ? $dir : self::REPO_NAME;
	}

	/**
	 * Injecte le Personal Access Token GitHub uniquement vers nos URLs si configuré.
	 *
	 * @param array<string, mixed> $args Arguments HTTP WordPress.
	 * @param string               $url  URL cible.
	 * @return array<string, mixed>
	 */
	public static function maybe_inject_github_token( array $args, string $url ): array {
		$settings = CGT_Sondages_Plugin::get_settings();
		$token    = trim( (string) ( $settings['github_token'] ?? '' ) );
		if ( '' === $token ) {
			return $args;
		}

		if ( false !== strpos( $url, self::REPO_OWNER . '/' . self::REPO_NAME ) ) {
			if ( ! isset( $args['headers'] ) || ! is_array( $args['headers'] ) ) {
				$args['headers'] = array();
			}
			$args['headers']['Authorization'] = 'Bearer ' . $token;
		}
		return $args;
	}

	/**
	 * Contourne le throttle 60 s sur `update-core.php?force-check=1`.
	 */
	public static function maybe_bypass_core_throttle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['force-check'] ) ) {
			return;
		}
		delete_transient( self::CACHE_TRANSIENT );
		delete_transient( self::ERROR_TRANSIENT );
		self::$runtime_fetched = false;
		self::$runtime_release = null;
	}

	/**
	 * Support natif `Update URI` WordPress 5.8+.
	 *
	 * @param array<string, mixed>|false $update      Réponse actuelle.
	 * @param array<string, mixed>       $plugin_data En-tête plugin.
	 * @param string                     $plugin_file Basename testé.
	 * @return array<string, mixed>|false
	 */
	public static function filter_update_uri( $update, $plugin_data, $plugin_file, $locales = array() ) {
		if ( (string) $plugin_file !== CGT_SONDAGES_BASENAME ) {
			return $update;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$force   = ! empty( $_GET['force-check'] );
		$release = self::get_remote_version_info( $force );
		if ( null === $release || '' === $release['version'] ) {
			return $update;
		}

		return array(
			'id'           => self::REPO_URL,
			'slug'         => self::get_plugin_slug(),
			'plugin'       => CGT_SONDAGES_BASENAME,
			'version'      => $release['version'],
			'new_version'  => $release['version'],
			'url'          => self::REPO_URL,
			'package'      => self::ZIP_PACKAGE_URL,
			'requires'     => '6.4',
			'tested'       => '6.9',
			'requires_php' => '8.3',
		);
	}

	/**
	 * Injecte la mise à jour lors de l'écriture du transient `update_plugins`.
	 *
	 * @param mixed $transient Transient WordPress.
	 * @return mixed
	 */
	public static function check_for_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$force   = ! empty( $_GET['force-check'] );
		$release = self::get_remote_version_info( $force );
		if ( null === $release || '' === $release['version'] ) {
			return $transient;
		}

		return self::apply_release_to_transient( $transient, $release['version'] );
	}

	/**
	 * Injecte instantanément depuis le cache transient en lecture sans requête HTTP.
	 *
	 * @param mixed $transient Transient WordPress.
	 * @return mixed
	 */
	public static function inject_cached_update( $transient ) {
		$cached = get_transient( self::CACHE_TRANSIENT );
		if ( ! is_array( $cached ) || empty( $cached['version'] ) ) {
			return $transient;
		}
		if ( ! is_object( $transient ) ) {
			$transient = new stdClass();
		}
		return self::apply_release_to_transient( $transient, (string) $cached['version'] );
	}

	/**
	 * Alimente la modale « Afficher les détails » de WordPress.
	 *
	 * @param mixed $result Résultat existant.
	 * @param mixed $action Action demandée.
	 * @param mixed $args   Arguments.
	 * @return mixed
	 */
	public static function plugin_info( $result, $action = '', $args = null ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || ! isset( $args->slug ) ) {
			return $result;
		}
		if ( (string) $args->slug !== self::get_plugin_slug() ) {
			return $result;
		}

		$release = self::get_remote_version_info( false );
		$version = ( is_array( $release ) && ! empty( $release['version'] ) ) ? (string) $release['version'] : CGT_SONDAGES_VERSION;

		return (object) array(
			'name'          => 'CGT Foix Haute-Ariège — Sondages & Inscriptions',
			'slug'          => self::get_plugin_slug(),
			'version'       => $version,
			'author'        => '<a href="https://cgt-fha.fr/">Union Locale CGT Foix Haute-Ariège</a>',
			'homepage'      => self::REPO_URL,
			'requires'      => '6.4',
			'tested'        => '6.9',
			'requires_php'  => '8.3',
			'last_updated'  => gmdate( 'Y-m-d' ),
			'download_link' => self::ZIP_PACKAGE_URL,
			'trunk'         => self::ZIP_PACKAGE_URL,
			'sections'      => array(
				'description'  => '<p>Plateforme autonome d\'inscriptions (1 Référent + N Proches), sondages syndicaux, sondages de dates façon Framadate, rapports A4 imprimables, exports CSV et diffusion Roundcube.</p>',
				'installation' => '<p>Mises à jour distribuées directement depuis la branche <code>main</code> du dépôt GitHub officiel de l\'Union Locale CGT Foix Haute-Ariège, sans perte de données ni écrasement des tables SQL.</p>',
				'changelog'    => self::get_remote_readme_html(),
			),
		);
	}

	/**
	 * Renomme le dossier extrait `cgt-wp-sondages-main/` vers le slug actif de l'extension.
	 *
	 * @param mixed $source        Dossier extrait.
	 * @param mixed $remote_source Dossier temporaire parent.
	 * @param mixed $upgrader      Instance WP_Upgrader.
	 * @param mixed $hook_extra    Métadonnées.
	 * @return mixed
	 */
	public static function fix_extracted_folder_name( $source, $remote_source, $upgrader, $hook_extra ) {
		if ( is_wp_error( $source ) || empty( $source ) || empty( $remote_source ) || ! is_array( $hook_extra ) ) {
			return $source;
		}

		$is_single = isset( $hook_extra['plugin'] ) && CGT_SONDAGES_BASENAME === $hook_extra['plugin'];
		$is_bulk   = isset( $hook_extra['plugins'] ) && is_array( $hook_extra['plugins'] ) && in_array( CGT_SONDAGES_BASENAME, $hook_extra['plugins'], true );

		if ( ! $is_single && ! $is_bulk ) {
			return $source;
		}

		$main_file = trailingslashit( (string) $source ) . basename( CGT_SONDAGES_BASENAME );
		if ( ! file_exists( $main_file ) ) {
			return $source;
		}

		$header_chunk = file_get_contents( $main_file, false, null, 0, 2048 );
		if ( false === $header_chunk || ! preg_match( '/^\s*\*?\s*Text\s+Domain\s*:\s*cgt-wp-sondages\b/mi', $header_chunk ) ) {
			return $source;
		}

		$corrected = trailingslashit( (string) $remote_source ) . self::get_plugin_slug() . '/';
		if ( untrailingslashit( (string) $source ) === untrailingslashit( $corrected ) ) {
			return $source;
		}

		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}
		if ( ! $wp_filesystem ) {
			return $source;
		}

		if ( $wp_filesystem->is_dir( $corrected ) ) {
			$wp_filesystem->delete( $corrected, true );
		}

		if ( ! $wp_filesystem->move( (string) $source, $corrected, true ) ) {
			return new WP_Error(
				'cgt_sondages_rename_failed',
				__( 'Impossible de renommer le dossier extrait de la mise à jour GitHub.', 'cgt-wp-sondages' )
			);
		}

		return $corrected;
	}

	/**
	 * Purge les caches de version après mise à jour.
	 *
	 * @param mixed $upgrader   Upgrader.
	 * @param mixed $hook_extra Extra.
	 */
	public static function purge_cache_after_upgrade( $upgrader, $hook_extra ): void {
		if ( ! is_array( $hook_extra ) || 'plugin' !== ( $hook_extra['type'] ?? '' ) ) {
			return;
		}
		delete_transient( self::CACHE_TRANSIENT );
		delete_transient( self::ERROR_TRANSIENT );
		delete_transient( self::README_TRANSIENT );
		self::$runtime_fetched = false;
		self::$runtime_release = null;
	}

	/**
	 * Action admin-post : vérification manuelle sans cache (depuis Réglages ou Extensions).
	 */
	public static function handle_manual_check(): void {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Action non autorisée.', 'cgt-wp-sondages' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'cgt_sondages_check_update' );

		delete_transient( self::CACHE_TRANSIENT );
		delete_transient( self::ERROR_TRANSIENT );
		delete_site_transient( 'update_plugins' );
		self::$runtime_fetched = false;
		self::$runtime_release = null;

		self::get_remote_version_info( true );
		wp_update_plugins();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$from = ( isset( $_GET['from'] ) && is_string( $_GET['from'] ) ) ? sanitize_key( wp_unslash( $_GET['from'] ) ) : 'settings';

		if ( 'plugins' === $from ) {
			$redirect = add_query_arg( 'cgt_sondages_update_checked', '1', admin_url( 'plugins.php' ) );
		} else {
			$redirect = add_query_arg(
				array(
					'page'                        => 'cgt-sondages-settings',
					'cgt_sondages_update_checked' => '1',
				),
				admin_url( 'admin.php' )
			);
		}

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Ajoute les liens « Réglages » et « Vérifier les mises à jour » dans Extensions > Extensions installées.
	 *
	 * @param mixed $links Liens existants.
	 * @return array<int|string, string>
	 */
	public static function add_plugin_action_links( $links ): array {
		if ( ! is_array( $links ) ) {
			$links = array();
		}

		$extra = array();

		if ( current_user_can( 'manage_options' ) ) {
			$extra['settings'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=cgt-sondages-settings' ) ),
				esc_html__( 'Réglages', 'cgt-wp-sondages' )
			);
		}

		if ( current_user_can( 'update_plugins' ) ) {
			$check_url             = wp_nonce_url(
				admin_url( 'admin-post.php?action=cgt_sondages_check_update&from=plugins' ),
				'cgt_sondages_check_update'
			);
			$extra['check_update'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( $check_url ),
				esc_html__( 'Vérifier les mises à jour', 'cgt-wp-sondages' )
			);
		}

		return array_merge( $extra, $links );
	}

	/**
	 * Affiche la notice de résultat après clic sur « Vérifier les mises à jour » dans Extensions.
	 */
	public static function render_manual_check_notice(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['cgt_sondages_update_checked'] ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen instanceof WP_Screen && false !== strpos( $screen->id, 'cgt-sondages-settings' ) ) {
			return;
		}

		$status = self::get_status();

		if ( '' !== $status['error'] ) {
			printf(
				'<div class="notice notice-warning is-dismissible"><p><strong>%s</strong> — %s (%s : <code>%s</code>)</p></div>',
				esc_html__( 'CGT Sondages & Inscriptions', 'cgt-wp-sondages' ),
				esc_html( (string) $status['error'] ),
				esc_html__( 'Version installée', 'cgt-wp-sondages' ),
				esc_html( (string) $status['installed_version'] )
			);
			return;
		}

		if ( ! empty( $status['has_update'] ) ) {
			printf(
				'<div class="notice notice-info is-dismissible"><p><strong>%s</strong> — %s <code>%s</code> (%s : <code>%s</code>). <a href="%s" class="button button-primary" style="margin-left:8px;">%s</a></p></div>',
				esc_html__( 'CGT Sondages & Inscriptions', 'cgt-wp-sondages' ),
				esc_html__( 'Mise à jour disponible sur GitHub :', 'cgt-wp-sondages' ),
				esc_html( (string) $status['remote_version'] ),
				esc_html__( 'installée', 'cgt-wp-sondages' ),
				esc_html( (string) $status['installed_version'] ),
				esc_url( (string) $status['upgrade_url'] ),
				sprintf( esc_html__( 'Mettre à jour maintenant (v%s)', 'cgt-wp-sondages' ), esc_html( (string) $status['remote_version'] ) )
			);
			return;
		}

		printf(
			'<div class="notice notice-success is-dismissible"><p><strong>%s</strong> — %s (<code>v%s</code>).</p></div>',
			esc_html__( 'CGT Sondages & Inscriptions', 'cgt-wp-sondages' ),
			esc_html__( 'Votre extension est à jour', 'cgt-wp-sondages' ),
			esc_html( (string) $status['installed_version'] )
		);
	}

	/**
	 * Retourne l'état complet de synchronisation GitHub pour l'écran Réglages et les notices.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_status(): array {
		$last_check = get_option( self::LAST_CHECK_OPTION, array() );
		$last_check = is_array( $last_check ) ? $last_check : array();

		$cached         = get_transient( self::CACHE_TRANSIENT );
		$remote_version = ( is_array( $cached ) && ! empty( $cached['version'] ) )
			? (string) $cached['version']
			: (string) ( $last_check['remote_version'] ?? '' );

		$has_update = '' !== $remote_version && version_compare( $remote_version, CGT_SONDAGES_VERSION, '>' );

		return array(
			'installed_version'  => CGT_SONDAGES_VERSION,
			'remote_version'     => $remote_version,
			'has_update'         => $has_update,
			'checked_at'         => (int) ( $last_check['checked_at'] ?? 0 ),
			'error'              => (string) ( $last_check['error'] ?? '' ),
			'repo_url'           => self::REPO_URL,
			'package_url'        => self::ZIP_PACKAGE_URL,
			'check_settings_url' => wp_nonce_url( admin_url( 'admin-post.php?action=cgt_sondages_check_update&from=settings' ), 'cgt_sondages_check_update' ),
			'check_plugins_url'  => wp_nonce_url( admin_url( 'admin-post.php?action=cgt_sondages_check_update&from=plugins' ), 'cgt_sondages_check_update' ),
			'upgrade_url'        => wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( CGT_SONDAGES_BASENAME ) ), 'upgrade-plugin_' . CGT_SONDAGES_BASENAME ),
		);
	}

	/**
	 * Met à jour l'objet transient `update_plugins` avec la version distante détectée.
	 */
	private static function apply_release_to_transient( object $transient, string $remote_version ): object {
		if ( ! isset( $transient->checked ) || ! is_array( $transient->checked ) ) {
			$transient->checked = array();
		}
		$transient->checked[ CGT_SONDAGES_BASENAME ] = CGT_SONDAGES_VERSION;

		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
			$transient->no_update = array();
		}

		$obj = (object) array(
			'id'            => self::REPO_URL,
			'slug'          => self::get_plugin_slug(),
			'plugin'        => CGT_SONDAGES_BASENAME,
			'new_version'   => $remote_version,
			'url'           => self::REPO_URL,
			'package'       => self::ZIP_PACKAGE_URL,
			'requires'      => '6.4',
			'tested'        => '6.9',
			'requires_php'  => '8.3',
			'compatibility' => new stdClass(),
		);

		if ( '' !== $remote_version && version_compare( $remote_version, CGT_SONDAGES_VERSION, '>' ) ) {
			$transient->response[ CGT_SONDAGES_BASENAME ] = $obj;
			unset( $transient->no_update[ CGT_SONDAGES_BASENAME ] );
		} else {
			$transient->no_update[ CGT_SONDAGES_BASENAME ] = $obj;
			unset( $transient->response[ CGT_SONDAGES_BASENAME ] );
		}

		return $transient;
	}

	/**
	 * Lit la version distante depuis `cgt-wp-sondages.php` sur la branche `main` GitHub.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function get_remote_version_info( bool $force_check = false ): ?array {
		if ( self::$runtime_fetched ) {
			return self::$runtime_release;
		}

		if ( ! $force_check ) {
			$cached = get_transient( self::CACHE_TRANSIENT );
			if ( is_array( $cached ) && ! empty( $cached['version'] ) ) {
				return $cached;
			}
			if ( false !== get_transient( self::ERROR_TRANSIENT ) ) {
				return null;
			}
		}

		$headers = array(
			'Accept' => 'text/plain',
		);
		if ( $force_check ) {
			$headers['Cache-Control'] = 'no-cache';
		}

		$response = wp_remote_get(
			self::RAW_PLUGIN_URL,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'sslverify'   => true,
				'headers'     => $headers,
				'user-agent'  => 'WordPress/' . get_bloginfo( 'version' ) . '; cgt-wp-sondages/' . CGT_SONDAGES_VERSION,
			)
		);

		self::$runtime_fetched = true;
		self::$runtime_release = null;

		if ( is_wp_error( $response ) ) {
			self::record_error( 'Erreur réseau GitHub : ' . $response->get_error_message(), 20 * MINUTE_IN_SECONDS );
			return null;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			self::record_error( sprintf( 'Impossible de lire le fichier distant sur GitHub (HTTP %d).', $code ), 20 * MINUTE_IN_SECONDS );
			return null;
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( ! preg_match( '/^\s*\*?\s*Version\s*:\s*([0-9]+\.[0-9]+(?:\.[0-9]+)*(?:-[A-Za-z0-9._-]+)?)/mi', $body, $matches ) ) {
			self::record_error( 'En-tête Version: introuvable dans cgt-wp-sondages.php distant.', 15 * MINUTE_IN_SECONDS );
			return null;
		}

		$version = trim( $matches[1] );
		$release = array(
			'version'    => $version,
			'checked_at' => time(),
		);

		delete_transient( self::ERROR_TRANSIENT );
		set_transient( self::CACHE_TRANSIENT, $release, self::CACHE_TTL );
		update_option(
			self::LAST_CHECK_OPTION,
			array(
				'checked_at'     => time(),
				'remote_version' => $version,
				'error'          => '',
			),
			false
		);

		self::$runtime_release = $release;
		return $release;
	}

	private static function record_error( string $message, int $ttl ): void {
		set_transient( self::ERROR_TRANSIENT, 1, $ttl );
		update_option(
			self::LAST_CHECK_OPTION,
			array(
				'checked_at'     => time(),
				'remote_version' => '',
				'error'          => $message,
			),
			false
		);
	}

	/**
	 * Récupère et convertit légèrement le README distant pour la modale WordPress.
	 */
	private static function get_remote_readme_html(): string {
		$cached = get_transient( self::README_TRANSIENT );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$resp = wp_remote_get( self::RAW_README_URL, array( 'timeout' => 5 ) );
		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			return '<p>' . esc_html__( 'Consultez l\'historique et la documentation sur le dépôt GitHub officiel de l\'Union Locale CGT Foix Haute-Ariège.', 'cgt-wp-sondages' ) . '</p>';
		}

		$raw   = (string) wp_remote_retrieve_body( $resp );
		$lines = preg_split( '/\r\n|\r|\n/', substr( $raw, 0, 12000 ) );
		$html  = '';
		if ( is_array( $lines ) ) {
			foreach ( $lines as $line ) {
				$t = trim( $line );
				if ( '' === $t ) {
					continue;
				}
				if ( 0 === strpos( $t, '# ' ) || 0 === strpos( $t, '## ' ) || 0 === strpos( $t, '### ' ) ) {
					$html .= '<h4>' . esc_html( ltrim( $t, '# ' ) ) . '</h4>';
				} elseif ( 0 === strpos( $t, '- ' ) ) {
					$html .= '<p>• ' . esc_html( substr( $t, 2 ) ) . '</p>';
				} else {
					$html .= '<p>' . esc_html( $t ) . '</p>';
				}
			}
		}

		set_transient( self::README_TRANSIENT, $html, self::CACHE_TTL );
		return $html;
	}
}
