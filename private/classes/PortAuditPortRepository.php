<?php

class PortAuditPortRepository
{
    public const PORT_MASTER_PROVINCE_ID = 53;

    private const COLUMNS = 'id, create_date, name, province_id, amphur_id, port_lat, port_lon,
        date_expire, license_no, pipo_center_id, port_license_type, usedat, active, cancelled, aborted';

    private PDO $database;

    public function __construct(PDO $database)
    {
        if (!defined('APP_ENV') || APP_ENV !== 'development') {
            throw new RuntimeException('Port audit access is available only in development.');
        }
        $this->database = $database;
    }

    public static function connect(): self
    {
        require_once __DIR__ . '/../database/PortAuditDatabase.php';
        return new self(PortAuditDatabase::connect());
    }

    public function findById(int|string $id): ?array
    {
        $id = $this->validateId($id);
        $statement = $this->database->prepare('SELECT ' . self::COLUMNS . ' FROM pipo_port WHERE id = :id');
        $statement->execute([':id' => $id]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findForImportById(int|string $id): ?array
    {
        $statement = $this->database->prepare(
            'SELECT p.id, p.name, p.license_no, p.province_id, p.usedat,
                    province.name AS province_name, amphur.name AS district_name,
                    pipo_center.name AS pipo_center_name, port_type.type AS port_type_name
             FROM pipo_port p
             LEFT JOIN province ON p.province_id = province.id
             LEFT JOIN amphur ON p.amphur_id = amphur.id AND p.province_id = amphur.province_id
             LEFT JOIN pipo_center ON p.pipo_center_id = pipo_center.id
             LEFT JOIN port_type ON p.port_license_type = port_type.id
             WHERE p.id = :id'
        );
        $statement->execute([':id' => $this->validateId($id)]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public function findByLicenseNo(string $licenseNo): array
    {
        $statement = $this->database->prepare(
            'SELECT ' . self::COLUMNS . ' FROM pipo_port WHERE license_no = :license_no ORDER BY id'
        );
        $statement->execute([':license_no' => $licenseNo]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function searchByName(string $name, int $limit, int $offset = 0): array
    {
        $this->validatePagination($limit, $offset);
        $statement = $this->database->prepare(
            "SELECT " . self::COLUMNS . " FROM pipo_port WHERE name LIKE :name ESCAPE '!' ORDER BY id LIMIT :limit OFFSET :offset"
        );
        $statement->bindValue(':name', '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $name) . '%', PDO::PARAM_STR);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPage(int $limit, int $offset = 0): array
    {
        $this->validatePagination($limit, $offset);
        $statement = $this->database->prepare(
            'SELECT ' . self::COLUMNS . ' FROM pipo_port ORDER BY id LIMIT :limit OFFSET :offset'
        );
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countRecords(): int
    {
        $statement = $this->database->prepare('SELECT COUNT(*) FROM pipo_port');
        $statement->execute();
        return (int) $statement->fetchColumn();
    }

    public function getPortMasterRows(): array
    {
        $statement = $this->database->prepare(
            'SELECT p.id, p.name, p.license_no, p.province_id, p.usedat,
                    province.name AS province_name, port_type.type AS port_type_name
             FROM pipo_port p
             LEFT JOIN province ON p.province_id = province.id
             LEFT JOIN port_type ON p.port_license_type = port_type.id
             WHERE p.province_id = :province_id
             ORDER BY p.id'
        );
        $statement->bindValue(':province_id', self::PORT_MASTER_PROVINCE_ID, PDO::PARAM_INT);
        $statement->execute();
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    private function validatePagination(int $limit, int $offset): void
    {
        if ($limit < 1 || $offset < 0) {
            throw new InvalidArgumentException('Limit must be positive and offset must be non-negative.');
        }
    }

    private function validateId(int|string $id): string
    {
        $id = (string) $id;
        if (!ctype_digit($id) || trim($id, '0') === '') {
            throw new InvalidArgumentException('Port ID must be a positive integer.');
        }
        return $id;
    }
}
