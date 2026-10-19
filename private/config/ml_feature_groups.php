<?php

return [
    'notification' => [
        'label_key' => 'feature_group_notification',
        'description' => 'ข้อมูลใบแจ้งและเวลาของ assessment event ที่ใช้เป็นบริบทของแต่ละ record',
        'features' => [
            ['code' => 'activity_type', 'label_key' => 'feature_activity_type', 'type' => 'categorical', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0, 'help_text' => 'ประเภทกิจกรรมของใบแจ้ง เช่น TRANSSHIPMENT, LANDING หรือ ICE_SUPPLY'],
            ['code' => 'notification_month', 'label_key' => 'feature_notification_month', 'type' => 'count', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0, 'help_text' => 'เดือนของวันที่ใบแจ้ง'],
            ['code' => 'day_of_year', 'label_key' => 'feature_day_of_year', 'type' => 'count', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0, 'help_text' => 'วันลำดับที่ของปีจากวันที่ใบแจ้ง'],
            ['code' => 'day_of_month', 'label_key' => 'feature_day_of_month', 'type' => 'count', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0, 'help_text' => 'วันที่ของเดือนจากวันที่ใบแจ้ง'],
            ['code' => 'notification_day_of_week', 'label_key' => 'feature_notification_day_of_week', 'type' => 'count', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0, 'help_text' => 'วันในสัปดาห์ของวันที่ใบแจ้ง'],
            ['code' => 'notification_hour', 'label_key' => 'feature_notification_hour', 'type' => 'count', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0, 'help_text' => 'ชั่วโมงของเวลาใบแจ้ง'],
            ['code' => 'has_vessel_master', 'label_key' => 'feature_has_vessel_master', 'type' => 'flag', 'required_for_training' => 1, 'participates_in_completeness' => 1, 'nullable' => 0, 'help_text' => 'ระบุว่าใบแจ้งถูกเชื่อมกับ Vessel Master หรือไม่'],
        ],
    ],
    'dqf' => [
        'label_key' => 'feature_group_dqf',
        'description' => 'ข้อมูลคุณภาพข้อมูลเรือ (DQF) ของเรือที่เชื่อมกับใบแจ้ง',
        'features' => [
            ['code' => 'dqf_high_count', 'label_key' => 'feature_dqf_high_count', 'type' => 'count', 'help_text' => 'จำนวน DQF ระดับ HIGH ของเรือ'],
            ['code' => 'dqf_warn_count', 'label_key' => 'feature_dqf_warn_count', 'type' => 'count', 'help_text' => 'จำนวน DQF ระดับ WARN ของเรือ'],
            ['code' => 'dqf_total_count', 'label_key' => 'feature_dqf_total_count', 'type' => 'count', 'help_text' => 'จำนวน DQF ทั้งหมดของเรือ'],
            ['code' => 'dqf_high_flag', 'label_key' => 'feature_dqf_high_flag', 'type' => 'flag', 'help_text' => 'บ่งชี้ว่ามี DQF ระดับ HIGH อย่างน้อยหนึ่งรายการ'],
            ['code' => 'dqf_warn_flag', 'label_key' => 'feature_dqf_warn_flag', 'type' => 'flag', 'help_text' => 'บ่งชี้ว่ามี DQF ระดับ WARN อย่างน้อยหนึ่งรายการ'],
        ],
    ],
    'cc' => [
        'label_key' => 'feature_group_cc',
        'description' => 'ข้อมูลผู้รับผิดชอบต่อเนื้อหา (CC) ที่เชื่อมกับใบแจ้ง',
        'features' => [
            ['code' => 'cc_count', 'label_key' => 'feature_cc_count', 'type' => 'count', 'help_text' => 'จำนวนรายการ CC ที่เชื่อมกับใบแจ้ง'],
            ['code' => 'cc_multiple_flag', 'label_key' => 'feature_cc_multiple_flag', 'type' => 'flag', 'help_text' => 'บ่งชี้ว่ามี CC มากกว่าหนึ่งรายการ'],
        ],
    ],
    'species' => [
        'label_key' => 'feature_group_species',
        'description' => 'ข้อมูลชนิดสัตว์น้ำที่ประกาศในใบแจ้ง',
        'features' => [
            ['code' => 'species_count', 'label_key' => 'feature_species_count', 'type' => 'count', 'help_text' => 'จำนวนชนิดสัตว์น้ำที่ประกาศ'],
            ['code' => 'species_multiple_flag', 'label_key' => 'feature_species_multiple_flag', 'type' => 'flag', 'help_text' => 'บ่งชี้ว่ามีชนิดสัตว์น้ำมากกว่าหนึ่งชนิด'],
            ['code' => 'species_missing_flag', 'label_key' => 'feature_species_missing_flag', 'type' => 'flag', 'help_text' => 'บ่งชี้ว่าไม่มีข้อมูลชนิดสัตว์น้ำสำหรับใบแจ้ง'],
        ],
    ],
    'preliminary_weight' => [
        'label_key' => 'feature_group_preliminary_weight',
        'description' => 'ข้อมูลน้ำหนักเบื้องต้นและผลต่างน้ำหนักของใบแจ้ง',
        'features' => [
            ['code' => 'has_preliminary_weight', 'label_key' => 'feature_has_preliminary_weight', 'type' => 'flag', 'help_text' => 'ระบุว่ามีการบันทึกน้ำหนักเบื้องต้นแล้วหรือไม่'],
            ['code' => 'estimated_weight_kg', 'label_key' => 'feature_estimated_weight_kg', 'type' => 'amount', 'help_text' => 'น้ำหนักประเมินที่บันทึกในขั้นตอนน้ำหนักเบื้องต้น'],
            ['code' => 'excess_weight_kg', 'label_key' => 'feature_excess_weight_kg', 'type' => 'amount', 'help_text' => 'ผลต่างน้ำหนักที่คำนวณจากน้ำหนักประเมินเทียบกับน้ำหนัก CC'],
            ['code' => 'excess_percent', 'label_key' => 'feature_excess_percent', 'type' => 'percentage', 'help_text' => 'เปอร์เซ็นต์ผลต่างน้ำหนักที่คำนวณจากน้ำหนักเบื้องต้น'],
            ['code' => 'weight_excess_over_5_flag', 'label_key' => 'feature_weight_excess_over_5_flag', 'type' => 'flag', 'help_text' => 'บ่งชี้ว่าผลต่างน้ำหนักเกิน 5%'],
            ['code' => 'weight_excess_over_10_flag', 'label_key' => 'feature_weight_excess_over_10_flag', 'type' => 'flag', 'help_text' => 'บ่งชี้ว่าผลต่างน้ำหนักเกิน 10%'],
        ],
    ],
    'port' => [
        'label_key' => 'feature_group_port',
        'description' => 'ข้อมูลท่าเรือที่ประกาศในใบแจ้ง',
        'features' => [
            ['code' => 'declared_port_count', 'label_key' => 'feature_declared_port_count', 'type' => 'count', 'help_text' => 'จำนวนท่าเรือที่ประกาศในใบแจ้ง'],
            ['code' => 'multiple_port_flag', 'label_key' => 'feature_multiple_port_flag', 'type' => 'flag', 'help_text' => 'บ่งชี้ว่ามีท่าเรือมากกว่าหนึ่งแห่ง'],
        ],
    ],
    'importer' => [
        'label_key' => 'feature_group_importer',
        'description' => 'ข้อมูลผู้นำเข้าที่เชื่อมกับน้ำหนักเบื้องต้นของใบแจ้ง',
        'features' => [
            ['code' => 'importer_count', 'label_key' => 'feature_importer_count', 'type' => 'count', 'help_text' => 'จำนวนผู้นำเข้าที่เชื่อมกับใบแจ้ง'],
            ['code' => 'multiple_importer_flag', 'label_key' => 'feature_multiple_importer_flag', 'type' => 'flag', 'help_text' => 'บ่งชี้ว่ามีผู้นำเข้ามากกว่าหนึ่งราย'],
        ],
    ],
    'historical_behaviour' => [
        'label_key' => 'feature_group_historical_behaviour',
        'description' => 'ข้อมูลย้อนหลังก่อน assessment event ปัจจุบันของเรือ',
        'features' => [
            ['code' => 'is_first_entry', 'label_key' => 'feature_is_first_entry', 'type' => 'flag', 'help_text' => 'บ่งชี้ว่าใบแจ้งนี้เป็น event แรกของเรือหรือไม่'],
            ['code' => 'previous_entry_count', 'label_key' => 'feature_previous_entry_count', 'type' => 'count', 'help_text' => 'จำนวน event ก่อนหน้าของเรือ'],
            ['code' => 'entry_count_7d', 'label_key' => 'feature_entry_count_7d', 'type' => 'count', 'help_text' => 'จำนวน event ของเรือใน 7 วันก่อนหน้า'],
            ['code' => 'entry_count_30d', 'label_key' => 'feature_entry_count_30d', 'type' => 'count', 'help_text' => 'จำนวน event ของเรือใน 30 วันก่อนหน้า'],
            ['code' => 'entry_count_90d', 'label_key' => 'feature_entry_count_90d', 'type' => 'count', 'help_text' => 'จำนวน event ของเรือใน 90 วันก่อนหน้า'],
            ['code' => 'days_since_previous_entry', 'label_key' => 'feature_days_since_previous_entry', 'type' => 'days', 'help_text' => 'จำนวนวันห่างจาก event ก่อนหน้าของเรือ'],
            ['code' => 'last_port_of_entry', 'label_key' => 'feature_last_port_of_entry', 'type' => 'categorical', 'help_text' => 'ท่าเรือล่าสุดที่บันทึกก่อน event ปัจจุบัน'],
            ['code' => 'annual_species_diversity', 'label_key' => 'feature_annual_species_diversity', 'type' => 'count', 'help_text' => 'จำนวนชนิดสัตว์น้ำที่แตกต่างกันของเรือใน 12 เดือนก่อนหน้า'],
            ['code' => 'historical_port_mismatch_count', 'label_key' => 'feature_historical_port_mismatch_count', 'type' => 'count', 'help_text' => 'จำนวน event ก่อนหน้าที่ข้อมูลท่าเรือตรงกันไม่สอดคล้อง'],
            ['code' => 'historical_port_mismatch_rate', 'label_key' => 'feature_historical_port_mismatch_rate', 'type' => 'percentage', 'help_text' => 'อัตราส่วนของ event ก่อนหน้าที่ท่าเรือไม่สอดคล้อง'],
            ['code' => 'historical_weight_mismatch_rate', 'label_key' => 'feature_historical_weight_mismatch_rate', 'type' => 'percentage', 'help_text' => 'อัตราส่วนของ event ก่อนหน้าที่มีความคลาดเคลื่อนของน้ำหนัก'],
        ],
    ],
    'supply_chain_behaviour' => [
        'label_key' => 'feature_group_supply_chain_behaviour',
        'description' => 'โครงสร้างห่วงโซ่อุปทานและความสัมพันธ์ระหว่างผู้นำเข้ากับท่าเรือย้อนหลัง',
        'features' => [
            ['code' => 'historical_importer_count', 'label_key' => 'feature_historical_importer_count', 'type' => 'count', 'help_text' => 'จำนวนผู้นำเข้าที่แตกต่างกันใน event ก่อนหน้า'],
            ['code' => 'historical_port_count', 'label_key' => 'feature_historical_port_count', 'type' => 'count', 'help_text' => 'จำนวนท่าเรือที่แตกต่างกันใน event ก่อนหน้า'],
            ['code' => 'historical_importer_port_pair_count', 'label_key' => 'feature_historical_importer_port_pair_count', 'type' => 'count', 'help_text' => 'จำนวนคู่ผู้นำเข้าและท่าเรือที่แตกต่างกันใน event ก่อนหน้า'],
            ['code' => 'primary_importer_share', 'label_key' => 'feature_primary_importer_share', 'type' => 'percentage', 'help_text' => 'สัดส่วน event ของผู้นำเข้าหลักเทียบกับประวัติทั้งหมด'],
            ['code' => 'primary_port_share', 'label_key' => 'feature_primary_port_share', 'type' => 'percentage', 'help_text' => 'สัดส่วน event ของท่าเรือหลักเทียบกับประวัติทั้งหมด'],
        ],
    ],
    'compliance' => [
        'label_key' => 'feature_group_compliance',
        'description' => 'ประวัติการปฏิบัติตามข้อกำหนดก่อน assessment event ปัจจุบัน',
        'features' => [
            ['code' => 'compliance_total_before_notification', 'label_key' => 'feature_compliance_total_before_notification', 'type' => 'count', 'help_text' => 'จำนวนบันทึก compliance ทั้งหมดก่อนใบแจ้งนี้'],
            ['code' => 'legal_violation_count_12m', 'label_key' => 'feature_legal_violation_count_12m', 'type' => 'count', 'help_text' => 'จำนวนการละเมิดทางกฎหมายใน 12 เดือนก่อนหน้า'],
            ['code' => 'legal_violation_count_24m', 'label_key' => 'feature_legal_violation_count_24m', 'type' => 'count', 'help_text' => 'จำนวนการละเมิดทางกฎหมายใน 24 เดือนก่อนหน้า'],
            ['code' => 'administrative_action_count_12m', 'label_key' => 'feature_administrative_action_count_12m', 'type' => 'count', 'help_text' => 'จำนวนมาตรการทางธุรการใน 12 เดือนก่อนหน้า'],
            ['code' => 'abnormal_event_count_6m', 'label_key' => 'feature_abnormal_event_count_6m', 'type' => 'count', 'help_text' => 'จำนวนเหตุการณ์ผิดปกติใน 6 เดือนก่อนหน้า'],
            ['code' => 'abnormal_event_count_12m', 'label_key' => 'feature_abnormal_event_count_12m', 'type' => 'count', 'help_text' => 'จำนวนเหตุการณ์ผิดปกติใน 12 เดือนก่อนหน้า'],
            ['code' => 'rejected_count_12m', 'label_key' => 'feature_rejected_count_12m', 'type' => 'count', 'help_text' => 'จำนวนรายการที่ถูกปฏิเสธใน 12 เดือนก่อนหน้า'],
            ['code' => 'port_entry_denied_count_24m', 'label_key' => 'feature_port_entry_denied_count_24m', 'type' => 'count', 'help_text' => 'จำนวนครั้งที่ถูกปฏิเสธการเข้าเทียบท่าใน 24 เดือนก่อนหน้า'],
            ['code' => 'inspection_refused_count_12m', 'label_key' => 'feature_inspection_refused_count_12m', 'type' => 'count', 'help_text' => 'จำนวนครั้งที่ปฏิเสธการตรวจสอบใน 12 เดือนก่อนหน้า'],
            ['code' => 'license_revoked_count_24m', 'label_key' => 'feature_license_revoked_count_24m', 'type' => 'count', 'help_text' => 'จำนวนครั้งที่ใบอนุญาตถูกเพิกถอนใน 24 เดือนก่อนหน้า'],
            ['code' => 'vessel_detained_count_24m', 'label_key' => 'feature_vessel_detained_count_24m', 'type' => 'count', 'help_text' => 'จำนวนครั้งที่เรือถูกกักกันใน 24 เดือนก่อนหน้า'],
            ['code' => 'days_since_last_compliance', 'label_key' => 'feature_days_since_last_compliance', 'type' => 'days', 'help_text' => 'จำนวนวันห่างจากบันทึก compliance ล่าสุดก่อนใบแจ้ง'],
        ],
    ],
];
