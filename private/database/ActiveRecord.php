<?php

class ActiveRecord
{
    protected static PDO $database;
    protected static string $table_name = '';
    protected static string $primary_key = 'id';

    public static function set_database(PDO $database): void
    {
        static::$database = $database;
    }

    public static function find_all(): array
    {
        $sql = "SELECT * FROM " . static::$table_name . " ORDER BY id ASC";
        $stmt = static::$database->query($sql);
        return $stmt->fetchAll();
    }

    public static function find_by_id($id): ?array
    {
        $sql = "SELECT * FROM " . static::$table_name . " WHERE " . static::$primary_key . " = :id LIMIT 1";
        $stmt = static::$database->prepare($sql);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $record = $stmt->fetch();
        return $record ?: null;
    }

    public static function create(array $data)
    {
        static::before_create($data);

        $columns = array_keys($data);
        $placeholders = array_map(fn($col) => ':' . $col, $columns);

        $sql = "INSERT INTO " . static::$table_name .
            " (" . implode(',', $columns) . ")
            VALUES (" . implode(',', $placeholders) . ")";

        $stmt = static::$database->prepare($sql);

        foreach ($data as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }

        return $stmt->execute();
    }

    protected static function has_column(string $column): bool
    {
        return property_exists(static::class, 'db_columns')
            && in_array($column, static::$db_columns, true);
    }

    protected static function before_create(array &$data): void
    {
        static::before_update($data);
        if (static::has_column('created_at') && !array_key_exists('created_at', $data)) {
            $data['created_at'] = date('Y-m-d H:i:s');
        }

        if (static::has_column('created_by') && !array_key_exists('created_by', $data)) {
            $data['created_by'] = $_SESSION['user_id'] ?? null;
        }

        if (static::has_column('created_ip') && !array_key_exists('created_ip', $data)) {
            $data['created_ip'] = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
        }
    }

    public static function update($id, array $data)
    {
        $assignments = [];
        foreach(array_keys($data) as $column) {
            $assignments[] = $column . ' = :' . $column;
        }

        $sql = "UPDATE " . static::$table_name .
            " SET " . implode(', ', $assignments) .
            " WHERE " . static::$primary_key . " = :id";

        $stmt = static::$database->prepare($sql);

        foreach($data as $key => $value) {
            $stmt->bindValue(':' . $key, $value);
        }

        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public static function delete($id)
    {
        $sql = "DELETE FROM " . static::$table_name .
            " WHERE " . static::$primary_key . " = :id";

        $stmt = static::$database->prepare($sql);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    protected static function before_update(array &$data): void
    {
        if (static::has_column('updated_at') && !array_key_exists('updated_at', $data)) {
            $data['updated_at'] = date('Y-m-d H:i:s');
        }

        if (static::has_column('updated_by') && !array_key_exists('updated_by', $data)) {
            $data['updated_by'] = $_SESSION['user_id'] ?? null;
        }

        if (static::has_column('updated_ip') && !array_key_exists('updated_ip', $data)) {
            $data['updated_ip'] = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
        }
    }

    public static function find_by_sql(string $sql, array $params = []): array
    {
        $stmt = static::$database->prepare($sql);

        foreach ($params as $key => $value) {
            if (is_int($key)) {
                $stmt->bindValue($key + 1, $value);
            } else {
                $stmt->bindValue(':' . ltrim($key, ':'), $value);
            }
        }

        $stmt->execute();
        return $stmt->fetchAll();
    }

}