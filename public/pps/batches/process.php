<?php

require_once('../../../private/initialize.php');
require_once(PRIVATE_PATH . '/classes/SimpleXLSX.php');

require_login();
require_roles(['superuser', 'admin']);

use Shuchkin\SimpleXLSX;

if (!is_post_request()) {
    redirect_to(url_for('/pps/batches/index.php'));
}

if (!csrf_verify()) {
    $_SESSION['message'] = t('pps', 'invalid_csrf');
    redirect_to(url_for('/pps/batches/index.php'));
}

$batch_id = $_POST['batch_id'] ?? '';

if (!ctype_digit((string) $batch_id)) {
    $_SESSION['message'] = t('pps', 'batch_not_found');
    redirect_to(url_for('/pps/batches/index.php'));
}

$batch_id = (int) $batch_id;

global $database;

/*
|--------------------------------------------------------------------------
| Helper functions
|--------------------------------------------------------------------------
*/

function pps_clean_value($value): ?string
{
    if ($value === null) {
        return null;
    }

    $value = trim((string) $value);

    if ($value === '') {
        return null;
    }

    $null_values = [
        'N/A',
        'NA',
        'NULL',
        '-',
    ];

    if (in_array(strtoupper($value), $null_values, true)) {
        return null;
    }

    return $value;
}

function pps_normalize_header($value): string
{
    $value = trim((string) $value);

    // ลบช่องว่างและอักขระควบคุม
    $value = preg_replace('/[\x00-\x1F\x7F]/u', '', $value);
    $value = preg_replace('/\s+/u', '', $value);

    return mb_strtolower($value, 'UTF-8');
}

function pps_excel_serial_to_datetime($value): ?DateTime
{
    if (!is_numeric($value)) {
        return null;
    }

    $serial = (float) $value;

    if ($serial <= 0) {
        return null;
    }

    $days = (int) floor($serial);
    $seconds = (int) round(($serial - $days) * 86400);

    $date = new DateTime('1899-12-30 00:00:00');
    $date->modify('+' . $days . ' days');
    $date->modify('+' . $seconds . ' seconds');

    return $date;
}

function pps_parse_date($value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }

    try {
        if (is_numeric($value)) {
            $date = pps_excel_serial_to_datetime($value);

            return $date
                ? $date->format('Y-m-d')
                : null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $formats = [
            'Y-m-d',
            'd/m/Y',
            'd-m-Y',
            'd.m.Y',
            'j/n/Y',
            'j-n-Y',
        ];

        foreach ($formats as $format) {
            $date = DateTime::createFromFormat($format, $value);

            if ($date instanceof DateTime) {
                return $date->format('Y-m-d');
            }
        }

        $timestamp = strtotime($value);

        if ($timestamp !== false) {
            return date('Y-m-d', $timestamp);
        }
    } catch (Throwable $e) {
        return null;
    }

    return null;
}

function pps_parse_datetime($value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }

    try {
        if (is_numeric($value)) {
            $date = pps_excel_serial_to_datetime($value);

            return $date
                ? $date->format('Y-m-d H:i:s')
                : null;
        }

        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $formats = [
            'Y-m-d H:i:s',
            'Y-m-d H:i',
            'd/m/Y H:i:s',
            'd/m/Y H:i',
            'd-m-Y H:i:s',
            'd-m-Y H:i',
            'j/n/Y H:i',
        ];

        foreach ($formats as $format) {
            $date = DateTime::createFromFormat($format, $value);

            if ($date instanceof DateTime) {
                return $date->format('Y-m-d H:i:s');
            }
        }

        $timestamp = strtotime($value);

        if ($timestamp !== false) {
            return date('Y-m-d H:i:s', $timestamp);
        }
    } catch (Throwable $e) {
        return null;
    }

    return null;
}

function pps_parse_decimal($value): ?float
{
    if ($value === null || $value === '') {
        return null;
    }

    if (is_numeric($value)) {
        return (float) $value;
    }

    $value = str_replace([',', ' '], '', trim((string) $value));

    if ($value === '' || !is_numeric($value)) {
        return null;
    }

    return (float) $value;
}

