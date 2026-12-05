# Guide d'évolution sans régression — `cgt-wp-sondages`

Ce guide indique à tout futur développeur ou agent IA comment étendre l'extension proprement tout en garantissant l'intégrité des données existantes.

---

## 1. Ajouter un nouveau type de champ ou de question

1. **`includes/class-cgt-sondages-db.php` (`normalize_config()`) :**
   Ajouter la clé du nouveau type dans le tableau des types autorisés passé à `self::sanitize_field_list()` (`$participant_fields` ou `$questions`).
2. **`includes/class-cgt-sondages-rest-api.php` (`sanitize_answer_value()`) :**
   Définir comment la valeur soumise est assainie (tableau pour choix multiple, chaîne bornée pour texte, plage numérique, etc.).
3. **`templates/form-inscription.php` / `templates/form-sondage.php` :**
   Ajouter le rendu HTML tactile (`min-height: 44px`) correspondant dans le bloc conditionnel.
4. **`assets/js/cgt-sondages-front.js` :**
   Vérifier que `buildPayload()` et `copyChoicesFromPerson1()` lisent et recopient correctement le nouveau contrôle DOM.
5. **`assets/js/cgt-sondages-admin.js` (`createFieldCard()`) :**
   Ajouter l'option `<option>` dans `typeOptions` du constructeur visuel.
6. **`includes/class-cgt-sondages-reports.php` (`aggregate_fields()`) :**
   Vérifier si le nouveau type doit apparaître comme graphique de répartition ou liste de réponses textuelles.

---

## 2. Ajouter un nouveau modèle 1-clic (Preset)

Option propre sans toucher au cœur : utiliser le filtre `cgt_sondages_presets`.
Pour l'intégrer au noyau, ajouter une entrée dans `CGT_Sondages_Presets::get_presets()` (`includes/class-cgt-sondages-presets.php`) avec les clés `key`, `icon`, `label`, `subtitle`, `mode`, `title`, `description`, `config`. Aucune migration SQL requise.

---

## 3. Ajouter un nouveau format d'export ou de rapport

1. Implémenter la méthode statique dans `CGT_Sondages_Reports` (`includes/class-cgt-sondages-reports.php`), en s'appuyant sur `self::get_campaign_report( $campaign_id, $filters )`.
2. Si c'est un fichier téléchargeable, vérifier `current_user_can( 'edit_posts' )`, `check_admin_referer()`, appeler `nocache_headers()`, et neutraliser les cellules CSV via `self::csv_cell()`.
3. Enregistrer le handler `admin_post_cgt_sondages_*` dans `CGT_Sondages_Admin::init()` et ajouter le bouton dans `CGT_Sondages_Admin::render_tab_report()`.

---

## 4. Écrire une migration SQL versionnée sans perte de données

`CGT_Sondages_Plugin::init()` appelle `CGT_Sondages_DB::maybe_upgrade()` à chaque chargement.

1. Incrémenter la constante `CGT_SONDAGES_DB_VERSION` dans `cgt-wp-sondages.php` (ex. `'1.1.0'`).
2. Dans `CGT_Sondages_DB::install_or_upgrade()` :
   - Mettre à jour les définitions `CREATE TABLE` de `dbDelta()` si vous ajoutez des colonnes/index (respecter 2 espaces après `PRIMARY KEY`).
   - Pour des migrations de données complexes, tester l'ancienne version (`get_option( self::OPTION_DB_VERSION )`) avant `update_option( self::OPTION_DB_VERSION, CGT_SONDAGES_DB_VERSION )` et exécuter des requêtes idempotentes.
3. **Interdit :** ne jamais exécuter `DROP TABLE` ou `TRUNCATE` lors d'une mise à jour.

---

## 5. Checklist avant chaque release GitHub sur `main`

- [ ] Incrémenter **exactement** la même version dans l'en-tête `* Version:` et dans `define( 'CGT_SONDAGES_VERSION', '...' )` de `cgt-wp-sondages.php`.
- [ ] Vérifier qu'aucun appel CDN externe n'a été introduit (`chart.umd.min.js` et `sortable.min.js` doivent rester locaux dans `assets/vendor/`).
- [ ] Vérifier qu'aucun step `npm build` ou `composer install` n'est nécessaire sur le VPS de production.
- [ ] Exécuter `php -l` sur l'ensemble des fichiers `.php` du plugin (0 erreur de syntaxe).
- [ ] Mettre à jour `README.md` et les fichiers `docs/` impactés.
- [ ] Pousser sur la branche `main` de `https://github.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages.git`.
