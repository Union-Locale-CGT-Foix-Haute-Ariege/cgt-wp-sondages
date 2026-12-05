<?php
/**
 * Moteur de Rapports, Synthèses analytiques, Exports CSV (UTF-8 BOM `;`),
 * Impressions A4 (Synthèse anonymisée / Complet nominatif) et Feuille d'émargement jour J.
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_Reports {

	/**
	 * Construit le rapport complet (KPIs, agrégations traiteur/sondage/Framadate, listes filtrées).
	 *
	 * @param int                  $campaign_id ID campagne.
	 * @param array<string, mixed> $filters     Filtres optionnels (status, syndicat, date_from, date_to).
	 * @return array<string, mixed>
	 */
	public static function get_campaign_report( int $campaign_id, array $filters = array() ): array {
		$campaign = CGT_Sondages_DB::get_campaign( $campaign_id );
		if ( null === $campaign ) {
			return array();
		}

		$all_counts      = CGT_Sondages_DB::get_campaign_counts( $campaign );
		$all_submissions = CGT_Sondages_DB::get_submissions( $campaign_id, array( 'order' => 'ASC' ) );

		$available_syndicats = array();
		foreach ( $all_submissions as $sub ) {
			$syn = trim( (string) $sub['referent_syndicat'] );
			if ( '' !== $syn ) {
				$available_syndicats[ $syn ] = $syn;
			}
		}
		ksort( $available_syndicats );

		$clean_filters = array(
			'status'    => isset( $filters['status'] ) ? sanitize_key( (string) $filters['status'] ) : '',
			'syndicat'  => isset( $filters['syndicat'] ) ? sanitize_text_field( (string) $filters['syndicat'] ) : '',
			'date_from' => isset( $filters['date_from'] ) ? sanitize_text_field( (string) $filters['date_from'] ) : '',
			'date_to'   => isset( $filters['date_to'] ) ? sanitize_text_field( (string) $filters['date_to'] ) : '',
			'order'     => 'ASC',
		);

		$filtered_subs = CGT_Sondages_DB::get_submissions( $campaign_id, $clean_filters );
		$sub_ids       = array_map( static fn( array $s ): int => (int) $s['id'], $filtered_subs );
		$participants  = CGT_Sondages_DB::get_participants_by_campaign( $campaign_id, $sub_ids );

		$parts_by_sub = array();
		foreach ( $participants as $part ) {
			$parts_by_sub[ (int) $part['submission_id'] ][] = $part;
		}

		// Par défaut pour les agrégations logistiques / sondage / dates : exclure les annulés sauf si filtre explicite.
		$active_subs = array_filter(
			$filtered_subs,
			static function ( array $s ) use ( $clean_filters ): bool {
				if ( '' !== $clean_filters['status'] ) {
					return true;
				}
				return 'annule' !== (string) $s['status'];
			}
		);
		$active_subs = array_values( $active_subs );

		$total_participants = 0;
		$total_referents    = count( $active_subs );
		$total_guests       = 0;
		$first_at           = '';
		$last_at            = '';
		$syndicats_counts   = array();
		$timeline_map       = array();
		$allergies_notes    = array();

		foreach ( $active_subs as $sub ) {
			$p_cnt               = (int) $sub['participant_count'];
			$total_participants += $p_cnt;
			$total_guests       += max( 0, $p_cnt - 1 );

			$c_at = (string) $sub['created_at'];
			if ( '' === $first_at || $c_at < $first_at ) {
				$first_at = $c_at;
			}
			if ( '' === $last_at || $c_at > $last_at ) {
				$last_at = $c_at;
			}

			$day                  = substr( $c_at, 0, 10 );
			$timeline_map[ $day ] = ( $timeline_map[ $day ] ?? 0 ) + 1;

			$syn_label                      = '' !== trim( (string) $sub['referent_syndicat'] ) ? trim( (string) $sub['referent_syndicat'] ) : 'Non précisé';
			$syndicats_counts[ $syn_label ] = ( $syndicats_counts[ $syn_label ] ?? 0 ) + $p_cnt;

			$note = trim( (string) $sub['referent_notes'] );
			if ( '' !== $note ) {
				$allergies_notes[] = array(
					'submission_id' => (int) $sub['id'],
					'referent'      => trim( (string) $sub['referent_first_name'] . ' ' . (string) $sub['referent_last_name'] ),
					'phone'         => (string) $sub['referent_phone'],
					'syndicat'      => (string) $sub['referent_syndicat'],
					'count'         => $p_cnt,
					'status'        => (string) $sub['status'],
					'note'          => $note,
				);
			}
		}

		ksort( $timeline_map );
		arsort( $syndicats_counts );

		$syndicats_breakdown = array();
		$syn_denom           = max( 1, $total_participants );
		foreach ( $syndicats_counts as $syn_name => $cnt ) {
			$syndicats_breakdown[] = array(
				'label'   => $syn_name,
				'count'   => $cnt,
				'percent' => round( ( $cnt / $syn_denom ) * 100, 1 ),
			);
		}

		$timeline = array();
		foreach ( $timeline_map as $day => $cnt ) {
			$timeline[] = array(
				'date'  => $day,
				'count' => $cnt,
			);
		}

		$max_cap   = $campaign['max_capacity'];
		$fill_rate = ( null !== $max_cap && $max_cap > 0 )
			? round( ( (int) $all_counts['confirmed_participants'] / (int) $max_cap ) * 100, 1 )
			: null;

		$report = array(
			'campaign'            => $campaign,
			'filters'             => $clean_filters,
			'available_syndicats' => array_values( $available_syndicats ),
			'counts'              => $all_counts,
			'kpis'                => array(
				'total_submissions'      => count( $active_subs ),
				'total_participants'     => $total_participants,
				'total_referents'        => $total_referents,
				'total_guests'           => $total_guests,
				'confirmed_participants' => (int) $all_counts['confirmed_participants'],
				'waitlist_participants'  => (int) $all_counts['waitlist_participants'],
				'cancelled_participants' => (int) $all_counts['cancelled_participants'],
				'max_capacity'           => $max_cap,
				'fill_rate'              => $fill_rate,
				'first_response_at'      => $first_at,
				'last_response_at'       => $last_at,
			),
			'submissions'         => $filtered_subs,
			'participants_by_sub' => $parts_by_sub,
			'syndicats_breakdown' => $syndicats_breakdown,
			'timeline'            => $timeline,
			'allergies_notes'     => $allergies_notes,
			'logistics_breakdown' => array(),
			'questions_breakdown' => array(),
			'slots_summary'       => array(),
			'top_slots'           => array(),
			'matrix'              => array(),
		);

		$active_parts = array();
		foreach ( $active_subs as $sub ) {
			foreach ( ( $parts_by_sub[ (int) $sub['id'] ] ?? array() ) as $p ) {
				$active_parts[] = $p;
			}
		}

		if ( 'inscription' === $campaign['mode'] ) {
			$report['logistics_breakdown'] = self::aggregate_fields( $campaign['config']['participant_fields'], $active_parts );
		} elseif ( 'sondage' === $campaign['mode'] ) {
			$report['questions_breakdown'] = self::aggregate_fields( $campaign['config']['questions'], $active_parts );
		} elseif ( 'dates' === $campaign['mode'] ) {
			$dates_data              = self::aggregate_dates( $campaign['config']['date_slots'], $active_subs, $parts_by_sub );
			$report['slots_summary'] = $dates_data['slots_summary'];
			$report['top_slots']     = $dates_data['top_slots'];
			$report['matrix']        = $dates_data['matrix'];
		}

		/**
		 * Filtre l'objet rapport complet généré pour une campagne.
		 */
		return (array) apply_filters( 'cgt_sondages_campaign_report', $report, $campaign_id, $clean_filters );
	}

	/**
	 * Agrège les champs participants ou questions de sondage (effectifs + pourcentages + réponses libres).
	 *
	 * @param array<int, array<string, mixed>> $fields       Schéma des champs.
	 * @param array<int, array<string, mixed>> $participants Lignes participants actives.
	 * @return array<int, array<string, mixed>>
	 */
	private static function aggregate_fields( array $fields, array $participants ): array {
		$total_p = count( $participants );
		$out     = array();

		foreach ( $fields as $f ) {
			$fid   = (string) $f['id'];
			$ftype = (string) $f['type'];
			$opts  = is_array( $f['options'] ) ? $f['options'] : array();

			$counts        = array();
			$text_answers  = array();
			$answered_cnt  = 0;

			foreach ( $opts as $opt ) {
				$counts[ (string) $opt ] = 0;
			}

			foreach ( $participants as $p ) {
				$ans = $p['answers'][ $fid ] ?? null;
				if ( null === $ans || '' === $ans || ( is_array( $ans ) && empty( $ans ) ) ) {
					continue;
				}
				++$answered_cnt;

				if ( is_array( $ans ) ) {
					foreach ( $ans as $v ) {
						$vs            = (string) $v;
						$counts[ $vs ] = ( $counts[ $vs ] ?? 0 ) + 1;
					}
				} elseif ( in_array( $ftype, array( 'text', 'textarea' ), true ) ) {
					$text_answers[] = array(
						'author' => (string) $p['participant_label'],
						'text'   => (string) $ans,
					);
				} else {
					$vs            = (string) $ans;
					$counts[ $vs ] = ( $counts[ $vs ] ?? 0 ) + 1;
				}
			}

			$denom      = 'checkbox' === $ftype ? max( 1, $answered_cnt ) : max( 1, $answered_cnt );
			$opt_rows   = array();
			foreach ( $counts as $opt_label => $cnt ) {
				$opt_rows[] = array(
					'label'   => (string) $opt_label,
					'count'   => (int) $cnt,
					'percent' => $answered_cnt > 0 ? round( ( $cnt / $denom ) * 100, 1 ) : 0.0,
				);
			}

			$out[] = array(
				'id'           => $fid,
				'label'        => (string) $f['label'],
				'type'         => $ftype,
				'answered'     => $answered_cnt,
				'total'        => $total_p,
				'options'      => $opt_rows,
				'text_answers' => $text_answers,
			);
		}

		return $out;
	}

	/**
	 * Agrège le mode Framadate (totaux Oui / Si besoin / Non, Top 3 meilleurs créneaux et matrice).
	 *
	 * @param array<int, array<string, mixed>>             $slots        Créneaux.
	 * @param array<int, array<string, mixed>>             $submissions  Soumissions actives.
	 * @param array<int, array<int, array<string, mixed>>> $parts_by_sub Participants groupés.
	 * @return array<string, mixed>
	 */
	private static function aggregate_dates( array $slots, array $submissions, array $parts_by_sub ): array {
		$summary = array();
		foreach ( $slots as $slot ) {
			$sid             = (string) $slot['id'];
			$summary[ $sid ] = array(
				'id'    => $sid,
				'date'  => (string) ( $slot['date'] ?? '' ),
				'time'  => (string) ( $slot['time'] ?? '' ),
				'label' => (string) $slot['label'],
				'yes'   => 0,
				'maybe' => 0,
				'no'    => 0,
			);
		}

		$matrix = array();
		foreach ( $submissions as $sub ) {
			$sid_sub = (int) $sub['id'];
			$ans     = $parts_by_sub[ $sid_sub ][0]['answers'] ?? array();
			$name    = trim( (string) $sub['referent_first_name'] . ' ' . (string) $sub['referent_last_name'] );
			if ( '' === $name ) {
				$name = '' !== (string) $sub['referent_syndicat'] ? (string) $sub['referent_syndicat'] : 'Camarade';
			}

			$row_slots = array();
			foreach ( $summary as $slot_id => &$agg ) {
				$v = isset( $ans[ $slot_id ] ) && in_array( $ans[ $slot_id ], array( 'yes', 'maybe', 'no' ), true )
					? (string) $ans[ $slot_id ]
					: 'no';
				++$agg[ $v ];
				$row_slots[ $slot_id ] = $v;
			}
			unset( $agg );

			$matrix[] = array(
				'submission_id' => $sid_sub,
				'name'          => $name,
				'syndicat'      => (string) $sub['referent_syndicat'],
				'notes'         => (string) $sub['referent_notes'],
				'slots'         => $row_slots,
			);
		}

		$sorted = array_values( $summary );
		usort(
			$sorted,
			static function ( array $a, array $b ): int {
				if ( $b['yes'] !== $a['yes'] ) {
					return $b['yes'] <=> $a['yes'];
				}
				return $b['maybe'] <=> $a['maybe'];
			}
		);

		return array(
			'slots_summary' => array_values( $summary ),
			'top_slots'     => array_slice( $sorted, 0, 3 ),
			'matrix'        => $matrix,
		);
	}

	/**
	 * Génère le « Résumé Express » en texte/Markdown prêt à coller en 1 clic.
	 *
	 * @param array<string, mixed> $report Rapport issu de get_campaign_report().
	 */
	public static function generate_text_summary( array $report ): string {
		if ( empty( $report['campaign'] ) ) {
			return '';
		}
		$camp  = $report['campaign'];
		$kpis  = $report['kpis'];
		$lines = array();

		$lines[] = '📊 BILAN — ' . (string) $camp['title'];
		if ( '' !== $camp['event_date_label'] || '' !== $camp['location'] ) {
			$lines[] = trim( (string) $camp['event_date_label'] . ' | ' . (string) $camp['location'], ' |' );
		}
		$lines[] = sprintf( 'Édité le %s', wp_date( 'd/m/Y à H:i' ) );
		$lines[] = '';

		if ( 'inscription' === $camp['mode'] ) {
			$cap_str = null !== $kpis['max_capacity']
				? sprintf( '%d / %d (%s %%)', (int) $kpis['confirmed_participants'], (int) $kpis['max_capacity'], (string) $kpis['fill_rate'] )
				: (string) $kpis['confirmed_participants'];
			$lines[] = '• Confirmés : ' . $cap_str . sprintf( ' (%d référents, %d proches)', (int) $kpis['total_referents'], (int) $kpis['total_guests'] );
			if ( (int) $kpis['waitlist_participants'] > 0 ) {
				$lines[] = '• Liste d\'attente : ' . (int) $kpis['waitlist_participants'] . ' personne(s)';
			}
			foreach ( $report['logistics_breakdown'] as $block ) {
				$parts = array();
				foreach ( $block['options'] as $opt ) {
					$parts[] = sprintf( '%s : %d (%s %%)', $opt['label'], $opt['count'], $opt['percent'] );
				}
				$lines[] = '• ' . $block['label'] . ' → ' . implode( ' | ', $parts );
			}
			if ( ! empty( $report['allergies_notes'] ) ) {
				$lines[] = '• Remarques / Allergies signalées : ' . count( $report['allergies_notes'] );
			}
		} elseif ( 'sondage' === $camp['mode'] ) {
			$lines[] = '• Réponses enregistrées : ' . (int) $kpis['total_submissions'];
			foreach ( $report['questions_breakdown'] as $q ) {
				if ( empty( $q['options'] ) ) {
					continue;
				}
				$lines[] = '';
				$lines[] = '❓ ' . $q['label'];
				foreach ( $q['options'] as $opt ) {
					$lines[] = sprintf( '  - %s : %d (%s %%)', $opt['label'], $opt['count'], $opt['percent'] );
				}
			}
		} else {
			$lines[] = '• Participants : ' . (int) $kpis['total_submissions'];
			if ( ! empty( $report['top_slots'] ) ) {
				$lines[] = '🏆 Top créneaux :';
				foreach ( $report['top_slots'] as $idx => $slot ) {
					$lines[] = sprintf( '  %d. %s → %d Oui (+%d Si besoin)', $idx + 1, $slot['label'], $slot['yes'], $slot['maybe'] );
				}
			}
		}

		return implode( "\n", $lines );
	}

	/**
	 * Diffuse l'export CSV détaillé (UTF-8 avec BOM, séparateur `;`, protection formules Excel).
	 *
	 * @param array<string, mixed> $filters Filtres actifs.
	 */
	public static function stream_csv_detailed( int $campaign_id, array $filters = array() ): void {
		$report = self::get_campaign_report( $campaign_id, $filters );
		if ( empty( $report['campaign'] ) ) {
			wp_die( esc_html__( 'Campagne introuvable.', 'cgt-wp-sondages' ) );
		}

		$camp     = $report['campaign'];
		$filename = sanitize_file_name( $camp['slug'] . '-detail-' . wp_date( 'Y-m-d' ) . '.csv' );

		$out = self::open_csv_stream( $filename );

		if ( 'inscription' === $camp['mode'] ) {
			$field_headers = array();
			foreach ( $camp['config']['participant_fields'] as $pf ) {
				$field_headers[] = (string) $pf['label'];
			}
			fputcsv(
				$out,
				array_merge(
					array( 'ID Soumission', 'Statut', 'Référent', 'Participant', 'Proche (Oui/Non)', 'Syndicat / Entreprise', 'Téléphone', 'E-mail', 'Allergies / Remarques', 'Date' ),
					$field_headers
				),
				';'
			);

			foreach ( $report['submissions'] as $sub ) {
				$ref_name = trim( (string) $sub['referent_first_name'] . ' ' . (string) $sub['referent_last_name'] );
				$parts    = $report['participants_by_sub'][ (int) $sub['id'] ] ?? array();
				foreach ( $parts as $p ) {
					$row = array(
						(int) $sub['id'],
						(string) $sub['status'],
						self::csv_cell( $ref_name ),
						self::csv_cell( (string) $p['participant_label'] ),
						(int) $p['participant_index'] > 1 ? 'Oui' : 'Non',
						self::csv_cell( (string) $sub['referent_syndicat'] ),
						self::csv_cell( (string) $sub['referent_phone'] ),
						self::csv_cell( (string) $sub['referent_email'] ),
						self::csv_cell( (string) $sub['referent_notes'] ),
						(string) $sub['created_at'],
					);
					foreach ( $camp['config']['participant_fields'] as $pf ) {
						$val   = $p['answers'][ (string) $pf['id'] ] ?? '';
						$row[] = self::csv_cell( is_array( $val ) ? implode( ', ', $val ) : (string) $val );
					}
					fputcsv( $out, $row, ';' );
				}
			}
		} elseif ( 'sondage' === $camp['mode'] ) {
			$q_headers = array();
			foreach ( $camp['config']['questions'] as $q ) {
				$q_headers[] = (string) $q['label'];
			}
			fputcsv(
				$out,
				array_merge( array( 'ID', 'Statut', 'Nom', 'Syndicat / Entreprise', 'E-mail', 'Date' ), $q_headers ),
				';'
			);

			foreach ( $report['submissions'] as $sub ) {
				$name = trim( (string) $sub['referent_first_name'] . ' ' . (string) $sub['referent_last_name'] );
				$ans  = $report['participants_by_sub'][ (int) $sub['id'] ][0]['answers'] ?? array();
				$row  = array(
					(int) $sub['id'],
					(string) $sub['status'],
					self::csv_cell( $name ),
					self::csv_cell( (string) $sub['referent_syndicat'] ),
					self::csv_cell( (string) $sub['referent_email'] ),
					(string) $sub['created_at'],
				);
				foreach ( $camp['config']['questions'] as $q ) {
					$val   = $ans[ (string) $q['id'] ] ?? '';
					$row[] = self::csv_cell( is_array( $val ) ? implode( ', ', $val ) : (string) $val );
				}
				fputcsv( $out, $row, ';' );
			}
		} else {
			$s_headers = array();
			foreach ( $camp['config']['date_slots'] as $sl ) {
				$s_headers[] = (string) $sl['label'];
			}
			fputcsv(
				$out,
				array_merge( array( 'ID', 'Nom', 'Syndicat / Entreprise', 'Remarque', 'Date' ), $s_headers ),
				';'
			);

			foreach ( $report['submissions'] as $sub ) {
				$name = trim( (string) $sub['referent_first_name'] . ' ' . (string) $sub['referent_last_name'] );
				$ans  = $report['participants_by_sub'][ (int) $sub['id'] ][0]['answers'] ?? array();
				$row  = array(
					(int) $sub['id'],
					self::csv_cell( $name ),
					self::csv_cell( (string) $sub['referent_syndicat'] ),
					self::csv_cell( (string) $sub['referent_notes'] ),
					(string) $sub['created_at'],
				);
				foreach ( $camp['config']['date_slots'] as $sl ) {
					$v     = (string) ( $ans[ (string) $sl['id'] ] ?? 'no' );
					$row[] = 'yes' === $v ? 'Oui' : ( 'maybe' === $v ? 'Si besoin' : 'Non' );
				}
				fputcsv( $out, $row, ';' );
			}
		}

		fclose( $out );
		exit;
	}

	/**
	 * Diffuse l'export CSV Synthèse (totaux et pourcentages agrégés).
	 *
	 * @param array<string, mixed> $filters Filtres actifs.
	 */
	public static function stream_csv_summary( int $campaign_id, array $filters = array() ): void {
		$report = self::get_campaign_report( $campaign_id, $filters );
		if ( empty( $report['campaign'] ) ) {
			wp_die( esc_html__( 'Campagne introuvable.', 'cgt-wp-sondages' ) );
		}

		$camp     = $report['campaign'];
		$filename = sanitize_file_name( $camp['slug'] . '-synthese-' . wp_date( 'Y-m-d' ) . '.csv' );
		$out      = self::open_csv_stream( $filename );

		fputcsv( $out, array( 'Catégorie / Question', 'Option / Créneau', 'Effectif', 'Pourcentage / Détail' ), ';' );

		if ( 'dates' === $camp['mode'] ) {
			foreach ( $report['slots_summary'] as $sl ) {
				fputcsv(
					$out,
					array(
						'Créneau proposé',
						self::csv_cell( (string) $sl['label'] ),
						(int) $sl['yes'],
						sprintf( '%d Oui / %d Si besoin / %d Non', (int) $sl['yes'], (int) $sl['maybe'], (int) $sl['no'] ),
					),
					';'
				);
			}
		} else {
			$blocks = 'inscription' === $camp['mode'] ? $report['logistics_breakdown'] : $report['questions_breakdown'];
			foreach ( $blocks as $b ) {
				foreach ( $b['options'] as $opt ) {
					fputcsv(
						$out,
						array(
							self::csv_cell( (string) $b['label'] ),
							self::csv_cell( (string) $opt['label'] ),
							(int) $opt['count'],
							str_replace( '.', ',', (string) $opt['percent'] ) . ' %',
						),
						';'
					);
				}
			}
		}

		if ( ! empty( $report['syndicats_breakdown'] ) ) {
			foreach ( $report['syndicats_breakdown'] as $syn ) {
				fputcsv(
					$out,
					array(
						'Répartition par syndicat',
						self::csv_cell( (string) $syn['label'] ),
						(int) $syn['count'],
						str_replace( '.', ',', (string) $syn['percent'] ) . ' %',
					),
					';'
				);
			}
		}

		fclose( $out );
		exit;
	}

	/**
	 * Affiche le rapport imprimable A4 (`templates/report-print.php`).
	 *
	 * @param string               $privacy 'summary' (anonymisé) ou 'full' (nominatif).
	 * @param array<string, mixed> $filters Filtres actifs.
	 */
	public static function render_print_report( int $campaign_id, string $privacy = 'summary', array $filters = array() ): void {
		$report = self::get_campaign_report( $campaign_id, $filters );
		if ( empty( $report['campaign'] ) ) {
			wp_die( esc_html__( 'Campagne introuvable.', 'cgt-wp-sondages' ) );
		}

		$settings          = CGT_Sondages_Plugin::get_settings();
		$custom_logo       = trim( (string) ( $settings['logo_url'] ?? '' ) );
		$cgt_print_report  = $report;
		$cgt_print_privacy = 'full' === $privacy ? 'full' : 'summary';
		$cgt_print_logo    = '' !== $custom_logo ? $custom_logo : CGT_SONDAGES_URL . 'assets/img/logo-cgt.png';
		$cgt_print_css_url = CGT_SONDAGES_URL . 'assets/css/cgt-sondages-print.css?ver=' . CGT_SONDAGES_VERSION;

		include CGT_SONDAGES_PATH . 'templates/report-print.php';
		exit;
	}

	/**
	 * Affiche la feuille d'émargement jour J A4 (`templates/print-emargement.php`).
	 *
	 * @param string $sort 'group' (regroupé par référent) ou 'alpha' (alphabétique).
	 */
	public static function render_print_emargement( int $campaign_id, string $sort = 'group' ): void {
		$report = self::get_campaign_report( $campaign_id, array( 'status' => 'confirme' ) );
		if ( empty( $report['campaign'] ) ) {
			wp_die( esc_html__( 'Campagne introuvable.', 'cgt-wp-sondages' ) );
		}

		$rows = array();
		foreach ( $report['submissions'] as $sub ) {
			$ref_name = trim( (string) $sub['referent_first_name'] . ' ' . (string) $sub['referent_last_name'] );
			$parts    = $report['participants_by_sub'][ (int) $sub['id'] ] ?? array();
			foreach ( $parts as $p ) {
				$rows[] = array(
					'submission_id' => (int) $sub['id'],
					'referent'      => $ref_name,
					'label'         => (string) $p['participant_label'],
					'is_guest'      => (int) $p['participant_index'] > 1,
					'syndicat'      => (string) $sub['referent_syndicat'],
					'phone'         => (string) $sub['referent_phone'],
					'notes'         => 1 === (int) $p['participant_index'] ? (string) $sub['referent_notes'] : '',
					'answers'       => $p['answers'],
				);
			}
		}

		$sort_clean = 'alpha' === $sort ? 'alpha' : 'group';
		if ( 'alpha' === $sort_clean ) {
			usort(
				$rows,
				static fn( array $a, array $b ): int => strcasecmp( $a['label'], $b['label'] )
			);
		}

		$settings               = CGT_Sondages_Plugin::get_settings();
		$custom_logo            = trim( (string) ( $settings['logo_url'] ?? '' ) );
		$cgt_emargement_report  = $report;
		$cgt_emargement_rows    = $rows;
		$cgt_emargement_sort    = $sort_clean;
		$cgt_print_logo         = '' !== $custom_logo ? $custom_logo : CGT_SONDAGES_URL . 'assets/img/logo-cgt.png';
		$cgt_print_css_url      = CGT_SONDAGES_URL . 'assets/css/cgt-sondages-print.css?ver=' . CGT_SONDAGES_VERSION;

		include CGT_SONDAGES_PATH . 'templates/print-emargement.php';
		exit;
	}

	/**
	 * Ouvre le flux PHP output avec headers CSV UTF-8 BOM.
	 *
	 * @return resource
	 */
	private static function open_csv_stream( string $filename ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		return $out;
	}

	/**
	 * Protège une cellule CSV contre l'injection de formules Excel (`=`, `+`, `-`, `@`, `\t`).
	 */
	private static function csv_cell( string $value ): string {
		$value = str_replace( array( "\r\n", "\r", "\n" ), ' ', $value );
		if ( '' !== $value && preg_match( '/^[=+\-@\t]/', $value ) ) {
			return "'" . $value;
		}
		return $value;
	}
}
