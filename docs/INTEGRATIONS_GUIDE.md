# Guide d'interconnexion — Écosystème UL CGT Foix Haute-Ariège

Ce guide fournit les points de branchement exacts entre `cgt-wp-sondages` et les autres briques de l'écosystème (`cgt-wp-calendar`, futur `cgt-wp-mailer`, `cgt-wp-theme`, `cgt-mobile-app` et alertes externes).

---

## 1. Interconnexion avec `cgt-wp-calendar`

`cgt-wp-sondages` détecte automatiquement le CPT `cgt_event` dans `CGT_Sondages_Calendar_Bridge` (lecture seule stricte, aucune dépendance bloquante).

### Fonctionnement côté `cgt-wp-sondages`
- Dans l'éditeur de campagne, le sélecteur **Lien `cgt-wp-calendar`** stocke `calendar_event_id`.
- `CGT_Sondages_Calendar_Bridge` s'accroche sur le filtre WordPress :
  ```php
  add_filter( 'cgt_calendar_event_registration', array( 'CGT_Sondages_Calendar_Bridge', 'filter_calendar_event_registration' ), 10, 2 );
  ```
- Elle expose aussi la fonction globale `cgt_sondages_get_event_registration( int $event_id ): ?array`.

### Branchement recommandé dans `cgt-wp-calendar` (`CGT_Cal_Event_Service::resolve_registration_dto()`)
Dans `cgt-wp-calendar/includes/class-cgt-cal-event-service.php`, juste avant le `return` final de `resolve_registration_dto()` (ou en tout début de méthode si l'inscription interne n'est pas activée), appliquer le filtre :

```php
// À placer dans CGT_Cal_Event_Service::resolve_registration_dto() :
$linked_registration = apply_filters( 'cgt_calendar_event_registration', null, $post_id );
if ( is_array( $linked_registration ) && ! empty( $linked_registration['enabled'] ) ) {
    return $linked_registration;
}
```

**Résultat immédiat dans `cgt-wp-calendar` :**
- La vignette de l'événement (`templates/partials/event-vignette.php`) et l'API REST `/cgt-calendar/v1/events` reçoivent `mode => 'external'`, `external_url => 'https://cgt-fha.fr/repondre/{slug}/'`, `label => "S'inscrire"`, `remaining_seats`, `max_seats` et `is_open`.
- Le bouton **« S'inscrire »** redirige directement vers le formulaire avancé (proches, menus, liste d'attente) de `cgt-wp-sondages`.

---

## 2. Interconnexion avec le futur `cgt-wp-mailer`

Pour insérer automatiquement une campagne active dans une lettre d'information ou un appel à mobilisation :

1. **Lister les campagnes ouvertes en lecture seule :**
   ```php
   if ( function_exists( 'cgt_sondages_get_open_campaigns' ) ) {
       $campaigns = cgt_sondages_get_open_campaigns( array( 'limit' => 5 ) );
   }
   ```
2. **Générer le bloc HTML `<table>` CSS inline prêt pour les clients mail :**
   ```php
   if ( class_exists( 'CGT_Sondages_Roundcube_HTML' ) ) {
       $campaign  = CGT_Sondages_DB::get_campaign( $campaign_id );
       $card_html = $campaign ? CGT_Sondages_Roundcube_HTML::build_campaign_card_html( $campaign ) : '';
       // Ou pour un sondage compatible 1-clic :
       $poll_html = $campaign ? CGT_Sondages_Roundcube_HTML::build_oneclick_poll_html( $campaign ) : '';
   }
   ```

---

## 3. Intégration visuelle avec `cgt-wp-theme`

- Le routeur `/repondre/{slug}/` utilise `templates/front-wrapper.php`, qui appelle `get_header()` et `get_footer()` et reprend les classes du thème : `.cgt-page-hero`, `.cgt-container`, `.cgt-breadcrumb`, `.cgt-badge`, `.cgt-callout`, `.cgt-tools-grid`, `.cgt-tool-card`, `.cgt-btn`, `.cgt-input`, `.cgt-select`, `.cgt-textarea`.
- La feuille `assets/css/cgt-sondages-front.css` consomme les tokens CSS du thème (`--cgt-red`, `--cgt-red-dark`, `--cgt-red-soft`, `--bg-main`, `--bg-soft`, `--text-main`, `--text-muted`, `--border-card`, `--radius-card`) avec des valeurs de repli autonomes (`#d20012`, `#ffffff`, `#f1f3f5`, etc.).

---

## 4. `cgt-mobile-app` & Alertes externes (ex. Nextcloud Talk)

- **Application mobile :** consommer `GET /wp-json/ul-cgt/v1/sondages/public` et soumettre via `POST /wp-json/ul-cgt/v1/sondages/{slug}/submit` avec `"source": "mobile"`.
- **Alerte temps réel Nextcloud Talk / Webhook :** se brancher sur l'action `cgt_sondages_after_submission` dans un mu-plugin :
  ```php
  add_action( 'cgt_sondages_after_submission', function ( array $campaign, array $submission, array $participants, array $counts ): void {
      if ( 'inscription' !== $campaign['mode'] ) {
          return;
      }
      $msg = sprintf(
          'Nouvelle inscription sur "%s" : %s %s (%d pers.). Places restantes : %s',
          $campaign['title'],
          $submission['referent_first_name'],
          $submission['referent_last_name'],
          (int) $submission['participant_count'],
          null !== $counts['remaining_seats'] ? (string) $counts['remaining_seats'] : 'illimité'
      );
      // Envoyer $msg via wp_remote_post() vers le bot Nextcloud Talk de l'UL.
  }, 10, 4 );
  ```
