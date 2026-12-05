<?php
/**
 * Gabarit A4 imprimable de la Feuille d'émargement & Pointage jour J.
 *
 * @package CGT_WP_Sondages
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$report = $cgt_emargement_report;
$rows   = $cgt_emargement_rows;
$sort   = $cgt_emargement_sort;
$camp   = $report['campaign'];
$fields = $camp['config']['participant_fields'] ?? array();

$base_url = wp_nonce_url(
	admin_url( 'admin-post.php?action=cgt_sondages_print_emargement&id=' . (int) $camp['id'] ),
	'cgt_sondages_print_' . (int) $camp['id']
);
$url_group = add_query_arg( 'sort', 'group', $base_url );
$url_alpha = add_query_arg( 'sort', 'alpha', $base_url );
?>
<!DOCTYPE html>
<html lang="fr">
<head>
	<meta charset="UTF-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1.0" />
	<title><?php echo esc_html( 'Émargement — ' . (string) $camp['title'] ); ?></title>
	<link rel="stylesheet" href="<?php echo esc_url( $cgt_print_css_url ); ?>" />
</head>
<body>

<div class="cgt-print-toolbar cgt-no-print">
	<div>
		<strong>Feuille d'émargement — <?php echo esc_html( (string) $camp['title'] ); ?></strong>
		<span> (<?php echo count( $rows ); ?> convive(s) confirmé(s))</span>
	</div>
	<div class="cgt-print-toolbar__actions">
		<a href="<?php echo esc_url( $url_group ); ?>" class="cgt-print-btn <?php echo 'group' === $sort ? 'cgt-print-btn--active' : ''; ?>">
			Regroupé par référent
		</a>
		<a href="<?php echo esc_url( $url_alpha ); ?>" class="cgt-print-btn <?php echo 'alpha' === $sort ? 'cgt-print-btn--active' : ''; ?>">
			Tri alphabétique
		</a>
		<button type="button" class="cgt-print-btn cgt-print-btn--primary" onclick="window.print()">
			🖨️ Imprimer la feuille
		</button>
	</div>
</div>

<main class="cgt-print-sheet">
	<header class="cgt-print-header">
		<div class="cgt-print-header__brand">
			<img src="<?php echo esc_url( $cgt_print_logo ); ?>" alt="CGT" class="cgt-print-header__logo" />
			<div>
				<div class="cgt-print-header__org">Union Locale CGT Foix Haute-Ariège — Feuille de pointage Jour J</div>
				<h1 class="cgt-print-header__title"><?php echo esc_html( (string) $camp['title'] ); ?></h1>
				<div style="font-size:9.5pt;color:#475569;margin-top:3px;">
					<?php if ( '' !== $camp['event_date_label'] ) : ?>📅 <?php echo esc_html( (string) $camp['event_date_label'] ); ?> &nbsp;<?php endif; ?>
					<?php if ( '' !== $camp['location'] ) : ?>📍 <?php echo esc_html( (string) $camp['location'] ); ?><?php endif; ?>
				</div>
			</div>
		</div>
		<div class="cgt-print-header__meta">
			<strong><?php echo count( $rows ); ?></strong> participant(s) confirmé(s)<br />
			Édité le <?php echo esc_html( wp_date( 'd/m/Y H:i' ) ); ?>
		</div>
	</header>

	<?php if ( ! empty( $report['logistics_breakdown'] ) ) : ?>
		<div class="cgt-print-summary-strip">
			<strong>Rappel des totaux confirmés :</strong><br />
			<?php foreach ( $report['logistics_breakdown'] as $block ) : ?>
				<?php
				$parts_txt = array();
				foreach ( $block['options'] as $opt ) {
					$parts_txt[] = sprintf( '%s : %d', (string) $opt['label'], (int) $opt['count'] );
				}
				?>
				<span><strong><?php echo esc_html( (string) $block['label'] ); ?> :</strong> <?php echo esc_html( implode( ' • ', $parts_txt ) ); ?></span><br />
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<table class="cgt-print-table">
		<thead>
			<tr>
				<th style="width:28px;">#</th>
				<th>Nom / Convive</th>
				<th>Syndicat / Tél.</th>
				<?php foreach ( $fields as $f ) : ?>
					<th><?php echo esc_html( (string) $f['label'] ); ?></th>
				<?php endforeach; ?>
				<th>Remarque</th>
				<th style="width:68px;text-align:center;">Présent</th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $rows ) ) : ?>
				<tr>
					<td colspan="<?php echo 5 + count( $fields ); ?>">Aucun participant confirmé pour le moment.</td>
				</tr>
			<?php else : ?>
				<?php foreach ( $rows as $idx => $r ) : ?>
					<tr>
						<td><?php echo (int) ( $idx + 1 ); ?></td>
						<td>
							<strong><?php echo esc_html( (string) $r['label'] ); ?></strong>
							<?php if ( ! empty( $r['is_guest'] ) && '' !== (string) $r['referent'] ) : ?>
								<br /><small style="color:#475569;">Proche de <?php echo esc_html( (string) $r['referent'] ); ?></small>
							<?php endif; ?>
						</td>
						<td>
							<?php echo esc_html( (string) $r['syndicat'] ); ?>
							<?php if ( '' !== (string) $r['phone'] ) : ?><br /><small><?php echo esc_html( (string) $r['phone'] ); ?></small><?php endif; ?>
						</td>
						<?php foreach ( $fields as $f ) : ?>
							<?php $val = $r['answers'][ (string) $f['id'] ] ?? ''; ?>
							<td><?php echo esc_html( is_array( $val ) ? implode( ', ', $val ) : (string) $val ); ?></td>
						<?php endforeach; ?>
						<td><small><?php echo esc_html( (string) $r['notes'] ); ?></small></td>
						<td style="text-align:center;"><span class="cgt-print-check-box"></span></td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>

	<footer class="cgt-print-footer">
		<span>Union Locale CGT Foix Haute-Ariège</span>
		<span>Tri : <?php echo 'alpha' === $sort ? 'Alphabétique' : 'Regroupé par camarade référent'; ?></span>
	</footer>
</main>

</body>
</html>
