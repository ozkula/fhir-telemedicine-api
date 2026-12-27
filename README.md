# FHIR Telemedicine API — portfolio demo

A small, runnable **HL7 FHIR R4** REST API for telemedicine, written in plain
PHP 8 with no framework. It exposes `Patient`, `Appointment` (teleconsultation
slots), `Observation` (vital signs), `Encounter` (the teleconsultation itself,
class `VR` = virtual) and `MedicationRequest` (e-prescription) resources with
FHIR-correct shapes, search, validation and error handling.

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
teleconsultation appointments, the virtual encounter, remote vital-sign
readings, and the resulting e-prescription — and serves it the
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
curl "http://localhost:8080/fhir/Encounter?patient=pat-001&status=finished"
curl "http://localhost:8080/fhir/MedicationRequest?encounter=enc-001"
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
`Appointment?patient=&status=`, `Observation?patient=&code=&status=`,
`Encounter?patient=&status=`, `MedicationRequest?patient=&status=&encounter=`
(`patient`/`encounter` accept a bare id or the canonical `Patient/pat-001` /
`Encounter/enc-001` reference form; `code` is a LOINC code).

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

The full teleconsultation flow chains by reference: `Appointment/appt-001`
(booked slot) → `Encounter/enc-001` (virtual encounter, `class.code = VR`,
`appointment` pointing back) → `MedicationRequest/medreq-001` (e-prescription,
`encounter` pointing at the encounter). Create an encounter:

```bash
curl -X POST http://localhost:8080/fhir/Encounter \
  -H 'Content-Type: application/fhir+json' \
  -d '{
    "resourceType": "Encounter",
    "status": "in-progress",
    "class": { "system": "http://terminology.hl7.org/CodeSystem/v3-ActCode",
               "code": "VR", "display": "virtual" },
    "subject": { "reference": "Patient/pat-001" },
    "appointment": [{ "reference": "Appointment/appt-001" }],
    "period": { "start": "2026-12-29T09:00:00+07:00" }
  }'
```

## FHIR mapping decisions

- **Terminology is explicit, never free text alone.** Vital signs use LOINC
  codes (heart rate `8867-4`, SpO2 `2708-6`, BP panel `85354-9` with
  systolic/diastolic components `8480-6`/`8462-4`) and UCUM units
  (`/min`, `%`, `mm[Hg]`), so a receiving system can interpret values without
  guessing.
- **Validation follows FHIR cardinality**, not taste: `Appointment.status`
  and `participant` (1..1 / 1..*), `Observation.status` and `code`,
  `Encounter.status` and `class`, `MedicationRequest.status`, `intent`,
  `medication[x]` and `subject` are required; enums (`AdministrativeGender`,
  appointment/observation/encounter/medication-request status, intent) are
  checked against the R4 value sets. Profile rules are added where
  telemedicine needs them (patient family name, observation/encounter
  subject) and are labelled as profile rules in code and error messages.
- **Encounter class carries the telemedicine signal**: `class.code = VR`
  (v3 ActCode "virtual") is how a receiving EHR knows this encounter never
  touched a physical room. Medication coding uses RxNorm-style codes labelled
  as synthetic examples, with `dosageInstruction` timing/route/dose in UCUM.
- **Server-managed `meta`**: clients don't set `versionId`/`lastUpdated`;
  the server assigns and increments them, as FHIR expects.
- **References, not embedding**: appointments and observations point at
  `Patient/{id}`; encounters point at their appointment, medication requests
  at their encounter; display names ride along for human readers only.

## Tests

```bash
php tests/smoke.php   # boots the server on a scratch store, 20 checks
```

Covers CapabilityStatement, search (name/patient/status/LOINC code/encounter),
read, 404 `OperationOutcome`, valid creates for all five resources (201 +
server id/meta), invalid creates (422 with per-field issues), PUT version
increment and status transition, unsupported resource.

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
  resource layer, `Practitioner`/`Condition` resources, HL7 v2 (ADT/ORU)
  ingestion via an integration engine, and SMART App Launch auth.
