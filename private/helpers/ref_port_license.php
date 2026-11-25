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

function ref_port_source_is_eligible($province_id, $usedat): bool
{
    return (int) $province_id === PortAuditPortRepository::PORT_MASTER_PROVINCE_ID && $usedat === 'using';
}

function ref_port_source_can_add(string $role, $license, array $references, $province_id, $usedat): bool
{
    return $role === 'admin' && ref_port_source_is_eligible($province_id, $usedat)
        && ref_port_license_key((string) ($license ?? '')) !== '' && !$references;
}
