<?php
// FHIR R4 telemedicine demo — router for PHP's built-in server.
// Run: php -S localhost:8080 -t public public/index.php
//
//   GET    /fhir/metadata                 CapabilityStatement
//   GET    /fhir/{Resource}               search -> Bundle (searchset)
//   GET    /fhir/{Resource}/{id}          read
//   POST   /fhir/{Resource}               create (201 + resource, Location header)
//   PUT    /fhir/{Resource}/{id}          update (creates if id is new, per FHIR)

require __DIR__ . '/../src/fhir.php';

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$segments = array_values(array_filter(explode('/', trim($path, '/'))));

if ($segments === [] || $segments === ['fhir']) {
    respond(200, [
        'resourceType' => 'OperationOutcome',
        'issue' => [[
            'severity' => 'information',
            'code' => 'informational',
            'diagnostics' => 'FHIR R4 telemedicine demo. Try GET /fhir/metadata, /fhir/Patient, /fhir/Appointment?patient=pat-001, /fhir/Observation?code=8867-4, /fhir/Encounter?patient=pat-001, /fhir/MedicationRequest?encounter=enc-001',
        ]],
    ]);
    return;
}

if (($segments[0] ?? null) !== 'fhir') {
    operation_outcome(404, 'not-found', 'Base path is /fhir');
    return;
}

if (($segments[1] ?? null) === 'metadata' && $method === 'GET') {
    respond(200, capability_statement());
    return;
}

$type = $segments[1] ?? '';
$id = $segments[2] ?? null;

if (!in_array($type, FHIR_RESOURCES, true)) {
    operation_outcome(404, 'not-supported', "Resource type \"$type\" is not supported. Supported: " . implode(', ', FHIR_RESOURCES));
    return;
}

$store = store_load();

if ($method === 'GET' && $id === null) {
    $results = search_resources($store, $type, $_GET);
    $self = $path . (empty($_SERVER['QUERY_STRING']) ? '' : '?' . $_SERVER['QUERY_STRING']);
    respond(200, search_bundle($type, $results, $self));
    return;
}

if ($method === 'GET' && $id !== null) {
    $resource = find_resource($store, $type, $id);
    if ($resource === null) {
        operation_outcome(404, 'not-found', "$type/$id does not exist.");
        return;
    }
    respond(200, $resource);
    return;
}

if (($method === 'POST' && $id === null) || ($method === 'PUT' && $id !== null)) {
    $body = json_decode((string) file_get_contents('php://input'), true);
    $errors = validate_resource($type, $body);
    if ($errors !== []) {
        respond(422, [
            'resourceType' => 'OperationOutcome',
            'issue' => array_map(fn ($e) => [
                'severity' => 'error', 'code' => 'invalid', 'diagnostics' => $e,
            ], $errors),
        ]);
        return;
    }

    $existing = $id !== null ? find_resource($store, $type, $id) : null;
    $body['id'] = $id ?? strtolower(substr($type, 0, 4)) . '-' . bin2hex(random_bytes(3));
    // Server-managed meta: versionId increments on update, lastUpdated is server time.
    $body['meta'] = [
        'versionId' => (string) (((int) ($existing['meta']['versionId'] ?? 0)) + 1),
        'lastUpdated' => date('c'),
    ];

    if ($existing !== null) {
        foreach ($store[$type] as $i => $resource) {
            if ($resource['id'] === $id) {
                $store[$type][$i] = $body;
            }
        }
    } else {
        $store[$type][] = $body;
    }
    store_save($store);

    header('Location: /fhir/' . $type . '/' . $body['id']);
    respond($existing !== null ? 200 : 201, $body);
    return;
}

operation_outcome(405, 'not-supported', "$method not supported on $path");
