<?php
// Smoke test: boots the built-in server on a scratch store, checks endpoints.
// Run from repo root: php tests/smoke.php

$root = dirname(__DIR__);
$port = 18099;
$store = sys_get_temp_dir() . '/fhir-demo-test-' . getmypid() . '.json';
@unlink($store);

$env = array_merge(getenv(), ['FHIR_STORE' => $store]);
$proc = proc_open(
    ['php', '-S', "127.0.0.1:$port", '-t', "$root/public", "$root/public/index.php"],
    [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
    $pipes,
    null,
    $env
);
register_shutdown_function(function () use ($proc, $store) {
    proc_terminate($proc);
    @unlink($store);
});

$base = "http://127.0.0.1:$port/fhir";
for ($i = 0; $i < 50; $i++) {
    if (@file_get_contents("$base/metadata") !== false) break;
    usleep(100_000);
}

$passed = 0;
$failed = 0;
function check(string $name, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    echo ($ok ? "PASS" : "FAIL") . "  $name" . ($detail !== '' ? " — $detail" : '') . PHP_EOL;
    $ok ? $passed++ : $failed++;
}
function req(string $method, string $url, ?array $body = null): array
{
    $ctx = stream_context_create(['http' => [
        'method' => $method,
        'header' => "Content-Type: application/fhir+json\r\n",
        'content' => $body === null ? '' : json_encode($body),
        'ignore_errors' => true,
    ]]);
    $raw = file_get_contents($url, false, $ctx);
    $status = (int) explode(' ', $http_response_header[0])[1];
    return [$status, json_decode((string) $raw, true)];
}

// CapabilityStatement
[$s, $b] = req('GET', "$base/metadata");
check('GET /metadata -> CapabilityStatement FHIR 4.0.1',
    $s === 200 && $b['resourceType'] === 'CapabilityStatement' && $b['fhirVersion'] === '4.0.1');

// Search all patients -> Bundle searchset
[$s, $b] = req('GET', "$base/Patient");
check('GET /Patient -> Bundle searchset total=3',
    $s === 200 && $b['resourceType'] === 'Bundle' && $b['type'] === 'searchset' && $b['total'] === 3);

// Search by name
[$s, $b] = req('GET', "$base/Patient?name=wulandari");
check('GET /Patient?name=wulandari -> 1 match (pat-002)',
    $b['total'] === 1 && $b['entry'][0]['resource']['id'] === 'pat-002');

// Read one
[$s, $b] = req('GET', "$base/Patient/pat-001");
check('GET /Patient/pat-001 -> Budi Prasetyo',
    $s === 200 && $b['name'][0]['family'] === 'Prasetyo' && $b['gender'] === 'male');

// Read missing -> OperationOutcome 404
[$s, $b] = req('GET', "$base/Patient/nope");
check('GET /Patient/nope -> 404 OperationOutcome',
    $s === 404 && $b['resourceType'] === 'OperationOutcome');

// Appointments for a patient
[$s, $b] = req('GET', "$base/Appointment?patient=pat-001&status=booked");
check('GET /Appointment?patient=pat-001&status=booked -> appt-001',
    $b['total'] === 1 && $b['entry'][0]['resource']['id'] === 'appt-001');

// Observations by LOINC code
[$s, $b] = req('GET', "$base/Observation?code=8867-4");
check('GET /Observation?code=8867-4 (heart rate) -> obs-001, UCUM /min',
    $b['total'] === 1 && $b['entry'][0]['resource']['valueQuantity']['code'] === '/min');

// BP panel components
[$s, $b] = req('GET', "$base/Observation/obs-002");
check('GET /Observation/obs-002 -> BP panel 122/81 mm[Hg]',
    $b['component'][0]['valueQuantity']['value'] === 122
    && $b['component'][1]['valueQuantity']['value'] === 81);

// Create valid patient -> 201 with server id/meta
[$s, $b] = req('POST', "$base/Patient", [
    'resourceType' => 'Patient',
    'name' => [['family' => 'Nugroho', 'given' => ['Dewi']]],
    'gender' => 'female',
    'birthDate' => '1992-06-15',
]);
check('POST /Patient valid -> 201 + id + meta.versionId=1',
    $s === 201 && !empty($b['id']) && $b['meta']['versionId'] === '1');
$newId = $b['id'] ?? '';

// Create invalid appointment (no status/participant) -> 422 OperationOutcome
[$s, $b] = req('POST', "$base/Appointment", ['resourceType' => 'Appointment']);
check('POST /Appointment invalid -> 422 OperationOutcome with issues',
    $s === 422 && $b['resourceType'] === 'OperationOutcome' && count($b['issue']) >= 2);

// Create observation without LOINC code -> 422
[$s, $b] = req('POST', "$base/Observation", [
    'resourceType' => 'Observation', 'status' => 'final',
    'subject' => ['reference' => 'Patient/pat-001'],
    'valueQuantity' => ['value' => 70],
]);
check('POST /Observation without code -> 422', $s === 422);

// Update via PUT -> versionId increments
[$s, $b] = req('PUT', "$base/Patient/$newId", [
    'resourceType' => 'Patient',
    'name' => [['family' => 'Nugroho', 'given' => ['Dewi', 'Ayu']]],
    'gender' => 'female',
]);
check('PUT /Patient/{id} -> 200 + versionId=2',
    $s === 200 && $b['meta']['versionId'] === '2');

// Unsupported resource type
[$s, $b] = req('GET', "$base/MedicationRequest");
check('GET /MedicationRequest -> 404 not-supported', $s === 404);

echo PHP_EOL . "$passed passed, $failed failed" . PHP_EOL;
exit($failed === 0 ? 0 : 1);
