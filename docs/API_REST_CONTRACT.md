# Contrat API REST — `cgt-wp-sondages` (`/wp-json/ul-cgt/v1/sondages/*`)

Namespace : `ul-cgt/v1` — Format : JSON UTF-8.
Compatible avec `cgt-mobile-app` (Android / Kotlin Multiplatform `@Serializable`) et le futur `cgt-wp-mailer`.

---

## 1. `GET /wp-json/ul-cgt/v1/sondages/public`

Liste les campagnes ouvertes (`status = 'ouvert'`, `visibility = 'public'`) actives à l'instant T.

- **Paramètres Query optionnels :** `mode` (`inscription` | `sondage` | `dates`), `limit` (défaut `20`, max `100`).
- **Réponse `200 OK` :**
```json
{
  "items": [
    {
      "id": 4,
      "slug": "repas-fraternel-ul-2026",
      "title": "Repas fraternel de l'Union Locale CGT",
      "description_excerpt": "Inscrivez-vous ainsi que vos proches en quelques secondes…",
      "location": "Bourse du Travail — Foix",
      "event_date_label": "Samedi 14 juin à 12h30",
      "mode": "inscription",
      "url": "https://cgt-fha.fr/repondre/repas-fraternel-ul-2026/",
      "closes_at": "2026-06-12 20:00:00",
      "max_capacity": 80,
      "confirmed_participants": 32,
      "confirmed_submissions": 19,
      "remaining_seats": 48,
      "allow_guests": true,
      "allow_waitlist": true,
      "calendar_event_id": 124
    }
  ],
  "total": 1,
  "generated_at": "2026-12-05T16:10:00Z"
}
```

---

## 2. `GET /wp-json/ul-cgt/v1/sondages/event/{event_id}`

Retourne le statut d'inscription d'un événement `cgt-wp-calendar` lié à une campagne.

- **Réponse `200 OK` :**
```json
{
  "enabled": true,
  "source": "cgt-wp-sondages",
  "mode": "external",
  "external_url": "https://cgt-fha.fr/repondre/bus-manif-foix/",
  "registration_url": "https://cgt-fha.fr/repondre/bus-manif-foix/",
  "label": "S'inscrire",
  "campaign_id": 7,
  "campaign_slug": "bus-manif-foix",
  "campaign_title": "Réservation bus — Mobilisation unitaire",
  "campaign_mode": "inscription",
  "max_seats": 55,
  "registered_count": 41,
  "remaining_seats": 14,
  "allow_waitlist": true,
  "is_open": true,
  "deadline_local": "2026-12-10 18:00:00",
  "deadline_utc": ""
}
```
- **Réponse `404 Not Found` :** `{ "code": "cgt_sondages_no_linked_campaign", "message": "Aucune campagne d'inscription liée à cet événement." }`

---

## 3. `POST /wp-json/ul-cgt/v1/sondages/{slug}/submit`

Soumet une inscription (`participants`), une réponse de sondage (`answers`) ou des disponibilités Framadate (`slots`).

### Règles anti-spam
- `cgt_hp_website` doit être vide (`""`).
- Pour `source: "web"` (défaut) : `form_ts` + `form_sig` (HMAC SHA-256) obligatoires avec délai `>= 2 s`.
- Pour `source: "mobile"` (ou via le filtre `cgt_sondages_rest_verify_antispam`) : le chronomètre Web est ignoré, mais le **rate limit IP** (15/heure par défaut) reste actif (`429 Too Many Requests`).

### Exemple Payload — Mode `inscription`
```json
{
  "source": "web",
  "cgt_hp_website": "",
  "form_ts": 1796487000,
  "form_sig": "9f21...",
  "referent": {
    "first_name": "Claire",
    "last_name": "Martin",
    "email": "claire.martin@exemple.fr",
    "phone": "0601020304",
    "syndicat": "UL CGT Foix",
    "extra": {}
  },
  "notes": "1 végétarienne sans arachide",
  "participants": [
    { "label": "Claire Martin", "answers": { "entree": "Salade ariégeoise", "plat": "Assiette végétarienne gratinée" } },
    { "label": "Lucas Martin",  "answers": { "entree": "Salade ariégeoise", "plat": "Axoa de veau & pommes de terre" } }
  ]
}
```

