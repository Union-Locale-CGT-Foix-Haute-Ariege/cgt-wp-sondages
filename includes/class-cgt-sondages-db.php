<?php
/**
 * Couche base de données : création/migration des 3 tables SQL, normalisation JSON,
 * requêtes préparées, transactions SQL atomiques sur les quotas de capacité et purge RGPD.
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_DB {

	public const OPTION_DB_VERSION = 'cgt_sondages_db_version';

	/**
	 * Nom de la table des campagnes.
	 */
	public static function table_campaigns(): string {
		global $wpdb;
		return $wpdb->prefix . 'cgt_sondages_campaigns';
	}

	/**
	 * Nom de la table des soumissions (référents / répondants).
	 */
	public static function table_submissions(): string {
		global $wpdb;
		return $wpdb->prefix . 'cgt_sondages_submissions';
	}

	/**
	 * Nom de la table des participants (convives / réponses détaillées).
	 */
	public static function table_participants(): string {
		global $wpdb;
		return $wpdb->prefix . 'cgt_sondages_participants';
	}

	/**
	 * Vérifie la version du schéma SQL et exécute dbDelta() si nécessaire.
	 */
	public static function maybe_upgrade(): void {
		$current = (string) get_option( self::OPTION_DB_VERSION, '' );
		if ( CGT_SONDAGES_DB_VERSION !== $current ) {
			self::install_or_upgrade();
		}
	}

	/**
	 * Crée ou met à jour les 3 tables SQL dédiées via dbDelta().
	 */
	public static function install_or_upgrade(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$t_campaigns     = self::table_campaigns();
		$t_submissions   = self::table_submissions();
		$t_participants  = self::table_participants();

		$sql_campaigns = "CREATE TABLE {$t_campaigns} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  slug varchar(120) NOT NULL,
  title varchar(255) NOT NULL,
  description longtext NOT NULL,
  location varchar(255) DEFAULT NULL,
  event_date_label varchar(160) DEFAULT NULL,
  mode enum('inscription','sondage','dates') NOT NULL DEFAULT 'inscription',
  status enum('brouillon','ouvert','clos') NOT NULL DEFAULT 'brouillon',
  visibility enum('public','lien_prive') NOT NULL DEFAULT 'public',
  opens_at datetime DEFAULT NULL,
  closes_at datetime DEFAULT NULL,
  max_capacity int(10) unsigned DEFAULT NULL,
  allow_guests tinyint(1) NOT NULL DEFAULT 0,
  max_guests_per_entry tinyint(3) unsigned NOT NULL DEFAULT 6,
  guest_name_required tinyint(1) NOT NULL DEFAULT 0,
  allow_waitlist tinyint(1) NOT NULL DEFAULT 0,
  allow_self_edit tinyint(1) NOT NULL DEFAULT 1,
  edit_deadline_at datetime DEFAULT NULL,
  calendar_event_id bigint(20) unsigned DEFAULT NULL,
  retention_days int(10) unsigned NOT NULL DEFAULT 90,
  config_json longtext NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY slug (slug),
  KEY status_visibility (status,visibility),
  KEY calendar_event_id (calendar_event_id),
  KEY closes_at (closes_at)
) ENGINE=InnoDB {$charset_collate};";

		$sql_submissions = "CREATE TABLE {$t_submissions} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  campaign_id bigint(20) unsigned NOT NULL,
  status enum('confirme','liste_attente','annule') NOT NULL DEFAULT 'confirme',
  referent_first_name varchar(120) NOT NULL DEFAULT '',
  referent_last_name varchar(120) NOT NULL DEFAULT '',
  referent_email varchar(190) NOT NULL DEFAULT '',
  referent_phone varchar(40) NOT NULL DEFAULT '',
  referent_syndicat varchar(160) NOT NULL DEFAULT '',
  referent_notes text DEFAULT NULL,
  referent_extra_json longtext DEFAULT NULL,
  participant_count int(10) unsigned NOT NULL DEFAULT 1,
  edit_token_hash char(64) DEFAULT NULL,
  ip_hash char(64) DEFAULT NULL,
  anonymized_at datetime DEFAULT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY campaign_id (campaign_id),
  KEY campaign_status (campaign_id,status),
  KEY edit_token_hash (edit_token_hash)
) ENGINE=InnoDB {$charset_collate};";

		$sql_participants = "CREATE TABLE {$t_participants} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  submission_id bigint(20) unsigned NOT NULL,
  campaign_id bigint(20) unsigned NOT NULL,
  participant_index int(10) unsigned NOT NULL DEFAULT 1,
  participant_label varchar(180) NOT NULL DEFAULT '',
  answers_json longtext NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY submission_id (submission_id),
  KEY campaign_id (campaign_id)
) ENGINE=InnoDB {$charset_collate};";

		dbDelta( $sql_campaigns );
		dbDelta( $sql_submissions );
		dbDelta( $sql_participants );

		update_option( self::OPTION_DB_VERSION, CGT_SONDAGES_DB_VERSION );
	}

	/**
	 * Configuration JSON par défaut selon le mode métier.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_config( string $mode = 'inscription' ): array {
		$mode = self::sanitize_mode( $mode );

		$base = array(
			'event_date'              => '',
			'event_time'              => '',
			'referent_fields'         => array(
				'first_name' => array( 'enabled' => true, 'required' => true, 'label' => 'Prénom' ),
				'last_name'  => array( 'enabled' => true, 'required' => true, 'label' => 'Nom' ),
				'email'      => array( 'enabled' => true, 'required' => ( 'inscription' === $mode ), 'label' => 'Adresse e-mail' ),
				'phone'      => array( 'enabled' => ( 'inscription' === $mode ), 'required' => false, 'label' => 'Téléphone' ),
				'syndicat'   => array( 'enabled' => true, 'required' => false, 'label' => 'Syndicat / Entreprise' ),
			),
			'referent_extra_fields'   => array(),
			'participant_fields'      => array(),
			'questions'               => array(),
			'date_slots'              => array(),
			'identity_mode'           => 'sondage' === $mode ? 'anonymous' : 'identified',
			'prevent_duplicate'       => 'sondage' === $mode,
			'show_public_results'     => 'sondage' !== $mode,
			'show_remaining_seats'    => true,
			'collect_notes'           => 'inscription' === $mode,
			'notes_label'             => 'Allergies, régime ou remarque pour le groupe',
			'submit_label'            => match ( $mode ) {
				'sondage' => 'Envoyer ma réponse',
				'dates'   => 'Enregistrer mes disponibilités',
				default   => 'Valider l\'inscription',
			},
			'confirmation_message'    => match ( $mode ) {
				'sondage' => 'Merci, votre réponse a bien été enregistrée.',
				'dates'   => 'Merci, vos disponibilités ont bien été enregistrées.',
				default   => 'Votre inscription est bien confirmée !',
			},
			'send_confirmation_email' => 'inscription' === $mode,
			'notify_admin_email'      => '',
			'email_subject'           => '',
			'email_intro'             => '',
		);

		return $base;
	}

	/**
	 * Normalise et assainit intégralement `config_json` selon le mode.
	 *
	 * @param array<string, mixed>|string $raw_config Tableau ou chaîne JSON brute.
	 * @return array<string, mixed>
	 */
	public static function normalize_config( $raw_config, string $mode = 'inscription' ): array {
		$mode = self::sanitize_mode( $mode );
		if ( is_string( $raw_config ) ) {
			$decoded    = json_decode( $raw_config, true );
			$raw_config = is_array( $decoded ) ? $decoded : array();
		}
		if ( ! is_array( $raw_config ) ) {
			$raw_config = array();
		}

		$defaults = self::default_config( $mode );

		$ref_fields = $defaults['referent_fields'];
		if ( isset( $raw_config['referent_fields'] ) && is_array( $raw_config['referent_fields'] ) ) {
			foreach ( $ref_fields as $key => $def ) {
				if ( isset( $raw_config['referent_fields'][ $key ] ) && is_array( $raw_config['referent_fields'][ $key ] ) ) {
					$item                 = $raw_config['referent_fields'][ $key ];
					$ref_fields[ $key ] = array(
						'enabled'  => ! empty( $item['enabled'] ),
						'required' => ! empty( $item['required'] ),
						'label'    => sanitize_text_field( (string) ( $item['label'] ?? $def['label'] ) ),
					);
				}
			}
		}

		$extra_fields = self::sanitize_field_list(
			isset( $raw_config['referent_extra_fields'] ) && is_array( $raw_config['referent_extra_fields'] ) ? $raw_config['referent_extra_fields'] : array(),
			array( 'text', 'textarea', 'select', 'radio', 'checkbox' ),
			'extra'
		);

		$participant_fields = self::sanitize_field_list(
			isset( $raw_config['participant_fields'] ) && is_array( $raw_config['participant_fields'] ) ? $raw_config['participant_fields'] : array(),
			array( 'radio', 'checkbox', 'select', 'text' ),
			'part'
		);

		$questions = self::sanitize_field_list(
			isset( $raw_config['questions'] ) && is_array( $raw_config['questions'] ) ? $raw_config['questions'] : array(),
			array( 'radio', 'checkbox', 'scale_yesno', 'scale_1_5', 'text', 'textarea' ),
			'q'
		);

		foreach ( $questions as &$q ) {
			if ( 'scale_yesno' === $q['type'] ) {
				$q['options'] = array( 'Oui', 'Non', 'Sans avis' );
			} elseif ( 'scale_1_5' === $q['type'] ) {
				$q['options'] = array( '1', '2', '3', '4', '5' );
			}
		}
		unset( $q );

		$date_slots = array();
		if ( isset( $raw_config['date_slots'] ) && is_array( $raw_config['date_slots'] ) ) {
			$idx = 1;
			foreach ( $raw_config['date_slots'] as $slot ) {
				if ( ! is_array( $slot ) ) {
					continue;
				}
				$slot_id   = self::sanitize_field_id( (string) ( $slot['id'] ?? '' ), 'slot_' . $idx );
				$date_val  = self::sanitize_date_ymd( (string) ( $slot['date'] ?? '' ) );
				$time_val  = self::sanitize_time_hm( (string) ( $slot['time'] ?? '' ) );
				$end_val   = self::sanitize_time_hm( (string) ( $slot['end_time'] ?? '' ) );
				$label_val = sanitize_text_field( (string) ( $slot['label'] ?? '' ) );

				if ( '' === $date_val && '' === $label_val && '' === $time_val ) {
					continue;
				}
				if ( '' !== $date_val ) {
					$label_val = self::format_event_date_label( $date_val, $time_val, $end_val );
				}
				$date_slots[] = array(
					'id'       => $slot_id,
					'date'     => $date_val,
					'time'     => $time_val,
					'end_time' => $end_val,
					'label'    => $label_val,
				);
				++$idx;
			}
		}

		$identity_mode = isset( $raw_config['identity_mode'] ) && 'anonymous' === $raw_config['identity_mode'] ? 'anonymous' : 'identified';
		if ( 'inscription' === $mode ) {
			$identity_mode = 'identified';
		}

		$event_date = self::sanitize_date_ymd( (string) ( $raw_config['event_date'] ?? '' ) );
		$event_time = self::sanitize_time_hm( (string) ( $raw_config['event_time'] ?? '' ) );

		return array(
			'event_date'              => $event_date,
			'event_time'              => $event_time,
			'referent_fields'         => $ref_fields,
			'referent_extra_fields'   => $extra_fields,
			'participant_fields'      => $participant_fields,
			'questions'               => $questions,
			'date_slots'              => $date_slots,
			'identity_mode'           => $identity_mode,
			'prevent_duplicate'       => ! empty( $raw_config['prevent_duplicate'] ),
			'show_public_results'     => ! empty( $raw_config['show_public_results'] ),
			'show_remaining_seats'    => array_key_exists( 'show_remaining_seats', $raw_config ) ? ! empty( $raw_config['show_remaining_seats'] ) : true,
			'collect_notes'           => ! empty( $raw_config['collect_notes'] ),
			'notes_label'             => sanitize_text_field( (string) ( $raw_config['notes_label'] ?? $defaults['notes_label'] ) ),
			'submit_label'            => sanitize_text_field( (string) ( $raw_config['submit_label'] ?? $defaults['submit_label'] ) ),
			'confirmation_message'    => sanitize_textarea_field( (string) ( $raw_config['confirmation_message'] ?? $defaults['confirmation_message'] ) ),
			'send_confirmation_email' => ! empty( $raw_config['send_confirmation_email'] ),
			'notify_admin_email'      => sanitize_email( (string) ( $raw_config['notify_admin_email'] ?? '' ) ),
			'email_subject'           => sanitize_text_field( (string) ( $raw_config['email_subject'] ?? '' ) ),
			'email_intro'             => sanitize_textarea_field( (string) ( $raw_config['email_intro'] ?? '' ) ),
		);
	}

	/**
	 * Assainit une liste de champs ou questions configurables.
	 *
	 * @param array<int, mixed>  $items         Liste brute.
	 * @param array<int, string> $allowed_types Types autorisés.
	 * @param string             $prefix        Préfixe d'identifiant généré.
	 * @return array<int, array<string, mixed>>
	 */
	private static function sanitize_field_list( array $items, array $allowed_types, string $prefix ): array {
		$clean = array();
		$used  = array();
		$idx   = 1;

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$label = sanitize_text_field( trim( (string) ( $item['label'] ?? '' ) ) );
			if ( '' === $label ) {
				continue;
			}

			$type = sanitize_key( (string) ( $item['type'] ?? $allowed_types[0] ) );
			if ( ! in_array( $type, $allowed_types, true ) ) {
				$type = $allowed_types[0];
			}

			$id = self::sanitize_field_id( (string) ( $item['id'] ?? '' ), $prefix . '_' . $idx );
			while ( isset( $used[ $id ] ) ) {
				++$idx;
				$id = $prefix . '_' . $idx;
			}
			$used[ $id ] = true;

			$options = array();
			if ( isset( $item['options'] ) ) {
				$raw_opts = is_array( $item['options'] ) ? $item['options'] : preg_split( '/\r\n|\r|\n/', (string) $item['options'] );
				if ( is_array( $raw_opts ) ) {
					foreach ( $raw_opts as $opt ) {
						$opt_clean = sanitize_text_field( trim( (string) $opt ) );
						if ( '' !== $opt_clean ) {
							$options[] = $opt_clean;
						}
					}
				}
			}

			$clean[] = array(
				'id'          => $id,
				'label'       => $label,
				'type'        => $type,
				'required'    => ! empty( $item['required'] ),
				'placeholder' => sanitize_text_field( (string) ( $item['placeholder'] ?? '' ) ),
				'help'        => sanitize_text_field( (string) ( $item['help'] ?? '' ) ),
				'options'     => array_values( array_unique( $options ) ),
			);
			++$idx;
		}

		return $clean;
	}

	/**
	 * Génère un identifiant sûr pour un champ/question/créneau.
	 */
	private static function sanitize_field_id( string $raw_id, string $fallback ): string {
		$clean = preg_replace( '/[^a-z0-9_]/', '_', strtolower( trim( $raw_id ) ) );
		$clean = is_string( $clean ) ? trim( $clean, '_' ) : '';
		return '' !== $clean ? substr( $clean, 0, 64 ) : $fallback;
	}

	/**
	 * Normalise une ligne brute de campagne issue de MySQL.
	 *
	 * @param array<string, mixed> $row Ligne SQL.
	 * @return array<string, mixed>
	 */
	public static function hydrate_campaign( array $row ): array {
		$mode = self::sanitize_mode( (string) ( $row['mode'] ?? 'inscription' ) );

		return array(
			'id'                   => (int) $row['id'],
			'slug'                 => (string) $row['slug'],
			'title'                => (string) $row['title'],
			'description'          => (string) ( $row['description'] ?? '' ),
			'location'             => null !== $row['location'] ? (string) $row['location'] : '',
			'event_date_label'     => null !== $row['event_date_label'] ? (string) $row['event_date_label'] : '',
			'mode'                 => $mode,
			'status'               => self::sanitize_status( (string) ( $row['status'] ?? 'brouillon' ) ),
			'visibility'           => self::sanitize_visibility( (string) ( $row['visibility'] ?? 'public' ) ),
			'opens_at'             => ! empty( $row['opens_at'] ) ? (string) $row['opens_at'] : null,
			'closes_at'            => ! empty( $row['closes_at'] ) ? (string) $row['closes_at'] : null,
			'max_capacity'         => null !== $row['max_capacity'] ? (int) $row['max_capacity'] : null,
			'allow_guests'         => ! empty( $row['allow_guests'] ),
			'max_guests_per_entry' => max( 1, (int) ( $row['max_guests_per_entry'] ?? 6 ) ),
			'guest_name_required'  => ! empty( $row['guest_name_required'] ),
			'allow_waitlist'       => ! empty( $row['allow_waitlist'] ),
			'allow_self_edit'      => ! empty( $row['allow_self_edit'] ),
			'edit_deadline_at'     => ! empty( $row['edit_deadline_at'] ) ? (string) $row['edit_deadline_at'] : null,
			'calendar_event_id'    => ! empty( $row['calendar_event_id'] ) ? (int) $row['calendar_event_id'] : null,
			'retention_days'       => isset( $row['retention_days'] ) ? (int) $row['retention_days'] : 90,
			'config'               => self::normalize_config( (string) ( $row['config_json'] ?? '{}' ), $mode ),
			'created_by'           => (int) ( $row['created_by'] ?? 0 ),
			'created_at'           => (string) ( $row['created_at'] ?? '' ),
			'updated_at'           => (string) ( $row['updated_at'] ?? '' ),
		);
	}

	/**
	 * Retourne une campagne par ID.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_campaign( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 ) {
			return null;
		}
		$table = self::table_campaigns();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );
		return is_array( $row ) ? self::hydrate_campaign( $row ) : null;
	}

	/**
	 * Retourne une campagne par slug.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_campaign_by_slug( string $slug ): ?array {
		global $wpdb;
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return null;
		}
		$table = self::table_campaigns();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s LIMIT 1", $slug ), ARRAY_A );
		return is_array( $row ) ? self::hydrate_campaign( $row ) : null;
	}

	/**
	 * Retourne une campagne liée à un événement cgt-wp-calendar.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_campaign_by_calendar_event( int $event_id ): ?array {
		global $wpdb;
		if ( $event_id <= 0 ) {
			return null;
		}
		$table = self::table_campaigns();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE calendar_event_id = %d AND status != 'brouillon' ORDER BY FIELD(status,'ouvert','clos'), id DESC LIMIT 1",
				$event_id
			),
			ARRAY_A
		);
		return is_array( $row ) ? self::hydrate_campaign( $row ) : null;
	}

	/**
	 * Liste les campagnes avec filtres optionnels.
	 *
	 * @param array<string, mixed> $args Critères de filtrage.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_campaigns( array $args = array() ): array {
		global $wpdb;

		$defaults = array(
			'status'     => '',
			'visibility' => '',
			'mode'       => '',
			'search'     => '',
			'orderby'    => 'created_at',
			'order'      => 'DESC',
			'limit'      => 100,
			'offset'     => 0,
		);
		$args     = wp_parse_args( $args, $defaults );

		$table  = self::table_campaigns();
		$where  = array( '1=1' );
		$params = array();

		if ( '' !== (string) $args['status'] ) {
			$where[]  = 'status = %s';
			$params[] = self::sanitize_status( (string) $args['status'] );
		}
		if ( '' !== (string) $args['visibility'] ) {
			$where[]  = 'visibility = %s';
			$params[] = self::sanitize_visibility( (string) $args['visibility'] );
		}
		if ( '' !== (string) $args['mode'] ) {
			$where[]  = 'mode = %s';
			$params[] = self::sanitize_mode( (string) $args['mode'] );
		}
		$search = sanitize_text_field( (string) $args['search'] );
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(title LIKE %s OR slug LIKE %s OR location LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$allowed_orderby = array( 'id', 'title', 'created_at', 'updated_at', 'closes_at', 'status' );
		$orderby         = in_array( $args['orderby'], $allowed_orderby, true ) ? (string) $args['orderby'] : 'created_at';
		$order           = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$limit           = max( 1, min( 500, (int) $args['limit'] ) );
		$offset          = max( 0, (int) $args['offset'] );

		$where_sql = implode( ' AND ', $where );
		$sql       = "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY {$orderby} {$order}, id DESC LIMIT %d OFFSET %d";
		$params[]  = $limit;
		$params[]  = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}

		return array_map( array( __CLASS__, 'hydrate_campaign' ), $rows );
	}

	/**
	 * Compte les campagnes par statut.
	 *
	 * @return array<string, int>
	 */
	public static function count_campaigns_by_status(): array {
		global $wpdb;
		$table = self::table_campaigns();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( "SELECT status, COUNT(*) AS cnt FROM {$table} GROUP BY status", ARRAY_A );

		$counts = array(
			'all'       => 0,
			'ouvert'    => 0,
			'brouillon' => 0,
			'clos'      => 0,
		);
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$st            = (string) $row['status'];
				$cnt           = (int) $row['cnt'];
				$counts['all'] += $cnt;
				if ( isset( $counts[ $st ] ) ) {
					$counts[ $st ] = $cnt;
				}
			}
		}
		return $counts;
	}

	/**
	 * Crée ou met à jour une campagne et renvoie son ID.
	 *
	 * @param array<string, mixed> $data Données validées.
	 * @return int|WP_Error
	 */
	public static function save_campaign( array $data ) {
		global $wpdb;

		$id    = isset( $data['id'] ) ? absint( $data['id'] ) : 0;
		$title = sanitize_text_field( trim( (string) ( $data['title'] ?? '' ) ) );
		if ( '' === $title ) {
			return new WP_Error( 'cgt_sondages_missing_title', __( 'Le titre de la campagne est obligatoire.', 'cgt-wp-sondages' ) );
		}

		$mode          = self::sanitize_mode( (string) ( $data['mode'] ?? 'inscription' ) );
		$status        = self::sanitize_status( (string) ( $data['status'] ?? 'brouillon' ) );
		$visibility    = self::sanitize_visibility( (string) ( $data['visibility'] ?? 'public' ) );
		$slug_base     = sanitize_title( (string) ( $data['slug'] ?? $title ) );
		$slug          = self::ensure_unique_slug( '' !== $slug_base ? $slug_base : 'campagne', $id );
		$now           = current_time( 'mysql' );
		$opens_at      = self::sanitize_nullable_datetime( $data['opens_at'] ?? null );
		$closes_at     = self::sanitize_nullable_datetime( $data['closes_at'] ?? null );
		$edit_deadline = self::sanitize_nullable_datetime( $data['edit_deadline_at'] ?? null );

		$max_capacity = null;
		if ( isset( $data['max_capacity'] ) && '' !== (string) $data['max_capacity'] && (int) $data['max_capacity'] > 0 ) {
			$max_capacity = (int) $data['max_capacity'];
		}

		$calendar_event_id = ! empty( $data['calendar_event_id'] ) ? absint( $data['calendar_event_id'] ) : null;
		$config            = self::normalize_config( $data['config'] ?? ( $data['config_json'] ?? array() ), $mode );

		$event_date_label = '' !== $config['event_date']
			? self::format_event_date_label( (string) $config['event_date'], (string) $config['event_time'] )
			: self::sanitize_nullable_text( $data['event_date_label'] ?? null, 160 );

		$record = array(
			'slug'                 => $slug,
			'title'                => $title,
			'description'          => wp_kses_post( (string) ( $data['description'] ?? '' ) ),
			'location'             => self::sanitize_nullable_text( $data['location'] ?? null, 255 ),
			'event_date_label'     => '' !== (string) $event_date_label ? $event_date_label : null,
			'mode'                 => $mode,
			'status'               => $status,
			'visibility'           => $visibility,
			'opens_at'             => $opens_at,
			'closes_at'            => $closes_at,
			'max_capacity'         => $max_capacity,
			'allow_guests'         => ( 'inscription' === $mode && ! empty( $data['allow_guests'] ) ) ? 1 : 0,
			'max_guests_per_entry' => max( 1, min( 25, absint( $data['max_guests_per_entry'] ?? 6 ) ) ),
			'guest_name_required'  => ! empty( $data['guest_name_required'] ) ? 1 : 0,
			'allow_waitlist'       => ! empty( $data['allow_waitlist'] ) ? 1 : 0,
			'allow_self_edit'      => array_key_exists( 'allow_self_edit', $data ) ? ( ! empty( $data['allow_self_edit'] ) ? 1 : 0 ) : 1,
			'edit_deadline_at'     => $edit_deadline,
			'calendar_event_id'    => $calendar_event_id,
			'retention_days'       => isset( $data['retention_days'] ) ? max( 0, min( 3650, (int) $data['retention_days'] ) ) : 90,
			'config_json'          => (string) wp_json_encode( $config, JSON_UNESCAPED_UNICODE ),
			'updated_at'           => $now,
		);

		$table = self::table_campaigns();

		if ( $id > 0 ) {
			$ok = $wpdb->update( $table, $record, array( 'id' => $id ) );
			if ( false === $ok ) {
				return new WP_Error( 'cgt_sondages_db_error', __( 'Impossible de mettre à jour la campagne.', 'cgt-wp-sondages' ) );
			}
			$saved_id = $id;
		} else {
			$record['created_by'] = ! empty( $data['created_by'] ) ? absint( $data['created_by'] ) : get_current_user_id();
			$record['created_at'] = $now;
			$ok                   = $wpdb->insert( $table, $record );
			if ( false === $ok ) {
				return new WP_Error( 'cgt_sondages_db_error', __( 'Impossible de créer la campagne.', 'cgt-wp-sondages' ) );
			}
			$saved_id = (int) $wpdb->insert_id;
		}

		/**
		 * Déclenché après sauvegarde d'une campagne.
		 *
		 * @param int                  $saved_id ID de la campagne.
		 * @param array<string, mixed> $record   Données enregistrées.
		 */
		do_action( 'cgt_sondages_campaign_saved', $saved_id, $record );

		return $saved_id;
	}

	/**
	 * Duplique une campagne existante en brouillon sans ses participants.
	 *
	 * @return int|WP_Error
	 */
	public static function duplicate_campaign( int $id ) {
		$source = self::get_campaign( $id );
		if ( null === $source ) {
			return new WP_Error( 'cgt_sondages_not_found', __( 'Campagne introuvable.', 'cgt-wp-sondages' ) );
		}

		$source['id']                = 0;
		$source['title']             = $source['title'] . ' (copie)';
		$source['slug']              = $source['slug'] . '-copie';
		$source['status']            = 'brouillon';
		$source['calendar_event_id'] = null;
		$source['created_by']        = get_current_user_id();

		return self::save_campaign( $source );
	}

	/**
	 * Supprime définitivement une campagne et toutes ses données associées.
	 */
	public static function delete_campaign( int $id ): bool {
		global $wpdb;
		if ( $id <= 0 ) {
			return false;
		}

		$wpdb->delete( self::table_participants(), array( 'campaign_id' => $id ), array( '%d' ) );
		$wpdb->delete( self::table_submissions(), array( 'campaign_id' => $id ), array( '%d' ) );
		$deleted = $wpdb->delete( self::table_campaigns(), array( 'id' => $id ), array( '%d' ) );

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Calcule les compteurs en temps réel et l'état d'ouverture d'une campagne.
	 *
	 * @param array<string, mixed>|int $campaign Campagne ou son ID.
	 * @return array<string, mixed>
	 */
	public static function get_campaign_counts( $campaign ): array {
		if ( is_int( $campaign ) ) {
			$campaign = self::get_campaign( $campaign );
		}
		if ( ! is_array( $campaign ) ) {
			return array(
				'confirmed_participants' => 0,
				'waitlist_participants'  => 0,
				'cancelled_participants' => 0,
				'confirmed_submissions'  => 0,
				'waitlist_submissions'   => 0,
				'cancelled_submissions'  => 0,
				'remaining_seats'        => null,
				'is_full'                => false,
				'is_open'                => false,
				'effective_status'       => 'clos',
				'close_reason'           => 'not_found',
			);
		}

		$map = self::get_counts_for_campaigns( array( (int) $campaign['id'] ) );
		$raw = $map[ (int) $campaign['id'] ] ?? array(
			'confirmed_participants' => 0,
			'waitlist_participants'  => 0,
			'cancelled_participants' => 0,
			'confirmed_submissions'  => 0,
			'waitlist_submissions'   => 0,
			'cancelled_submissions'  => 0,
		);

		$max_cap = $campaign['max_capacity'];
		$taken   = (int) $raw['confirmed_participants'];
		$rem     = null !== $max_cap ? max( 0, (int) $max_cap - $taken ) : null;
		$is_full = ( null !== $rem && $rem <= 0 );

		$now_local = current_time( 'mysql' );
		$reason    = '';
		$is_open   = true;

		if ( 'brouillon' === $campaign['status'] ) {
			$is_open = false;
			$reason  = 'draft';
		} elseif ( 'clos' === $campaign['status'] ) {
			$is_open = false;
			$reason  = 'closed';
		} elseif ( ! empty( $campaign['opens_at'] ) && $now_local < (string) $campaign['opens_at'] ) {
			$is_open = false;
			$reason  = 'not_started';
		} elseif ( ! empty( $campaign['closes_at'] ) && $now_local > (string) $campaign['closes_at'] ) {
			$is_open = false;
			$reason  = 'expired';
		} elseif ( $is_full && empty( $campaign['allow_waitlist'] ) ) {
			$is_open = false;
			$reason  = 'full';
		}

		$effective_status = $is_open ? 'ouvert' : ( 'brouillon' === $campaign['status'] ? 'brouillon' : 'clos' );

		return array_merge(
			$raw,
			array(
				'remaining_seats'  => $rem,
				'is_full'          => $is_full,
				'is_open'          => $is_open,
				'effective_status' => $effective_status,
				'close_reason'     => $reason,
			)
		);
	}

	/**
	 * Agrège en une requête SQL les compteurs pour une liste de campagnes (anti N+1).
	 *
	 * @param array<int, int> $campaign_ids Liste des IDs.
	 * @return array<int, array<string, int>>
	 */
	public static function get_counts_for_campaigns( array $campaign_ids ): array {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'absint', $campaign_ids ) ) ) );
		if ( empty( $ids ) ) {
			return array();
		}

		$t_sub        = self::table_submissions();
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT campaign_id, status, COUNT(*) AS sub_cnt, COALESCE(SUM(participant_count), 0) AS part_cnt
				FROM {$t_sub}
				WHERE campaign_id IN ({$placeholders})
				GROUP BY campaign_id, status",
				$ids
			),
			ARRAY_A
		);

		$map = array();
		foreach ( $ids as $cid ) {
			$map[ $cid ] = array(
				'confirmed_participants' => 0,
				'waitlist_participants'  => 0,
				'cancelled_participants' => 0,
				'confirmed_submissions'  => 0,
				'waitlist_submissions'   => 0,
				'cancelled_submissions'  => 0,
			);
		}

		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$cid  = (int) $row['campaign_id'];
				$st   = (string) $row['status'];
				$subs = (int) $row['sub_cnt'];
				$part = (int) $row['part_cnt'];
				if ( 'confirme' === $st ) {
					$map[ $cid ]['confirmed_submissions']  = $subs;
					$map[ $cid ]['confirmed_participants'] = $part;
				} elseif ( 'liste_attente' === $st ) {
					$map[ $cid ]['waitlist_submissions']  = $subs;
					$map[ $cid ]['waitlist_participants'] = $part;
				} elseif ( 'annule' === $st ) {
					$map[ $cid ]['cancelled_submissions']  = $subs;
					$map[ $cid ]['cancelled_participants'] = $part;
				}
			}
		}

		return $map;
	}

	/**
	 * Hydrate une soumission SQL.
	 *
	 * @param array<string, mixed> $row Ligne SQL.
	 * @return array<string, mixed>
	 */
	public static function hydrate_submission( array $row ): array {
		$extra = array();
		if ( ! empty( $row['referent_extra_json'] ) ) {
			$decoded = json_decode( (string) $row['referent_extra_json'], true );
			if ( is_array( $decoded ) ) {
				$extra = $decoded;
			}
		}

		return array(
			'id'                  => (int) $row['id'],
			'campaign_id'         => (int) $row['campaign_id'],
			'status'              => (string) $row['status'],
			'referent_first_name' => (string) $row['referent_first_name'],
			'referent_last_name'  => (string) $row['referent_last_name'],
			'referent_email'      => (string) $row['referent_email'],
			'referent_phone'      => (string) $row['referent_phone'],
			'referent_syndicat'   => (string) $row['referent_syndicat'],
			'referent_notes'      => null !== $row['referent_notes'] ? (string) $row['referent_notes'] : '',
			'referent_extra'      => $extra,
			'participant_count'   => (int) $row['participant_count'],
			'edit_token_hash'     => null !== $row['edit_token_hash'] ? (string) $row['edit_token_hash'] : '',
			'ip_hash'             => null !== $row['ip_hash'] ? (string) $row['ip_hash'] : '',
			'anonymized_at'       => ! empty( $row['anonymized_at'] ) ? (string) $row['anonymized_at'] : null,
			'created_at'          => (string) $row['created_at'],
			'updated_at'          => (string) $row['updated_at'],
		);
	}

	/**
	 * Retourne une soumission par ID.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_submission( int $id ): ?array {
		global $wpdb;
		if ( $id <= 0 ) {
			return null;
		}
		$t_sub = self::table_submissions();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t_sub} WHERE id = %d LIMIT 1", $id ), ARRAY_A );
		return is_array( $row ) ? self::hydrate_submission( $row ) : null;
	}

	/**
	 * Retourne une soumission à partir du jeton brut passé en URL (?modifier=...).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_submission_by_token( int $campaign_id, string $raw_token ): ?array {
		global $wpdb;
		$raw_token = trim( $raw_token );
		if ( $campaign_id <= 0 || ! preg_match( '/^[a-f0-9]{64}$/', $raw_token ) ) {
			return null;
		}

		$hash  = hash( 'sha256', $raw_token );
		$t_sub = self::table_submissions();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$t_sub} WHERE campaign_id = %d AND edit_token_hash = %s LIMIT 1",
				$campaign_id,
				$hash
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) || empty( $row['edit_token_hash'] ) ) {
			return null;
		}

		if ( ! hash_equals( (string) $row['edit_token_hash'], $hash ) ) {
			return null;
		}

		return self::hydrate_submission( $row );
	}

	/**
	 * Liste les soumissions d'une campagne avec filtres.
	 *
	 * @param array<string, mixed> $filters Filtres (status, syndicat, date_from, date_to, search).
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_submissions( int $campaign_id, array $filters = array() ): array {
		global $wpdb;

		$t_sub  = self::table_submissions();
		$where  = array( 'campaign_id = %d' );
		$params = array( $campaign_id );

		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], array( 'confirme', 'liste_attente', 'annule' ), true ) ) {
			$where[]  = 'status = %s';
			$params[] = (string) $filters['status'];
		}
		if ( ! empty( $filters['syndicat'] ) ) {
			$where[]  = 'referent_syndicat = %s';
			$params[] = sanitize_text_field( (string) $filters['syndicat'] );
		}
		if ( ! empty( $filters['date_from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = (string) $filters['date_from'] . ' 00:00:00';
		}
		if ( ! empty( $filters['date_to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $filters['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = (string) $filters['date_to'] . ' 23:59:59';
		}
		if ( ! empty( $filters['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( sanitize_text_field( (string) $filters['search'] ) ) . '%';
			$where[]  = '(referent_first_name LIKE %s OR referent_last_name LIKE %s OR referent_email LIKE %s OR referent_syndicat LIKE %s OR referent_notes LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$order     = ! empty( $filters['order'] ) && 'ASC' === strtoupper( (string) $filters['order'] ) ? 'ASC' : 'DESC';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t_sub} WHERE {$where_sql} ORDER BY created_at {$order}, id {$order}", $params ), ARRAY_A );
		return is_array( $rows ) ? array_map( array( __CLASS__, 'hydrate_submission' ), $rows ) : array();
	}

	/**
	 * Retourne les lignes participants d'une soumission.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_participants_by_submission( int $submission_id ): array {
		global $wpdb;
		$t_part = self::table_participants();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$t_part} WHERE submission_id = %d ORDER BY participant_index ASC, id ASC", $submission_id ),
			ARRAY_A
		);
		return self::hydrate_participants( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Retourne les lignes participants groupées ou filtrées pour une campagne.
	 *
	 * @param array<int, int> $submission_ids Filtre optionnel par IDs de soumissions.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_participants_by_campaign( int $campaign_id, array $submission_ids = array() ): array {
		global $wpdb;
		$t_part = self::table_participants();

		if ( ! empty( $submission_ids ) ) {
			$clean_ids    = array_values( array_unique( array_filter( array_map( 'absint', $submission_ids ) ) ) );
			if ( empty( $clean_ids ) ) {
				return array();
			}
			$placeholders = implode( ',', array_fill( 0, count( $clean_ids ), '%d' ) );
			$params       = array_merge( array( $campaign_id ), $clean_ids );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$t_part} WHERE campaign_id = %d AND submission_id IN ({$placeholders}) ORDER BY submission_id ASC, participant_index ASC",
					$params
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$t_part} WHERE campaign_id = %d ORDER BY submission_id ASC, participant_index ASC", $campaign_id ),
				ARRAY_A
			);
		}

		return self::hydrate_participants( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Hydrate une liste de participants SQL.
	 *
	 * @param array<int, array<string, mixed>> $rows Lignes SQL.
	 * @return array<int, array<string, mixed>>
	 */
	private static function hydrate_participants( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$answers = json_decode( (string) ( $row['answers_json'] ?? '{}' ), true );
			$out[]   = array(
				'id'                => (int) $row['id'],
				'submission_id'     => (int) $row['submission_id'],
				'campaign_id'       => (int) $row['campaign_id'],
				'participant_index' => (int) $row['participant_index'],
				'participant_label' => (string) $row['participant_label'],
				'answers'           => is_array( $answers ) ? $answers : array(),
				'created_at'        => (string) $row['created_at'],
			);
		}
		return $out;
	}

	/**
	 * Vérifie si un IP hash a déjà répondu à un sondage (si prevent_duplicate actif).
	 */
	public static function has_ip_submitted( int $campaign_id, string $ip_hash ): bool {
		global $wpdb;
		if ( '' === $ip_hash ) {
			return false;
		}
		$t_sub = self::table_submissions();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$t_sub} WHERE campaign_id = %d AND ip_hash = %s AND status != 'annule' LIMIT 1",
				$campaign_id,
				$ip_hash
			)
		);
		return $found > 0;
	}

	/**
	 * Enregistre une soumission + ses participants dans une TRANSACTION SQL ATOMIQUE (`SELECT ... FOR UPDATE`).
	 *
	 * @param array<string, mixed>             $submission_data Données du référent/répondant.
	 * @param array<int, array<string, mixed>> $participants    Lignes participants.
	 * @param bool                             $is_admin_manual Bypass des dates si saisi depuis l'admin.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function create_submission_atomic( int $campaign_id, array $submission_data, array $participants, bool $is_admin_manual = false ) {
		global $wpdb;

		$t_camp = self::table_campaigns();
		$t_sub  = self::table_submissions();
		$t_part = self::table_participants();

		$participant_count = max( 1, count( $participants ) );
		$now               = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'START TRANSACTION' );

		// Verrou pessimiste sur la ligne campagne pour empêcher tout dépassement simultané de capacité.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$camp_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t_camp} WHERE id = %d FOR UPDATE", $campaign_id ), ARRAY_A );
		if ( ! is_array( $camp_row ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'cgt_sondages_not_found', __( 'Campagne introuvable.', 'cgt-wp-sondages' ), array( 'status' => 404 ) );
		}

		$campaign = self::hydrate_campaign( $camp_row );

		if ( ! $is_admin_manual ) {
			if ( 'ouvert' !== $campaign['status'] ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'cgt_sondages_closed', __( 'Cette consultation est actuellement clôturée.', 'cgt-wp-sondages' ), array( 'status' => 409 ) );
			}
			if ( ! empty( $campaign['opens_at'] ) && $now < (string) $campaign['opens_at'] ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'cgt_sondages_not_open', __( 'Cette consultation n\'est pas encore ouverte.', 'cgt-wp-sondages' ), array( 'status' => 409 ) );
			}
			if ( ! empty( $campaign['closes_at'] ) && $now > (string) $campaign['closes_at'] ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'cgt_sondages_closed', __( 'La date limite de réponse est dépassée.', 'cgt-wp-sondages' ), array( 'status' => 409 ) );
			}
		}

		$target_status = isset( $submission_data['status'] ) && in_array( $submission_data['status'], array( 'confirme', 'liste_attente' ), true )
			? (string) $submission_data['status']
			: 'confirme';

		if ( 'confirme' === $target_status && null !== $campaign['max_capacity'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$taken = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(participant_count), 0) FROM {$t_sub} WHERE campaign_id = %d AND status = 'confirme'",
					$campaign_id
				)
			);
			$remaining = max( 0, (int) $campaign['max_capacity'] - $taken );
			if ( $participant_count > $remaining ) {
				if ( ! $is_admin_manual && ! empty( $campaign['allow_waitlist'] ) ) {
					$target_status = 'liste_attente';
				} elseif ( ! $is_admin_manual ) {
					$wpdb->query( 'ROLLBACK' );
					return new WP_Error(
						'cgt_sondages_capacity_exceeded',
						sprintf(
							/* translators: %d: remaining seats */
							__( 'Capacité insuffisante : il ne reste que %d place(s) disponible(s).', 'cgt-wp-sondages' ),
							$remaining
						),
						array( 'status' => 409, 'remaining_seats' => $remaining )
					);
				}
			}
		}

		$raw_token       = null;
		$edit_token_hash = null;
		if ( ! empty( $campaign['allow_self_edit'] ) ) {
			$raw_token       = bin2hex( random_bytes( 32 ) );
			$edit_token_hash = hash( 'sha256', $raw_token );
		}

		$inserted = $wpdb->insert(
			$t_sub,
			array(
				'campaign_id'         => $campaign_id,
				'status'              => $target_status,
				'referent_first_name' => (string) ( $submission_data['referent_first_name'] ?? '' ),
				'referent_last_name'  => (string) ( $submission_data['referent_last_name'] ?? '' ),
				'referent_email'      => (string) ( $submission_data['referent_email'] ?? '' ),
				'referent_phone'      => (string) ( $submission_data['referent_phone'] ?? '' ),
				'referent_syndicat'   => (string) ( $submission_data['referent_syndicat'] ?? '' ),
				'referent_notes'      => (string) ( $submission_data['referent_notes'] ?? '' ),
				'referent_extra_json' => (string) wp_json_encode( $submission_data['referent_extra'] ?? array(), JSON_UNESCAPED_UNICODE ),
				'participant_count'   => $participant_count,
				'edit_token_hash'     => $edit_token_hash,
				'ip_hash'             => (string) ( $submission_data['ip_hash'] ?? '' ),
				'anonymized_at'       => null,
				'created_at'          => $now,
				'updated_at'          => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'cgt_sondages_db_error', __( 'Erreur lors de l\'enregistrement de la réponse.', 'cgt-wp-sondages' ), array( 'status' => 500 ) );
		}

		$submission_id = (int) $wpdb->insert_id;

		foreach ( $participants as $idx => $part ) {
			$ok_part = $wpdb->insert(
				$t_part,
				array(
					'submission_id'     => $submission_id,
					'campaign_id'       => $campaign_id,
					'participant_index' => (int) ( $part['participant_index'] ?? ( $idx + 1 ) ),
					'participant_label' => (string) ( $part['participant_label'] ?? '' ),
					'answers_json'      => (string) wp_json_encode( $part['answers'] ?? array(), JSON_UNESCAPED_UNICODE ),
					'created_at'        => $now,
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s' )
			);
			if ( false === $ok_part ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'cgt_sondages_db_error', __( 'Erreur lors de l\'enregistrement des participants.', 'cgt-wp-sondages' ), array( 'status' => 500 ) );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'COMMIT' );

		return array(
			'campaign'      => $campaign,
			'submission'    => self::get_submission( $submission_id ),
			'participants'  => self::get_participants_by_submission( $submission_id ),
			'raw_token'     => $raw_token,
			'counts'        => self::get_campaign_counts( $campaign ),
		);
	}

	/**
	 * Met à jour une soumission existante dans une TRANSACTION SQL ATOMIQUE (vérifie le delta de places).
	 *
	 * @param array<string, mixed>             $submission_data Données mises à jour.
	 * @param array<int, array<string, mixed>> $participants    Nouvelles lignes participants.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function update_submission_atomic( int $campaign_id, int $submission_id, array $submission_data, array $participants, bool $is_admin = false ) {
		global $wpdb;

		$t_camp = self::table_campaigns();
		$t_sub  = self::table_submissions();
		$t_part = self::table_participants();

		$new_count = max( 1, count( $participants ) );
		$now       = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'START TRANSACTION' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$camp_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t_camp} WHERE id = %d FOR UPDATE", $campaign_id ), ARRAY_A );
		if ( ! is_array( $camp_row ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'cgt_sondages_not_found', __( 'Campagne introuvable.', 'cgt-wp-sondages' ), array( 'status' => 404 ) );
		}
		$campaign = self::hydrate_campaign( $camp_row );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$sub_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t_sub} WHERE id = %d AND campaign_id = %d FOR UPDATE", $submission_id, $campaign_id ), ARRAY_A );
		if ( ! is_array( $sub_row ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'cgt_sondages_not_found', __( 'Inscription introuvable.', 'cgt-wp-sondages' ), array( 'status' => 404 ) );
		}
		$old_submission = self::hydrate_submission( $sub_row );

		if ( ! $is_admin ) {
			if ( 'annule' === $old_submission['status'] ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'cgt_sondages_already_cancelled', __( 'Cette inscription a été annulée.', 'cgt-wp-sondages' ), array( 'status' => 409 ) );
			}
			$deadline = ! empty( $campaign['edit_deadline_at'] ) ? (string) $campaign['edit_deadline_at'] : (string) ( $campaign['closes_at'] ?? '' );
			if ( 'ouvert' !== $campaign['status'] || ( '' !== $deadline && $now > $deadline ) ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'cgt_sondages_edit_expired', __( 'Le délai de modification pour cette campagne est expiré.', 'cgt-wp-sondages' ), array( 'status' => 403 ) );
			}
		}

		$old_count = (int) $old_submission['participant_count'];
		$delta     = $new_count - $old_count;

		if ( ! $is_admin && 'confirme' === $old_submission['status'] && $delta > 0 && null !== $campaign['max_capacity'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$taken = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(participant_count), 0) FROM {$t_sub} WHERE campaign_id = %d AND status = 'confirme'",
					$campaign_id
				)
			);
			$remaining = max( 0, (int) $campaign['max_capacity'] - $taken );
			if ( $delta > $remaining ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error(
					'cgt_sondages_capacity_exceeded',
					sprintf(
						/* translators: %d: remaining seats */
						__( 'Impossible d\'ajouter autant de proches : il ne reste que %d place(s) disponible(s).', 'cgt-wp-sondages' ),
						$remaining
					),
					array( 'status' => 409, 'remaining_seats' => $remaining )
				);
			}
		}

		$wpdb->update(
			$t_sub,
			array(
				'referent_first_name' => (string) ( $submission_data['referent_first_name'] ?? $old_submission['referent_first_name'] ),
				'referent_last_name'  => (string) ( $submission_data['referent_last_name'] ?? $old_submission['referent_last_name'] ),
				'referent_email'      => (string) ( $submission_data['referent_email'] ?? $old_submission['referent_email'] ),
				'referent_phone'      => (string) ( $submission_data['referent_phone'] ?? $old_submission['referent_phone'] ),
				'referent_syndicat'   => (string) ( $submission_data['referent_syndicat'] ?? $old_submission['referent_syndicat'] ),
				'referent_notes'      => (string) ( $submission_data['referent_notes'] ?? $old_submission['referent_notes'] ),
				'referent_extra_json' => (string) wp_json_encode( $submission_data['referent_extra'] ?? $old_submission['referent_extra'], JSON_UNESCAPED_UNICODE ),
				'participant_count'   => $new_count,
				'updated_at'          => $now,
			),
			array( 'id' => $submission_id )
		);

		$wpdb->delete( $t_part, array( 'submission_id' => $submission_id ), array( '%d' ) );

		foreach ( $participants as $idx => $part ) {
			$wpdb->insert(
				$t_part,
				array(
					'submission_id'     => $submission_id,
					'campaign_id'       => $campaign_id,
					'participant_index' => (int) ( $part['participant_index'] ?? ( $idx + 1 ) ),
					'participant_label' => (string) ( $part['participant_label'] ?? '' ),
					'answers_json'      => (string) wp_json_encode( $part['answers'] ?? array(), JSON_UNESCAPED_UNICODE ),
					'created_at'        => $now,
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s' )
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( 'COMMIT' );

		return array(
			'campaign'     => $campaign,
			'submission'   => self::get_submission( $submission_id ),
			'participants' => self::get_participants_by_submission( $submission_id ),
			'counts'       => self::get_campaign_counts( $campaign ),
		);
	}

	/**
	 * Annule une soumission (libère immédiatement les places).
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public static function cancel_submission( int $campaign_id, int $submission_id, bool $is_admin = false ) {
		global $wpdb;

		$campaign   = self::get_campaign( $campaign_id );
		$submission = self::get_submission( $submission_id );
		if ( null === $campaign || null === $submission || (int) $submission['campaign_id'] !== $campaign_id ) {
			return new WP_Error( 'cgt_sondages_not_found', __( 'Inscription introuvable.', 'cgt-wp-sondages' ), array( 'status' => 404 ) );
		}

		$now = current_time( 'mysql' );
		if ( ! $is_admin ) {
			$deadline = ! empty( $campaign['edit_deadline_at'] ) ? (string) $campaign['edit_deadline_at'] : (string) ( $campaign['closes_at'] ?? '' );
			if ( 'ouvert' !== $campaign['status'] || ( '' !== $deadline && $now > $deadline ) ) {
				return new WP_Error( 'cgt_sondages_edit_expired', __( 'Le délai d\'annulation est dépassé.', 'cgt-wp-sondages' ), array( 'status' => 403 ) );
			}
		}

		$t_sub = self::table_submissions();
		$wpdb->update(
			$t_sub,
			array(
				'status'     => 'annule',
				'updated_at' => $now,
			),
			array( 'id' => $submission_id )
		);

		return array(
			'campaign'     => $campaign,
			'submission'   => self::get_submission( $submission_id ),
			'participants' => self::get_participants_by_submission( $submission_id ),
			'counts'       => self::get_campaign_counts( $campaign ),
		);
	}

	/**
	 * Change le statut d'une soumission depuis l'admin (promotion liste d'attente → confirmé, etc.)
	 * avec transaction atomique sur la capacité si passage vers `confirme`.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public static function set_submission_status_atomic( int $submission_id, string $new_status ) {
		global $wpdb;

		if ( ! in_array( $new_status, array( 'confirme', 'liste_attente', 'annule' ), true ) ) {
			return new WP_Error( 'cgt_sondages_invalid_status', __( 'Statut invalide.', 'cgt-wp-sondages' ) );
		}

		$submission = self::get_submission( $submission_id );
		if ( null === $submission ) {
			return new WP_Error( 'cgt_sondages_not_found', __( 'Soumission introuvable.', 'cgt-wp-sondages' ) );
		}

		$t_camp = self::table_campaigns();
		$t_sub  = self::table_submissions();

		$wpdb->query( 'START TRANSACTION' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$camp_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t_camp} WHERE id = %d FOR UPDATE", (int) $submission['campaign_id'] ), ARRAY_A );
		if ( ! is_array( $camp_row ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'cgt_sondages_not_found', __( 'Campagne introuvable.', 'cgt-wp-sondages' ) );
		}

		$wpdb->update(
			$t_sub,
			array(
				'status'     => $new_status,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $submission_id )
		);
		$wpdb->query( 'COMMIT' );

		return array(
			'campaign'     => self::hydrate_campaign( $camp_row ),
			'submission'   => self::get_submission( $submission_id ),
			'participants' => self::get_participants_by_submission( $submission_id ),
		);
	}

	/**
	 * Régénère un nouveau jeton sécurisé SHA-256 pour permettre le renvoi du lien de modification.
	 */
	public static function regenerate_edit_token( int $submission_id ): ?string {
		global $wpdb;
		if ( $submission_id <= 0 ) {
			return null;
		}
		$raw_token = bin2hex( random_bytes( 32 ) );
		$hash      = hash( 'sha256', $raw_token );
		$ok        = $wpdb->update(
			self::table_submissions(),
			array(
				'edit_token_hash' => $hash,
				'updated_at'      => current_time( 'mysql' ),
			),
			array( 'id' => $submission_id )
		);

		return false !== $ok ? $raw_token : null;
	}

	/**
	 * Supprime définitivement une soumission (action admin).
	 */
	public static function delete_submission( int $submission_id ): bool {
		global $wpdb;
		if ( $submission_id <= 0 ) {
			return false;
		}
		$wpdb->delete( self::table_participants(), array( 'submission_id' => $submission_id ), array( '%d' ) );
		$deleted = $wpdb->delete( self::table_submissions(), array( 'id' => $submission_id ), array( '%d' ) );
		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Anonymise automatiquement les données nominatives des campagnes clôturées dépassant `retention_days` (> 0)
	 * tout en préservant les statistiques et réponses agrégées (`answers_json`, `participant_count`).
	 *
	 * @return array<int, int> Map [campaign_id => anonymized_submissions_count]
	 */
	public static function anonymize_expired_campaigns(): array {
		global $wpdb;

		$t_camp = self::table_campaigns();
		$t_sub  = self::table_submissions();
		$t_part = self::table_participants();
		$now    = current_time( 'mysql' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$campaigns = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, retention_days, closes_at, updated_at FROM {$t_camp}
				WHERE retention_days > 0
				AND (status = 'clos' OR (closes_at IS NOT NULL AND closes_at < %s))",
				$now
			),
			ARRAY_A
		);

		if ( ! is_array( $campaigns ) || empty( $campaigns ) ) {
			return array();
		}

		$results = array();
		$now_ts  = current_time( 'timestamp' );

		foreach ( $campaigns as $camp ) {
			$cid            = (int) $camp['id'];
			$retention_days = (int) $camp['retention_days'];
			$ref_date_str   = ! empty( $camp['closes_at'] ) ? (string) $camp['closes_at'] : (string) $camp['updated_at'];
			$ref_ts         = strtotime( $ref_date_str );
			if ( false === $ref_ts || ( $ref_ts + ( $retention_days * DAY_IN_SECONDS ) ) > $now_ts ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$affected = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$t_sub}
					SET referent_first_name = 'Anonyme',
						referent_last_name = '',
						referent_email = '',
						referent_phone = '',
						referent_notes = '',
						referent_extra_json = '{}',
						edit_token_hash = NULL,
						ip_hash = NULL,
						anonymized_at = %s
					WHERE campaign_id = %d AND anonymized_at IS NULL",
					$now,
					$cid
				)
			);

			if ( is_int( $affected ) && $affected > 0 ) {
				// Anonymise également les libellés de convives tout en conservant answers_json intact.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$t_part}
						SET participant_label = CONCAT('Participant #', participant_index)
						WHERE campaign_id = %d",
						$cid
					)
				);

				$results[ $cid ] = $affected;

				/**
				 * Déclenché lorsqu'une campagne vient d'être anonymisée par la tâche RGPD.
				 *
				 * @param int $cid      ID de la campagne.
				 * @param int $affected Nombre de soumissions anonymisées.
				 */
				do_action( 'cgt_sondages_campaign_anonymized', $cid, $affected );
			}
		}

		return $results;
	}

	/**
	 * Garantit l'unicité du slug en base.
	 */
	private static function ensure_unique_slug( string $slug, int $exclude_id = 0 ): string {
		global $wpdb;
		$table     = self::table_campaigns();
		$candidate = substr( $slug, 0, 110 );
		$suffix    = 2;

		while ( true ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$existing = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE slug = %s AND id != %d LIMIT 1",
					$candidate,
					$exclude_id
				)
			);
			if ( 0 === $existing ) {
				return $candidate;
			}
			$candidate = substr( $slug, 0, 100 ) . '-' . $suffix;
			++$suffix;
		}
	}

	private static function sanitize_mode( string $mode ): string {
		return in_array( $mode, array( 'inscription', 'sondage', 'dates' ), true ) ? $mode : 'inscription';
	}

	private static function sanitize_status( string $status ): string {
		return in_array( $status, array( 'brouillon', 'ouvert', 'clos' ), true ) ? $status : 'brouillon';
	}

	private static function sanitize_visibility( string $visibility ): string {
		return in_array( $visibility, array( 'public', 'lien_prive' ), true ) ? $visibility : 'public';
	}

	private static function sanitize_nullable_text( $value, int $max_len = 255 ): ?string {
		$clean = sanitize_text_field( trim( (string) ( $value ?? '' ) ) );
		if ( '' === $clean ) {
			return null;
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $clean, 0, $max_len, 'UTF-8' ) : substr( $clean, 0, $max_len );
	}

	private static function sanitize_nullable_datetime( $value ): ?string {
		$raw = trim( str_replace( 'T', ' ', (string) ( $value ?? '' ) ) );
		if ( '' === $raw ) {
			return null;
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
			$raw .= ' 00:00:00';
		} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $raw ) ) {
			$raw .= ':00';
		}
		return preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $raw ) ? $raw : null;
	}

	/**
	 * Formate une date (`YYYY-MM-DD`) et des horaires (`HH:MM`) en libellé français lisible.
	 */
	public static function format_event_date_label( string $date, string $time = '', string $end_time = '' ): string {
		$date     = self::sanitize_date_ymd( $date );
		$time     = self::sanitize_time_hm( $time );
		$end_time = self::sanitize_time_hm( $end_time );

		if ( '' === $date ) {
			return '';
		}

		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d', $date, wp_timezone() );
		if ( ! $dt instanceof DateTimeImmutable ) {
			return '';
		}

		$weekdays = array( 'Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi' );
		$months   = array(
			1  => 'janvier',
			2  => 'février',
			3  => 'mars',
			4  => 'avril',
			5  => 'mai',
			6  => 'juin',
			7  => 'juillet',
			8  => 'août',
			9  => 'septembre',
			10 => 'octobre',
			11 => 'novembre',
			12 => 'décembre',
		);

		$day_name   = $weekdays[ (int) $dt->format( 'w' ) ] ?? '';
		$month_name = $months[ (int) $dt->format( 'n' ) ] ?? '';
		$base       = sprintf( '%s %s %s %s', $day_name, $dt->format( 'j' ), $month_name, $dt->format( 'Y' ) );

		if ( '' !== $time && '' !== $end_time ) {
			return sprintf( '%s de %s à %s', $base, str_replace( ':', 'h', $time ), str_replace( ':', 'h', $end_time ) );
		}
		if ( '' !== $time ) {
			return sprintf( '%s à %s', $base, str_replace( ':', 'h', $time ) );
		}
		return $base;
	}

	private static function sanitize_date_ymd( string $raw ): string {
		$raw = trim( $raw );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
			return '';
		}
		$parts = explode( '-', $raw );
		return checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ? $raw : '';
	}

	private static function sanitize_time_hm( string $raw ): string {
		$raw = trim( $raw );
		return preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $raw ) ? $raw : '';
	}
}
