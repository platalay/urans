<?php

function ref_port_license_key(string $value): string
{
    $value = preg_replace('/\s+/u', ' ', trim($value));
    return mb_strtolower($value ?? '', 'UTF-8');
}

function ref_port_index_by_license(array $references): array
{
    $by_license = [];
    foreach ($references as $reference) {
        $key = ref_port_license_key((string) ($reference['license_no'] ?? ''));
        if ($key !== '') {
            $by_license[$key][] = $reference;
        }
    }
    return $by_license;
}

function ref_port_source_references(array $by_license, $license): array
{
    $key = ref_port_license_key((string) ($license ?? ''));
    return $key === '' ? [] : ($by_license[$key] ?? []);
}

function ref_port_match_summary(array $source_rows, array $references): array
{
    $summary = [
        'pipo_total' => count($source_rows),
        'urans_total' => count($references),
        'pipo_unmatched' => 0,
        'urans_unmatched' => 0,
        'pipo_no_license' => 0,
        'urans_no_license' => 0,
    ];
    $source_index = ref_port_index_by_license($source_rows);
    $reference_index = ref_port_index_by_license($references);
    foreach ([[$source_rows, $reference_index, 'pipo'], [$references, $source_index, 'urans']] as [$rows, $other_index, $prefix]) {
        foreach ($rows as $row) {
            $key = ref_port_license_key((string) ($row['license_no'] ?? ''));
            if ($key === '') {
                $summary[$prefix . '_no_license']++;
            } elseif (!isset($other_index[$key])) {
                $summary[$prefix . '_unmatched']++;
            }
        }
    }
    return $summary;
}

function ref_port_source_is_eligible($province_id, $usedat): bool
{
    return (int) $province_id === PortAuditPortRepository::PORT_MASTER_PROVINCE_ID && $usedat === 'using';
}

function ref_port_source_can_add(string $role, $license, array $references, $province_id, $usedat): bool
{
    return $role === 'admin' && ref_port_source_is_eligible($province_id, $usedat)
        && ref_port_license_key((string) ($license ?? '')) !== '' && !$references;
}
