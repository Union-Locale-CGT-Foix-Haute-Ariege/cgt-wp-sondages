<?php
/**
 * Pont optionnel en lecture seule avec `cgt-wp-calendar` et fonctions PHP publiques
 * pour l'écosystème UL CGT (`cgt-wp-calendar`, futur `cgt-wp-mailer`, `cgt-mobile-app`).
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_Calendar_Bridge {

	/**
	 * Initialise l'accrochage défensif sur le filtre de `cgt-wp-calendar`.
	 */
	public static function init(): void {
		add_filter( 'cgt_calendar_event_registration', array( __CLASS__, 'filter_calendar_event_registration' ), 10, 2 );
	}

	/**
	 * Vérifie si le CPT `cgt_event` de `cgt-wp-calendar` est actif.
	 */
	public static function is_calendar_active(): bool {
		return post_type_exists( 'cgt_event' ) || class_exists( 'CGT_Cal_Post_Type' );
	}

	/**
	 * Liste en lecture seule les événements du calendrier pour le sélecteur admin.
	 *
	 * @return array<int, array{id: int, title: string, start: string, location: string}>
	 */
	public static function get_calendar_events_for_select(): array {
		if ( ! self::is_calendar_active() ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'      => 'cgt_event',
				'post_status'    => array( 'publish', 'future', 'private' ),
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		$items = array();
		foreach ( $posts as $post ) {
			if ( ! $post instanceof WP_Post ) {
				continue;
			}
			$items[] = array(
				'id'       => (int) $post->ID,
				'title'    => html_entity_decode( wp_strip_all_tags( (string) $post->post_title ), ENT_QUOTES, 'UTF-8' ),
				'start'    => (string) get_post_meta( (int) $post->ID, '_cgt_cal_start', true ),
				'location' => (string) get_post_meta( (int) $post->ID, '_cgt_cal_location_name', true ),
			);
		}

		return $items;
	}

	/**
	 * Retourne le DTO d'inscription lié à un événement calendrier (ou null).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_event_registration( int $event_id ): ?array {
		$campaign = CGT_Sondages_DB::get_campaign_by_calendar_event( $event_id );
		if ( null === $campaign ) {
			return null;
		}

		$counts = CGT_Sondages_DB::get_campaign_counts( $campaign );
		$url    = CGT_Sondages_Router::get_campaign_url( (string) $campaign['slug'] );

		$label = 'S\'inscrire';
		if ( ! $counts['is_open'] ) {
			$label = 'Inscriptions closes';
		} elseif ( ! empty( $counts['is_full'] ) && ! empty( $campaign['allow_waitlist'] ) ) {
			$label = 'S\'inscrire (liste d\'attente)';
		}

		$dto = array(
			'enabled'          => true,
			'source'           => 'cgt-wp-sondages',
			'mode'             => 'external',
			'external_url'     => $url,
			'registration_url' => $url,
			'label'            => $label,
			'campaign_id'      => (int) $campaign['id'],
			'campaign_slug'    => (string) $campaign['slug'],
			'campaign_title'   => (string) $campaign['title'],
			'campaign_mode'    => (string) $campaign['mode'],
			'max_seats'        => null !== $campaign['max_capacity'] ? (int) $campaign['max_capacity'] : 0,
			'registered_count' => (int) $counts['confirmed_participants'],
			'remaining_seats'  => $counts['remaining_seats'],
			'allow_waitlist'   => ! empty( $campaign['allow_waitlist'] ),
			'is_open'          => (bool) $counts['is_open'],
			'deadline_local'   => (string) ( $campaign['closes_at'] ?? '' ),
			'deadline_utc'     => '',
		);

		/**
		 * Filtre le DTO d'inscription exposé vers `cgt-wp-calendar` et l'API REST `/event/{id}`.
		 */
		return (array) apply_filters( 'cgt_sondages_calendar_event_registration', $dto, $event_id, $campaign, $counts );
	}

	/**
	 * Callback du filtre `cgt_calendar_event_registration` (injecte automatiquement
	 * le bouton S'inscrire + places restantes dans `cgt-wp-calendar`).
	 *
	 * @param array<string, mixed>|null $registration DTO actuel de `cgt-wp-calendar`.
	 * @param int                       $event_id     ID du post `cgt_event`.
	 * @return array<string, mixed>|null
	 */
	public static function filter_calendar_event_registration( ?array $registration, int $event_id ): ?array {
		$linked = self::get_event_registration( $event_id );
		return null !== $linked ? $linked : $registration;
	}
}

