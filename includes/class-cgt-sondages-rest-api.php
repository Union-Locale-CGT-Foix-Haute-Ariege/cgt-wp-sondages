<?php
/**
 * Contrôleur API REST sous `/wp-json/ul-cgt/v1/sondages/...` :
 * - GET  /public
 * - GET  /event/{event_id}
 * - POST /{slug}/submit
 * - POST /{slug}/update
 * - POST /{slug}/cancel
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_REST_API {

	public const REST_NAMESPACE = 'ul-cgt/v1';

	/**
	 * Enregistre les hooks d'initialisation REST.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Déclare toutes les routes REST de l'extension.
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/sondages/public',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_public_campaigns' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'mode'  => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_key',
					),
					'limit' => array(
						'type'              => 'integer',
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/sondages/event/(?P<event_id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_event_registration' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'event_id' => array(
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/sondages/(?P<slug>[a-zA-Z0-9\-_]+)/submit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_submit' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/sondages/(?P<slug>[a-zA-Z0-9\-_]+)/update',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_update' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/sondages/(?P<slug>[a-zA-Z0-9\-_]+)/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'handle_cancel' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * GET /wp-json/ul-cgt/v1/sondages/public
	 */
	public static function get_public_campaigns( WP_REST_Request $request ): WP_REST_Response {
		$mode  = sanitize_key( (string) $request->get_param( 'mode' ) );
		$limit = max( 1, min( 100, absint( $request->get_param( 'limit' ) ) ) );

		$items = cgt_sondages_get_open_campaigns(
			array(
				'mode'  => $mode,
				'limit' => $limit,
			)
		);

		return new WP_REST_Response(
			array(
				'items'        => $items,
				'total'        => count( $items ),
				'generated_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			),
			200
		);
	}

	/**
	 * GET /wp-json/ul-cgt/v1/sondages/event/{event_id}
	 */
	public static function get_event_registration( WP_REST_Request $request ): WP_REST_Response {
		$event_id = absint( $request->get_param( 'event_id' ) );
		$dto      = CGT_Sondages_Calendar_Bridge::get_event_registration( $event_id );

		if ( null === $dto ) {
			return new WP_REST_Response(
				array(
					'code'    => 'cgt_sondages_no_linked_campaign',
					'message' => __( 'Aucune campagne d\'inscription liée à cet événement.', 'cgt-wp-sondages' ),
				),
				404
			);
		}

		return new WP_REST_Response( $dto, 200 );
	}

	/**
	 * POST /wp-json/ul-cgt/v1/sondages/{slug}/submit
	 */
	public static function handle_submit( WP_REST_Request $request ): WP_REST_Response {
		$slug     = sanitize_title( (string) $request->get_param( 'slug' ) );
		$campaign = CGT_Sondages_DB::get_campaign_by_slug( $slug );

		if ( null === $campaign || ( 'brouillon' === $campaign['status'] && ! current_user_can( 'edit_posts' ) ) ) {
			return self::error_response( 'cgt_sondages_not_found', __( 'Consultation introuvable.', 'cgt-wp-sondages' ), 404 );
		}

		$payload = self::extract_payload( $request );
		$antispam = self::verify_antispam( $request, $campaign, $payload, 'submit' );
		if ( is_wp_error( $antispam ) ) {
			$status = (int) ( $antispam->get_error_data()['status'] ?? 400 );
			return self::error_response( $antispam->get_error_code(), $antispam->get_error_message(), $status );
		}

		$ip_hash = CGT_Sondages_Plugin::get_client_ip_hash();
		if ( CGT_Sondages_Plugin::is_rate_limited( $ip_hash ) ) {
			return self::error_response(
				'cgt_sondages_rate_limited',
				__( 'Trop de tentatives récentes depuis cette connexion. Merci de patienter avant de réessayer.', 'cgt-wp-sondages' ),
				429
			);
		}

		if ( 'sondage' === $campaign['mode'] && ! empty( $campaign['config']['prevent_duplicate'] ) ) {
			if ( CGT_Sondages_DB::has_ip_submitted( (int) $campaign['id'], $ip_hash ) ) {
				return self::error_response(
					'cgt_sondages_duplicate_vote',
					__( 'Une participation a déjà été enregistrée depuis cette connexion.', 'cgt-wp-sondages' ),
					409
				);
			}
		}

		$validated = self::validate_and_prepare_submission( $campaign, $payload );
		if ( is_wp_error( $validated ) ) {
			return self::error_response( $validated->get_error_code(), $validated->get_error_message(), 400 );
		}

		$validated['submission']['ip_hash'] = $ip_hash;

		$result = CGT_Sondages_DB::create_submission_atomic(
			(int) $campaign['id'],
			$validated['submission'],
			$validated['participants'],
			false
		);

		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
			return self::error_response( $result->get_error_code(), $result->get_error_message(), $status, is_array( $data ) ? $data : array() );
		}

		CGT_Sondages_Plugin::increment_rate_limit( $ip_hash );

		$submission   = $result['submission'];
		$participants = $result['participants'];
		$raw_token    = $result['raw_token'];
		$counts       = $result['counts'];

		CGT_Sondages_Mailer::send_submission_email( $campaign, $submission, $participants, $raw_token, 'created' );

		/**
		 * Déclenché après toute soumission réussie (inscription, sondage ou dates).
		 * Idéal pour brancher des alertes externes (Nextcloud Talk, webhook, etc.).
		 */
		do_action( 'cgt_sondages_after_submission', $campaign, $submission, $participants, $counts );

		$edit_url = ( ! empty( $campaign['allow_self_edit'] ) && is_string( $raw_token ) && '' !== $raw_token )
			? CGT_Sondages_Router::get_campaign_url( (string) $campaign['slug'], array( 'modifier' => $raw_token ) )
			: '';

		$public_results = self::maybe_build_public_results( $campaign );

		$message = 'liste_attente' === $submission['status']
			? __( 'La jauge est atteinte : votre inscription est placée en liste d\'attente.', 'cgt-wp-sondages' )
			: (string) ( $campaign['config']['confirmation_message'] ?? __( 'Votre réponse a bien été enregistrée.', 'cgt-wp-sondages' ) );

		return new WP_REST_Response(
			array(
				'success'        => true,
				'submission_id'  => (int) $submission['id'],
				'status'         => (string) $submission['status'],
				'message'        => $message,
				'edit_url'       => $edit_url,
				'counts'         => $counts,
				'summary'        => self::build_client_summary( $campaign, $submission, $participants ),
				'public_results' => $public_results,
			),
			201
		);
	}

	/**
	 * POST /wp-json/ul-cgt/v1/sondages/{slug}/update
	 */
	public static function handle_update( WP_REST_Request $request ): WP_REST_Response {
		$slug     = sanitize_title( (string) $request->get_param( 'slug' ) );
		$campaign = CGT_Sondages_DB::get_campaign_by_slug( $slug );

		if ( null === $campaign ) {
			return self::error_response( 'cgt_sondages_not_found', __( 'Consultation introuvable.', 'cgt-wp-sondages' ), 404 );
		}

		$payload   = self::extract_payload( $request );
		$raw_token = sanitize_text_field( (string) ( $payload['token'] ?? $request->get_param( 'token' ) ?? '' ) );
		$existing  = CGT_Sondages_DB::get_submission_by_token( (int) $campaign['id'], $raw_token );

		if ( null === $existing ) {
			return self::error_response( 'cgt_sondages_invalid_token', __( 'Lien de modification invalide ou expiré.', 'cgt-wp-sondages' ), 403 );
		}

		$antispam = self::verify_antispam( $request, $campaign, $payload, 'update' );
		if ( is_wp_error( $antispam ) ) {
			$status = (int) ( $antispam->get_error_data()['status'] ?? 400 );
			return self::error_response( $antispam->get_error_code(), $antispam->get_error_message(), $status );
		}

		$validated = self::validate_and_prepare_submission( $campaign, $payload );
		if ( is_wp_error( $validated ) ) {
			return self::error_response( $validated->get_error_code(), $validated->get_error_message(), 400 );
		}

		$result = CGT_Sondages_DB::update_submission_atomic(
			(int) $campaign['id'],
			(int) $existing['id'],
			$validated['submission'],
			$validated['participants'],
			false
		);

		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
			return self::error_response( $result->get_error_code(), $result->get_error_message(), $status, is_array( $data ) ? $data : array() );
		}

		$submission   = $result['submission'];
		$participants = $result['participants'];
		$counts       = $result['counts'];

		CGT_Sondages_Mailer::send_submission_email( $campaign, $submission, $participants, $raw_token, 'updated' );

		/**
		 * Déclenché après modification autonome d'une soumission via jeton SHA-256.
		 */
		do_action( 'cgt_sondages_after_submission_update', $campaign, $submission, $participants, $counts );

		return new WP_REST_Response(
			array(
				'success'        => true,
				'submission_id'  => (int) $submission['id'],
				'status'         => (string) $submission['status'],
				'message'        => __( 'Vos modifications ont bien été enregistrées.', 'cgt-wp-sondages' ),
				'edit_url'       => CGT_Sondages_Router::get_campaign_url( (string) $campaign['slug'], array( 'modifier' => $raw_token ) ),
				'counts'         => $counts,
				'summary'        => self::build_client_summary( $campaign, $submission, $participants ),
				'public_results' => self::maybe_build_public_results( $campaign ),
			),
			200
		);
	}

	/**
	 * POST /wp-json/ul-cgt/v1/sondages/{slug}/cancel
	 */
	public static function handle_cancel( WP_REST_Request $request ): WP_REST_Response {
		$slug     = sanitize_title( (string) $request->get_param( 'slug' ) );
		$campaign = CGT_Sondages_DB::get_campaign_by_slug( $slug );

		if ( null === $campaign ) {
			return self::error_response( 'cgt_sondages_not_found', __( 'Consultation introuvable.', 'cgt-wp-sondages' ), 404 );
		}

		$payload   = self::extract_payload( $request );
		$raw_token = sanitize_text_field( (string) ( $payload['token'] ?? $request->get_param( 'token' ) ?? '' ) );
		$existing  = CGT_Sondages_DB::get_submission_by_token( (int) $campaign['id'], $raw_token );

		if ( null === $existing ) {
			return self::error_response( 'cgt_sondages_invalid_token', __( 'Lien d\'annulation invalide ou expiré.', 'cgt-wp-sondages' ), 403 );
		}

		$result = CGT_Sondages_DB::cancel_submission( (int) $campaign['id'], (int) $existing['id'], false );
		if ( is_wp_error( $result ) ) {
			$data   = $result->get_error_data();
			$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400;
			return self::error_response( $result->get_error_code(), $result->get_error_message(), $status );
		}

		$submission   = $result['submission'];
		$participants = $result['participants'];
		$counts       = $result['counts'];

		CGT_Sondages_Mailer::send_submission_email( $campaign, $submission, $participants, null, 'cancelled' );

		/**
		 * Déclenché après annulation autonome d'une soumission.
		 */
		do_action( 'cgt_sondages_after_submission_cancel', $campaign, $submission, $counts );

		return new WP_REST_Response(
			array(
				'success'       => true,
				'submission_id' => (int) $submission['id'],
				'status'        => 'annule',
				'message'       => __( 'Votre inscription a bien été annulée et les places ont été libérées.', 'cgt-wp-sondages' ),
				'counts'        => $counts,
			),
			200
		);
	}

	/**
	 * Extrait le payload JSON ou formulaire de la requête REST.
	 *
	 * @return array<string, mixed>
	 */
	private static function extract_payload( WP_REST_Request $request ): array {
		$json = $request->get_json_params();
		if ( is_array( $json ) && ! empty( $json ) ) {
			return $json;
		}
		$params = $request->get_body_params();
		return is_array( $params ) ? $params : array();
	}

	/**
	 * Vérifie les 4 couches anti-spam (honeypot, chronomètre signé >= 2s, nonce/mobile, filtre).
	 *
	 * @param array<string, mixed> $campaign Campagne.
	 * @param array<string, mixed> $payload  Payload brut.
	 * @return true|WP_Error
	 */
	private static function verify_antispam( WP_REST_Request $request, array $campaign, array $payload, string $action ) {
		$bypass = (bool) apply_filters( 'cgt_sondages_rest_verify_antispam', false, $request, $campaign, $action );
		if ( $bypass ) {
			return true;
		}

		// 1. Honeypot invisible.
		$honeypot = trim( (string) ( $payload['cgt_hp_website'] ?? '' ) );
		if ( '' !== $honeypot ) {
			return new WP_Error( 'cgt_sondages_spam_detected', __( 'Requête rejetée.', 'cgt-wp-sondages' ), array( 'status' => 400 ) );
		}

		// 2. Source Web : vérifie le nonce WP REST si fourni ou chronomètre signé.
		$source = sanitize_key( (string) ( $payload['source'] ?? 'web' ) );
		if ( 'mobile' !== $source ) {
			$ts  = isset( $payload['form_ts'] ) ? (int) $payload['form_ts'] : 0;
			$sig = isset( $payload['form_sig'] ) ? (string) $payload['form_sig'] : '';
			if ( ! CGT_Sondages_Plugin::verify_form_timestamp( (string) $campaign['slug'], $ts, $sig ) ) {
				return new WP_Error(
					'cgt_sondages_too_fast',
					__( 'Validation de sécurité expirée ou soumission trop rapide. Veuillez recharger la page puis réessayer.', 'cgt-wp-sondages' ),
					array( 'status' => 400 )
				);
			}
		}

		return true;
	}

	/**
	 * Valide et structure les données Référent + Participants selon le mode de la campagne.
	 *
	 * @param array<string, mixed> $campaign Campagne.
	 * @param array<string, mixed> $payload  Données reçues.
	 * @return array{submission: array<string, mixed>, participants: array<int, array<string, mixed>>}|WP_Error
	 */
	public static function validate_and_prepare_submission( array $campaign, array $payload, bool $is_admin = false ) {
		$mode   = (string) $campaign['mode'];
		$config = $campaign['config'];
		$ref    = isset( $payload['referent'] ) && is_array( $payload['referent'] ) ? $payload['referent'] : $payload;

		$first_name = sanitize_text_field( trim( (string) ( $ref['first_name'] ?? '' ) ) );
		$last_name  = sanitize_text_field( trim( (string) ( $ref['last_name'] ?? '' ) ) );
		$email      = sanitize_email( trim( (string) ( $ref['email'] ?? '' ) ) );
		$phone      = sanitize_text_field( trim( (string) ( $ref['phone'] ?? '' ) ) );
		$syndicat   = sanitize_text_field( trim( (string) ( $ref['syndicat'] ?? '' ) ) );
		$notes      = sanitize_textarea_field( trim( (string) ( $payload['notes'] ?? ( $ref['notes'] ?? '' ) ) ) );

		$is_anon = ( 'sondage' === $mode && 'anonymous' === (string) ( $config['identity_mode'] ?? 'anonymous' ) );

		if ( ! $is_anon && ! $is_admin ) {
			$ref_rules = isset( $config['referent_fields'] ) && is_array( $config['referent_fields'] ) ? $config['referent_fields'] : array();
			$checks    = array(
				'first_name' => array( $first_name, __( 'Le prénom est obligatoire.', 'cgt-wp-sondages' ) ),
				'last_name'  => array( $last_name, __( 'Le nom est obligatoire.', 'cgt-wp-sondages' ) ),
				'phone'      => array( $phone, __( 'Le numéro de téléphone est obligatoire.', 'cgt-wp-sondages' ) ),
				'syndicat'   => array( $syndicat, __( 'Le champ Syndicat / Entreprise est obligatoire.', 'cgt-wp-sondages' ) ),
			);
			foreach ( $checks as $key => $info ) {
				$rule = $ref_rules[ $key ] ?? array();
				if ( ! empty( $rule['enabled'] ) && ! empty( $rule['required'] ) && '' === $info[0] ) {
					return new WP_Error( 'cgt_sondages_missing_' . $key, $info[1] );
				}
			}

			$email_rule = $ref_rules['email'] ?? array();
			if ( ! empty( $email_rule['enabled'] ) && ! empty( $email_rule['required'] ) && '' === $email ) {
				return new WP_Error( 'cgt_sondages_missing_email', __( 'L\'adresse e-mail est obligatoire.', 'cgt-wp-sondages' ) );
			}
			if ( '' !== $email && ! is_email( $email ) ) {
				return new WP_Error( 'cgt_sondages_invalid_email', __( 'Adresse e-mail invalide.', 'cgt-wp-sondages' ) );
			}
		} elseif ( '' !== $email && ! is_email( $email ) ) {
			return new WP_Error( 'cgt_sondages_invalid_email', __( 'Adresse e-mail invalide.', 'cgt-wp-sondages' ) );
		}

		if ( $is_anon ) {
			$first_name = 'Anonyme';
			$last_name  = '';
			$phone      = '';
			$syndicat   = '';
		}

		// Champs Référent personnalisés.
		$extra_answers = array();
		$raw_extra     = isset( $ref['extra'] ) && is_array( $ref['extra'] ) ? $ref['extra'] : array();
		foreach ( $config['referent_extra_fields'] as $field ) {
			$fid = (string) $field['id'];
			$val = self::sanitize_answer_value( $raw_extra[ $fid ] ?? null, (string) $field['type'], $field['options'] );
			if ( ! $is_admin && ! empty( $field['required'] ) && self::is_empty_answer( $val ) ) {
				return new WP_Error(
					'cgt_sondages_missing_extra_' . $fid,
					sprintf( __( 'Le champ « %s » est obligatoire.', 'cgt-wp-sondages' ), (string) $field['label'] )
				);
			}
			$extra_answers[ $fid ] = $val;
		}

		$referent_display = trim( $first_name . ' ' . $last_name );
		if ( '' === $referent_display ) {
			$referent_display = '' !== $syndicat ? $syndicat : 'Camarade';
		}

		$participants = array();

		if ( 'inscription' === $mode ) {
			$raw_parts = isset( $payload['participants'] ) && is_array( $payload['participants'] ) ? array_values( $payload['participants'] ) : array();
			if ( empty( $raw_parts ) ) {
				$raw_parts = array( array( 'label' => $referent_display, 'answers' => array() ) );
			}

			$max_per_entry = ! empty( $campaign['allow_guests'] ) ? max( 1, (int) $campaign['max_guests_per_entry'] ) : 1;
			if ( count( $raw_parts ) > $max_per_entry ) {
				return new WP_Error(
					'cgt_sondages_too_many_guests',
					sprintf( __( 'Maximum %d personne(s) par inscription.', 'cgt-wp-sondages' ), $max_per_entry )
				);
			}

			foreach ( $raw_parts as $idx => $raw_p ) {
				if ( ! is_array( $raw_p ) ) {
					continue;
				}
				$p_index = $idx + 1;
				$p_label = sanitize_text_field( trim( (string) ( $raw_p['label'] ?? '' ) ) );

				if ( 1 === $p_index ) {
					$p_label = $referent_display;
				} elseif ( '' === $p_label ) {
					if ( ! $is_admin && ! empty( $campaign['guest_name_required'] ) ) {
						return new WP_Error(
							'cgt_sondages_guest_name_required',
							sprintf( __( 'Merci d\'indiquer le prénom/nom pour le proche #%d.', 'cgt-wp-sondages' ), $p_index )
						);
					}
					$p_label = sprintf( 'Accompagnant #%d de %s', $p_index, $referent_display );
				}

				$raw_ans = isset( $raw_p['answers'] ) && is_array( $raw_p['answers'] ) ? $raw_p['answers'] : array();
				$ans     = array();
				foreach ( $config['participant_fields'] as $field ) {
					$fid = (string) $field['id'];
					$val = self::sanitize_answer_value( $raw_ans[ $fid ] ?? null, (string) $field['type'], $field['options'] );
					if ( ! $is_admin && ! empty( $field['required'] ) && self::is_empty_answer( $val ) ) {
						return new WP_Error(
							'cgt_sondages_missing_answer_' . $fid,
							sprintf( __( 'Merci de renseigner « %1$s » pour %2$s.', 'cgt-wp-sondages' ), (string) $field['label'], $p_label )
						);
					}
					$ans[ $fid ] = $val;
				}

				$participants[] = array(
					'participant_index' => $p_index,
					'participant_label' => $p_label,
					'answers'           => $ans,
				);
			}
		} elseif ( 'sondage' === $mode ) {
			$raw_ans = isset( $payload['answers'] ) && is_array( $payload['answers'] ) ? $payload['answers'] : array();
			$ans     = array();
			foreach ( $config['questions'] as $q ) {
				$qid = (string) $q['id'];
				$val = self::sanitize_answer_value( $raw_ans[ $qid ] ?? null, (string) $q['type'], $q['options'] );
				if ( ! $is_admin && ! empty( $q['required'] ) && self::is_empty_answer( $val ) ) {
					return new WP_Error(
						'cgt_sondages_missing_question_' . $qid,
						sprintf( __( 'La question « %s » est obligatoire.', 'cgt-wp-sondages' ), (string) $q['label'] )
					);
				}
				$ans[ $qid ] = $val;
			}
			$participants[] = array(
				'participant_index' => 1,
				'participant_label' => $referent_display,
				'answers'           => $ans,
			);
		} else {
			// Mode dates (Framadate).
			$raw_slots = isset( $payload['slots'] ) && is_array( $payload['slots'] ) ? $payload['slots'] : array();
			$ans       = array();
			foreach ( $config['date_slots'] as $slot ) {
				$sid = (string) $slot['id'];
				$v   = sanitize_key( (string) ( $raw_slots[ $sid ] ?? 'no' ) );
				if ( ! in_array( $v, array( 'yes', 'maybe', 'no' ), true ) ) {
					$v = 'no';
				}
				$ans[ $sid ] = $v;
			}
			$participants[] = array(
				'participant_index' => 1,
				'participant_label' => $referent_display,
				'answers'           => $ans,
			);
		}

		return array(
			'submission'   => array(
				'referent_first_name' => $first_name,
				'referent_last_name'  => $last_name,
				'referent_email'      => $email,
				'referent_phone'      => $phone,
				'referent_syndicat'   => $syndicat,
				'referent_notes'      => $notes,
				'referent_extra'      => $extra_answers,
			),
			'participants' => $participants,
		);
	}

	/**
	 * Assainit une réponse selon le type de champ/question.
	 *
	 * @param mixed              $raw     Valeur brute.
	 * @param string             $type    Type du champ.
	 * @param array<int, string> $options Options autorisées.
	 * @return string|array<int, string>
	 */
	private static function sanitize_answer_value( $raw, string $type, array $options ) {
		if ( 'checkbox' === $type ) {
			$arr = is_array( $raw ) ? $raw : ( '' !== (string) $raw ? array( (string) $raw ) : array() );
			$out = array();
			foreach ( $arr as $v ) {
				$clean = sanitize_text_field( trim( (string) $v ) );
				if ( '' !== $clean && ( empty( $options ) || in_array( $clean, $options, true ) ) ) {
					$out[] = $clean;
				}
			}
			return array_values( array_unique( $out ) );
		}

		if ( 'textarea' === $type ) {
			return sanitize_textarea_field( trim( (string) ( is_scalar( $raw ) ? $raw : '' ) ) );
		}

		$clean = sanitize_text_field( trim( (string) ( is_scalar( $raw ) ? $raw : '' ) ) );
		if ( in_array( $type, array( 'radio', 'select', 'scale_yesno', 'scale_1_5' ), true ) && '' !== $clean && ! empty( $options ) ) {
			if ( ! in_array( $clean, $options, true ) ) {
				return '';
			}
		}
		return $clean;
	}

	/**
	 * @param string|array<int, string> $val Valeur assainie.
	 */
	private static function is_empty_answer( $val ): bool {
		if ( is_array( $val ) ) {
			return empty( $val );
		}
		return '' === trim( (string) $val );
	}

	/**
	 * Construit le récapitulatif léger renvoyé au navigateur après soumission.
	 *
	 * @return array<string, mixed>
	 */
	private static function build_client_summary( array $campaign, array $submission, array $participants ): array {
		$items = array();
		foreach ( $participants as $part ) {
			$items[] = array(
				'index'   => (int) $part['participant_index'],
				'label'   => (string) $part['participant_label'],
				'answers' => $part['answers'],
			);
		}
		return array(
			'referent'          => trim( (string) $submission['referent_first_name'] . ' ' . (string) $submission['referent_last_name'] ),
			'participant_count' => (int) $submission['participant_count'],
			'participants'      => $items,
			'notes'             => (string) $submission['referent_notes'],
			'mode'              => (string) $campaign['mode'],
		);
	}

	/**
	 * Retourne les résultats agrégés publics si `show_public_results` est activé.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function maybe_build_public_results( array $campaign ): ?array {
		if ( empty( $campaign['config']['show_public_results'] ) ) {
			return null;
		}
		$report = CGT_Sondages_Reports::get_campaign_report( (int) $campaign['id'], array( 'status' => 'confirme' ) );
		if ( 'sondage' === $campaign['mode'] ) {
			return array(
				'total_responses' => (int) $report['kpis']['total_submissions'],
				'questions'       => $report['questions_breakdown'],
			);
		}
		if ( 'dates' === $campaign['mode'] ) {
			return array(
				'total_responses' => (int) $report['kpis']['total_submissions'],
				'slots'           => $report['slots_summary'],
				'top_slots'       => $report['top_slots'],
				'matrix'          => $report['matrix'],
			);
		}
		return null;
	}

	/**
	 * Formate une réponse d'erreur REST homogène.
	 *
	 * @param array<string, mixed> $extra Données complémentaires.
	 */
	private static function error_response( string $code, string $message, int $status, array $extra = array() ): WP_REST_Response {
		return new WP_REST_Response(
			array_merge(
				array(
					'success' => false,
					'code'    => $code,
					'message' => $message,
				),
				$extra
			),
			$status
		);
	}
}
