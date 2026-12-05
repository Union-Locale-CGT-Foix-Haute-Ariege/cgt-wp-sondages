# Catalogue des Hooks, Filtres & Helpers PHP — `cgt-wp-sondages`

Tous les identifiants, signatures et emplacements ci-dessous sont vérifiés sur le code source de `cgt-wp-sondages` v1.0.0.

---

## 1. Actions (`do_action`)

### `cgt_sondages_campaign_saved`
- **Source :** `includes/class-cgt-sondages-db.php` (ligne 638)
- **Signature :**
  ```php
  do_action( 'cgt_sondages_campaign_saved', int $saved_id, array $record );
  ```
- **Usage :** Réagir après création ou mise à jour d'une campagne (ex. purger un cache de page ou journaliser).

### `cgt_sondages_after_submission`
- **Source :** `includes/class-cgt-sondages-rest-api.php` (ligne 218)
- **Signature :**
  ```php
  do_action(
      'cgt_sondages_after_submission',
      array $campaign,
      array $submission,
      array $participants,
      array $counts
  );
  ```
- **Usage :** Déclenché après toute soumission publique réussie. Idéal pour envoyer une alerte Nextcloud Talk / webhook interne :
  ```php
  add_action( 'cgt_sondages_after_submission', function ( array $campaign, array $submission, array $participants, array $counts ): void {
      if ( 'inscription' === $campaign['mode'] ) {
          error_log( sprintf( '[UL CGT] +%d pers. sur %s (restant: %s)', (int) $submission['participant_count'], $campaign['title'], var_export( $counts['remaining_seats'], true ) ) );
      }
  }, 10, 4 );
  ```

### `cgt_sondages_after_submission_update`
- **Source :** `includes/class-cgt-sondages-rest-api.php` (ligne 298)
- **Signature :**
  ```php
  do_action(
      'cgt_sondages_after_submission_update',
      array $campaign,
      array $submission,
      array $participants,
      array $counts
  );
  ```
- **Usage :** Déclenché lorsqu'un camarade modifie ses choix via son lien autonome `?modifier={token}`.

### `cgt_sondages_after_submission_cancel`
- **Source :** `includes/class-cgt-sondages-rest-api.php` (ligne 350)
- **Signature :**
  ```php
  do_action(
      'cgt_sondages_after_submission_cancel',
      array $campaign,
      array $submission,
      array $counts
  );
  ```
- **Usage :** Déclenché après annulation autonome d'une soumission (places libérées).

### `cgt_sondages_after_email_sent`
- **Source :** `includes/class-cgt-sondages-mailer.php` (ligne 68)
- **Signature :**
  ```php
  do_action(
      'cgt_sondages_after_email_sent',
      bool $sent,
      string $to,
      array $campaign,
      array $submission,
      string $event_type
  );
  ```
- **Usage :** Journaliser les envois `wp_mail()` (`$event_type` vaut `'created'`, `'updated'`, `'cancelled'`, `'promoted'` ou `'resend'`).

### `cgt_sondages_campaign_anonymized`
- **Source :** `includes/class-cgt-sondages-db.php` (ligne 1511)
- **Signature :**
  ```php
  do_action( 'cgt_sondages_campaign_anonymized', int $campaign_id, int $affected_submissions );
  ```
- **Usage :** Déclenché par la tâche RGPD après anonymisation nominative d'une campagne expirée.

---

## 2. Filtres (`apply_filters`)

### `cgt_sondages_presets`
- **Source :** `includes/class-cgt-sondages-presets.php` (ligne 277)
- **Signature :** `apply_filters( 'cgt_sondages_presets', array $presets ): array`
- **Usage :** Ajouter ou modifier un modèle 1-clic dans l'admin.

### `cgt_sondages_email_subject` & `cgt_sondages_email_headers`
- **Source :** `includes/class-cgt-sondages-mailer.php` (lignes 56 et 61)
- **Signatures :**
  - `apply_filters( 'cgt_sondages_email_subject', string $subject, array $campaign, array $submission, string $event_type ): string`
  - `apply_filters( 'cgt_sondages_email_headers', array $headers, array $campaign, array $submission, string $event_type ): array`

### `cgt_sondages_roundcube_card_html` & `cgt_sondages_roundcube_oneclick_html`
- **Source :** `includes/class-cgt-sondages-roundcube-html.php` (lignes 110 et 157)
- **Signatures :**
  - `apply_filters( 'cgt_sondages_roundcube_card_html', string $html, array $campaign, array $counts, array $options ): string`
  - `apply_filters( 'cgt_sondages_roundcube_oneclick_html', string $html, array $campaign ): string`

### `cgt_sondages_campaign_report`
- **Source :** `includes/class-cgt-sondages-reports.php` (ligne 190)
- **Signature :** `apply_filters( 'cgt_sondages_campaign_report', array $report, int $campaign_id, array $clean_filters ): array`

### `cgt_sondages_calendar_event_registration`
- **Source :** `includes/class-cgt-sondages-calendar-bridge.php` (ligne 112)
- **Signature :** `apply_filters( 'cgt_sondages_calendar_event_registration', array $dto, int $event_id, array $campaign, array $counts ): array`

### `cgt_sondages_rest_public_campaign`
- **Source :** `includes/class-cgt-sondages-calendar-bridge.php` (ligne 209)
- **Signature :** `apply_filters( 'cgt_sondages_rest_public_campaign', array $dto, array $campaign ): array`
- **Usage :** Enrichir les objets retournés par `GET /wp-json/ul-cgt/v1/sondages/public` et `cgt_sondages_get_open_campaigns()`.

### `cgt_sondages_rest_verify_antispam`
- **Source :** `includes/class-cgt-sondages-rest-api.php` (ligne 386)
- **Signature :** `apply_filters( 'cgt_sondages_rest_verify_antispam', bool $bypass, WP_REST_Request $request, array $campaign, string $action ): bool`
- **Usage :** Autoriser un client authentifié (ex. passerelle mobile signée) à contourner le chronomètre de formulaire Web.

### Filtre consommé depuis `cgt-wp-calendar`
- `cgt_calendar_event_registration` (`includes/class-cgt-sondages-calendar-bridge.php` ligne 23) — Priorité 10, 2 arguments `(?array $registration, int $event_id)`.

---

## 3. Fonctions PHP globales publiques

Toutes définies dans `includes/class-cgt-sondages-calendar-bridge.php` :

### `cgt_sondages_get_event_registration( int $event_id ): ?array` (ligne 135)
Retourne le DTO d'inscription de la campagne liée à un `cgt_event` (ou `null` si aucune campagne active).

### `cgt_sondages_get_open_campaigns( array $args = [] ): array` (ligne 147)
Retourne la liste des campagnes `status = 'ouvert'` et `visibility = 'public'` dans la fenêtre `opens_at` / `closes_at`.
- `$args` : `['mode' => '', 'limit' => 20]`.
- Retour : liste de tableaux (`id`, `slug`, `title`, `description_excerpt`, `location`, `event_date_label`, `mode`, `url`, `closes_at`, `max_capacity`, `confirmed_participants`, `confirmed_submissions`, `remaining_seats`, `allow_guests`, `allow_waitlist`, `calendar_event_id`).

### `cgt_sondages_get_campaign_report( int $campaign_id, array $filters = [] ): array` (ligne 223)
Retourne le rapport complet (`kpis`, `logistics_breakdown`, `questions_breakdown`, `slots_summary`, `top_slots`, `matrix`, `allergies_notes`, `syndicats_breakdown`, `timeline`).