if ( ! function_exists( 'cgt_sondages_get_event_registration' ) ) {
	/**
	 * Helper global public : retourne les informations d'inscription d'un événement calendrier.
	 *
	 * @return array<string, mixed>|null
	 */
	function cgt_sondages_get_event_registration( int $event_id ): ?array {
		return CGT_Sondages_Calendar_Bridge::get_event_registration( $event_id );
	}
}

if ( ! function_exists( 'cgt_sondages_get_open_campaigns' ) ) {
	/**
	 * Helper global public : liste les campagnes ouvertes publiques (prêt pour cgt-wp-mailer & REST).
	 *
	 * @param array<string, mixed> $args Arguments (mode, limit).
	 * @return array<int, array<string, mixed>>
	 */
	function cgt_sondages_get_open_campaigns( array $args = array() ): array {
		$defaults = array(
			'mode'  => '',
			'limit' => 20,
		);
		$args     = wp_parse_args( $args, $defaults );

		$campaigns = CGT_Sondages_DB::get_campaigns(
			array(
				'status'     => 'ouvert',
				'visibility' => 'public',
				'mode'       => sanitize_key( (string) $args['mode'] ),
				'limit'      => max( 1, min( 100, (int) $args['limit'] ) ),
				'orderby'    => 'created_at',
				'order'      => 'DESC',
			)
		);

		$ids        = array_map( static fn( array $c ): int => (int) $c['id'], $campaigns );
		$counts_map = CGT_Sondages_DB::get_counts_for_campaigns( $ids );
		$now        = current_time( 'mysql' );
		$items      = array();

		foreach ( $campaigns as $camp ) {
			if ( ! empty( $camp['opens_at'] ) && $now < (string) $camp['opens_at'] ) {
				continue;
			}
			if ( ! empty( $camp['closes_at'] ) && $now > (string) $camp['closes_at'] ) {
				continue;
			}
			$cid     = (int) $camp['id'];
			$raw_cnt = $counts_map[ $cid ] ?? array(
				'confirmed_participants' => 0,
				'waitlist_participants'  => 0,
				'confirmed_submissions'  => 0,
			);
			$max_cap = $camp['max_capacity'];
			$taken   = (int) $raw_cnt['confirmed_participants'];
			$rem     = null !== $max_cap ? max( 0, (int) $max_cap - $taken ) : null;

			$dto = array(
				'id'                     => $cid,
				'slug'                   => (string) $camp['slug'],
				'title'                  => (string) $camp['title'],
				'description_excerpt'    => wp_html_excerpt( wp_strip_all_tags( (string) $camp['description'] ), 160, '…' ),
				'location'               => (string) $camp['location'],
				'event_date_label'       => (string) $camp['event_date_label'],
				'mode'                   => (string) $camp['mode'],
				'url'                    => CGT_Sondages_Router::get_campaign_url( (string) $camp['slug'] ),
				'closes_at'              => $camp['closes_at'],
				'max_capacity'           => $max_cap,
				'confirmed_participants' => $taken,
				'confirmed_submissions'  => (int) $raw_cnt['confirmed_submissions'],
				'remaining_seats'        => $rem,
				'allow_guests'           => (bool) $camp['allow_guests'],
				'allow_waitlist'         => (bool) $camp['allow_waitlist'],
				'calendar_event_id'      => $camp['calendar_event_id'],
			);

			/**
			 * Filtre chaque campagne publique retournée par l'API REST et `cgt_sondages_get_open_campaigns()`.
			 */
			$items[] = (array) apply_filters( 'cgt_sondages_rest_public_campaign', $dto, $camp );
		}

		return $items;
	}
}

if ( ! function_exists( 'cgt_sondages_get_campaign_report' ) ) {
	/**
	 * Helper global public : retourne le rapport structuré complet d'une campagne.
	 *
	 * @param array<string, mixed> $filters Filtres optionnels (status, syndicat, date_from, date_to).
	 * @return array<string, mixed>
	 */
	function cgt_sondages_get_campaign_report( int $campaign_id, array $filters = array() ): array {
		return CGT_Sondages_Reports::get_campaign_report( $campaign_id, $filters );
	}
}