### Exemple Payload — Mode `sondage` / Mode `dates`
```json
{
  "source": "mobile",
  "referent": { "first_name": "Jean", "last_name": "Dupont", "syndicat": "CGT Santé" },
  "answers": { "q_initiative": "Grève et rassemblement départemental à Foix" }
}
```
Ou pour `dates` :
```json
{
  "source": "mobile",
  "referent": { "first_name": "Jean", "last_name": "Dupont", "syndicat": "CGT Santé" },
  "slots": { "slot_1": "yes", "slot_2": "maybe", "slot_3": "no" }
}
```

### Réponses possibles
- **`201 Created`** :
```json
{
  "success": true,
  "submission_id": 42,
  "status": "confirme",
  "message": "Votre inscription est bien confirmée !",
  "edit_url": "https://cgt-fha.fr/repondre/repas-fraternel-ul-2026/?modifier=ab12...64hex",
  "counts": {
    "confirmed_participants": 34,
    "remaining_seats": 46,
    "is_full": false,
    "is_open": true
  },
  "summary": {
    "referent": "Claire Martin",
    "participant_count": 2,
    "participants": [],
    "notes": "1 végétarienne sans arachide",
    "mode": "inscription"
  },
  "public_results": null
}
```
- **`400 Bad Request`** : champ obligatoire manquant, e-mail invalide, ou anti-spam `cgt_sondages_too_fast`.
- **`404 Not Found`** : slug inconnu ou brouillon.
- **`409 Conflict`** : capacité insuffisante (`cgt_sondages_capacity_exceeded`, inclut `remaining_seats`), campagne close (`cgt_sondages_closed`), ou doublon IP (`cgt_sondages_duplicate_vote`).
- **`429 Too Many Requests`** : `cgt_sondages_rate_limited`.

---

## 4. `POST /wp-json/ul-cgt/v1/sondages/{slug}/update`

Modifie une soumission existante authentifiée par son jeton `token` (64 hexadécimaux, comparé via SHA-256).

- **Body :** identique à `/submit` + `"token": "<64-hex>"`.
- **Codes :** `200 OK`, `400 Bad Request`, `403 Forbidden` (`cgt_sondages_invalid_token` ou `cgt_sondages_edit_expired`), `409 Conflict` (delta de places > `remaining_seats`).

---

## 5. `POST /wp-json/ul-cgt/v1/sondages/{slug}/cancel`

Annule une soumission et libère immédiatement ses places confirmées.

- **Body :** `{ "token": "<64-hex>" }`
- **Réponse `200 OK` :**
```json
{
  "success": true,
  "submission_id": 42,
  "status": "annule",
  "message": "Votre inscription a bien été annulée et les places ont été libérées.",
  "counts": { "confirmed_participants": 32, "remaining_seats": 48, "is_open": true }
}
```
- **Codes d'erreur :** `403 Forbidden`, `404 Not Found`.

---

## 6. Modèles Kotlin `@Serializable` pour `cgt-mobile-app`

```kotlin
import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

@Serializable
data class CgtPublicCampaignsResponse(
    val items: List<CgtPublicCampaignDto>,
    val total: Int,
    @SerialName("generated_at") val generatedAt: String
)

@Serializable
data class CgtPublicCampaignDto(
    val id: Long,
    val slug: String,
    val title: String,
    @SerialName("description_excerpt") val descriptionExcerpt: String,
    val location: String = "",
    @SerialName("event_date_label") val eventDateLabel: String = "",
    val mode: String,
    val url: String,
    @SerialName("closes_at") val closesAt: String? = null,
    @SerialName("max_capacity") val maxCapacity: Int? = null,
    @SerialName("confirmed_participants") val confirmedParticipants: Int,
    @SerialName("confirmed_submissions") val confirmedSubmissions: Int,
    @SerialName("remaining_seats") val remainingSeats: Int? = null,
    @SerialName("allow_guests") val allowGuests: Boolean,
    @SerialName("allow_waitlist") val allowWaitlist: Boolean,
    @SerialName("calendar_event_id") val calendarEventId: Long? = null
)

@Serializable
data class CgtSubmitResponse(
    val success: Boolean,
    @SerialName("submission_id") val submissionId: Long? = null,
    val status: String? = null,
    val message: String,
    @SerialName("edit_url") val editUrl: String? = null,
    val code: String? = null
)
```
