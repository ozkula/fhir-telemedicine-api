# FHIR Telemedicine API — portfolio demo

A small, runnable **HL7 FHIR R4** REST API for telemedicine, written in plain
PHP 8 with no framework. It exposes `Patient`, `Appointment` (teleconsultation
slots) and `Observation` (vital signs) resources with FHIR-correct shapes,
search, validation and error handling.

> **Synthetic data only.** Every person in the seed data is invented. This is
> a portfolio demo, not a certified FHIR server and not for clinical use.

## Why this exists (the problem)

Telemedicine platforms don't live alone: hospitals run an EHR, insurers run
claims systems, and national exchanges (UAE NABIDH/Malaffi, Singapore NEHR)
require data in a shared format. Without a standard, every integration is a
custom format. FHIR solves this with REST + JSON resources whose shapes are
identical everywhere: `GET /Patient/pat-001` and `POST /Appointment` mean the
same thing in Semarang, Dubai and Singapore.

This demo takes the core of a telemedicine backend — patients, booked
teleconsultation appointments, remote vital-sign readings — and serves it the
FHIR way, proving the interoperability layer can be built on a conventional
PHP/MySQL-style stack without a heavyweight FHIR platform.

## Run it

Requires PHP 8.1+ only (no Composer, no database server).

```bash
php -S localhost:8080 -t public public/index.php
# then:
curl http://localhost:8080/fhir/metadata
curl "http://localhost:8080/fhir/Patient?name=wulandari"
curl "http://localhost:8080/fhir/Observation?patient=pat-001&code=85354-9"
```

Data lives in `data/store.json` (created from `src/seed.php` on first run;
delete it to reset). Set `FHIR_STORE=/path/to/file.json` to relocate it.

## Endpoints

| Method | Path | Behaviour |
|---|---|---|
| GET | `/fhir/metadata` | `CapabilityStatement` (FHIR 4.0.1) |
| GET | `/fhir/{Resource}` | Search → `Bundle` type `searchset` |
| GET | `/fhir/{Resource}/{id}` | Read one resource |
| POST | `/fhir/{Resource}` | Create → `201` + resource + `Location` |
| PUT | `/fhir/{Resource}/{id}` | Update (creates if new, per FHIR); `meta.versionId` increments |

Search parameters: `Patient?name=&gender=`,
`Appointment?patient=&status=`, `Observation?patient=&code=&status=`
(`patient` accepts `pat-001` or `Patient/pat-001`; `code` is a LOINC code).

Errors are FHIR `OperationOutcome` resources (`404 not-found`,
`422 invalid` with one issue per validation problem), never ad-hoc JSON.
Responses use the FHIR media type `application/fhir+json`.

## Example

`GET /fhir/Observation?patient=pat-001&code=85354-9` (blood pressure panel):

```json
{
    "resourceType": "Bundle",
    "type": "searchset",
    "total": 1,
    "link": [{ "relation": "self", "url": "/fhir/Observation?patient=pat-001&code=85354-9" }],
    "entry": [{
        "fullUrl": "Observation/obs-002",
        "resource": {
            "resourceType": "Observation",
            "id": "obs-002",
            "status": "final",
            "code": {
                "coding": [{ "system": "http://loinc.org", "code": "85354-9",
                             "display": "Blood pressure panel with all children optional" }],
                "text": "Blood pressure"
            },
            "subject": { "reference": "Patient/pat-001", "display": "Budi Prasetyo" },
            "component": [
                { "code": { "coding": [{ "system": "http://loinc.org", "code": "8480-6" }] },
                  "valueQuantity": { "value": 122, "unit": "mmHg",
                                     "system": "http://unitsofmeasure.org", "code": "mm[Hg]" } },
                { "code": { "coding": [{ "system": "http://loinc.org", "code": "8462-4" }] },
                  "valueQuantity": { "value": 81, "unit": "mmHg",
                                     "system": "http://unitsofmeasure.org", "code": "mm[Hg]" } }
            ]
        },
        "search": { "mode": "match" }
    }]
}
```

Create a teleconsultation appointment:

```bash
curl -X POST http://localhost:8080/fhir/Appointment \
  -H 'Content-Type: application/fhir+json' \
  -d '{
    "resourceType": "Appointment",
    "status": "booked",
    "start": "2026-12-29T09:00:00+07:00",
    "end":   "2026-12-29T09:30:00+07:00",
    "participant": [
      { "actor": { "reference": "Patient/pat-001" }, "status": "accepted" }
    ]
  }'
```

## FHIR mapping decisions

- **Terminology is explicit, never free text alone.** Vital signs use LOINC
  codes (heart rate `8867-4`, SpO2 `2708-6`, BP panel `85354-9` with
  systolic/diastolic components `8480-6`/`8462-4`) and UCUM units
  (`/min`, `%`, `mm[Hg]`), so a receiving system can interpret values without
  guessing.
- **Validation follows FHIR cardinality**, not taste: `Appointment.status`
  and `participant` (1..1 / 1..*), `Observation.status` and `code` are
  required; enums (`AdministrativeGender`, appointment/observation status)
  are checked against the R4 value sets. Two profile rules are added where
  telemedicine needs them (patient family name, observation subject) and are
  labelled as profile rules in code and error messages.
- **Server-managed `meta`**: clients don't set `versionId`/`lastUpdated`;
  the server assigns and increments them, as FHIR expects.
- **References, not embedding**: appointments and observations point at
  `Patient/{id}`; display names ride along for human readers only.

## Tests

```bash
php tests/smoke.php   # boots the server on a scratch store, 13 checks
```

Covers CapabilityStatement, search (name/patient/status/LOINC code), read,
404 `OperationOutcome`, valid create (201 + server id/meta), invalid creates
(422 with per-field issues), PUT version increment, unsupported resource.

## Architecture

```
public/index.php   router (PHP built-in server)
src/fhir.php       store, search, validation, OperationOutcome, CapabilityStatement
src/seed.php       synthetic seed resources
tests/smoke.php    end-to-end smoke test
data/store.json    runtime store (git-ignored, reseeds when absent)
```

## Honest limits

- Not a certified/conformant FHIR server: no SMART/OAuth, no `_include`,
  paging, history, transactions, or full search-parameter grammar; validation
  covers required fields and key enums, not full profile/StructureDefinition
  validation.
- JSON-file store instead of a database; single-process demo scale.
- Next steps toward production shape: MySQL persistence behind the same
  resource layer, `Encounter` + `MedicationRequest` resources, HL7 v2
  (ADT/ORU) ingestion via an integration engine, and SMART App Launch auth.
