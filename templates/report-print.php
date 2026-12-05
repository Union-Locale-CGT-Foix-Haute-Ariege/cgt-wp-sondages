<?php
/**
 * Gabarit A4 imprimable / PDF du Rapport de campagne :
 * - Mode `summary` : Synthèse globale anonymisée (sans noms, prête pour traiteur / AG / syndicats)
 * - Mode `full`    : Rapport complet avec détail nominatif, syndicats et remarques/allergies
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$report  = $cgt_print_report;
$privacy = $cgt_print_privacy;
$camp    = $report['campaign'];
$kpis    = $report['kpis'];
$is_full = ( 'full' === $privacy );

$base_url = wp_nonce_url(
	admin_url( 'admin-post.php?action=cgt_sondages_print_report&id=' . (int) $camp['id'] ),
	'cgt_sondages_print_' . (int) $camp['id']
);
$url_summary = add_query_arg( 'privacy', 'summary', $base_url );
$url_full    = add_query_arg( 'privacy', 'full', $base_url );
?>
<!DOCTYPE html>
<html lang="fr">
<head>
	<meta charset="UTF-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title><?php echo esc_html( 'Rapport — ' . (string) $camp['title'] ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( $cgt_print_css_url ); ?>" />
</head>
<body>

<div class="cgt-print-toolbar cgt-no-print">
	<div>
		<strong><?php echo esc_html( (string) $camp['title'] ); ?></strong>
		<span> — <?php echo $is_full ? 'Complet nominatif' : 'Synthèse anonymisée'; ?></span>
	</div>
	<div class="cgt-print-toolbar__actions">
		<a href="<?php echo esc_url( $url_summary ); ?>" class="cgt-print-btn <?php echo ! $is_full ? 'cgt-print-btn--active' : ''; ?>">
			Synthèse globale (sans noms)
		</a>
		<a href="<?php echo esc_url( $url_full ); ?>" class="cgt-print-btn <?php echo $is_full ? 'cgt-print-btn--active' : ''; ?>">
			Rapport complet (nominatif)
		</a>
		<button type="button" class="cgt-print-btn cgt-print-btn--primary" onclick="window.print()">
			🖨️ Imprimer / Enregistrer PDF
		</button>
	</div>
</div>

<main class="cgt-print-sheet">
	<header class="cgt-print-header">
		<div class="cgt-print-header__brand">
			<img src="<?php echo esc_url( $cgt_print_logo ); ?>" alt="CGT" class="cgt-print-header__logo" />
			<div>
				<div class="cgt-print-header__org">Union Locale CGT Foix Haute-Ariège</div>
				<h1 class="cgt-print-header__title"><?php echo esc_html( (string) $camp['title'] ); ?></h1>
				<div style="font-size:9.5pt;color:#475569;margin-top:3px;">
					<?php if ( '' !== $camp['event_date_label'] ) : ?>📅 <?php echo esc_html( (string) $camp['event_date_label'] ); ?> &nbsp;<?php endif; ?>
					<?php if ( '' !== $camp['location'] ) : ?>📍 <?php echo esc_html( (string) $camp['location'] ); ?><?php endif; ?>
				</div>
			</div>
		</div>
		<div class="cgt-print-header__meta">
			<span class="cgt-print-badge <?php echo $is_full ? 'cgt-print-badge--red' : ''; ?>">
				<?php echo $is_full ? 'DOCUMENT INTERNE NOMINATIF' : 'SYNTHÈSE ANONYMISÉE'; ?>
			</span><br />
			Édité le <?php echo esc_html( wp_date( 'd/m/Y à H:i' ) ); ?><br />
			Statut : <strong><?php echo esc_html( ucfirst( (string) $camp['status'] ) ); ?></strong>
		</div>
	</header>

	<section class="cgt-print-kpis">
		<?php if ( 'inscription' === $camp['mode'] ) : ?>
			<div class="cgt-print-kpi">
				<div class="cgt-print-kpi__val">
					<?php echo (int) $kpis['confirmed_participants']; ?>
					<?php if ( null !== $kpis['max_capacity'] ) : ?>/ <?php echo (int) $kpis['max_capacity']; ?><?php endif; ?>
				</div>
				<div class="cgt-print-kpi__lbl">Participants confirmés</div>
			</div>
			<div class="cgt-print-kpi">
				<div class="cgt-print-kpi__val"><?php echo (int) $kpis['total_referents']; ?> / <?php echo (int) $kpis['total_guests']; ?></div>
				<div class="cgt-print-kpi__lbl">Référents / Proches</div>
			</div>
			<div class="cgt-print-kpi">
				<div class="cgt-print-kpi__val"><?php echo (int) $kpis['waitlist_participants']; ?></div>
				<div class="cgt-print-kpi__lbl">En liste d'attente</div>
			</div>
			<div class="cgt-print-kpi">
				<div class="cgt-print-kpi__val"><?php echo null !== $kpis['fill_rate'] ? esc_html( (string) $kpis['fill_rate'] ) . ' %' : '—'; ?></div>
				<div class="cgt-print-kpi__lbl">Taux de remplissage</div>
			</div>
		<?php else : ?>
			<div class="cgt-print-kpi">
				<div class="cgt-print-kpi__val"><?php echo (int) $kpis['total_submissions']; ?></div>
				<div class="cgt-print-kpi__lbl">Réponses valides</div>
			</div>
			<div class="cgt-print-kpi">
				<div class="cgt-print-kpi__val"><?php echo count( $report['syndicats_breakdown'] ); ?></div>
				<div class="cgt-print-kpi__lbl">Syndicats représentés</div>
			</div>
			<div class="cgt-print-kpi">
				<div class="cgt-print-kpi__val"><?php echo '' !== $kpis['first_response_at'] ? esc_html( wp_date( 'd/m/Y', strtotime( $kpis['first_response_at'] ) ) ) : '—'; ?></div>
				<div class="cgt-print-kpi__lbl">Première réponse</div>
			</div>
			<div class="cgt-print-kpi">
				<div class="cgt-print-kpi__val"><?php echo '' !== $kpis['last_response_at'] ? esc_html( wp_date( 'd/m/Y', strtotime( $kpis['last_response_at'] ) ) ) : '—'; ?></div>
				<div class="cgt-print-kpi__lbl">Dernière réponse</div>
			</div>
		<?php endif; ?>
	</section>

	<?php if ( 'inscription' === $camp['mode'] && ! empty( $report['logistics_breakdown'] ) ) : ?>
		<section class="cgt-print-section">
			<h2>Synthèse logistique / Traiteur (confirmés)</h2>
			<?php foreach ( $report['logistics_breakdown'] as $block ) : ?>
				<table class="cgt-print-table">
					<thead>
						<tr>
							<th style="width:48%;"><?php echo esc_html( (string) $block['label'] ); ?></th>
							<th style="width:14%;">Effectif</th>
							<th style="width:38%;">Répartition (%)</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $block['options'] as $opt ) : ?>
							<tr>
								<td><?php echo esc_html( (string) $opt['label'] ); ?></td>
								<td><strong><?php echo (int) $opt['count']; ?></strong></td>
								<td>
									<?php echo esc_html( (string) $opt['percent'] ); ?> %
									<div class="cgt-print-bar-track"><div class="cgt-print-bar-fill" style="width:<?php echo (float) $opt['percent']; ?>%;"></div></div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>

	<?php if ( 'sondage' === $camp['mode'] && ! empty( $report['questions_breakdown'] ) ) : ?>
		<section class="cgt-print-section">
			<h2>Résultats du sondage</h2>
			<?php foreach ( $report['questions_breakdown'] as $q ) : ?>
				<?php if ( ! empty( $q['options'] ) ) : ?>
					<table class="cgt-print-table">
						<thead>
							<tr>
								<th style="width:48%;"><?php echo esc_html( (string) $q['label'] ); ?> (<?php echo (int) $q['answered']; ?> rép.)</th>
								<th style="width:14%;">Votes</th>
								<th style="width:38%;">Part (%)</th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $q['options'] as $opt ) : ?>
								<tr>
									<td><?php echo esc_html( (string) $opt['label'] ); ?></td>
									<td><strong><?php echo (int) $opt['count']; ?></strong></td>
									<td>
										<?php echo esc_html( (string) $opt['percent'] ); ?> %
										<div class="cgt-print-bar-track"><div class="cgt-print-bar-fill" style="width:<?php echo (float) $opt['percent']; ?>%;"></div></div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>

	<?php if ( 'dates' === $camp['mode'] ) : ?>
		<section class="cgt-print-section">
			<h2>Synthèse des créneaux proposés</h2>
			<table class="cgt-print-table">
				<thead>
					<tr>
						<th>Créneau</th>
						<th>✓ Oui</th>
						<th>~ Si besoin</th>
						<th>✕ Non</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $report['slots_summary'] as $sl ) : ?>
						<tr>
							<td><strong><?php echo esc_html( (string) $sl['label'] ); ?></strong></td>
							<td><strong><?php echo (int) $sl['yes']; ?></strong></td>
							<td><?php echo (int) $sl['maybe']; ?></td>
							<td><?php echo (int) $sl['no']; ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
	<?php endif; ?>

	<?php if ( ! empty( $report['syndicats_breakdown'] ) ) : ?>
		<section class="cgt-print-section">
			<h2>Répartition par syndicat / entreprise</h2>
			<table class="cgt-print-table">
				<thead>
					<tr>
						<th>Syndicat / Entreprise</th>
						<th>Effectif</th>
						<th>Part</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $report['syndicats_breakdown'] as $syn ) : ?>
						<tr>
							<td><?php echo esc_html( (string) $syn['label'] ); ?></td>
							<td><strong><?php echo (int) $syn['count']; ?></strong></td>
							<td><?php echo esc_html( (string) $syn['percent'] ); ?> %</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
	<?php endif; ?>

	<?php if ( $is_full ) : ?>
		<?php if ( ! empty( $report['allergies_notes'] ) ) : ?>
			<section class="cgt-print-section">
				<h2>Allergies, régimes & remarques</h2>
				<table class="cgt-print-table">
					<thead>
						<tr>
							<th>Référent</th>
							<th>Tél / Syndicat</th>
							<th>Remarque</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $report['allergies_notes'] as $an ) : ?>
							<tr>
								<td><strong><?php echo esc_html( (string) $an['referent'] ); ?></strong> (<?php echo (int) $an['count']; ?>)</td>
								<td><?php echo esc_html( trim( (string) $an['phone'] . ' ' . (string) $an['syndicat'] ) ); ?></td>
								<td><?php echo esc_html( (string) $an['note'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</section>
		<?php endif; ?>

		<section class="cgt-print-section cgt-print-section--allow-break">
			<h2>Détail nominatif des soumissions</h2>
			<table class="cgt-print-table">
				<thead>
					<tr>
						<th>Camarade / Référent</th>
						<th>Syndicat & Coordonnées</th>
						<th>Statut</th>
						<th>Détail des choix</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $report['submissions'] as $sub ) : ?>
						<?php
						$parts    = $report['participants_by_sub'][ (int) $sub['id'] ] ?? array();
						$ref_name = trim( (string) $sub['referent_first_name'] . ' ' . (string) $sub['referent_last_name'] );
						?>
						<tr>
							<td><strong><?php echo esc_html( '' !== $ref_name ? $ref_name : 'Anonyme' ); ?></strong><br /><small><?php echo (int) $sub['participant_count']; ?> pers.</small></td>
							<td>
								<?php echo esc_html( (string) $sub['referent_syndicat'] ); ?><br />
								<small><?php echo esc_html( trim( (string) $sub['referent_phone'] . ' ' . (string) $sub['referent_email'] ) ); ?></small>
							</td>
							<td><?php echo esc_html( (string) $sub['status'] ); ?></td>
							<td>
								<?php foreach ( $parts as $p ) : ?>
									<div>
										<strong><?php echo esc_html( (string) $p['participant_label'] ); ?> :</strong>
										<?php
										$vals = array();
										foreach ( $p['answers'] as $av ) {
											$vals[] = is_array( $av ) ? implode( ', ', $av ) : (string) $av;
										}
										echo esc_html( implode( ' | ', array_filter( $vals ) ) );
										?>
									</div>
								<?php endforeach; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</section>
	<?php endif; ?>

	<footer class="cgt-print-footer">
		<span>Union Locale CGT Foix Haute-Ariège — https://cgt-fha.fr/</span>
		<span><?php echo $is_full ? 'Usage interne UL CGT (données nominatives)' : 'Document synthétique diffusable'; ?></span>
	</footer>
</main>

</body>
</html>
