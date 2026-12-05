# Architecture technique — `cgt-wp-sondages`

Ce document décrit l'architecture exacte de l'extension `cgt-wp-sondages` (v1.0.1) telle qu'implémentée dans le code source.

---

## 1. Carte des fichiers & classes PHP

| Fichier | Classe / Rôle |
| --- | --- |
| `cgt-wp-sondages.php` | Bootstrap, constantes (`CGT_SONDAGES_VERSION`, `CGT_SONDAGES_DB_VERSION`, `CGT_SONDAGES_FILE`, `CGT_SONDAGES_PATH`, `CGT_SONDAGES_URL`, `CGT_SONDAGES_BASENAME`), chargement des classes, hooks `activation`/`deactivation` et boot sur `plugins_loaded`. |
| `uninstall.php` | Nettoie le cron `cgt_sondages_daily_rgpd_anonymize` et les transients de mise à jour ; préserve tables SQL et réglages sauf si `cgt_sondages_settings['delete_data_on_uninstall']` est vrai. |
| `includes/class-cgt-sondages-plugin.php` | `CGT_Sondages_Plugin` — Singleton orchestrateur, réglages (`wp_parse_args`), cron RGPD quotidien, enqueue conditionnel front, helpers anti-spam HMAC (`sign_form_timestamp`, `verify_form_timestamp`) et rate-limiting par IP hashée. |
| `includes/class-cgt-sondages-db.php` | `CGT_Sondages_DB` — `dbDelta()` des 3 tables, normalisation `config_json`, CRUD campagnes/soumissions/participants, compteurs batch anti-N+1, transactions SQL atomiques (`FOR UPDATE`), anonymisation RGPD. |
| `includes/class-cgt-sondages-presets.php` | `CGT_Sondages_Presets` — 5 modèles 1-clic (`repas_ul`, `bus_manif`, `stage_ag`, `sondage_syndicats`, `dates_reunion`). |
| `includes/class-cgt-sondages-router.php` | `CGT_Sondages_Router` — Rewrite `/repondre/{slug}/`, résolution `?modifier={token}`, statut 404, `X-Robots-Tag` et `<meta name="robots" content="noindex, nofollow">` sur `lien_prive` et édition. |
| `includes/class-cgt-sondages-shortcodes.php` | `CGT_Sondages_Shortcodes` — `[cgt_sondage]` et `[cgt_sondages_liste]`, résolution `?preselect=` / `?q0=`. |
| `includes/class-cgt-sondages-rest-api.php` | `CGT_Sondages_REST_API` — Routes `/wp-json/ul-cgt/v1/sondages/*`, validation métier par mode, couche anti-spam 4 niveaux. |
| `includes/class-cgt-sondages-mailer.php` | `CGT_Sondages_Mailer` — Envoi HTML via `wp_mail()` (`created`, `updated`, `cancelled`, `promoted`, `resend`) + alerte responsable optionnelle. |
| `includes/class-cgt-sondages-roundcube-html.php` | `CGT_Sondages_Roundcube_HTML` — Blocs `<table>` CSS inline (`max-width: 552px`) pour Roundcube, bloc Sondage 1-clic et texte WhatsApp/SMS. |
| `includes/class-cgt-sondages-reports.php` | `CGT_Sondages_Reports` — KPIs, agrégations logistique/sondage/Framadate, Résumé Express, exports CSV UTF-8 BOM (`;`), rendu impression A4 et émargement. |
| `includes/class-cgt-sondages-calendar-bridge.php` | `CGT_Sondages_Calendar_Bridge` + fonctions globales `cgt_sondages_get_event_registration`, `cgt_sondages_get_open_campaigns`, `cgt_sondages_get_campaign_report`. |
| `includes/class-cgt-sondages-github-updater.php` | `CGT_Sondages_GitHub_Updater` — Auto-update depuis `main`, renommage `upgrader_source_selection`, vérification manuelle dans Réglages et Extensions. |
| `includes/class-cgt-sondages-admin.php` | `CGT_Sondages_Admin` — Back-office complet (chargé uniquement si `is_admin()`). |
| `templates/front-wrapper.php` | Gabarit de `/repondre/{slug}/` intégré à `cgt-wp-theme` (`max-width: 860px`). |
| `templates/form-inscription.php` | Formulaire 2 étages `1 Référent + N Proches`, pilules tactiles `44px`, Copier mes choix. |
| `templates/form-sondage.php` | Vue Sondage (`?preselect=`, anonyme/identifié). |
| `templates/form-dates.php` | Vue Framadate (Oui / Si besoin / Non, matrice Desktop + cartes Mobile). |
| `templates/email-confirmation.php` | Gabarit e-mail HTML de confirmation/modification/annulation. |
| `templates/report-print.php` | Gabarit A4 imprimable / PDF (`summary` ou `full`). |
| `templates/print-emargement.php` | Gabarit A4 feuille d'émargement jour J (`group` ou `alpha`). |

---

