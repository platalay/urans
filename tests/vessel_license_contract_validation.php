<?php

define('CONFIG_PATH', dirname(__DIR__) . '/private/config');
require_once dirname(__DIR__) . '/private/classes/NotificationFeatureBuilder.php';
require_once dirname(__DIR__) . '/private/classes/RuleBasedRiskLabelBuilder.php';

function license_contract_assert(bool $condition, string $message): void
{
    if (!$condition) { throw new RuntimeException($message); }
}

class VesselLicenseLabelFixture extends RuleBasedRiskLabelBuilder
{
    protected function fetchNotification(int $notificationId): ?array
    {
        return ['id'=>$notificationId,'vessel_master_id'=>1,'activity_type'=>'TRANSSHIPMENT','notification_date'=>'2026-01-01','notification_time'=>'12:00:00','assessment_datetime'=>'2026-01-01 12:00:00'];
    }

    protected function fetchMlWeightSignal(int $notificationId, string $notificationDate, string $assessmentDateTime): array
    {
        return array_merge($this->weightSignalFromStoredPercent(8.0), ['row_count'=>1,'weight_evidence'=>['source_fields'=>['excess_percent'=>8.0]]]);
    }

    protected function fetchConfiguredRuleSignals(array $notification, string $notificationDate, string $assessmentDateTime): array
    {
        return ['activity_type'=>'TRANSSHIPMENT','has_vessel_master'=>1,'dqf_high_count'=>0,'dqf_warn_count'=>0,'cc_count'=>0,'species_count'=>1,'declared_port_count'=>1];
    }
}

$database = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$database->sqliteCreateFunction('TIMESTAMP', static function ($date, $time) { return $date . ' ' . $time; }, 2);
$database->exec('CREATE TABLE vessel_master (id INTEGER, flag_state_id INTEGER, flag_country TEXT, gross_tonnage_gt NUMERIC, length_m NUMERIC, width_m NUMERIC, data_status TEXT, license_no TEXT)');
$database->exec("INSERT INTO vessel_master VALUES (1,NULL,'MYANMAR',100,30,5,'ACTIVE','LEGACY-TEST')");
$database->exec('CREATE TABLE vessel_licenses (id INTEGER, vessel_id INTEGER, license_no TEXT, is_active INTEGER)');
$database->exec("INSERT INTO vessel_licenses VALUES (1,1,'SYN-LIC-1',1),(2,1,'SYN-LIC-2',1)");
$database->exec('CREATE TABLE notifications (id INTEGER, vessel_master_id INTEGER, activity_type TEXT, notification_date TEXT, notification_time TEXT)');
$database->exec("INSERT INTO notifications VALUES (1,1,'TRANSSHIPMENT','2026-01-01','12:00:00')");
$database->exec('CREATE TABLE vessel_dqf_flag (vessel_id INTEGER, severity TEXT, is_active INTEGER)');
$selected = ['activity_type','notification_month','day_of_year','day_of_month','notification_day_of_week','notification_hour','has_vessel_master','dqf_high_count','dqf_warn_count','dqf_total_count','dqf_high_flag','dqf_warn_flag'];
$builder = new NotificationFeatureBuilder($database);
$contract = $builder->supportedFeatureCodes();
$featuresBefore = $builder->build(1, $selected);
$rules = ['base'=>true,'rb_006_medium'=>true,'rb_006_high'=>true];
$labelBefore = (new VesselLicenseLabelFixture($database))->build(1, $rules, 'EXCLUDE_FROM_LABELLED_DATASET', 'EXCLUDE_FROM_LABELLED_DATASET');
license_contract_assert(($labelBefore['label_value'] ?? '') === 'MEDIUM', 'Baseline label fixture failed.');
foreach ([0,1] as $status) {
    $database->exec('UPDATE vessel_licenses SET is_active=' . $status . ' WHERE id=1');
    $freshBuilder = new NotificationFeatureBuilder($database);
    license_contract_assert($freshBuilder->supportedFeatureCodes() === $contract && $freshBuilder->build(1, $selected) === $featuresBefore, 'License status changed feature contract or feature values.');
    $labelAfter = (new VesselLicenseLabelFixture($database))->build(1, $rules, 'EXCLUDE_FROM_LABELLED_DATASET', 'EXCLUDE_FROM_LABELLED_DATASET');
    license_contract_assert($labelAfter === $labelBefore, 'License status changed existing label result.');
    license_contract_assert($database->query('SELECT license_no FROM vessel_master WHERE id=1')->fetchColumn() === 'LEGACY-TEST', 'Master license changed.');
}
license_contract_assert((int) $database->query('SELECT COUNT(*) FROM vessel_licenses WHERE is_active=1')->fetchColumn() === 2, 'Multiple active fixture failed.');
echo "PASS: actual Feature Builder contract/values and controlled Label Builder outputs unchanged by Active/Inactive; SQLite memory only, no retrain\n";