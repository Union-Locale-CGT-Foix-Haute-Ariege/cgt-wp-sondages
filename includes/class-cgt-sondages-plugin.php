<?php
/**
 * Orchestrateur principal (singleton) : cycle de vie activation/désactivation,
 * réglages globaux, chargement ciblé des assets front, cron RGPD et helpers anti-spam.
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_Plugin {

	public const OPTION_SETTINGS = 'cgt_sondages_settings';
	public const CRON_RGPD_HOOK  = 'cgt_sondages_daily_rgpd_anonymize';

	private static ?CGT_Sondages_Plugin $instance = null;
	private bool $front_assets_enqueued           = false;

	private function __construct() {}

	/**
	 * Retourne l'instance unique du plugin.
	 */
	public static function instance(): CGT_Sondages_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialise tous les modules et hooks WordPress.
	 */
	public function init(): void {
		CGT_Sondages_DB::maybe_upgrade();

		add_action( 'init', array( $this, 'load_textdomain' ), 1 );
		add_action( self::CRON_RGPD_HOOK, array( $this, 'run_rgpd_cron' ) );

		CGT_Sondages_Router::init();
		CGT_Sondages_Shortcodes::init();
		CGT_Sondages_REST_API::init();
		CGT_Sondages_Calendar_Bridge::init();
		CGT_Sondages_GitHub_Updater::init();

		if ( is_admin() && class_exists( 'CGT_Sondages_Admin' ) ) {
			CGT_Sondages_Admin::init();
		}
	}

	/**
	 * Activation de l'extension : tables SQL, règles de réécriture, cron RGPD quotidien.
	 */
	public static function activate(): void {
		CGT_Sondages_DB::install_or_upgrade();
		CGT_Sondages_Router::register_rewrite_rules();
		flush_rewrite_rules();

		if ( ! wp_next_scheduled( self::CRON_RGPD_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_RGPD_HOOK );
		}
	}

	/**
	 * Désactivation : nettoie le cron planifié tout en préservant 100 % des données.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_RGPD_HOOK );
		flush_rewrite_rules();
	}

	/**
	 * Charge les traductions.
	 */
	public function load_textdomain(): void {
		load_plugin_textdomain( 'cgt-wp-sondages', false, dirname( CGT_SONDAGES_BASENAME ) . '/languages' );
	}

	/**
	 * Exécute la tâche quotidienne d'anonymisation RGPD.
	 */
	public function run_rgpd_cron(): void {
		CGT_Sondages_DB::anonymize_expired_campaigns();
	}

	/**
	 * Retourne les réglages globaux fusionnés via wp_parse_args().
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		$host = is_string( $host ) && '' !== $host ? $host : 'cgt-fha.fr';

		$defaults = array(
			'from_name'                => 'Union Locale CGT Foix Haute-Ariège',
			'from_email'               => 'ne-pas-repondre@' . preg_replace( '/^www\./', '', $host ),
			'reply_to'                 => 'union-locale@cgt-fha.fr',
			'logo_url'                 => CGT_SONDAGES_URL . 'assets/img/logo-cgt.png',
			'rate_limit_per_hour'      => 15,
			'default_retention_days'   => 90,
			'github_token'             => '',
			'delete_data_on_uninstall' => false,
		);

		$saved = get_option( self::OPTION_SETTINGS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$merged                           = wp_parse_args( $saved, $defaults );
		$merged['rate_limit_per_hour']    = max( 3, min( 200, (int) $merged['rate_limit_per_hour'] ) );
		$merged['default_retention_days'] = max( 0, min( 3650, (int) $merged['default_retention_days'] ) );

		return $merged;
	}

	/**
	 * Charge les assets CSS/JS front-office uniquement lorsque la page contient une campagne ou un shortcode.
	 */
	public function enqueue_front_assets(): void {
		if ( $this->front_assets_enqueued ) {
			return;
		}
		$this->front_assets_enqueued = true;

		wp_enqueue_style(
			'cgt-sondages-front',
			CGT_SONDAGES_URL . 'assets/css/cgt-sondages-front.css',
			array(),
			CGT_SONDAGES_VERSION
		);

		wp_enqueue_script(
			'cgt-sondages-front',
			CGT_SONDAGES_URL . 'assets/js/cgt-sondages-front.js',
			array(),
			CGT_SONDAGES_VERSION,
			true
		);

		wp_localize_script(
			'cgt-sondages-front',
			'cgtSondagesFront',
			array(
				'restBase' => esc_url_raw( rest_url( 'ul-cgt/v1/sondages/' ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'i18n'     => array(
					'personLabel'      => __( 'Proche', 'cgt-wp-sondages' ),
					'guestPlaceholder' => __( 'Prénom et Nom (facultatif)', 'cgt-wp-sondages' ),
					'guestRequired'    => __( 'Prénom et Nom du proche *', 'cgt-wp-sondages' ),
					'copyChoices'      => __( 'Copier mes choix', 'cgt-wp-sondages' ),
					'copiedToast'      => __( 'Choix copiés depuis la Personne #1 ✓', 'cgt-wp-sondages' ),
					'removeGuest'      => __( 'Retirer', 'cgt-wp-sondages' ),
					'submitSingular'   => __( 'Valider l\'inscription (1 personne)', 'cgt-wp-sondages' ),
					'submitPlural'     => __( 'Valider l\'inscription (%d personnes)', 'cgt-wp-sondages' ),
					'updateSingular'   => __( 'Enregistrer les modifications (1 personne)', 'cgt-wp-sondages' ),
					'updatePlural'     => __( 'Enregistrer les modifications (%d personnes)', 'cgt-wp-sondages' ),
					'peopleCountOne'   => __( '1 personne (vous)', 'cgt-wp-sondages' ),
					'peopleCountMany'  => __( '%d personnes (vous + %d)', 'cgt-wp-sondages' ),
					'sending'          => __( 'Envoi en cours…', 'cgt-wp-sondages' ),
					'confirmCancel'    => __( 'Confirmez-vous l\'annulation de votre inscription ? Les places seront immédiatement libérées.', 'cgt-wp-sondages' ),
					'copiedLink'       => __( 'Lien copié !', 'cgt-wp-sondages' ),
					'networkError'     => __( 'Impossible de joindre le serveur. Vérifiez votre connexion et réessayez.', 'cgt-wp-sondages' ),
				),
			)
		);
	}

	/**
	 * Génère la signature HMAC du chronomètre anti-spam côté serveur.
	 */
	public static function sign_form_timestamp( string $slug, int $timestamp ): string {
		return hash_hmac( 'sha256', $slug . '|' . $timestamp, wp_salt( 'nonce' ) );
	}

	/**
	 * Vérifie le chronomètre anti-spam (>= 2 s et <= 12 h) et sa signature.
	 */
	public static function verify_form_timestamp( string $slug, int $timestamp, string $signature ): bool {
		if ( $timestamp <= 0 || '' === $signature ) {
			return false;
		}
		$expected = self::sign_form_timestamp( $slug, $timestamp );
		if ( ! hash_equals( $expected, $signature ) ) {
			return false;
		}
		$elapsed = time() - $timestamp;
		return $elapsed >= 2 && $elapsed <= ( 12 * HOUR_IN_SECONDS );
	}

	/**
	 * Calcule un hash SHA-256 non réversible de l'adresse IP cliente.
	 */
	public static function get_client_ip_hash(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0.0.0.0';
		return hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}

	/**
	 * Vérifie et incrémente le rate limiting par IP hashée (transients WP).
	 */
	public static function is_rate_limited( string $ip_hash ): bool {
		$settings = self::get_settings();
		$limit    = (int) $settings['rate_limit_per_hour'];
		$key      = 'cgt_sondages_rl_' . substr( $ip_hash, 0, 24 );
		$count    = (int) get_transient( $key );
		return $count >= $limit;
	}

	/**
	 * Incrémente le compteur de soumissions pour l'IP hashée.
	 */
	public static function increment_rate_limit( string $ip_hash ): void {
		$key   = 'cgt_sondages_rl_' . substr( $ip_hash, 0, 24 );
		$count = (int) get_transient( $key );
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
	}
}
