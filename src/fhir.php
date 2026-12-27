<?php
// FHIR R4 helpers: storage, OperationOutcome errors, validation, search.
// Deliberately framework-free: the point is the FHIR semantics, not the stack.

const FHIR_RESOURCES = ['Patient', 'Appointment', 'Observation', 'Encounter', 'MedicationRequest'];

/** JSON-file store; seeded on first use. Path overridable via FHIR_STORE env (tests). */
function store_path(): string
{
    return getenv('FHIR_STORE') ?: __DIR__ . '/../data/store.json';
}

function store_load(): array
{
    $path = store_path();
    if (is_file($path)) {
        $data = json_decode((string) file_get_contents($path), true);
        if (is_array($data)) {
            return $data;
        }
    }
    $seed = require __DIR__ . '/seed.php';
    store_save($seed);
    return $seed;
}

function store_save(array $data): void
{
    $path = store_path();
    @mkdir(dirname($path), 0777, true);
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
}

/** Send a FHIR JSON response. FHIR media type is application/fhir+json. */
function respond(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/fhir+json; charset=utf-8');
    echo json_encode($body, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
}

/** FHIR errors are OperationOutcome resources, not ad-hoc error JSON. */
function operation_outcome(int $status, string $code, string $diagnostics): void
{
    respond($status, [
        'resourceType' => 'OperationOutcome',
        'issue' => [[
            'severity' => 'error',
            'code' => $code, // e.g. not-found, invalid, required, not-supported
            'diagnostics' => $diagnostics,
        ]],
    ]);
}

function find_resource(array $store, string $type, string $id): ?array
{
    foreach ($store[$type] ?? [] as $resource) {
        if (($resource['id'] ?? null) === $id) {
            return $resource;
        }
    }
    return null;
}

/** Wrap search results in a FHIR Bundle of type "searchset". */
function search_bundle(string $type, array $resources, string $selfUrl): array
{
    return [
        'resourceType' => 'Bundle',
        'type' => 'searchset',
        'total' => count($resources),
        'link' => [['relation' => 'self', 'url' => $selfUrl]],
        'entry' => array_map(fn ($r) => [
            'fullUrl' => $type . '/' . $r['id'],
            'resource' => $r,
            'search' => ['mode' => 'match'],
        ], $resources),
    ];
}

/**
 * Basic FHIR search parameters per resource:
 *  Patient:     name (family/given, case-insensitive substring), gender
 *  Appointment: patient (id or Patient/{id}), status
 *  Observation: patient (id or Patient/{id}), code (LOINC code), status
 *  Encounter:   patient (id or Patient/{id}), status
 *  MedicationRequest: patient, status, encounter (id or Encounter/{id})
 */
function search_resources(array $store, string $type, array $params): array
{
    $results = $store[$type] ?? [];

    if ($type === 'Patient' && isset($params['name'])) {
        $needle = strtolower($params['name']);
        $results = array_filter($results, function ($p) use ($needle) {
            foreach ($p['name'] ?? [] as $name) {
                $haystack = strtolower(($name['family'] ?? '') . ' ' . implode(' ', $name['given'] ?? []));
                if (str_contains($haystack, $needle)) {
                    return true;
                }
            }
            return false;
        });
    }
    if ($type === 'Patient' && isset($params['gender'])) {
        $results = array_filter($results, fn ($p) => ($p['gender'] ?? null) === $params['gender']);
    }
    if (isset($params['status']) && $type !== 'Patient') {
        $results = array_filter($results, fn ($r) => ($r['status'] ?? null) === $params['status']);
    }
    if (isset($params['patient']) && $type !== 'Patient') {
        // Accept both "pat-001" and the canonical reference form "Patient/pat-001".
        $ref = str_starts_with($params['patient'], 'Patient/')
            ? $params['patient']
            : 'Patient/' . $params['patient'];
        $results = array_filter($results, function ($r) use ($type, $ref) {
            if (in_array($type, ['Observation', 'Encounter', 'MedicationRequest'], true)) {
                return ($r['subject']['reference'] ?? null) === $ref;
            }
            foreach ($r['participant'] ?? [] as $participant) {
                if (($participant['actor']['reference'] ?? null) === $ref) {
                    return true;
                }
            }
            return false;
        });
    }
    if ($type === 'MedicationRequest' && isset($params['encounter'])) {
        $ref = str_starts_with($params['encounter'], 'Encounter/')
            ? $params['encounter']
            : 'Encounter/' . $params['encounter'];
        $results = array_filter($results, fn ($r) => ($r['encounter']['reference'] ?? null) === $ref);
    }
    if ($type === 'Observation' && isset($params['code'])) {
        $results = array_filter($results, function ($o) use ($params) {
            foreach ($o['code']['coding'] ?? [] as $coding) {
                if (($coding['code'] ?? null) === $params['code']) {
                    return true;
                }
            }
            return false;
        });
    }
    return array_values($results);
}

/**
 * Validate the fields FHIR R4 actually requires (cardinality 1..1 / 1..*),
 * plus the enums a telemedicine server must not accept garbage for.
 * Returns a list of human-readable problems; empty means valid.
 */
function validate_resource(string $type, mixed $body): array
{
    if (!is_array($body)) {
        return ['Request body must be a JSON object.'];
    }
    $errors = [];
    if (($body['resourceType'] ?? null) !== $type) {
        $errors[] = "resourceType must be \"$type\".";
    }

    if ($type === 'Patient') {
        // Patient has no 1..1 fields in base R4; a nameless patient is useless
        // in telemedicine, so this server requires a family name (profile rule).
        if (empty($body['name'][0]['family'])) {
            $errors[] = 'Patient.name[0].family is required by this server profile.';
        }
        if (isset($body['gender']) && !in_array($body['gender'], ['male', 'female', 'other', 'unknown'], true)) {
            $errors[] = 'Patient.gender must be one of male|female|other|unknown (AdministrativeGender).';
        }
        if (isset($body['birthDate']) && !preg_match('/^\d{4}(-\d{2}(-\d{2})?)?$/', (string) $body['birthDate'])) {
            $errors[] = 'Patient.birthDate must be YYYY, YYYY-MM or YYYY-MM-DD.';
        }
    }

    if ($type === 'Appointment') {
        $statuses = ['proposed', 'pending', 'booked', 'arrived', 'fulfilled', 'cancelled',
                     'noshow', 'entered-in-error', 'checked-in', 'waitlist'];
        if (empty($body['status'])) {
            $errors[] = 'Appointment.status is required (1..1 in FHIR R4).';
        } elseif (!in_array($body['status'], $statuses, true)) {
            $errors[] = 'Appointment.status must be one of ' . implode('|', $statuses) . '.';
        }
        if (empty($body['participant']) || !is_array($body['participant'])) {
            $errors[] = 'Appointment.participant is required (1..* in FHIR R4).';
        } else {
            foreach ($body['participant'] as $i => $participant) {
                if (empty($participant['status'])) {
                    $errors[] = "Appointment.participant[$i].status is required (1..1).";
                }
            }
        }
        if (!empty($body['start']) && !empty($body['end']) && strtotime($body['end']) <= strtotime($body['start'])) {
            $errors[] = 'Appointment.end must be after Appointment.start.';
        }
    }

    if ($type === 'Observation') {
        $statuses = ['registered', 'preliminary', 'final', 'amended', 'corrected',
                     'cancelled', 'entered-in-error', 'unknown'];
        if (empty($body['status'])) {
            $errors[] = 'Observation.status is required (1..1 in FHIR R4).';
        } elseif (!in_array($body['status'], $statuses, true)) {
            $errors[] = 'Observation.status must be one of ' . implode('|', $statuses) . '.';
        }
        if (empty($body['code']['coding'][0]['code'])) {
            $errors[] = 'Observation.code.coding[0].code is required (LOINC code, e.g. 8867-4).';
        }
        if (empty($body['subject']['reference'])) {
            $errors[] = 'Observation.subject.reference is required by this server profile (e.g. Patient/pat-001).';
        }
        $hasValue = isset($body['valueQuantity']) || !empty($body['component']);
        if (!$hasValue) {
            $errors[] = 'Observation needs valueQuantity or component[] (e.g. BP panel).';
        }
    }

    if ($type === 'Encounter') {
        $statuses = ['planned', 'arrived', 'triaged', 'in-progress', 'onleave',
                     'finished', 'cancelled', 'entered-in-error', 'unknown'];
        if (empty($body['status'])) {
            $errors[] = 'Encounter.status is required (1..1 in FHIR R4).';
        } elseif (!in_array($body['status'], $statuses, true)) {
            $errors[] = 'Encounter.status must be one of ' . implode('|', $statuses) . '.';
        }
        // Encounter.class is 1..1 in R4 (v3 ActCode); VR = virtual encounter.
        if (empty($body['class']['code'])) {
            $errors[] = 'Encounter.class.code is required (1..1 in FHIR R4, e.g. VR for virtual).';
        }
        if (empty($body['subject']['reference'])) {
            $errors[] = 'Encounter.subject.reference is required by this server profile (e.g. Patient/pat-001).';
        }
        if (!empty($body['period']['start']) && !empty($body['period']['end'])
            && strtotime($body['period']['end']) < strtotime($body['period']['start'])) {
            $errors[] = 'Encounter.period.end must not be before Encounter.period.start.';
        }
    }

    if ($type === 'MedicationRequest') {
        $statuses = ['active', 'on-hold', 'cancelled', 'completed', 'entered-in-error',
                     'stopped', 'draft', 'unknown'];
        if (empty($body['status'])) {
            $errors[] = 'MedicationRequest.status is required (1..1 in FHIR R4).';
        } elseif (!in_array($body['status'], $statuses, true)) {
            $errors[] = 'MedicationRequest.status must be one of ' . implode('|', $statuses) . '.';
        }
        $intents = ['proposal', 'plan', 'order', 'original-order', 'reflex-order',
                    'filler-order', 'instance-order', 'option'];
        if (empty($body['intent'])) {
            $errors[] = 'MedicationRequest.intent is required (1..1 in FHIR R4).';
        } elseif (!in_array($body['intent'], $intents, true)) {
            $errors[] = 'MedicationRequest.intent must be one of ' . implode('|', $intents) . '.';
        }
        // medication[x] is 1..1; this server takes the CodeableConcept form.
        if (empty($body['medicationCodeableConcept']['coding'][0]['code'])
            && empty($body['medicationCodeableConcept']['text'])) {
            $errors[] = 'MedicationRequest.medicationCodeableConcept with coding[0].code or text is required (medication[x] 1..1 in FHIR R4).';
        }
        if (empty($body['subject']['reference'])) {
            $errors[] = 'MedicationRequest.subject.reference is required (1..1 in FHIR R4, e.g. Patient/pat-001).';
        }
    }
    return $errors;
}

/** CapabilityStatement served at GET /fhir/metadata — how FHIR clients discover the server. */
function capability_statement(): array
{
    $resource = fn (string $type, array $searchParams) => [
        'type' => $type,
        'interaction' => [
            ['code' => 'read'], ['code' => 'search-type'], ['code' => 'create'], ['code' => 'update'],
        ],
        'searchParam' => array_map(
            fn ($name) => ['name' => $name, 'type' => 'string'],
            $searchParams
        ),
    ];
    return [
        'resourceType' => 'CapabilityStatement',
        'status' => 'active',
        'date' => '2026-12-28',
        'kind' => 'instance',
        'software' => ['name' => 'fhir-telemedicine-api (portfolio demo)', 'version' => '0.2.0'],
        'implementation' => ['description' => 'Synthetic-data FHIR R4 telemedicine demo. Not for clinical use.'],
        'fhirVersion' => '4.0.1',
        'format' => ['application/fhir+json'],
        'rest' => [[
            'mode' => 'server',
            'resource' => [
                $resource('Patient', ['name', 'gender']),
                $resource('Appointment', ['patient', 'status']),
                $resource('Observation', ['patient', 'code', 'status']),
                $resource('Encounter', ['patient', 'status']),
                $resource('MedicationRequest', ['patient', 'status', 'encounter']),
            ],
        ]],
    ];
}
