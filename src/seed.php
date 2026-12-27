<?php
// Synthetic seed data only — invented people, no real patient or client data.
// Shapes follow FHIR R4 (https://hl7.org/fhir/R4/).

return [
    'Patient' => [
        [
            'resourceType' => 'Patient',
            'id' => 'pat-001',
            'meta' => ['versionId' => '1', 'lastUpdated' => '2026-12-20T08:00:00+07:00'],
            'active' => true,
            'name' => [['use' => 'official', 'family' => 'Prasetyo', 'given' => ['Budi']]],
            'telecom' => [
                ['system' => 'phone', 'value' => '+62-812-0000-0001', 'use' => 'mobile'],
                ['system' => 'email', 'value' => 'budi.prasetyo@example.id'],
            ],
            'gender' => 'male',
            'birthDate' => '1988-04-12',
            'address' => [['city' => 'Semarang', 'state' => 'Jawa Tengah', 'country' => 'ID']],
        ],
        [
            'resourceType' => 'Patient',
            'id' => 'pat-002',
            'meta' => ['versionId' => '1', 'lastUpdated' => '2026-12-20T08:05:00+07:00'],
            'active' => true,
            'name' => [['use' => 'official', 'family' => 'Wulandari', 'given' => ['Sari']]],
            'telecom' => [['system' => 'phone', 'value' => '+62-812-0000-0002', 'use' => 'mobile']],
            'gender' => 'female',
            'birthDate' => '1995-09-03',
            'address' => [['city' => 'Yogyakarta', 'state' => 'DI Yogyakarta', 'country' => 'ID']],
        ],
        [
            'resourceType' => 'Patient',
            'id' => 'pat-003',
            'meta' => ['versionId' => '1', 'lastUpdated' => '2026-12-21T09:00:00+07:00'],
            'active' => true,
            'name' => [['use' => 'official', 'family' => 'Hakim', 'given' => ['Andi', 'Rahman']]],
            'telecom' => [['system' => 'phone', 'value' => '+62-812-0000-0003', 'use' => 'mobile']],
            'gender' => 'male',
            'birthDate' => '1979-01-27',
            'address' => [['city' => 'Surabaya', 'state' => 'Jawa Timur', 'country' => 'ID']],
        ],
    ],
    'Appointment' => [
        [
            'resourceType' => 'Appointment',
            'id' => 'appt-001',
            'meta' => ['versionId' => '1', 'lastUpdated' => '2026-12-22T10:00:00+07:00'],
            // FHIR R4 Appointment.status is required; "booked" = confirmed slot.
            'status' => 'booked',
            'serviceType' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/service-type',
                    'code' => '124',
                    'display' => 'General Practice',
                ]],
                'text' => 'Teleconsultation — general practice',
            ]],
            'start' => '2026-12-29T09:00:00+07:00',
            'end' => '2026-12-29T09:30:00+07:00',
            'created' => '2026-12-22T10:00:00+07:00',
            'participant' => [
                [
                    'actor' => ['reference' => 'Patient/pat-001', 'display' => 'Budi Prasetyo'],
                    'required' => 'required',
                    'status' => 'accepted',
                ],
                [
                    'actor' => ['reference' => 'Practitioner/prac-001', 'display' => 'dr. Maya Kusuma'],
                    'required' => 'required',
                    'status' => 'accepted',
                ],
            ],
        ],
        [
            'resourceType' => 'Appointment',
            'id' => 'appt-002',
            'meta' => ['versionId' => '1', 'lastUpdated' => '2026-12-22T11:00:00+07:00'],
            'status' => 'proposed',
            'serviceType' => [['text' => 'Teleconsultation — follow-up']],
            'start' => '2026-12-30T13:00:00+07:00',
            'end' => '2026-12-30T13:20:00+07:00',
            'created' => '2026-12-22T11:00:00+07:00',
            'participant' => [
                [
                    'actor' => ['reference' => 'Patient/pat-002', 'display' => 'Sari Wulandari'],
                    'required' => 'required',
                    'status' => 'needs-action',
                ],
            ],
        ],
    ],
    'Observation' => [
        [
            'resourceType' => 'Observation',
            'id' => 'obs-001',
            'meta' => ['versionId' => '1', 'lastUpdated' => '2026-12-22T09:15:00+07:00'],
            'status' => 'final',
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/observation-category',
                    'code' => 'vital-signs',
                    'display' => 'Vital Signs',
                ]],
            ]],
            // LOINC 8867-4 = Heart rate; UCUM /min.
            'code' => [
                'coding' => [['system' => 'http://loinc.org', 'code' => '8867-4', 'display' => 'Heart rate']],
                'text' => 'Heart rate',
            ],
            'subject' => ['reference' => 'Patient/pat-001', 'display' => 'Budi Prasetyo'],
            'effectiveDateTime' => '2026-12-22T09:10:00+07:00',
            'valueQuantity' => ['value' => 78, 'unit' => 'beats/minute', 'system' => 'http://unitsofmeasure.org', 'code' => '/min'],
        ],
        [
            'resourceType' => 'Observation',
            'id' => 'obs-002',
            'meta' => ['versionId' => '1', 'lastUpdated' => '2026-12-22T09:16:00+07:00'],
            'status' => 'final',
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/observation-category',
                    'code' => 'vital-signs',
                    'display' => 'Vital Signs',
                ]],
            ]],
            // LOINC 85354-9 = Blood pressure panel; components carry systolic/diastolic.
            'code' => [
                'coding' => [['system' => 'http://loinc.org', 'code' => '85354-9', 'display' => 'Blood pressure panel with all children optional']],
                'text' => 'Blood pressure',
            ],
            'subject' => ['reference' => 'Patient/pat-001', 'display' => 'Budi Prasetyo'],
            'effectiveDateTime' => '2026-12-22T09:12:00+07:00',
            'component' => [
                [
                    'code' => ['coding' => [['system' => 'http://loinc.org', 'code' => '8480-6', 'display' => 'Systolic blood pressure']]],
                    'valueQuantity' => ['value' => 122, 'unit' => 'mmHg', 'system' => 'http://unitsofmeasure.org', 'code' => 'mm[Hg]'],
                ],
                [
                    'code' => ['coding' => [['system' => 'http://loinc.org', 'code' => '8462-4', 'display' => 'Diastolic blood pressure']]],
                    'valueQuantity' => ['value' => 81, 'unit' => 'mmHg', 'system' => 'http://unitsofmeasure.org', 'code' => 'mm[Hg]'],
                ],
            ],
        ],
        [
            'resourceType' => 'Observation',
            'id' => 'obs-003',
            'meta' => ['versionId' => '1', 'lastUpdated' => '2026-12-23T07:40:00+07:00'],
            'status' => 'final',
            'category' => [[
                'coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/observation-category',
                    'code' => 'vital-signs',
                    'display' => 'Vital Signs',
                ]],
            ]],
            // LOINC 2708-6 = Oxygen saturation in Arterial blood (SpO2); UCUM %.
            'code' => [
                'coding' => [['system' => 'http://loinc.org', 'code' => '2708-6', 'display' => 'Oxygen saturation in Arterial blood']],
                'text' => 'SpO2',
            ],
            'subject' => ['reference' => 'Patient/pat-002', 'display' => 'Sari Wulandari'],
            'effectiveDateTime' => '2026-12-23T07:35:00+07:00',
            'valueQuantity' => ['value' => 98, 'unit' => '%', 'system' => 'http://unitsofmeasure.org', 'code' => '%'],
        ],
    ],
];
