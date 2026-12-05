<?php
/**
 * Catalogue des 5 modèles 1-clic (presets) pour créer immédiatement une campagne prête à l'emploi.
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_Presets {

	/**
	 * Retourne les 5 modèles prêts à l'emploi (filtrables via `cgt_sondages_presets`).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_presets(): array {
		$d1  = wp_date( 'Y-m-d', strtotime( '+7 days' ) );
		$d2  = wp_date( 'Y-m-d', strtotime( '+9 days' ) );
		$d3  = wp_date( 'Y-m-d', strtotime( '+12 days' ) );
		$sat = wp_date( 'Y-m-d', strtotime( 'next saturday' ) );

		$presets = array(
			'repas_ul'          => array(
				'key'                  => 'repas_ul',
				'icon'                 => '🍽️',
				'label'                => 'Repas convivial / Fête UL',
				'subtitle'             => 'Proches activés, Entrée / Plat / Dessert / Tarif + Allergies',
				'mode'                 => 'inscription',
				'title'                => 'Repas fraternel de l\'Union Locale CGT',
				'description'          => '<p>Inscrivez-vous ainsi que vos proches en quelques secondes. Merci de préciser les choix de menu pour chaque convive.</p>',
				'location'             => 'Bourse du Travail — Foix',
				'event_date_label'     => '',
				'status'               => 'brouillon',
				'visibility'           => 'public',
				'max_capacity'         => 80,
				'allow_guests'         => 1,
				'max_guests_per_entry' => 6,
				'guest_name_required'  => 0,
				'allow_waitlist'       => 1,
				'allow_self_edit'      => 1,
				'retention_days'       => 90,
				'config'               => array(
					'event_date'         => $sat,
					'event_time'         => '12:30',
					'participant_fields' => array(
						array(
							'id'       => 'entree',
							'label'    => 'Entrée',
							'type'     => 'radio',
							'required' => true,
							'options'  => array( 'Salade ariégeoise', 'Terrine campagnarde', 'Assiette végétarienne' ),
						),
						array(
							'id'       => 'plat',
							'label'    => 'Plat chaud',
							'type'     => 'radio',
							'required' => true,
							'options'  => array( 'Axoa de veau & pommes de terre', 'Assiette végétarienne gratinée', 'Menu enfant' ),
						),
						array(
							'id'       => 'dessert',
							'label'    => 'Dessert',
							'type'     => 'radio',
							'required' => true,
							'options'  => array( 'Croustade aux pommes', 'Mousse au chocolat' ),
						),
						array(
							'id'       => 'tarif',
							'label'    => 'Tarif',
							'type'     => 'radio',
							'required' => true,
							'options'  => array( 'Adulte (15 €)', 'Enfant -12 ans (8 €)', 'Solidaire / Privé d\'emploi (Gratuit)' ),
						),
					),
					'collect_notes'      => true,
					'notes_label'        => 'Allergies, régime alimentaire ou remarque pour le groupe',
				),
			),
			'bus_manif'         => array(
				'key'                  => 'bus_manif',
				'icon'                 => '🚌',
				'label'                => 'Départ en bus / Manif',
				'subtitle'             => 'Proches activés, points de ramassage Foix / Tarascon / Pamiers',
				'mode'                 => 'inscription',
				'title'                => 'Réservation bus — Mobilisation unitaire',
				'description'          => '<p>Réservez vos places dans le car affrété par l\'Union Locale. Vous pouvez inscrire plusieurs camarades ou proches en une seule fois.</p>',
				'location'             => 'Départ Ariège (plusieurs arrêts)',
				'event_date_label'     => '',
				'status'               => 'brouillon',
				'visibility'           => 'public',
				'max_capacity'         => 55,
				'allow_guests'         => 1,
				'max_guests_per_entry' => 6,
				'guest_name_required'  => 0,
				'allow_waitlist'       => 1,
				'allow_self_edit'      => 1,
				'retention_days'       => 60,
				'config'               => array(
					'event_date'         => $d1,
					'event_time'         => '07:30',
					'participant_fields' => array(
						array(
							'id'       => 'arret_bus',
							'label'    => 'Point de ramassage souhaité',
							'type'     => 'radio',
							'required' => true,
							'options'  => array( 'Tarascon-sur-Ariège (Gare)', 'Foix (Halle aux Grains)', 'Pamiers (Gare / Parc)', 'Lavelanet (Gare routière)' ),
						),
						array(
							'id'       => 'trajet',
							'label'    => 'Trajet',
							'type'     => 'radio',
							'required' => true,
							'options'  => array( 'Aller-Retour', 'Aller uniquement', 'Retour uniquement' ),
						),
					),
					'collect_notes'      => true,
					'notes_label'        => 'Précisions (matériel, sono, accessibilité, covoiturage…)',
				),
			),
			'stage_ag'          => array(
				'key'                  => 'stage_ag',
				'icon'                 => '📋',
				'label'                => 'Stage syndical / AG',
				'subtitle'             => 'Inscription individuelle, attestation CFESES et déjeuner',
				'mode'                 => 'inscription',
				'title'                => 'Inscription — Assemblée Générale / Stage syndical',
				'description'          => '<p>Merci de confirmer votre participation afin d\'organiser l\'accueil, les documents et le repas du midi.</p>',
				'location'             => 'Bourse du Travail — Foix',
				'event_date_label'     => '',
				'status'               => 'brouillon',
				'visibility'           => 'public',
				'max_capacity'         => 40,
				'allow_guests'         => 0,
				'max_guests_per_entry' => 1,
				'guest_name_required'  => 0,
				'allow_waitlist'       => 1,
				'allow_self_edit'      => 1,
				'retention_days'       => 90,
				'config'               => array(
					'event_date'         => $d2,
					'event_time'         => '09:00',
					'participant_fields' => array(
						array(
							'id'       => 'dejeuner',
							'label'    => 'Déjeuner sur place',
							'type'     => 'radio',
							'required' => true,
							'options'  => array( 'Oui, repas prévu sur place', 'Non, je gère mon déjeuner' ),
						),
						array(
							'id'       => 'cfeses',
							'label'    => 'Congé de formation / convocation',
							'type'     => 'radio',
							'required' => false,
							'options'  => array( 'Demande de congé CFESES déposée', 'Hors temps de travail / Retraité·e', 'Besoin d\'une attestation de présence' ),
						),
					),
					'collect_notes'      => true,
					'notes_label'        => 'Besoins particuliers ou questions à aborder',
				),
			),
			'sondage_syndicats' => array(
				'key'                  => 'sondage_syndicats',
				'icon'                 => '📊',
				'label'                => 'Sondage rapide syndicats',
				'subtitle'             => 'Identifié par syndicat, compatible sondage 1-clic depuis Roundcube',
				'mode'                 => 'sondage',
				'title'                => 'Consultation des syndicats — Suites de la mobilisation',
				'description'          => '<p>Votre avis permet à la Commission Exécutive de l\'Union Locale de préparer la prochaine initiative interprofessionnelle.</p>',
				'location'             => 'Haute-Ariège',
				'event_date_label'     => '',
				'status'               => 'brouillon',
				'visibility'           => 'public',
				'max_capacity'         => null,
				'allow_guests'         => 0,
				'max_guests_per_entry' => 1,
				'guest_name_required'  => 0,
				'allow_waitlist'       => 0,
				'allow_self_edit'      => 1,
				'retention_days'       => 90,
				'config'               => array(
					'identity_mode'       => 'identified',
					'prevent_duplicate'   => false,
					'show_public_results' => true,
					'referent_fields'     => array(
						'first_name' => array( 'enabled' => true, 'required' => false, 'label' => 'Prénom' ),
						'last_name'  => array( 'enabled' => true, 'required' => false, 'label' => 'Nom' ),
						'email'      => array( 'enabled' => true, 'required' => false, 'label' => 'E-mail (pour recevoir un lien de modification)' ),
						'phone'      => array( 'enabled' => false, 'required' => false, 'label' => 'Téléphone' ),
						'syndicat'   => array( 'enabled' => true, 'required' => true, 'label' => 'Syndicat / Section / Entreprise' ),
					),
					'questions'           => array(
						array(
							'id'       => 'q_initiative',
							'label'    => 'Quelle suite privilégiez-vous dans votre secteur ?',
							'type'     => 'radio',
							'required' => true,
							'options'  => array(
								'Grève et rassemblement départemental à Foix',
								'Action locale ciblée (tractage / barrage filtrant)',
								'Tournée interpro dans les zones d\'activités',
								'Autre proposition (préciser ci-dessous)',
							),
						),
						array(
							'id'       => 'q_remarques',
							'label'    => 'Propositions et remontées du terrain',
							'type'     => 'textarea',
							'required' => false,
						),
					),
				),
			),
			'dates_reunion'     => array(
				'key'                  => 'dates_reunion',
				'icon'                 => '📅',
				'label'                => 'Sondage de dates (Framadate)',
				'subtitle'             => 'Choix de créneaux Oui / Si besoin / Non avec meilleur créneau auto',
				'mode'                 => 'dates',
				'title'                => 'Choix de date — Prochaine réunion de coordination',
				'description'          => '<p>Indiquez vos disponibilités sur chacun des créneaux proposés. Le meilleur créneau commun est calculé automatiquement.</p>',
				'location'             => 'Bourse du Travail — Foix (ou visio)',
				'event_date_label'     => '',
				'status'               => 'brouillon',
				'visibility'           => 'public',
				'max_capacity'         => null,
				'allow_guests'         => 0,
				'max_guests_per_entry' => 1,
				'guest_name_required'  => 0,
				'allow_waitlist'       => 0,
				'allow_self_edit'      => 1,
				'retention_days'       => 90,
				'config'               => array(
					'identity_mode'       => 'identified',
					'show_public_results' => true,
					'referent_fields'     => array(
						'first_name' => array( 'enabled' => true, 'required' => true, 'label' => 'Prénom' ),
						'last_name'  => array( 'enabled' => true, 'required' => true, 'label' => 'Nom' ),
						'email'      => array( 'enabled' => true, 'required' => false, 'label' => 'E-mail (optionnel)' ),
						'phone'      => array( 'enabled' => false, 'required' => false, 'label' => 'Téléphone' ),
						'syndicat'   => array( 'enabled' => true, 'required' => false, 'label' => 'Syndicat / Entreprise' ),
					),
					'date_slots'          => array(
						array(
							'id'       => 'slot_1',
							'date'     => $d1,
							'time'     => '14:00',
							'end_time' => '16:30',
							'label'    => CGT_Sondages_DB::format_event_date_label( $d1, '14:00', '16:30' ),
						),
						array(
							'id'       => 'slot_2',
							'date'     => $d1,
							'time'     => '17:30',
							'end_time' => '19:30',
							'label'    => CGT_Sondages_DB::format_event_date_label( $d1, '17:30', '19:30' ),
						),
						array(
							'id'       => 'slot_3',
							'date'     => $d2,
							'time'     => '18:00',
							'end_time' => '20:00',
							'label'    => CGT_Sondages_DB::format_event_date_label( $d2, '18:00', '20:00' ),
						),
						array(
							'id'       => 'slot_4',
							'date'     => $d3,
							'time'     => '09:30',
							'end_time' => '12:00',
							'label'    => CGT_Sondages_DB::format_event_date_label( $d3, '09:30', '12:00' ),
						),
					),
				),
			),
		);

		/**
		 * Filtre la liste des modèles 1-clic disponibles dans l'administration.
		 *
		 * @param array<string, array<string, mixed>> $presets Modèles disponibles.
		 */
		return (array) apply_filters( 'cgt_sondages_presets', $presets );
	}

	/**
	 * Crée immédiatement une nouvelle campagne à partir d'une clé de preset.
	 *
	 * @return int|WP_Error
	 */
	public static function create_campaign_from_preset( string $preset_key, int $user_id = 0 ) {
		$presets = self::get_presets();
		if ( ! isset( $presets[ $preset_key ] ) || ! is_array( $presets[ $preset_key ] ) ) {
			return new WP_Error( 'cgt_sondages_invalid_preset', __( 'Modèle introuvable.', 'cgt-wp-sondages' ) );
		}

		$preset               = $presets[ $preset_key ];
		$base_config          = CGT_Sondages_DB::default_config( (string) $preset['mode'] );
		$preset_config        = isset( $preset['config'] ) && is_array( $preset['config'] ) ? $preset['config'] : array();
		$merged_config        = array_replace_recursive( $base_config, $preset_config );
		$preset['config']     = $merged_config;
		$preset['created_by'] = $user_id > 0 ? $user_id : get_current_user_id();

		return CGT_Sondages_DB::save_campaign( $preset );
	}
}
