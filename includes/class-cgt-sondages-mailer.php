<?php
/**
 * Service d'envoi d'e-mails HTML natifs via wp_mail() : confirmation, modification,
 * annulation, promotion liste d'attente et notification responsable.
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CGT_Sondages_Mailer {

	/**
	 * Envoie l'e-mail récapitulatif HTML au camarade et, si configuré, notifie le responsable.
	 *
	 * @param array<string, mixed>             $campaign     Campagne.
	 * @param array<string, mixed>             $submission   Soumission.
	 * @param array<int, array<string, mixed>> $participants Participants.
	 * @param string|null                      $raw_token    Jeton brut pour le lien modifier/annuler.
	 * @param string                           $event_type   'created'|'updated'|'cancelled'|'promoted'|'resend'.
	 */
	public static function send_submission_email(
		array $campaign,
		array $submission,
		array $participants,
		?string $raw_token,
		string $event_type = 'created'
	): bool {
		$settings = CGT_Sondages_Plugin::get_settings();
		$config   = $campaign['config'];
		$to       = sanitize_email( (string) ( $submission['referent_email'] ?? '' ) );

		$sent = false;
		$should_send_user = ( '' !== $to && is_email( $to ) ) && (
			! empty( $config['send_confirmation_email'] )
			|| in_array( $event_type, array( 'updated', 'cancelled', 'promoted', 'resend' ), true )
		);

		$edit_url = ( ! empty( $campaign['allow_self_edit'] ) && is_string( $raw_token ) && '' !== $raw_token && 'cancelled' !== $event_type )
			? CGT_Sondages_Router::get_campaign_url( (string) $campaign['slug'], array( 'modifier' => $raw_token ) )
			: '';

		$headers = self::build_headers( $settings );

		if ( $should_send_user ) {
			$subject = self::build_subject( $campaign, $submission, $event_type );
			$body    = self::render_email_template( $campaign, $submission, $participants, $edit_url, $event_type, $settings );

			/**
			 * Filtre l'objet de l'e-mail envoyé au participant.
			 */
			$subject = (string) apply_filters( 'cgt_sondages_email_subject', $subject, $campaign, $submission, $event_type );

			/**
			 * Filtre les en-têtes wp_mail() utilisés pour l'envoi.
			 */
			$headers_filtered = (array) apply_filters( 'cgt_sondages_email_headers', $headers, $campaign, $submission, $event_type );

			$sent = wp_mail( $to, $subject, $body, $headers_filtered );

			/**
			 * Déclenché après la tentative d'envoi d'e-mail au participant.
			 */
			do_action( 'cgt_sondages_after_email_sent', $sent, $to, $campaign, $submission, $event_type );
		}

		// Notification optionnelle à l'adresse responsable de la campagne (uniquement création/annulation/modif).
		$notify_email = sanitize_email( (string) ( $config['notify_admin_email'] ?? '' ) );
		if ( '' !== $notify_email && is_email( $notify_email ) && in_array( $event_type, array( 'created', 'updated', 'cancelled' ), true ) ) {
			$admin_subject = sprintf( '[UL CGT — %s] %s (%s)', strtoupper( $event_type ), (string) $campaign['title'], self::format_referent_name( $submission ) );
			$admin_url     = admin_url( 'admin.php?page=cgt-sondages&action=report&id=' . (int) $campaign['id'] );
			$admin_body    = sprintf(
				"<p><strong>Campagne :</strong> %s</p><p><strong>Action :</strong> %s</p><p><strong>Camarade :</strong> %s (%s)</p><p><strong>Participants :</strong> %d | <strong>Statut :</strong> %s</p><p><a href=\"%s\">Consulter le rapport et les inscrits</a></p>",
				esc_html( (string) $campaign['title'] ),
				esc_html( $event_type ),
				esc_html( self::format_referent_name( $submission ) ),
				esc_html( '' !== (string) $submission['referent_email'] ? (string) $submission['referent_email'] : 'sans e-mail' ),
				(int) $submission['participant_count'],
				esc_html( (string) $submission['status'] ),
				esc_url( $admin_url )
			);
			wp_mail( $notify_email, $admin_subject, $admin_body, $headers );
		}

		return $sent;
	}

	/**
	 * Construit les en-têtes From / Reply-To / Content-Type HTML.
	 *
	 * @param array<string, mixed> $settings Réglages globaux.
	 * @return array<int, string>
	 */
	private static function build_headers( array $settings ): array {
		$from_name  = sanitize_text_field( (string) ( $settings['from_name'] ?? 'Union Locale CGT Foix Haute-Ariège' ) );
		$from_email = sanitize_email( (string) ( $settings['from_email'] ?? '' ) );
		$reply_to   = sanitize_email( (string) ( $settings['reply_to'] ?? '' ) );

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( '' !== $from_email && is_email( $from_email ) ) {
			$headers[] = sprintf( 'From: %s <%s>', $from_name, $from_email );
		}
		if ( '' !== $reply_to && is_email( $reply_to ) ) {
			$headers[] = sprintf( 'Reply-To: %s <%s>', $from_name, $reply_to );
		}
		return $headers;
	}

	/**
	 * Génère l'objet du message.
	 */
	private static function build_subject( array $campaign, array $submission, string $event_type ): string {
		$custom = trim( (string) ( $campaign['config']['email_subject'] ?? '' ) );
		$title  = (string) $campaign['title'];

		if ( 'cancelled' === $event_type ) {
			return sprintf( '[UL CGT Foix] Annulation confirmée — %s', $title );
		}
		if ( 'promoted' === $event_type ) {
			return sprintf( '[UL CGT Foix] Place confirmée (liste d\'attente) — %s', $title );
		}
		if ( 'updated' === $event_type ) {
			return sprintf( '[UL CGT Foix] Modification enregistrée — %s', $title );
		}
		if ( 'liste_attente' === $submission['status'] ) {
			return sprintf( '[UL CGT Foix] Inscription en liste d\'attente — %s', $title );
		}
		if ( '' !== $custom ) {
			return $custom;
		}
		return sprintf( '[UL CGT Foix] Confirmation — %s', $title );
	}

	/**
	 * Charge `templates/email-confirmation.php` et renvoie le HTML prêt à envoyer.
	 *
	 * @param array<string, mixed>             $campaign     Campagne.
	 * @param array<string, mixed>             $submission   Soumission.
	 * @param array<int, array<string, mixed>> $participants Participants.
	 * @param array<string, mixed>             $settings     Réglages globaux.
	 */
	private static function render_email_template(
		array $campaign,
		array $submission,
		array $participants,
		string $edit_url,
		string $event_type,
		array $settings
	): string {
		$cgt_email_campaign     = $campaign;
		$cgt_email_submission   = $submission;
		$cgt_email_participants = $participants;
		$cgt_email_edit_url     = $edit_url;
		$cgt_email_event_type   = $event_type;
		$cgt_email_settings     = $settings;

		$template = CGT_SONDAGES_PATH . 'templates/email-confirmation.php';
		ob_start();
		if ( file_exists( $template ) ) {
			include $template;
		}
		return (string) ob_get_clean();
	}

	private static function format_referent_name( array $submission ): string {
		$full = trim( (string) $submission['referent_first_name'] . ' ' . (string) $submission['referent_last_name'] );
		return '' !== $full ? $full : ( '' !== (string) $submission['referent_syndicat'] ? (string) $submission['referent_syndicat'] : 'Camarade' );
	}
}