## 2. Dépendances embarquées localement (`assets/vendor/`)

Zéro appel CDN au runtime. Les bibliothèques suivantes sont servies localement :

| Fichier local | Bibliothèque | Version | Taille | Licence | Usage |
| --- | --- | --- | --- | --- | --- |
| `assets/vendor/chart.umd.min.js` | Chart.js | 4.4.7 | 205 889 octets | MIT | Graphiques barres/courbes dans l'onglet Rapports (avec repli CSS si JS désactivé). |
| `assets/vendor/sortable.min.js` | SortableJS | 1.15.6 | 45 092 octets | MIT | Glisser-déposer des champs, questions et créneaux dans le constructeur admin (doublé de boutons ↑/↓). |

---

## 3. Schéma SQL complet (3 tables InnoDB)

Version de schéma enregistrée dans l'option `cgt_sondages_db_version` (`1.0.0`).

### Table 1 : `{$wpdb->prefix}cgt_sondages_campaigns`

| Colonne | Type SQL | Contraintes / Index |
| --- | --- | --- |
| `id` | `bigint(20) unsigned` | `NOT NULL AUTO_INCREMENT`, `PRIMARY KEY` |
| `slug` | `varchar(120)` | `NOT NULL`, `UNIQUE KEY slug` |
| `title` | `varchar(255)` | `NOT NULL` |
| `description` | `longtext` | `NOT NULL` |
| `location` | `varchar(255)` | `DEFAULT NULL` |
| `event_date_label` | `varchar(160)` | `DEFAULT NULL` |
| `mode` | `enum('inscription','sondage','dates')` | `NOT NULL DEFAULT 'inscription'` |
| `status` | `enum('brouillon','ouvert','clos')` | `NOT NULL DEFAULT 'brouillon'`, `KEY status_visibility` |
| `visibility` | `enum('public','lien_prive')` | `NOT NULL DEFAULT 'public'`, `KEY status_visibility` |
| `opens_at` | `datetime` | `DEFAULT NULL` |
| `closes_at` | `datetime` | `DEFAULT NULL`, `KEY closes_at` |
| `max_capacity` | `int(10) unsigned` | `DEFAULT NULL` |
| `allow_guests` | `tinyint(1)` | `NOT NULL DEFAULT 0` |
| `max_guests_per_entry` | `tinyint(3) unsigned` | `NOT NULL DEFAULT 6` |
| `guest_name_required` | `tinyint(1)` | `NOT NULL DEFAULT 0` |
| `allow_waitlist` | `tinyint(1)` | `NOT NULL DEFAULT 0` |
| `allow_self_edit` | `tinyint(1)` | `NOT NULL DEFAULT 1` |
| `edit_deadline_at` | `datetime` | `DEFAULT NULL` |
| `calendar_event_id` | `bigint(20) unsigned` | `DEFAULT NULL`, `KEY calendar_event_id` |
| `retention_days` | `int(10) unsigned` | `NOT NULL DEFAULT 90` |
| `config_json` | `longtext` | `NOT NULL` |
| `created_by` | `bigint(20) unsigned` | `NOT NULL DEFAULT 0` |
| `created_at` | `datetime` | `NOT NULL` |
| `updated_at` | `datetime` | `NOT NULL` |

### Table 2 : `{$wpdb->prefix}cgt_sondages_submissions`

| Colonne | Type SQL | Contraintes / Index |
| --- | --- | --- |
| `id` | `bigint(20) unsigned` | `NOT NULL AUTO_INCREMENT`, `PRIMARY KEY` |
| `campaign_id` | `bigint(20) unsigned` | `NOT NULL`, `KEY campaign_id`, `KEY campaign_status` |
| `status` | `enum('confirme','liste_attente','annule')` | `NOT NULL DEFAULT 'confirme'`, `KEY campaign_status` |
| `referent_first_name` | `varchar(120)` | `NOT NULL DEFAULT ''` |
| `referent_last_name` | `varchar(120)` | `NOT NULL DEFAULT ''` |
| `referent_email` | `varchar(190)` | `NOT NULL DEFAULT ''` |
| `referent_phone` | `varchar(40)` | `NOT NULL DEFAULT ''` |
| `referent_syndicat` | `varchar(160)` | `NOT NULL DEFAULT ''` |
| `referent_notes` | `text` | `DEFAULT NULL` |
| `referent_extra_json` | `longtext` | `DEFAULT NULL` |
| `participant_count` | `int(10) unsigned` | `NOT NULL DEFAULT 1` |
| `edit_token_hash` | `char(64)` | `DEFAULT NULL`, `KEY edit_token_hash` |
| `ip_hash` | `char(64)` | `DEFAULT NULL` |
| `anonymized_at` | `datetime` | `DEFAULT NULL` |
| `created_at` | `datetime` | `NOT NULL` |
| `updated_at` | `datetime` | `NOT NULL` |

### Table 3 : `{$wpdb->prefix}cgt_sondages_participants`

