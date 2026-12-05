<?php
/**
 * Routeur front-office : gère les URLs propres `/repondre/{slug}/`,
 * le mode autonome `?modifier={token}`, le statut 404 et la balise `noindex` pour les liens privés.
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_Router {

	public const QUERY_VAR = 'cgt_sondage_slug';

	/** @var array<string, mixed>|null */
	private static ?array $current_campaign = null;

	/** @var array<string, mixed>|null */
	private static ?array $current_edit_submission = null;

	/**
	 * Enregistre les hooks de routage WordPress.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_rewrite_rules' ), 5 );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'resolve_request' ) );
		add_filter( 'template_include', array( __CLASS__, 'override_template' ), 99 );
		add_filter( 'document_title_parts', array( __CLASS__, 'filter_document_title' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'filter_wp_robots' ) );
		add_action( 'wp_head', array( __CLASS__, 'maybe_render_robots_meta' ), 1 );
	}

	/**
	 * Déclare la règle `/repondre/{slug}/`.
	 */
	public static function register_rewrite_rules(): void {
		add_rewrite_rule(
			'^repondre/([^/]+)/?$',
			'index.php?' . self::QUERY_VAR . '=$matches[1]',
			'top'
		);
	}

	/**
	 * Ajoute la query var publique.
	 *
	 * @param array<int, string> $vars Variables existantes.
	 * @return array<int, string>
	 */
	public static function register_query_vars( array $vars ): array {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	/**
	 * Retourne l'URL publique d'une campagne.
	 *
	 * @param array<string, string|int> $query_args Paramètres optionnels.
	 */
	public static function get_campaign_url( string $slug, array $query_args = array() ): string {
		$slug = sanitize_title( $slug );
		if ( '' !== (string) get_option( 'permalink_structure', '' ) ) {
			$url = home_url( '/repondre/' . $slug . '/' );
		} else {
			$url = add_query_arg( self::QUERY_VAR, $slug, home_url( '/' ) );
		}

		if ( ! empty( $query_args ) ) {
			$url = add_query_arg( $query_args, $url );
		}

		return $url;
	}

	/**
	 * Résout la campagne demandée avant le rendu du thème.
	 */
	public static function resolve_request(): void {
		$slug = get_query_var( self::QUERY_VAR );
		if ( ! is_string( $slug ) || '' === $slug ) {
			return;
		}

		$campaign = CGT_Sondages_DB::get_campaign_by_slug( $slug );
		if ( null === $campaign || ( 'brouillon' === $campaign['status'] && ! current_user_can( 'edit_posts' ) ) ) {
			global $wp_query;
			if ( $wp_query instanceof WP_Query ) {
				$wp_query->set_404();
			}
			status_header( 404 );
			nocache_headers();
			return;
		}

		self::$current_campaign = $campaign;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['modifier'] ) && is_string( $_GET['modifier'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token = sanitize_text_field( wp_unslash( $_GET['modifier'] ) );
			$sub   = CGT_Sondages_DB::get_submission_by_token( (int) $campaign['id'], $token );
			if ( null !== $sub ) {
				self::$current_edit_submission = array(
					'token'        => $token,
					'submission'   => $sub,
					'participants' => CGT_Sondages_DB::get_participants_by_submission( (int) $sub['id'] ),
				);
			}
		}

		if ( 'lien_prive' === $campaign['visibility'] || null !== self::$current_edit_submission ) {
			header( 'X-Robots-Tag: noindex, nofollow', true );
		}

		CGT_Sondages_Plugin::instance()->enqueue_front_assets();
	}

	/**
	 * Charge `templates/front-wrapper.php` pour `/repondre/{slug}/`.
	 */
	public static function override_template( string $template ): string {
		if ( null === self::$current_campaign ) {
			return $template;
		}

		$wrapper = CGT_SONDAGES_PATH . 'templates/front-wrapper.php';
		return file_exists( $wrapper ) ? $wrapper : $template;
	}

	/**
	 * Retourne la campagne courante résolue par le routeur.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_current_campaign(): ?array {
		return self::$current_campaign;
	}

	/**
	 * Retourne le contexte d'édition `?modifier=` courant s'il est valide.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_current_edit_context(): ?array {
		return self::$current_edit_submission;
	}

	/**
	 * Définit le titre `<title>` du document pour la page campagne.
	 *
	 * @param array<string, string> $parts Parties du titre WordPress.
	 * @return array<string, string>
	 */
	public static function filter_document_title( array $parts ): array {
		if ( null !== self::$current_campaign ) {
			$parts['title'] = (string) self::$current_campaign['title'];
		}
		return $parts;
	}

	/**
	 * Injecte noindex/nofollow dans l'API `wp_robots` pour les campagnes privées ou pages d'édition.
	 *
	 * @param array<string, bool> $robots Directives robots.
	 * @return array<string, bool>
	 */
	public static function filter_wp_robots( array $robots ): array {
		if ( self::should_noindex() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
		}
		return $robots;
	}

	/**
	 * Filet de sécurité dans `wp_head` si le thème n'appelle pas `wp_robots`.
	 */
	public static function maybe_render_robots_meta(): void {
		if ( self::should_noindex() && ! function_exists( 'wp_robots_noindex' ) ) {
			echo '<meta name="robots" content="noindex, nofollow" />' . "\n";
		}
	}

	private static function should_noindex(): bool {
		if ( null === self::$current_campaign ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$has_modifier = ! empty( $_GET['modifier'] );
		return 'lien_prive' === self::$current_campaign['visibility'] || $has_modifier;
	}
}