function pps_parse_boolean($value, array $true_values, array $false_values): ?int
{
    $value = pps_clean_value($value);

    if ($value === null) {
        return null;
    }

    $normalized = mb_strtolower(trim($value), 'UTF-8');

    foreach ($true_values as $true_value) {
        if ($normalized === mb_strtolower($true_value, 'UTF-8')) {
            return 1;
        }
    }

    foreach ($false_values as $false_value) {
        if ($normalized === mb_strtolower($false_value, 'UTF-8')) {
            return 0;
        }
    }

    return null;
}

function pps_get_cell(
    array $row,
    array $header_map,
    array $aliases
) {
    foreach ($aliases as $alias) {
        $normalized_alias = pps_normalize_header($alias);

        if (isset($header_map[$normalized_alias])) {
            $column_index = $header_map[$normalized_alias];

            return $row[$column_index] ?? null;
        }
    }

    return null;
}

function pps_create_source_key(array $record, int $row_no): string
{
    if (!empty($record['noti_no'])) {
        return 'NOTI:' . mb_strtoupper($record['noti_no'], 'UTF-8');
    }

    if (!empty($record['pir_no'])) {
        return 'PIR:' . mb_strtoupper($record['pir_no'], 'UTF-8');
    }

    if (
        !empty($record['vessel_registration_no']) &&
        !empty($record['berth_date'])
    ) {
        return implode('|', [
            'REG',
            mb_strtoupper($record['vessel_registration_no'], 'UTF-8'),
            $record['berth_date'],
            mb_strtoupper($record['psm_port'] ?? '', 'UTF-8'),
        ]);
    }

    if (!empty($record['vessel_name']) && !empty($record['berth_date'])) {
        return implode('|', [
            'VESSEL',
            mb_strtoupper($record['vessel_name'], 'UTF-8'),
            $record['berth_date'],
            mb_strtoupper($record['psm_port'] ?? '', 'UTF-8'),
        ]);
    }

    return 'ROW:' . $row_no;
}

/*
|--------------------------------------------------------------------------
| Load batch
|--------------------------------------------------------------------------
*/

$stmt = $database->prepare(
    "SELECT *
     FROM pps_import_batches
     WHERE id = ?
     LIMIT 1"
);

$stmt->execute([$batch_id]);

$batch = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$batch) {
    $_SESSION['message'] = t('pps', 'batch_not_found');
    redirect_to(url_for('/pps/batches/index.php'));
}

if ($batch['status'] === 'PROCESSING') {
    $_SESSION['message'] = t('pps', 'batch_already_processing');

    redirect_to(
        url_for('/pps/batches/view.php?id=' . $batch_id)
    );
}

$file_path = PRIVATE_PATH
    . '/uploads/pps/'
    . $batch['stored_filename'];

if (
    empty($batch['stored_filename']) ||
    !is_file($file_path)
) {
    $stmt = $database->prepare(
        "UPDATE pps_import_batches
         SET status = 'FAILED',
             error_message = ?,
             error_count = 1,
             completed_at = NOW()
         WHERE id = ?"
    );

    $stmt->execute([
        t('pps', 'stored_file_not_found'),
        $batch_id,
    ]);

    $_SESSION['message'] = t('pps', 'stored_file_not_found');

    redirect_to(
        url_for('/pps/batches/view.php?id=' . $batch_id)
    );
}

/*
|--------------------------------------------------------------------------
| Mark batch as processing
|--------------------------------------------------------------------------
*/

$stmt = $database->prepare(
    "UPDATE pps_import_batches
     SET status = 'PROCESSING',
         error_message = NULL,
         completed_at = NULL
     WHERE id = ?"
);

$stmt->execute([$batch_id]);

