# AGENTS.md — CAHIER DES CHARGES COMPLET : EXTENSION WORDPRESS `cgt-wp-sondages`

**Projet :** Plateforme autonome d'Inscriptions (individuelles & proches), Sondages / Consultations syndicales, Sondages de dates (façon Framadate) et Rapports analytiques pour l'Union Locale CGT Foix Haute-Ariège (`https://cgt-fha.fr/`)
**Dépôt GitHub officiel :** `https://github.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages.git`
**Page GitHub :** `https://github.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages`
**Chemin de déploiement VPS :** `/var/www/fastuser/data/www/cgt-fha.fr/wp-content/plugins/cgt-wp-sondages/`
**Thème compagnon :** `cgt-wp-theme` (variables CSS `--cgt-*`, composants `.cgt-*`, gabarits propres, `@media print`).
**Positionnement dans l'écosystème :**
- Strictement indépendant de `cgt-wp-vote` (scrutins statutaires CE) et de `cgt-wp-forms` (guichet Contact/Adhésion/Permanence purgé à 30 jours).
- Pont optionnel en lecture seule avec `cgt-wp-calendar` (lien événement ↔ inscription).
- **100 % autonome pour la diffusion par e-mail** (génération de blocs HTML prêts pour Roundcube sans dépendre de `cgt-wp-mailer`, non encore développé).

---

## 1. PHILOSOPHIE TECHNIQUE, DÉPENDANCES PRAGMATIQUES, SÉCURITÉ & RGPD

Tu es l'unique développeur de cette extension WordPress sur mesure, fiable, rapide sur mobile, et conçue pour être maintenue et interconnectée facilement par de futurs agents IA.

### A. Stack technique & Politique pragmatique des dépendances
- **PHP :** 8.3+ (`declare(strict_types=1);`), POO propre et modulaire, préfixe strict `CGT_Sondages_` / `cgt_sondages_`.
- **Front-End :** CSS natif héritant automatiquement des variables de `cgt-wp-theme` (`--cgt-red`, `--cgt-red-dark`, `--bg-main`, `--bg-soft`, `--text-main`, `--text-muted`, `--border-card`, `--radius-card`) avec **valeurs de repli autonomes** (`#d20012`, `#1c1e21`, `#f1f3f5`, etc.). JavaScript ES6 moderne.
- **Politique pragmatique des dépendances (Efficacité & Zéro blocage) :**
  - **Autorisé et encouragé lorsque cela apporte un vrai gain d'ergonomie ou de lisibilité :** bibliothèques open-source éprouvées **embarquées localement dans le dépôt** (`assets/vendor/` ou `vendor/`), sans risque de coupure externe :
    - Ex. **Chart.js** (fichier local `assets/vendor/chart.umd.min.js`) pour afficher des graphiques propres, interactifs et imprimables dans les rapports de sondages/inscriptions (avec repli propre en barres CSS/SVG si JS indisponible).
    - Ex. **SortableJS** (fichier local `assets/vendor/sortable.min.js`) pour le réordonnancement fluide par glisser-déposer des champs, questions et créneaux dans le constructeur admin (doublé de boutons accessibles Monter/Descendre).
    - Ex. les bibliothèques natives déjà livrées dans WordPress (`wp-media`, `dashicons`, etc.) côté admin si pertinent.
  - **Strictement interdit (risque de blocage, de coupure ou de non-conformité RGPD) :**
    - Aucun appel CDN externe au runtime (pas de jsDelivr, unpkg, Cloudflare CDN, Google Fonts chargés à distance : toute bibliothèque retenue doit être **servie localement depuis le plugin**).
    - Aucun service tiers freemium, SaaS payant, traceur publicitaire ou Google reCAPTCHA.
    - Aucune dépendance à une étape de compilation (`npm build`, `composer install`) sur le serveur VPS de production : le dépôt poussé sur GitHub doit être **immédiatement exécutable** par WordPress lors d'une mise à jour ZIP.
- **Envoi d'e-mails :** Utilisation native de `wp_mail()` (le serveur Fastpanel du VPS assure l'envoi). En-tête `From:` sur `@cgt-fha.fr` et `Reply-To:` configurable (défaut : `union-locale@cgt-fha.fr`).
- **Sécurité WordPress :** Échappement systématique (`esc_html`, `esc_attr`, `esc_url`, `wp_kses_post`), assainissement strict (`sanitize_*`), nonces sur toutes les actions, capacités `manage_options` / `edit_posts`, requêtes SQL 100 % préparées (`$wpdb->prepare()`).

