# CGT Foix Haute-Ariège — Sondages & Inscriptions (`cgt-wp-sondages`)

Plateforme WordPress autonome d'inscriptions (« 1 Référent + N Proches »), sondages / consultations syndicales (compatibles vote 1-clic par e-mail), sondages de dates façon Framadate, rapports analytiques imprimables A4, exports CSV et diffusion e-mail Roundcube pour l'Union Locale CGT Foix Haute-Ariège (`https://cgt-fha.fr/`).

- **Dépôt GitHub officiel :** `https://github.com/Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages`
- **Version courante :** `1.0.1`
- **Prérequis :** WordPress 6.4+ (testé jusqu'à 6.9), PHP 8.3+, MySQL/MariaDB InnoDB.
- **Licence :** GPL-2.0-or-later

---

## 1. Fonctionnalités principales

1. **Mode Inscription rapide (« 1 Référent + N Proches »)** :
   - Coordonnées du camarade référent saisies une seule fois.
   - Sélecteur visuel `[ − ] N personnes [ + ]` + bouton `+ Ajouter un proche` avec cartes individuelles.
   - Boutons-pilules tactiles (`min-height: 44px`), bouton malin **« Copier mes choix »** depuis la Personne #1, et validation asynchrone via Fetch API.
   - Transactions SQL atomiques (`START TRANSACTION` + `SELECT ... FOR UPDATE`) empêchant tout dépassement de jauge simultané.
   - Jeton personnel de modification/annulation stocké uniquement sous forme de hash **SHA-256** (`/repondre/{slug}/?modifier={token}`).
2. **Mode Sondage / Consultation syndicale** :
   - Anonyme ou identifié, questions choix unique, choix multiple, échelles (`Oui / Non / Sans avis`, `1 à 5`), texte libre.
   - Support du pré-remplissage 1-clic depuis un e-mail (`?preselect={index}` ou `?q0=...`) et affichage optionnel des résultats en direct.
3. **Mode Sondage de dates (façon Framadate)** :
   - Boutons `✓ Oui`, `~ Si besoin`, `✕ Non` + raccourcis `Tout Oui / Tout Non`.
   - Matrice complète sur Desktop avec mise en évidence automatique en vert du ou des meilleurs créneaux, et vue cartes dépliables sur Mobile.
4. **Rapports & Exports complets (4 sorties en 1 clic)** :
   - Tableaux de bord avec graphiques locaux **Chart.js** (embarqué dans `assets/vendor/`, zéro CDN externe).
   - Rapport A4 imprimable / PDF en version **Synthèse globale anonymisée** (pour traiteur/AG) ou **Complet nominatif**.
   - **Feuille d'émargement & pointage jour J** A4 (tri groupé par référent ou alphabétique).
   - **Exports CSV** (UTF-8 avec BOM, séparateur `;`, protection anti-injection Excel) : Détaillé et Synthèse.
   - Copie en 1 clic du **Résumé Express**.
5. **Diffusion autonome Roundcube (`Partager & Diffuser`)** :
   - Générateur de bloc HTML `<table>` CSS inline (`max-width: 552px`) prêt à coller dans `<> Code source` de Roundcube, plus bloc « Sondage 1-clic » et texte WhatsApp/SMS.
6. **5 Modèles 1-clic** : Repas convivial / Fête UL, Départ en bus / Manif, Stage syndical / AG, Sondage rapide syndicats, Sondage de dates Framadate.
7. **RGPD** : Tâche WP-Cron quotidienne d'anonymisation nominative après clôture (`retention_days`, 90 jours par défaut) conservant les statistiques agrégées ; `noindex, nofollow` sur les campagnes en lien privé.

---

## 2. Installation

1. Télécharger ou cloner ce dépôt dans `/wp-content/plugins/cgt-wp-sondages/`.
2. Activer **CGT Foix Haute-Ariège — Sondages & Inscriptions** dans *Extensions > Extensions installées*.
3. À l'activation, les 3 tables SQL (`cgt_sondages_campaigns`, `cgt_sondages_submissions`, `cgt_sondages_participants`), les règles `/repondre/{slug}/` et le cron RGPD quotidien sont créés automatiquement.

---

## 3. Shortcodes disponibles

- `[cgt_sondage slug="repas-ete-2026"]` — Intègre une campagne précise dans une page ou un article (`show_title="0"` optionnel).
- `[cgt_sondages_liste]` — Affiche en grille les campagnes publiques ouvertes (`mode="inscription|sondage|dates"` et `limit="20"` optionnels).

---

## 4. Guide rapide : diffuser dans Roundcube

1. Ouvrir la campagne dans **Sondages & Inscriptions** puis cliquer sur l'onglet **Partager & Diffuser (Roundcube)**.
2. Cliquer sur **Copier le bloc HTML Roundcube** (ou **Copier le bloc Sondage 1-clic** pour un sondage dont la 1ère question est fermée).
3. Dans Roundcube (rédaction en mode HTML), cliquer sur l'icône **`<>` (Code source)**, coller le bloc et valider.

---

## 5. Procédure de mise à jour GitHub (Workflow officiel)

L'extension embarque `CGT_Sondages_GitHub_Updater` pointant sur la branche `main` du dépôt officiel :

1. Mettre à jour le numéro de version à **2 endroits** dans `cgt-wp-sondages.php` :
   - En-tête plugin : `* Version: 1.0.1`
   - Constante PHP : `define( 'CGT_SONDAGES_VERSION', '1.0.1' );`
2. Mettre à jour le présent `README.md` si nécessaire, puis pousser (`git push`) sur la branche `main` de `Union-Locale-CGT-Foix-Haute-Ariege/cgt-wp-sondages`.
3. Dans WordPress (*Sondages & Inscriptions > Réglages > Mises à jour GitHub* ou *Extensions > Vérifier les mises à jour*), cliquer sur **Vérifier les mises à jour** puis lancer la mise à jour en 1 clic. Aucune étape `npm` ou `composer` n'est requise côté serveur, et aucune donnée SQL n'est perdue lors des mises à jour.

---

## 6. Historique des versions & Documentation technique

### Nouveautés v1.0.1
- Remplacement du champ texte libre de date d'événement par un véritable sélecteur calendrier (`input[type="date"]`) + horaire (`input[type="time"]`) avec formatage français automatique (et pré-remplissage depuis `cgt-wp-calendar`), appliqué aux 5 modèles et aux créneaux Framadate (heure de début + heure de fin).
- Simplification des blocs HTML Roundcube (cartes principales et sondages 1-clic) : suppression de l'en-tête UL, du logo et du pied de page pour intégration directe dans les modèles d'e-mails existants.

### Documentation technique (pour agents IA & mainteneurs)

- [Architecture, SQL, JSON & Transactions](docs/ARCHITECTURE.md)
- [Catalogue des Hooks, Filtres & Helpers PHP](docs/HOOKS_AND_FILTERS.md)
- [Contrat API REST `/ul-cgt/v1/sondages/*`](docs/API_REST_CONTRACT.md)
- [Guide d'interconnexion (`cgt-wp-calendar`, `cgt-wp-mailer`, `cgt-wp-theme`, `cgt-mobile-app`)](docs/INTEGRATIONS_GUIDE.md)
- [Guide d'évolution & Checklist Release](docs/EVOLUTION_GUIDE.md)
