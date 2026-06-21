<?php

class VesselMaster extends ActiveRecord
{
    protected static string $table_name = 'vessel_master';

    public static function find_with_country()
    {
        $sql = "SELECT v.*, c.country_name_en
                FROM vessel_master v
                LEFT JOIN ref_countries c
                ON v.flag_state_id = c.id";

        $stmt = self::$database->query($sql);
        return $stmt->fetchAll();
    }
}