### B. Anti-spam souverain, Transactions atomiques & RGPD
- **Anti-spam transparent (zéro friction) :**
  1. Champ **Honeypot** invisible (`tabindex="-1"`, `autocomplete="off"`, hors écran).
  2. **Chronomètre signé côté serveur** (rejet silencieux si soumission en < 2 secondes).
  3. **WP Nonce** (protection CSRF).
  4. **Rate Limiting par IP hashée SHA-256** (transients WP, défaut : 15 soumissions / heure / IP pour ne pas bloquer une permanence ou un téléphone partagé).
- **Intégrité des quotas de places :** Lors d'une inscription ou d'une augmentation du nombre de proches sur une campagne à capacité limitée, la vérification des places restantes et l'enregistrement s'exécutent dans une **transaction SQL atomique** (`START TRANSACTION` + `SELECT ... FOR UPDATE` sur la ligne de la campagne) empêchant tout dépassement simultané.
- **Sécurité des liens de modification/annulation :** Jeton généré par `bin2hex(random_bytes(32))` et stocké **uniquement sous forme de hash SHA-256** (`edit_token_hash`) en base.
- **RGPD & Préservation des données :**
  - Les campagnes en mode *Lien privé* injectent `<meta name="robots" content="noindex, nofollow">`.
  - Chaque campagne dispose d'un réglage de **rétention nominative après clôture** (90 jours par défaut, `0` = manuel) anonymisant les données personnelles via WP-Cron quotidien tout en préservant les statistiques et rapports agrégés.
  - Aucune mise à jour ou désactivation ne supprime les tables ou réglages (`wp_parse_args()` + versionnage de schéma SQL `cgt_sondages_db_version`).

