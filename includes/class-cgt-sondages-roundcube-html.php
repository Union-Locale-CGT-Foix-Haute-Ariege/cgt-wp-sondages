<?php
/**
 * Générateur 100 % autonome de blocs HTML <table> CSS inline pour Roundcube,
 * Thunderbird, Outlook et Gmail (aucun <form>, aucun <input>, aucun <style>).
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_Roundcube_HTML {

	/**
	 * Génère la carte HTML principale d'appel à inscription ou consultation (max-width: 552px).
	 *
	 * @param array<string, mixed> $campaign Campagne hydratée.
	 * @param array<string, mixed> $counts   Compteurs optionnels.
	 * @param array<string, mixed> $options  Options (intro, cta_label).
	 */
	public static function build_campaign_card_html( array $campaign, array $counts = array(), array $options = array() ): string {
		if ( empty( $counts ) ) {
			$counts = CGT_Sondages_DB::get_campaign_counts( $campaign );
		}

		$settings = CGT_Sondages_Plugin::get_settings();
		$logo_url = trim( (string) ( $settings['logo_url'] ?? '' ) );
		$url      = CGT_Sondages_Router::get_campaign_url( (string) $campaign['slug'] );

		$mode_badge = match ( $campaign['mode'] ) {
			'sondage' => 'CONSULTATION SYNDICALE',
			'dates'   => 'SONDAGE DE DATES',
			default   => 'INSCRIPTION OUVERTE',
		};

		$cta_label = trim( (string) ( $options['cta_label'] ?? '' ) );
		if ( '' === $cta_label ) {
			$cta_label = match ( $campaign['mode'] ) {
				'sondage' => 'Donner mon avis en ligne →',
				'dates'   => 'Indiquer mes disponibilités →',
				default   => 'S\'inscrire maintenant →',
			};
		}

		$excerpt = trim( (string) ( $options['intro'] ?? '' ) );
		if ( '' === $excerpt ) {
			$excerpt = wp_html_excerpt( wp_strip_all_tags( (string) $campaign['description'] ), 240, '…' );
		}

		$seats_txt = '';
		if ( null !== $campaign['max_capacity'] && isset( $counts['remaining_seats'] ) ) {
			$rem = (int) $counts['remaining_seats'];
			if ( $rem > 0 ) {
				$seats_txt = sprintf( '%d place(s) restante(s) sur %d', $rem, (int) $campaign['max_capacity'] );
			} elseif ( ! empty( $campaign['allow_waitlist'] ) ) {
				$seats_txt = 'Liste d\'attente ouverte';
			} else {
				$seats_txt = 'Complet';
			}
		}

		$html  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:552px;margin:16px auto;background-color:#ffffff;border:1px solid #cbd5e1;border-radius:10px;border-collapse:separate;font-family:Arial,Helvetica,sans-serif;color:#1a1a1a;">';
		$html .= '<tr><td style="background-color:#d20012;padding:16px 20px;border-radius:9px 9px 0 0;color:#ffffff;">';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td valign="middle">';
		$html .= '<div style="font-size:11px;font-weight:700;letter-spacing:0.6px;text-transform:uppercase;opacity:0.92;">Union Locale CGT Foix Haute-Ariège • ' . esc_html( $mode_badge ) . '</div>';
		$html .= '<div style="font-size:19px;font-weight:700;line-height:1.3;margin-top:4px;color:#ffffff;">' . esc_html( (string) $campaign['title'] ) . '</div>';
		$html .= '</td>';
		if ( '' !== $logo_url ) {
			$html .= '<td width="46" align="right" valign="middle"><img src="' . esc_url( $logo_url ) . '" alt="CGT" width="40" height="40" style="display:block;border:0;border-radius:6px;background:#ffffff;padding:2px;" /></td>';
		}
		$html .= '</tr></table></td></tr>';

		$html .= '<tr><td style="padding:18px 20px;font-size:14px;line-height:1.55;color:#1a1a1a;">';

		if ( '' !== $campaign['event_date_label'] || '' !== $campaign['location'] || '' !== $seats_txt ) {
			$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;margin-bottom:14px;"><tr><td style="padding:10px 12px;font-size:13px;line-height:1.6;color:#334155;">';
			if ( '' !== $campaign['event_date_label'] ) {
				$html .= '<div><strong>📅 Date :</strong> ' . esc_html( (string) $campaign['event_date_label'] ) . '</div>';
			}
			if ( '' !== $campaign['location'] ) {
				$html .= '<div><strong>📍 Lieu :</strong> ' . esc_html( (string) $campaign['location'] ) . '</div>';
			}
			if ( '' !== $seats_txt ) {
				$html .= '<div><strong>🎟️ Capacité :</strong> ' . esc_html( $seats_txt ) . '</div>';
			}
			$html .= '</td></tr></table>';
		}

		if ( '' !== $excerpt ) {
			$html .= '<p style="margin:0 0 16px 0;font-size:14px;line-height:1.55;color:#334155;">' . esc_html( $excerpt ) . '</p>';
		}

		$html .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:18px auto 10px auto;"><tr><td align="center" bgcolor="#d20012" style="border-radius:8px;">';
		$html .= '<a href="' . esc_url( $url ) . '" target="_blank" style="display:inline-block;padding:13px 24px;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:8px;">' . esc_html( $cta_label ) . '</a>';
		$html .= '</td></tr></table>';

		$html .= '<p style="margin:8px 0 0 0;font-size:12px;color:#64748b;text-align:center;word-break:break-all;">Si le bouton ne s\'affiche pas, ouvrez ce lien : <a href="' . esc_url( $url ) . '" style="color:#d20012;">' . esc_html( $url ) . '</a></p>';
		$html .= '</td></tr>';

		$html .= '<tr><td style="background-color:#f1f3f5;padding:10px 20px;border-top:1px solid #e2e8f0;border-radius:0 0 9px 9px;font-size:11px;color:#64748b;text-align:center;">';
		$html .= 'Union Locale CGT Foix Haute-Ariège — <a href="' . esc_url( home_url( '/' ) ) . '" style="color:#d20012;text-decoration:none;">' . esc_html( home_url( '/' ) ) . '</a>';
		$html .= '</td></tr></table>';

		/**
		 * Filtre le bloc HTML Roundcube généré pour une campagne.
		 */
		return (string) apply_filters( 'cgt_sondages_roundcube_card_html', $html, $campaign, $counts, $options );
	}

	/**
	 * Génère le bloc HTML « Sondage 1-clic » pour Roundcube si la 1ère question est fermée.
	 * Chaque choix est un lien direct `/repondre/{slug}/?preselect={index}`.
	 *
	 * @param array<string, mixed> $campaign Campagne hydratée.
	 */
	public static function build_oneclick_poll_html( array $campaign ): string {
		if ( 'sondage' !== $campaign['mode'] ) {
			return '';
		}
		$questions = $campaign['config']['questions'] ?? array();
		if ( empty( $questions[0] ) || ! in_array( $questions[0]['type'], array( 'radio', 'scale_yesno', 'scale_1_5' ), true ) ) {
			return '';
		}

		$q0   = $questions[0];
		$opts = is_array( $q0['options'] ) ? $q0['options'] : array();
		if ( empty( $opts ) ) {
			return '';
		}

		$html  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:552px;margin:16px auto;background-color:#ffffff;border:1px solid #cbd5e1;border-radius:10px;border-collapse:separate;font-family:Arial,Helvetica,sans-serif;color:#1a1a1a;">';
		$html .= '<tr><td style="background-color:#1c1e21;padding:14px 20px;border-radius:9px 9px 0 0;color:#ffffff;">';
		$html .= '<div style="font-size:11px;font-weight:700;text-transform:uppercase;color:#f87171;">Vote rapide en 1 clic • UL CGT Foix Haute-Ariège</div>';
		$html .= '<div style="font-size:17px;font-weight:700;line-height:1.35;margin-top:4px;color:#ffffff;">' . esc_html( (string) $q0['label'] ) . '</div>';
		$html .= '</td></tr>';

		$html .= '<tr><td style="padding:18px 20px;">';
		$html .= '<p style="margin:0 0 14px 0;font-size:13px;color:#475569;">Cliquez directement sur votre choix ci-dessous pour ouvrir le sondage pré-rempli :</p>';

		foreach ( $opts as $idx => $opt_label ) {
			$link  = CGT_Sondages_Router::get_campaign_url( (string) $campaign['slug'], array( 'preselect' => (int) $idx ) );
			$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-bottom:8px;"><tr>';
			$html .= '<td bgcolor="#f8fafc" style="border:1.5px solid #cbd5e1;border-radius:8px;">';
			$html .= '<a href="' . esc_url( $link ) . '" target="_blank" style="display:block;padding:12px 14px;font-size:14px;font-weight:700;color:#1a1a1a;text-decoration:none;">';
			$html .= '<span style="color:#d20012;margin-right:8px;">▸</span>' . esc_html( (string) $opt_label );
			$html .= '</a></td></tr></table>';
		}

		$html .= '</td></tr></table>';

		/**
		 * Filtre le bloc HTML Roundcube « Sondage 1-clic ».
		 */
		return (string) apply_filters( 'cgt_sondages_roundcube_oneclick_html', $html, $campaign );
	}

	/**
	 * Génère le message texte prêt à copier pour WhatsApp, SMS ou Nextcloud Talk.
	 *
	 * @param array<string, mixed> $campaign Campagne hydratée.
	 * @param array<string, mixed> $counts   Compteurs optionnels.
	 */
	public static function build_whatsapp_text( array $campaign, array $counts = array() ): string {
		if ( empty( $counts ) ) {
			$counts = CGT_Sondages_DB::get_campaign_counts( $campaign );
		}

		$url   = CGT_Sondages_Router::get_campaign_url( (string) $campaign['slug'] );
		$lines = array();
		$lines[] = '🔴 *' . (string) $campaign['title'] . '*';
		if ( '' !== $campaign['event_date_label'] ) {
			$lines[] = '📅 ' . (string) $campaign['event_date_label'];
		}
		if ( '' !== $campaign['location'] ) {
			$lines[] = '📍 ' . (string) $campaign['location'];
		}
		if ( null !== $campaign['max_capacity'] && isset( $counts['remaining_seats'] ) ) {
			$lines[] = sprintf( '🎟️ %d place(s) restante(s) sur %d', (int) $counts['remaining_seats'], (int) $campaign['max_capacity'] );
		}
		$lines[] = '';
		$lines[] = '👉 Répondre / s\'inscrire en 30 secondes :';
		$lines[] = $url;

		return implode( "\n", $lines );
	}
}
