<?php
/**
 * Gabarit HTML de confirmation / modification / annulation envoyé par `wp_mail()`.
 *
 * Variables disponibles :
 * - $cgt_email_campaign     array<string, mixed>
 * - $cgt_email_submission   array<string, mixed>
 * - $cgt_email_participants array<int, array<string, mixed>>
 * - $cgt_email_edit_url     string
 * - $cgt_email_event_type   string ('created'|'updated'|'cancelled'|'promoted'|'resend')
 * - $cgt_email_settings     array<string, mixed>
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$camp     = $cgt_email_campaign;
$sub      = $cgt_email_submission;
$parts    = $cgt_email_participants;
$edit_url = (string) ( $cgt_email_edit_url ?? '' );
$ev_type  = (string) ( $cgt_email_event_type ?? 'created' );
$config   = $camp['config'];
$logo_url = trim( (string) ( $cgt_email_settings['logo_url'] ?? '' ) );

$heading = match ( $ev_type ) {
	'cancelled' => 'Votre inscription a bien été annulée',
	'promoted'  => 'Bonne nouvelle : votre inscription est confirmée !',
	'updated'   => 'Vos choix ont bien été mis à jour',
	default     => ( 'liste_attente' === $sub['status'] ? 'Inscription placée en liste d\'attente' : 'Confirmation enregistrée' ),
};

$ref_name = trim( (string) $sub['referent_first_name'] . ' ' . (string) $sub['referent_last_name'] );
if ( '' === $ref_name ) {
	$ref_name = 'Camarade';
}

$fields_map = array();
if ( 'inscription' === $camp['mode'] ) {
	foreach ( $config['participant_fields'] as $f ) {
		$fields_map[ (string) $f['id'] ] = (string) $f['label'];
	}
} elseif ( 'sondage' === $camp['mode'] ) {
	foreach ( $config['questions'] as $q ) {
		$fields_map[ (string) $q['id'] ] = (string) $q['label'];
	}
} else {
	foreach ( $config['date_slots'] as $s ) {
		$fields_map[ (string) $s['id'] ] = (string) $s['label'];
	}
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<title><?php echo esc_html( (string) $camp['title'] ); ?></title>
</head>
<body style="margin:0;padding:0;background-color:#f1f3f5;font-family:Arial,Helvetica,sans-serif;color:#1a1a1a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f1f3f5;padding:24px 12px;">
	<tr>
		<td align="center">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:580px;background-color:#ffffff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden;">
				<tr>
					<td style="background-color:#d20012;padding:20px 24px;color:#ffffff;">
						<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
							<tr>
								<td valign="middle">
									<div style="font-size:12px;text-transform:uppercase;letter-spacing:0.6px;font-weight:700;opacity:0.9;">Union Locale CGT Foix Haute-Ariège</div>
									<div style="font-size:20px;font-weight:700;line-height:1.3;margin-top:4px;"><?php echo esc_html( $heading ); ?></div>
								</td>
								<?php if ( '' !== $logo_url ) : ?>
								<td width="52" align="right" valign="middle">
									<img src="<?php echo esc_url( $logo_url ); ?>" alt="CGT" width="44" height="44" style="display:block;border:0;border-radius:6px;background:#ffffff;padding:2px;" />
								</td>
								<?php endif; ?>
							</tr>
						</table>
					</td>
				</tr>

				<tr>
					<td style="padding:24px;">
						<p style="margin:0 0 12px 0;font-size:15px;line-height:1.5;">Bonjour <strong><?php echo esc_html( $ref_name ); ?></strong>,</p>

						<?php if ( ! empty( $config['email_intro'] ) && 'cancelled' !== $ev_type ) : ?>
							<p style="margin:0 0 16px 0;font-size:14px;line-height:1.5;color:#334155;"><?php echo nl2br( esc_html( (string) $config['email_intro'] ) ); ?></p>
						<?php endif; ?>

						<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:18px;">
							<tr>
								<td style="padding:14px 16px;font-size:14px;line-height:1.6;">
									<div style="font-size:16px;font-weight:700;color:#111827;margin-bottom:6px;"><?php echo esc_html( (string) $camp['title'] ); ?></div>
									<?php if ( '' !== $camp['event_date_label'] ) : ?>
										<div><strong>Date :</strong> <?php echo esc_html( (string) $camp['event_date_label'] ); ?></div>
									<?php endif; ?>
									<?php if ( '' !== $camp['location'] ) : ?>
										<div><strong>Lieu :</strong> <?php echo esc_html( (string) $camp['location'] ); ?></div>
									<?php endif; ?>
									<div><strong>Statut :</strong> <?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) $sub['status'] ) ) ); ?></div>
									<?php if ( 'inscription' === $camp['mode'] ) : ?>
										<div><strong>Personnes inscrites :</strong> <?php echo (int) $sub['participant_count']; ?></div>
									<?php endif; ?>
								</td>
							</tr>
						</table>

						<?php if ( 'cancelled' !== $ev_type && ! empty( $parts ) ) : ?>
							<div style="font-size:14px;font-weight:700;margin-bottom:8px;color:#111827;">Récapitulatif de vos choix :</div>
							<?php foreach ( $parts as $p ) : ?>
								<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #e2e8f0;border-radius:6px;margin-bottom:10px;">
									<tr>
										<td style="background-color:#f1f5f9;padding:8px 12px;font-size:13px;font-weight:700;color:#1e293b;">
											<?php echo esc_html( (string) $p['participant_label'] ); ?>
										</td>
									</tr>
									<tr>
										<td style="padding:10px 12px;font-size:13px;line-height:1.5;color:#334155;">
											<?php if ( empty( $p['answers'] ) ) : ?>
												<span>Participation enregistrée.</span>
											<?php else : ?>
												<?php foreach ( $p['answers'] as $k => $v ) : ?>
													<?php
													$label = $fields_map[ $k ] ?? $k;
													$val_str = is_array( $v ) ? implode( ', ', $v ) : (string) $v;
													if ( 'dates' === $camp['mode'] ) {
														$val_str = match ( $val_str ) {
															'yes'   => '✓ Oui',
															'maybe' => '~ Si besoin',
															default => '✕ Non',
														};
													}
													?>
													<div style="margin-bottom:3px;"><strong><?php echo esc_html( $label ); ?> :</strong> <?php echo esc_html( '' !== $val_str ? $val_str : '—' ); ?></div>
												<?php endforeach; ?>
											<?php endif; ?>
										</td>
									</tr>
								</table>
							<?php endforeach; ?>
						<?php endif; ?>

						<?php if ( '' !== (string) $sub['referent_notes'] ) : ?>
							<p style="margin:10px 0 18px 0;font-size:13px;color:#475569;"><strong>Remarque / Allergies :</strong> <?php echo esc_html( (string) $sub['referent_notes'] ); ?></p>
						<?php endif; ?>

						<?php if ( '' !== $edit_url ) : ?>
							<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:20px auto 12px auto;">
								<tr>
									<td align="center" bgcolor="#d20012" style="border-radius:8px;">
										<a href="<?php echo esc_url( $edit_url ); ?>" target="_blank" style="display:inline-block;padding:13px 22px;font-size:14px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:8px;">
											Modifier ou annuler mon inscription
										</a>
									</td>
								</tr>
							</table>
							<p style="margin:0 0 12px 0;font-size:12px;color:#64748b;text-align:center;word-break:break-all;">
								Lien personnel sécurisé : <a href="<?php echo esc_url( $edit_url ); ?>" style="color:#d20012;"><?php echo esc_html( $edit_url ); ?></a>
							</p>
						<?php endif; ?>
					</td>
				</tr>

				<tr>
					<td style="background-color:#f8fafc;padding:14px 24px;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;text-align:center;">
						Union Locale CGT Foix Haute-Ariège — <a href="<?php echo esc_url( home_url( '/' ) ); ?>" style="color:#d20012;text-decoration:none;"><?php echo esc_html( home_url( '/' ) ); ?></a>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
</body>
</html>
