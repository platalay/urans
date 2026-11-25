<?php

class ElicensePortRepository
{
    private PDO $database;

    public function __construct(PDO $database)
    {
        $this->database = $database;
    }

    public static function connect(): self
    {
        require_once __DIR__ . '/../database/ElicenseDatabase.php';
        return new self(ElicenseDatabase::connect());
    }

    public function findByLicenseNo(string $licenseNo): array
    {
        if (trim($licenseNo) === '') {
            throw new InvalidArgumentException('License number must not be blank.');
        }

        $statement = $this->database->prepare(
            "SELECT license_no, port_name, port_province_id, port_amphur_id, port_tambon_id
             FROM public.elicense_license_port
             WHERE state = 'active' AND license_no = :license_no"
        );
        $statement->execute([':license_no' => $licenseNo]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findForImportByLicenseNo(string $licenseNo): array
    {
        if (trim($licenseNo) === '') {
            throw new InvalidArgumentException('License number must not be blank.');
        }

        $statement = $this->database->prepare(
            "SELECT p.license_no, p.port_moo, p.port_zip,
                    province.name AS province_name, amphur.name AS district_name,
                    tambon.name AS subdistrict_name
             FROM public.elicense_license_port p
             LEFT JOIN public.province ON province.id = p.port_province_id
             LEFT JOIN public.amphur ON amphur.id = p.port_amphur_id AND amphur.province_id = province.id
             LEFT JOIN public.tambon ON tambon.id = p.port_tambon_id AND tambon.amphur_id = amphur.id
             WHERE p.state = 'active' AND p.license_no = :license_no"
        );
        $statement->execute([':license_no' => $licenseNo]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