| Colonne | Type SQL | Contraintes / Index |
| --- | --- | --- |
| `id` | `bigint(20) unsigned` | `NOT NULL AUTO_INCREMENT`, `PRIMARY KEY` |
| `submission_id` | `bigint(20) unsigned` | `NOT NULL`, `KEY submission_id` |
| `campaign_id` | `bigint(20) unsigned` | `NOT NULL`, `KEY campaign_id` |
| `participant_index` | `int(10) unsigned` | `NOT NULL DEFAULT 1` |
| `participant_label` | `varchar(180)` | `NOT NULL DEFAULT ''` |
| `answers_json` | `longtext` | `NOT NULL` |
| `created_at` | `datetime` | `NOT NULL` |

---

## 4. Schémas JSON exacts

### A. `config_json` (normalisé par `CGT_Sondages_DB::normalize_config()`)

```json
{
  "event_date": "2026-12-18",
  "event_time": "12:30",
  "referent_fields": {
    "first_name": { "enabled": true, "required": true, "label": "Prénom" },
    "last_name":  { "enabled": true, "required": true, "label": "Nom" },
    "email":      { "enabled": true, "required": true, "label": "Adresse e-mail" },
    "phone":      { "enabled": true, "required": false, "label": "Téléphone" },
    "syndicat":   { "enabled": true, "required": false, "label": "Syndicat / Entreprise" }
  },
  "referent_extra_fields": [
    { "id": "covoit", "label": "Covoiturage", "type": "select", "required": false, "placeholder": "", "help": "", "options": ["Oui", "Non"] }
  ],
  "participant_fields": [
    { "id": "entree", "label": "Entrée", "type": "radio", "required": true, "placeholder": "", "help": "", "options": ["Salade", "Terrine"] }
  ],
  "questions": [
    { "id": "q_1", "label": "Votre avis ?", "type": "radio", "required": true, "placeholder": "", "help": "", "options": ["Pour", "Contre"] }
  ],
  "date_slots": [
    { "id": "slot_1", "date": "2026-06-18", "time": "14:00", "end_time": "16:30", "label": "Jeudi 18 juin 2026 de 14h00 à 16h30" }
  ],
  "identity_mode": "identified",
  "prevent_duplicate": false,
  "show_public_results": true,
  "show_remaining_seats": true,
  "collect_notes": true,
  "notes_label": "Allergies, régime ou remarque pour le groupe",
  "submit_label": "Valider l'inscription",
  "confirmation_message": "Votre inscription est bien confirmée !",
  "send_confirmation_email": true,
  "notify_admin_email": "union-locale@cgt-fha.fr",
  "email_subject": "",
  "email_intro": ""
}
```

### B. `referent_extra_json` (dans `submissions`)

```json
{
  "covoit": "Oui"
}
```

### C. `answers_json` (dans `participants`) selon les 3 modes

- **Mode `inscription` :**
```json
{
  "entree": "Salade ariégeoise",
  "plat": "Axoa de veau & pommes de terre",
  "tarif": "Adulte (15 €)"
}
```
- **Mode `sondage` :**
```json
{
  "q_initiative": "Grève et rassemblement départemental à Foix",
  "q_secteurs": ["Métallurgie", "Santé"],
  "q_remarques": "Prévoir une sono mobile."
}
```
- **Mode `dates` (Framadate) :**
```json
{
  "slot_1": "yes",
  "slot_2": "maybe",
  "slot_3": "no"
}
```

---

## 5. Séquence technique : Transactions atomiques & Jetons SHA-256

```text
Client (Mobile/Web)                   API REST / DB                        MySQL InnoDB
        │                                   │                                   │
        │── POST /{slug}/submit ───────────▶│                                   │
        │                                   │── Anti-spam (HP + TS + RL)        │
        │                                   │── START TRANSACTION ─────────────▶│
        │                                   │── SELECT * FROM campaigns FOR UPDATE
        │                                   │◀── Verrou exclusif sur campagne ──│
        │                                   │── SUM(participant_count) confirmé │
        │                                   │   Si delta > restant :            │
        │                                   │     - allow_waitlist=1 -> attente │
        │                                   │     - sinon ROLLBACK + HTTP 409   │
        │                                   │── raw_token = bin2hex(random_bytes(32))
        │                                   │── edit_token_hash = sha256(raw_token)
        │                                   │── INSERT submissions + participants
        │                                   │── COMMIT ────────────────────────▶│
        │◀── 201 + edit_url (?modifier=raw)─│                                   │
```

Lors d'une modification (`update_submission_atomic`), la ligne de la soumission est également verrouillée (`SELECT ... FOR UPDATE`), la date limite (`edit_deadline_at` ou `closes_at`) est vérifiée, et seul le **delta** (`$new_count - $old_count`) est contrôlé contre les places restantes confirmées. Le jeton brut n'est jamais stocké en base ; chaque recherche `?modifier={token}` recalcule `hash('sha256', $raw_token)` et compare en temps constant via `hash_equals()`.