### C. Sources de référence locales (si présentes dans le workspace parent)
Avant de coder, vérifie la présence dans le dossier parent de :
- `../ressources/` (ex. `HOOKS_AND_TOOLS.md`, logo UL, documentation `cgt-wp-calendar`, exemple d'updater GitHub existant).
- `../skills/` (`wp-plugin-development`, `wp-performance`).

---

## 2. ARCHITECTURE BASE DE DONNÉES (3 TABLES SQL DÉDIÉES)

À l'activation (`dbDelta()`, versionnée via option `cgt_sondages_db_version`), créer 3 tables préfixées par `$wpdb->prefix` :

### 1. `{$wpdb->prefix}cgt_sondages_campaigns`
- `id` (BIGINT UNSIGNED AUTO_INCREMENT PK)
- `slug` (VARCHAR(120) UNIQUE — URL `/repondre/{slug}/`)
- `title` (VARCHAR(255))
- `description` (LONGTEXT — HTML `wp_kses_post`)
- `location` (VARCHAR(255) NULL — lieu affiché en badge)
- `event_date_label` (VARCHAR(160) NULL — ex. *« Samedi 14 juin à 12h30 »*)
- `mode` (ENUM `'inscription'`, `'sondage'`, `'dates'`)
- `status` (ENUM `'brouillon'`, `'ouvert'`, `'clos'`)
- `visibility` (ENUM `'public'`, `'lien_prive'`)
- `opens_at` (DATETIME NULL)
- `closes_at` (DATETIME NULL — clôture automatique)
- `max_capacity` (INT UNSIGNED NULL — NULL = illimité ; compte le total des **participants**, proches inclus)
- `allow_guests` (TINYINT(1) DEFAULT 0 — active le mode *Ouvert aux proches*)
- `max_guests_per_entry` (TINYINT UNSIGNED DEFAULT 6 — max personnes par soumission, référent compris)
- `guest_name_required` (TINYINT(1) DEFAULT 0 — si 0, nom du proche facultatif, généré auto : *« Accompagnant #2 de [Prénom Nom] »*)
- `allow_waitlist` (TINYINT(1) DEFAULT 0 — bascule en liste d'attente si complet)
- `allow_self_edit` (TINYINT(1) DEFAULT 1 — génère le lien personnel de modification/annulation)
- `edit_deadline_at` (DATETIME NULL — défaut = `closes_at`)
- `calendar_event_id` (BIGINT UNSIGNED NULL — lien optionnel vers un événement `cgt-wp-calendar`)
- `retention_days` (INT UNSIGNED DEFAULT 90 — anonymisation nominative après clôture ; `0` = manuel)
- `config_json` (LONGTEXT — schéma JSON strict des champs Référent, champs Participant/Questions, créneaux de dates, mode anonyme/identifié, affichage public des résultats, options e-mail)
- `created_by` (BIGINT UNSIGNED)
- `created_at` / `updated_at` (DATETIME)

### 2. `{$wpdb->prefix}cgt_sondages_submissions`
1 ligne = 1 référent (inscription) ou 1 répondant (sondage / dates) :
- `id` (BIGINT UNSIGNED AUTO_INCREMENT PK)
- `campaign_id` (BIGINT UNSIGNED INDEX)
- `status` (ENUM `'confirme'`, `'liste_attente'`, `'annule'`)
- `referent_first_name` (VARCHAR(120) DEFAULT `''`)
- `referent_last_name` (VARCHAR(120) DEFAULT `''`)
- `referent_email` (VARCHAR(190) DEFAULT `''`)
- `referent_phone` (VARCHAR(40) DEFAULT `''`)
- `referent_syndicat` (VARCHAR(160) DEFAULT `''`)
- `referent_notes` (TEXT NULL — allergies, remarque groupe, commentaire libre)
- `referent_extra_json` (LONGTEXT NULL — champs Référent personnalisés)
- `participant_count` (INT UNSIGNED DEFAULT 1 — total personnes inscrites dans cette soumission)
- `edit_token_hash` (CHAR(64) NULL INDEX — hash SHA-256 du jeton modification/annulation)
- `ip_hash` (CHAR(64) NULL)
- `anonymized_at` (DATETIME NULL)
- `created_at` / `updated_at` (DATETIME)

### 3. `{$wpdb->prefix}cgt_sondages_participants`
Détail par personne (en inscription groupée : index 1 = référent, index 2..N = proches ; en sondage/dates : 1 ligne par soumission) :
- `id` (BIGINT UNSIGNED AUTO_INCREMENT PK)
- `submission_id` (BIGINT UNSIGNED INDEX)
- `campaign_id` (BIGINT UNSIGNED INDEX)
- `participant_index` (INT UNSIGNED DEFAULT 1)
- `participant_label` (VARCHAR(180))
- `answers_json` (LONGTEXT — réponses structurées par `field_id` ou `{ "slot_id": "yes"|"maybe"|"no" }`)
- `created_at` (DATETIME)

---

## 3. LES 3 MODES MÉTIER & ERGONOMIE FRONT-OFFICE (ZÉRO LOURDEUR SUR MOBILE)

### A. URLs propres, Shortcodes & Habillage `cgt-wp-theme`
- **URL dédiée automatique :** `/repondre/{slug}/` (`add_rewrite_rule()`), intégrée proprement dans le gabarit `cgt-wp-theme` (conteneur centré `max-width: 860px`).
- **Shortcodes :**
  - `[cgt_sondage slug="repas-ete-2026"]` : affiche la campagne dans n'importe quelle page/article.
  - `[cgt_sondages_liste]` : liste les campagnes ouvertes `public` (cartes propres avec date, lieu, places restantes et CTA).
- **Soumission asynchrone (Fetch API) :** zéro rechargement, validation instantanée, états accessibles (`aria-live="polite"`).

### B. Mode 1 : Inscription rapide (« 1 Référent + N Participants »)
Pensé pour inscrire un camarade et ses proches (ex. repas avec entrées/plats/desserts, bus manif) en moins de 30 secondes :
1. **En-tête :** Titre, description, badges *Date / Lieu*, jauge temps réel (*« 14 places restantes sur 60 »*, *« Liste d'attente ouverte »* ou *« Complet »*).
2. **Étage 1 — Vos coordonnées (saisies UNE seule fois) :**
   - Champs configurables (Prénom, Nom, E-mail, Téléphone, Syndicat/Entreprise + champs personnalisés).
   - Si `allow_guests = 1` : **sélecteur visuel** `[ - ]  1 personne (vous)  [ + ]` + bouton **« + Ajouter un proche »**, borné automatiquement par `min(max_guests_per_entry, places_restantes)`.
3. **Étage 2 — Les choix par personne (blocs dynamiques instantanés) :**
   - **Carte Personne #1 (Vous) :** pré-remplie automatiquement avec le nom du référent.
   - **Cartes Proche #2, #3… :** champ *Prénom / Nom* (facultatif par défaut), bouton malin **« Copier mes choix »** (recopie en 1 clic les sélections de la Personne #1), bouton discret **« Retirer »** (`×`).
   - **Boutons-pilules tactiles (`min-height: 44px`)** par défaut pour tous les choix d'options (Entrée, Plat, Dessert, Tarif Adulte/Enfant, Arrêt de bus), sélection rouge CGT `#d20012` avec coche.
4. **Pied de formulaire :** champ unique *« Allergies / remarque pour le groupe »* + bouton dynamique **« Valider l'inscription (3 personnes) »**.
5. **Confirmation & Lien autonome de modification/annulation :**
   - Écran récapitulatif complet + **un seul e-mail HTML** (`wp_mail()`) aux couleurs UL CGT avec le détail de chaque convive et le bouton **« Modifier ou annuler mon inscription »** (`/repondre/{slug}/?modifier={token}`).
   - Avant `edit_deadline_at`, le camarade peut modifier ses choix, ajouter/retirer un proche (avec vérification atomique de capacité sur le delta) ou annuler son inscription (libération immédiate des places + e-mail de confirmation).

### C. Mode 2 : Sondage / Consultation syndicale
- **Types de questions :** Choix unique (pilules/radio), Choix multiple (cases-pilules), Échelle (`Oui / Non / Sans avis` ou `1 à 5`), Texte libre (court ou paragraphe).
- **Identité :** *Anonyme* (protection anti-doublon douce cookie/IP configurable) ou *Identifié* (Nom et/ou Syndicat, e-mail optionnel pour modification).
- **Sondage 1-clic depuis un e-mail :** support de `?preselect={index}` (ou `?q0=...`) pré-sélectionnant automatiquement la réponse sur la première question à l'ouverture de la page.
- **Résultats publics optionnels :** affichage immédiat des barres de pourcentages après soumission si activé sur la campagne.

### D. Mode 3 : Sondage de dates / Réunion (façon Framadate)
- **Créneaux :** ajout rapide de créneaux (Date + Heure / libellé) avec duplication rapide de créneaux sur une même journée.
- **Réponse rapide :** Nom/Prénom + Syndicat (opt.) + E-mail (opt., envoie le lien de modification) + 3 boutons accessibles par créneau (`✓ Oui` vert, `~ Si besoin` ambre, `✕ Non` gris/rouge) + raccourcis *« Tout Oui / Tout Non »*.
- **Tableau synthétique :** option *« Afficher les disponibilités des autres camarades »* ; matrice claire sur Desktop (mise en évidence automatique en vert du ou des **meilleurs créneaux**) et vue cartes dépliables par créneau sur Mobile.

---

## 4. SYSTÈME DE RAPPORTS CLAIRS & EXPORTS (`class-cgt-sondages-reports.php`)

Chaque consultation (Sondage, Dates) ou Inscription dispose d'un module dédié **« Rapport & Exports »** conçu pour une exploitation immédiate (bilan CE, retour aux syndicats, commande traiteur, pointage jour J).

### A. Consultation du Rapport à l'écran (Onglet « Rapport & Synthèse »)
- **Bandeau KPI adapté au mode :**
  - *Inscription :* Total participants confirmés (ex. `47 / 60 — 78 %`), Référents vs Proches, Liste d'attente, Annulations, Taux de remplissage.
  - *Sondage :* Total réponses valides, Répartition par syndicat (si identifié), Taux de complétion des questions, Période de collecte (première/dernière réponse).
  - *Dates (Framadate) :* Total participants, **Top 3 des meilleurs créneaux** (triés par total `Oui`, puis départagés par `Si besoin`).
- **Filtres dynamiques en direct :** filtrer par statut (*Confirmés*, *Liste d'attente*, *Annulés*), par syndicat/entreprise (si collecté) ou par plage de dates.
- **Visualisations claires (Chart.js local + tableaux chiffrés avec effectifs ET pourcentages) :**
  - *Mode Inscription :* **Tableau & Graphiques « Synthèse Logistique / Traiteur »** cumulant chaque option sur l'ensemble des convives confirmés (ex. *Entrées : 31 Salades (66 %) • 16 Terrines (34 %)*) + **Encart consolidé « Allergies & Remarques »** listant chaque note avec le nom du référent et son téléphone.
  - *Mode Sondage :* Graphique en barres horizontales + tableau chiffré pour chaque question fermée, courbe d'évolution des réponses dans le temps, et bloc propre des réponses textuelles libres (avec recherche/filtrage).
  - *Mode Dates :* Matrice complète des disponibilités + graphique comparatif des créneaux + encart « Créneau recommandé ».

### B. Les 4 formats de sortie / export en 1 clic
1. **Rapport complet imprimable / PDF (A4 — `templates/report-print.php`) :**
   - Page d'impression ultra-propre (`@media print`, sauts de page maîtrisés `break-inside: avoid`, en-tête officiel UL CGT avec logo, titre, date d'édition, période de la consultation et statut).
   - **Sélecteur de confidentialité avant ouverture/impression :**
     - *Version « Synthèse globale (sans noms) »* : KPIs, graphiques/barres chiffrées, synthèse traiteur/menus ou résultats du sondage — prête à partager au traiteur, en AG ou aux syndicats sans exposer de données nominatives.
     - *Version « Rapport complet (avec détail nominatif) »* : ajoute le tableau détaillé des inscrits/répondants, syndicats et remarques/allergies pour archivage interne ou CE.
2. **Feuille d'émargement & Pointage jour J (A4 — `templates/print-emargement.php`) :**
   - En-tête rappelant la synthèse logistique/traiteur (totaux par plat ou par point de bus).
   - Liste claire des convives (option de tri : *Alphabétique par nom* ou *Regroupé par camarade référent*) avec leurs choix individuels en colonnes et une case `[ ] Présent` pour pointer à l'entrée.
3. **Exports CSV (UTF-8 avec BOM, séparateur `;` compatible LibreOffice Calc & Excel) :**
   - **CSV Détaillé :** 1 ligne par participant (Mode Inscription : Référent, Proche Oui/Non, Syndicat, Tél, E-mail, Statut, Allergies, chaque choix en colonne) ou 1 ligne par répondant (Sondage / Dates).
   - **CSV Synthèse :** tableau agrégé des totaux et pourcentages par option / question / créneau (prêt à coller dans un tableur de bilan).
4. **Copie « Résumé Express » (Texte / Markdown en 1 clic) :**
   - Copie dans le presse-papiers un résumé proprement formaté (titre, effectifs, totaux clés ou meilleur créneau) prêt à coller dans un compte-rendu de CE, un e-mail Roundcube ou un message WhatsApp/Nextcloud.

---

## 5. BACK-OFFICE WORDPRESS, PARTAGE ROUNDCUBE & INTERCONNEXIONS

### A. Menu « Sondages & Inscriptions » (`dashicons-forms`)
1. **Liste des campagnes & 5 Modèles 1-clic (`class-cgt-sondages-presets.php`) :**
   - 🍽️ *Repas convivial / Fête UL* (Proches activés, Entrée/Plat/Dessert/Tarif, Allergies)
   - 🚌 *Départ en bus / Manif* (Proches activés, Point de ramassage Foix/Tarascon/Pamiers)
   - 📋 *Stage syndical / AG* (Inscription individuelle)
   - 📊 *Sondage rapide syndicats* (Identifié par syndicat, compatible 1-clic mail)
   - 📅 *Sondage de dates (Framadate)*
2. **Constructeur visuel de campagne :**
   - Onglets propres (*Paramètres*, *Champs / Questions / Créneaux*, *E-mails & Messages*).
   - Glisser-déposer fluide (SortableJS local) + boutons accessibles Monter/Descendre, Dupliquer, Supprimer.
   - Séparation explicite *« Coordonnées du camarade (1×) »* vs *« Choix par participant (×N proches) »*.
3. **Gestion manuelle des participants :**
   - Recherche/filtre, **ajout manuel d'un camarade depuis l'admin** (ex. inscription prise par téléphone), édition rapide, promotion *Liste d'attente → Confirmé*, annulation, renvoi du lien personnel de modification.
4. **Onglet « Partager & Diffuser » (100 % autonome pour Roundcube) :**
   - Lien direct + message prêt à coller WhatsApp/SMS.
   - **Générateur de bloc HTML Roundcube :** strictement en tableaux `<table>` avec CSS inline (`#d20012`, `max-width: 552px`, compatible collage dans `<>` Code source de Roundcube, Outlook, Thunderbird, Gmail — aucun `<form>` ni `<input>`), avec aperçu visuel en direct.
   - **Mode « Sondage 1-clic » :** si sondage à 1 question fermée, génère un second bloc HTML avec boutons-liens pré-remplis (`?preselect={index}`).

### B. Interconnexions propres (sans dépendance bloquante)
- **Pont `cgt-wp-calendar` (`includes/class-cgt-sondages-calendar-bridge.php`) :**
  - Détecte défensivement `cgt-wp-calendar` pour peupler le sélecteur d'événement dans l'admin.
  - Expose la fonction globale `cgt_sondages_get_event_registration( int $event_id ): ?array` et s'accroche automatiquement sur le filtre `cgt_calendar_event_registration` afin que les cartes du calendrier puissent afficher automatiquement le bouton **« S'inscrire »** et les places restantes.
- **Fonctions publiques & Hooks pour `cgt-wp-mailer` et futures extensions :**
  - `cgt_sondages_get_open_campaigns( array $args = [] ): array`
  - `cgt_sondages_get_campaign_report( int $campaign_id ): array`
  - Hooks `do_action` / `apply_filters` nommés de façon cohérente (`cgt_sondages_*`) et documentés exhaustivement dans `docs/HOOKS_AND_FILTERS.md`.
- **API REST (`/wp-json/ul-cgt/v1/sondages/...`) :**
  - `GET /wp-json/ul-cgt/v1/sondages/public` (campagnes ouvertes publiques — prêt pour `cgt-mobile-app` & futur `cgt-wp-mailer`)
  - `GET /wp-json/ul-cgt/v1/sondages/event/{event_id}` (infos inscription d'un événement agenda)
  - `POST /wp-json/ul-cgt/v1/sondages/{slug}/submit`
  - `POST /wp-json/ul-cgt/v1/sondages/{slug}/update` (authentifié par `token`)
  - `POST /wp-json/ul-cgt/v1/sondages/{slug}/cancel` (authentifié par `token`)

---

## 6. MISE À JOUR GITHUB & BOUTON DE VÉRIFICATION MANUELLE

### A. Dépôt & Classe Updater (`includes/class-cgt-sondages-github-updater.php`)
- **Dépôt GitHub cible :** `https://github.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages.git` (`Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages`, branche `main`).
- **Lecture de version :** `https://raw.githubusercontent.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages/main/cgt-wp-sondages.php` (via `wp_remote_get()`, timeout 10 s, cache Transient `cgt_sondages_github_update_check` de 6 h). Compare `Version:` distant avec `CGT_SONDAGES_VERSION` via `version_compare()`.
- **Téléchargement :** `https://github.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages/archive/refs/heads/main.zip`.
- **Renommage critique GitHub (`upgrader_source_selection`) :** renomme automatiquement le dossier extrait `cgt-wp-sondages-main/` vers `dirname( plugin_basename( CGT_SONDAGES_FILE ) )` pour éviter toute duplication d'extension.
- **Compatibilité public & privé :** fonctionne sans configuration si dépôt public ; champ optionnel *GitHub Personal Access Token* dans les réglages si jamais passé en privé (`Authorization: Bearer <TOKEN>`).
- **Hooks WordPress :** `pre_set_site_transient_update_plugins`, `plugins_api` (modale *Afficher les détails* avec changelog/README), `upgrader_source_selection`.

### B. Bouton de vérification manuelle des mises à jour (2 emplacements pratiques)
1. **Dans *Sondages & Inscriptions > Réglages > Mises à jour GitHub* :**
   - Affiche : version locale installée, dernière version détectée sur GitHub, date/heure de la dernière vérification, badge d'état (*« À jour »* vert ou *« Mise à jour vX.Y.Z disponible »* rouge/ambre).
   - **Bouton « Vérifier les mises à jour maintenant »** (protégé par `wp_nonce_field` + `current_user_can('update_plugins')`) : supprime le transient du plugin (`cgt_sondages_github_update_check`), supprime le cache WordPress `update_plugins`, relance immédiatement `wp_update_plugins()`, puis affiche une notice claire avec le résultat et un bouton direct **« Mettre à jour maintenant »** si une nouvelle version est disponible.
2. **Directement dans *Extensions > Extensions installées* (`plugin_action_links_*`) :**
   - Ajoute un lien d'action **« Vérifier les mises à jour »** sur la ligne de l'extension `cgt-wp-sondages` déclenchant exactement le même rafraîchissement immédiat avec message de confirmation.

---

## 7. DOCUMENTATION TECHNIQUE SOLIDE POUR LES FUTURS AGENTS IA (`docs/`)

Cette documentation est un **livrable de première classe**, pensé pour être lu directement par de futurs agents IA (dans ce dépôt ou copié dans le dossier `ressources/docs/` des autres dépôts de l'UL comme `cgt-wp-calendar`, `cgt-wp-mailer` ou `cgt-mobile-app`). Chaque fichier doit être précis, exact par rapport au code réellement généré, et contenir des schémas et exemples de code prêts à l'emploi :

1. **`README.md` (Racine) :** Présentation fonctionnelle, installation, procédure de mise à jour GitHub (incrémenter `Version:` + `CGT_SONDAGES_VERSION` et pousser sur `main`), shortcodes, guide rapide Roundcube et aperçu des rapports.
2. **`docs/ARCHITECTURE.md` :**
   - Carte complète des fichiers, classes PHP, responsabilités et dépendances embarquées (`assets/vendor/` avec versions et licences).
   - Schéma SQL complet des 3 tables (colonnes, types, index, relations).
   - **Schémas JSON exacts** (avec exemples réels) de `config_json`, `referent_extra_json` et `answers_json` pour chacun des 3 modes (`inscription`, `sondage`, `dates`).
   - Diagramme / séquence technique des transactions atomiques de capacité et du cycle de vie des jetons SHA-256.
3. **`docs/HOOKS_AND_FILTERS.md` :**
   - Catalogue exhaustif de toutes les actions (`do_action`), filtres (`apply_filters`) et fonctions helpers publiques (`cgt_sondages_*`) avec : nom exact, fichier/ligne source, signature typée PHP, format du payload/retour, et exemple concret d'utilisation.
4. **`docs/API_REST_CONTRACT.md` :**
   - Spécification complète de toutes les routes sous `/wp-json/ul-cgt/v1/sondages/*` : méthodes HTTP, paramètres URL/body, exemples JSON complets de requêtes et réponses (200/201/400/403/404/409/429), règles anti-spam et compatibilité `cgt-mobile-app` (prêt pour désérialisation Kotlin `@Serializable`).
5. **`docs/INTEGRATIONS_GUIDE.md` :**
   - Guide concret d'interconnexion entre `cgt-wp-sondages` et l'écosystème UL CGT :
     - **Avec `cgt-wp-calendar` :** code exact prêt à coller pour afficher le bouton « S'inscrire » et les places restantes sur les cartes agenda et exposer `registration_url` dans l'API calendrier.
     - **Avec le futur `cgt-wp-mailer` :** comment lire les campagnes actives en lecture seule et réutiliser le générateur de cartes HTML `class-cgt-sondages-roundcube-html.php`.
     - **Avec `cgt-wp-theme` :** variables CSS héritées et classes `.cgt-*`.
     - **Avec `cgt-mobile-app` & alertes futures (ex. Nextcloud Talk) :** consommation REST et branchement sur `cgt_sondages_after_submission`.
6. **`docs/EVOLUTION_GUIDE.md` :**
   - Mode d'emploi pas-à-pas pour un futur agent devant faire évoluer l'extension sans régression : ajouter un nouveau type de champ/question, ajouter un nouveau preset 1-clic, ajouter un nouvel export/rapport, écrire une migration de base de données versionnée (`cgt_sondages_db_version`) sans perte de données, et checklist avant chaque release GitHub.

---

## 8. ARBORESCENCE DES FICHIERS À GÉNÉRER

```text
/
├── AGENTS.md                                         # Ce cahier des charges
├── README.md                                         # Guide utilisateur, installation & procédure GitHub
├── .gitignore
├── cgt-wp-sondages.php                               # Bootstrap, constantes, activation/tables SQL, rewrite rules
├── uninstall.php                                     # Nettoyage contrôlé (préserve les données par défaut)
├── includes/
│   ├── class-cgt-sondages-plugin.php                 # Orchestrateur singleton, enqueue ciblé, WP-Cron RGPD
│   ├── class-cgt-sondages-db.php                     # Tables dbDelta(), migrations versionnées, requêtes & transactions atomiques
│   ├── class-cgt-sondages-presets.php                # 5 modèles 1-clic (Repas proches, Bus, Stage, Sondage, Framadate)
│   ├── class-cgt-sondages-router.php                 # Rewrite /repondre/{slug}/ + mode ?modifier= + noindex
│   ├── class-cgt-sondages-shortcodes.php             # [cgt_sondage] et [cgt_sondages_liste]
│   ├── class-cgt-sondages-rest-api.php               # API REST /wp-json/ul-cgt/v1/sondages/* + anti-spam + transactions
│   ├── class-cgt-sondages-mailer.php                 # E-mails confirmation / modification / annulation (wp_mail HTML)
│   ├── class-cgt-sondages-roundcube-html.php         # Générateur autonome blocs HTML <table> (CTA + Sondage 1-clic)
│   ├── class-cgt-sondages-reports.php                # Moteur de rapports, agrégations traiteur/sondage/Framadate, CSV & Résumé texte
│   ├── class-cgt-sondages-calendar-bridge.php        # Pont lecture seule optionnel vers cgt-wp-calendar + helpers publics
│   ├── class-cgt-sondages-admin.php                  # Back-office complet (liste, constructeur, rapports, partage, réglages)
│   └── class-cgt-sondages-github-updater.php         # Auto-mise à jour GitHub + bouton vérification manuelle (Réglages & Extensions)
├── templates/
│   ├── front-wrapper.php                             # Page dédiée /repondre/{slug}/ intégrée dans cgt-wp-theme
│   ├── form-inscription.php                          # Formulaire 2 étages : Référent + N Proches (pilules + Copier mes choix)
│   ├── form-sondage.php                              # Vue Sondage (?preselect= + résultats optionnels)
│   ├── form-dates.php                                # Vue Framadate + matrice Desktop / cartes Mobile
│   ├── email-confirmation.php                        # Gabarit HTML e-mail récapitulatif + bouton Modifier/Annuler
│   ├── report-print.php                              # Rapport complet A4 (@media print) : mode Synthèse ou Complet nominatif
│   └── print-emargement.php                          # Feuille d'émargement & pointage jour J A4 (@media print)
├── assets/
│   ├── vendor/                                       # Dépendances open-source embarquées localement (zéro CDN runtime)
│   │   ├── chart.umd.min.js                          # Graphiques rapports (si embarqué, avec fallback CSS/SVG)
│   │   └── sortable.min.js                           # Drag-and-drop constructeur admin (avec fallback boutons Monter/Descendre)
│   ├── css/
│   │   ├── cgt-sondages-front.css                    # Styles front (héritage variables cgt-wp-theme, pilules 44px, Framadate)
│   │   ├── cgt-sondages-admin.css                    # Styles constructeur, tableaux de bord rapports, aperçu Roundcube
│   │   └── cgt-sondages-print.css                    # Styles A4 dédiés pour rapports complets et feuilles d'émargement
│   └── js/
│       ├── cgt-sondages-front.js                     # Proches [ - ] N [ + ], Copier mes choix, Fetch API, Framadate
│       ├── cgt-sondages-admin.js                     # Constructeur (SortableJS), presets, copie HTML Roundcube
│       └── cgt-sondages-reports.js                   # Graphiques Chart.js, filtres rapport, copie Résumé Express
└── docs/
    ├── ARCHITECTURE.md                               # Schémas SQL & JSON, classes, transactions & dépendances locales
    ├── HOOKS_AND_FILTERS.md                          # Catalogue exhaustif des hooks PHP & helpers publics
    ├── API_REST_CONTRACT.md                          # Contrat JSON complet /wp-json/ul-cgt/v1/sondages/*
    ├── INTEGRATIONS_GUIDE.md                         # Branchements cgt-wp-calendar, futur cgt-wp-mailer, cgt-mobile-app, cgt-wp-theme
    └── EVOLUTION_GUIDE.md                            # Guide pour futurs agents : nouveaux champs/rapports, migrations SQL, releases