try {
    /*
    |--------------------------------------------------------------------------
    | Read Excel
    |--------------------------------------------------------------------------
    */

    $xlsx = SimpleXLSX::parse($file_path);

    if (!$xlsx) {
        throw new RuntimeException(
            SimpleXLSX::parseError()
        );
    }

    $rows = $xlsx->rows();

    if (count($rows) < 2) {
        throw new RuntimeException(
            t('pps', 'excel_has_no_data')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Build header map
    |--------------------------------------------------------------------------
    */

    $header_row = $rows[0];
    $header_map = [];

    foreach ($header_row as $column_index => $header_value) {
        $normalized_header = pps_normalize_header($header_value);

        if ($normalized_header !== '') {
            $header_map[$normalized_header] = $column_index;
        }
    }

    $required_headers = [
        'ชื่อเรือที่เข้าเทียบท่า',
        'สินค้าประมง',
        'ชนิดสัตว์น้ำ',
        'ปริมาณ(KGM)',
    ];

    $missing_headers = [];

    foreach ($required_headers as $required_header) {
        if (!isset($header_map[pps_normalize_header($required_header)])) {
            $missing_headers[] = $required_header;
        }
    }

    if (!empty($missing_headers)) {
        throw new RuntimeException(
            t('pps', 'missing_required_columns')
            . ': '
            . implode(', ', $missing_headers)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Convert rows and group port calls
    |--------------------------------------------------------------------------
    */

    $groups = [];
    $total_data_rows = 0;
    $skipped_rows = 0;

    for ($index = 1; $index < count($rows); $index++) {
        $row = $rows[$index];
        $excel_row_no = $index + 1;

        $vessel_name = pps_clean_value(
            pps_get_cell(
                $row,
                $header_map,
                ['ชื่อเรือที่เข้าเทียบท่า', 'ชื่อเรือ']
            )
        );

        $noti_no = pps_clean_value(
            pps_get_cell(
                $row,
                $header_map,
                ['NOTI NO', 'NOTINO', 'NOTI']
            )
        );

        $pir_no = pps_clean_value(
            pps_get_cell(
                $row,
                $header_map,
                ['PIR NO', 'PIRNO', 'PIR']
            )
        );

        $species_name = pps_clean_value(
            pps_get_cell(
                $row,
                $header_map,
                ['ชนิดสัตว์น้ำ']
            )
        );

        $fishery_product = pps_clean_value(
            pps_get_cell(
                $row,
                $header_map,
                ['สินค้าประมง']
            )
        );

        $quantity_kg = pps_parse_decimal(
            pps_get_cell(
                $row,
                $header_map,
                [
                    'ปริมาณ (KGM)',
                    'ปริมาณ(KGM)',
                    'ปริมาณ',
                ]
            )
        );

        /*
         * ข้ามแถวว่างทั้งหมด
         */
        if (
            $vessel_name === null &&
            $noti_no === null &&
            $pir_no === null &&
            $species_name === null &&
            $fishery_product === null &&
            $quantity_kg === null
        ) {
            $skipped_rows++;
            continue;
        }

        $total_data_rows++;

        $port_call = [
            'import_batch_id' => $batch_id,
            'source_row_no' => $excel_row_no,

            'eta_at' => pps_parse_datetime(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['วัน-เวลาที่คาดว่าจะถึง', 'วันเวลาที่คาดว่าจะถึง']
                )
            ),

            'inspection_office' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['ด่านตรวจสัตว์น้ำ', 'ด่านตรวจสตว์น้ำ']
                )
            ),

            'vessel_name' => $vessel_name,

            'arep_date' => pps_parse_date(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['วันที่ยื่น AREP']
                )
            ),

            'psm_port' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['ท่าเทียบเรือ (ท่าเรือ PSM)', 'ท่าเทียบเรือ']
                )
            ),

            'post_inspection_port' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['ท่าหลังตรวจเรือ']
                )
            ),

            'has_cargo' => pps_parse_boolean(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['มีสินค้า/ไม่มี']
                ),
                ['มีสินค้า', 'มี', 'yes', 'y', '1'],
                ['ไม่มีสินค้า', 'ไม่มี', 'no', 'n', '0']
            ),

            'will_unload' => pps_parse_boolean(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['ขนสินค้า/ไม่ขน']
                ),
                ['ขนสินค้า', 'ขน', 'yes', 'y', '1'],
                ['ไม่ขนสินค้า', 'ไม่ขน', 'no', 'n', '0']
            ),

            'berth_date' => pps_parse_date(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['วันที่เข้าเทียบท่า']
                )
            ),

            'departure_date' => pps_parse_date(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['วันที่เรือออกจากท่า']
                )
            ),

            'vessel_flag' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['ธงเรือเข้าเทียบท่า', 'ธงเรือ']
                )
            ),

            'vessel_type' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['ประเภทเรือเข้าเทียบ', 'ประเภทเรือ']
                )
            ),

            'vessel_registration_no' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['ทะเบียนเรือเข้าเทียบท่า', 'ทะเบียนเรือ']
                )
            ),

            'gross_tonnage' => pps_parse_decimal(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['ขนาด (GT)', 'ขนาด(GT)', 'GT']
                )
            ),

            'imo_no' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['IMO']
                )
            ),

            'call_sign' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['Call Sign', 'CALLSIGN']
                )
            ),

            'vessel_owner' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['เจ้าของเรือ']
                )
            ),

            'last_port' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['Last port', 'LASTPORT']
                )
            ),

            'last_port_state' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['Last Port State', 'LASTPORTSTATE']
                )
            ),

            'last_port_date' => pps_parse_date(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['วันที่จอดครั้งสุดท้าย']
                )
            ),

            'noti_no' => $noti_no,
            'pir_no' => $pir_no,

            'berth_decision' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['ผลการพิจารณาเทียบท่า']
                )
            ),

            'berth_decision_reason' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['เหตุผลของผลการเทียบท่า']
                )
            ),

            'pir_decision' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['ผลการพิจารณา (ใน PIR ข้อที่ 57)']
                )
            ),

            'unloading_denial_reason' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['เหตุผลของผลการไม่อนุญาตขนถ่าย']
                )
            ),

            'officer_findings' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['สิ่งที่ตรวจพบ/ข้อคิดเห็นของเจ้าหน้าที่']
                )
            ),

            'unloading_start_date' => pps_parse_date(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['วันที่เริ่มขนถ่าย']
                )
            ),

            'unloading_end_date' => pps_parse_date(
                pps_get_cell(
                    $row,
                    $header_map,
                    ['วันที่สิ้นสุดการขนถ่าย']
                )
            ),

            'movement_type' => pps_clean_value(
                pps_get_cell(
                    $row,
                    $header_map,
                    [
                        'IMPORT/TRANSIT',
                        'ประเภทการนำเข้า',
                        'รูปแบบการนำเข้า',
                    ]
                )
            ),
        ];

        $source_key = pps_create_source_key(
            $port_call,
            $excel_row_no
        );

        $port_call['source_key'] = $source_key;

        $port_call['source_hash'] = hash(
            'sha256',
            json_encode(
                $port_call,
                JSON_UNESCAPED_UNICODE
            )
        );

        if (!isset($groups[$source_key])) {
            $groups[$source_key] = [
                'port_call' => $port_call,
                'items' => [],
            ];
        }

        $value_amount = pps_parse_decimal(
            pps_get_cell(
                $row,
                $header_map,
                ['มูลค่า', 'มูลค่า (บาท)', 'มูลค่า(บาท)']
            )
        );

        /*
         * เพิ่มรายการสัตว์น้ำเมื่อมีข้อมูล detail อย่างน้อยหนึ่งช่อง
         */
        if (
            $fishery_product !== null ||
            $species_name !== null ||
            $quantity_kg !== null ||
            $value_amount !== null
        ) {
            $line_no = count($groups[$source_key]['items']) + 1;

            $item = [
                'source_row_no' => $excel_row_no,
                'line_no' => $line_no,
                'fishery_product' => $fishery_product,
                'species_name' => $species_name,
                'quantity_kg' => $quantity_kg,
                'value_amount' => $value_amount,
            ];

            $item['source_hash'] = hash(
                'sha256',
                json_encode(
                    $item,
                    JSON_UNESCAPED_UNICODE
                )
            );

            $groups[$source_key]['items'][] = $item;
        }
    }

    if (empty($groups)) {
        throw new RuntimeException(
            t('pps', 'no_valid_records')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Save database
    |--------------------------------------------------------------------------
    */

    $database->beginTransaction();

    /*
     * รองรับการกด Retry:
     * ลบเฉพาะข้อมูลเดิมของ Batch นี้ก่อนนำเข้าใหม่
     */
    $stmt = $database->prepare(
        "DELETE FROM pps_catch_items
         WHERE import_batch_id = ?"
    );

    $stmt->execute([$batch_id]);

    $stmt = $database->prepare(
        "DELETE FROM pps_port_calls
         WHERE import_batch_id = ?"
    );

    $stmt->execute([$batch_id]);

    $insert_port_call_sql = "
        INSERT INTO pps_port_calls (
            import_batch_id,
            source_row_no,
            eta_at,
            inspection_office,
            vessel_name,
            arep_date,
            psm_port,
            post_inspection_port,
            has_cargo,
            will_unload,
            berth_date,
            departure_date,
            vessel_flag,
            vessel_type,
            vessel_registration_no,
            gross_tonnage,
            imo_no,
            call_sign,
            vessel_owner,
            last_port,
            last_port_state,
            last_port_date,
            noti_no,
            pir_no,
            berth_decision,
            berth_decision_reason,
            pir_decision,
            unloading_denial_reason,
            officer_findings,
            unloading_start_date,
            unloading_end_date,
            movement_type,
            source_key,
            source_hash,
            created_at,
            updated_at
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
            ?, ?, ?, ?, NOW(), NOW()
        )
    ";

    $insert_port_call_stmt = $database->prepare($insert_port_call_sql);

    $update_port_call_sql = "
        UPDATE pps_port_calls
        SET import_batch_id = ?,
            source_row_no = ?,
            eta_at = ?,
            inspection_office = ?,
            vessel_name = ?,
            arep_date = ?,
            psm_port = ?,
            post_inspection_port = ?,
            has_cargo = ?,
            will_unload = ?,
            berth_date = ?,
            departure_date = ?,
            vessel_flag = ?,
            vessel_type = ?,
            vessel_registration_no = ?,
            gross_tonnage = ?,
            imo_no = ?,
            call_sign = ?,
            vessel_owner = ?,
            last_port = ?,
            last_port_state = ?,
            last_port_date = ?,
            noti_no = ?,
            pir_no = ?,
            berth_decision = ?,
            berth_decision_reason = ?,
            pir_decision = ?,
            unloading_denial_reason = ?,
            officer_findings = ?,
            unloading_start_date = ?,
            unloading_end_date = ?,
            movement_type = ?,
            source_key = ?,
            source_hash = ?,
            updated_at = NOW()
        WHERE id = ?
        LIMIT 1
    ";

    $update_port_call_stmt = $database->prepare($update_port_call_sql);

    $insert_item_sql = "
        INSERT INTO pps_catch_items (
            port_call_id,
            import_batch_id,
            source_row_no,
            line_no,
            fishery_product,
            species_name,
            quantity_kg,
            value_amount,
            source_hash,
            created_at,
            updated_at
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW()
        )
    ";

    $insert_item_stmt = $database->prepare(
        $insert_item_sql
    );

    $inserted_count = 0;
    $updated_count = 0;
    $port_call_count = 0;
    $item_count = 0;

    foreach ($groups as $group) {
        $port_call = $group['port_call'];
        $existing_port_call = null;

        if (!empty($port_call['noti_no'])) {
            $stmt = $database->prepare(
                "SELECT id
                 FROM pps_port_calls
                 WHERE noti_no = ?
                 ORDER BY id DESC
                 LIMIT 1"
            );

            $stmt->execute([$port_call['noti_no']]);
            $existing_port_call = $stmt->fetch(PDO::FETCH_ASSOC);

        } elseif (!empty($port_call['pir_no'])) {
            $stmt = $database->prepare(
                "SELECT id
                 FROM pps_port_calls
                 WHERE pir_no = ?
                 ORDER BY id DESC
                 LIMIT 1"
            );

            $stmt->execute([$port_call['pir_no']]);
            $existing_port_call = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        if ($existing_port_call) {
            $port_call_id = (int) $existing_port_call['id'];

            $update_port_call_stmt->execute([
                $batch_id,
                $port_call['source_row_no'],
                $port_call['eta_at'],
                $port_call['inspection_office'],
                $port_call['vessel_name'],
                $port_call['arep_date'],
                $port_call['psm_port'],
                $port_call['post_inspection_port'],
                $port_call['has_cargo'],
                $port_call['will_unload'],
                $port_call['berth_date'],
                $port_call['departure_date'],
                $port_call['vessel_flag'],
                $port_call['vessel_type'],
                $port_call['vessel_registration_no'],
                $port_call['gross_tonnage'],
                $port_call['imo_no'],
                $port_call['call_sign'],
                $port_call['vessel_owner'],
                $port_call['last_port'],
                $port_call['last_port_state'],
                $port_call['last_port_date'],
                $port_call['noti_no'],
                $port_call['pir_no'],
                $port_call['berth_decision'],
                $port_call['berth_decision_reason'],
                $port_call['pir_decision'],
                $port_call['unloading_denial_reason'],
                $port_call['officer_findings'],
                $port_call['unloading_start_date'],
                $port_call['unloading_end_date'],
                $port_call['movement_type'],
                $port_call['source_key'],
                $port_call['source_hash'],
                $port_call_id,
            ]);

            $stmt = $database->prepare(
                "DELETE FROM pps_catch_items
                 WHERE port_call_id = ?"
            );

            $stmt->execute([$port_call_id]);

            $updated_count++;

        } else {
            $insert_port_call_stmt->execute([
                $batch_id,
                $port_call['source_row_no'],
                $port_call['eta_at'],
                $port_call['inspection_office'],
                $port_call['vessel_name'],
                $port_call['arep_date'],
                $port_call['psm_port'],
                $port_call['post_inspection_port'],
                $port_call['has_cargo'],
                $port_call['will_unload'],
                $port_call['berth_date'],
                $port_call['departure_date'],
                $port_call['vessel_flag'],
                $port_call['vessel_type'],
                $port_call['vessel_registration_no'],
                $port_call['gross_tonnage'],
                $port_call['imo_no'],
                $port_call['call_sign'],
                $port_call['vessel_owner'],
                $port_call['last_port'],
                $port_call['last_port_state'],
                $port_call['last_port_date'],
                $port_call['noti_no'],
                $port_call['pir_no'],
                $port_call['berth_decision'],
                $port_call['berth_decision_reason'],
                $port_call['pir_decision'],
                $port_call['unloading_denial_reason'],
                $port_call['officer_findings'],
                $port_call['unloading_start_date'],
                $port_call['unloading_end_date'],
                $port_call['movement_type'],
                $port_call['source_key'],
                $port_call['source_hash'],
            ]);

            $port_call_id = (int) $database->lastInsertId();
            $inserted_count++;
        }

        $port_call_count++;

        foreach ($group['items'] as $item) {
            $insert_item_stmt->execute([
                $port_call_id,
                $batch_id,
                $item['source_row_no'],
                $item['line_no'],
                $item['fishery_product'],
                $item['species_name'],
                $item['quantity_kg'],
                $item['value_amount'],
                $item['source_hash'],
            ]);

            $item_count++;
        }
    }

    $stmt = $database->prepare(
        "UPDATE pps_import_batches
         SET total_rows = ?,
             port_call_count = ?,
             item_count = ?,
             inserted_count = ?,
             updated_count = ?,
             skipped_count = ?,
             error_count = 0,
             status = 'COMPLETED',
             error_message = NULL,
             completed_at = NOW()
         WHERE id = ?"
    );

    $stmt->execute([
        $total_data_rows,
        $port_call_count,
        $item_count,
        $inserted_count,
        $updated_count,
        $skipped_rows,
        $batch_id,
    ]);

    $database->commit();

    Audit::log(
        'PPS_IMPORT_PROCESS',
        'pps_import_batches',
        $batch_id,
        sprintf(
            'PPS batch processed: %d inserted, %d updated, %d items',
            $inserted_count,
            $updated_count,
            $item_count
        )
    );

    $_SESSION['message'] = t('pps', 'process_success');

    redirect_to(
        url_for('/pps/batches/view.php?id=' . $batch_id)
    );

} catch (Throwable $e) {
    if ($database->inTransaction()) {
        $database->rollBack();
    }

    error_log(
        'PPS batch ' . $batch_id . ': ' . $e->getMessage()
    );

    try {
        $stmt = $database->prepare(
            "UPDATE pps_import_batches
             SET status = 'FAILED',
                 error_count = 1,
                 error_message = ?,
                 completed_at = NOW()
             WHERE id = ?"
        );

        $stmt->execute([
            $e->getMessage(),
            $batch_id,
        ]);
    } catch (Throwable $update_error) {
        error_log($update_error->getMessage());
    }

    Audit::log(
        'PPS_IMPORT_FAILED',
        'pps_import_batches',
        $batch_id,
        'PPS batch processing failed: ' . $e->getMessage()
    );

    $_SESSION['message'] = t('pps', 'process_failed');

    redirect_to(
        url_for('/pps/batches/view.php?id=' . $batch_id)
    );
}