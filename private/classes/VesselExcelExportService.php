<?php

class VesselExcelExportService
{
    public static function fetchRows(PDO $database): array
    {
        $statement = $database->query(
            'SELECT vm.id, vm.vessel_name, vm.owner_name, vm.license_no,
                    vm.flag_country, vm.vessel_type, vm.registry_id,
                    vm.length_m, vm.width_m, vm.gross_tonnage_gt,
                    vl.id AS license_id, vl.expiry_date AS license_expiry_date
             FROM vessel_master vm
             LEFT JOIN vessel_licenses vl
               ON vl.vessel_id = vm.id AND vl.license_no = vm.license_no
                  AND TRIM(vm.license_no) <> \'\'
             WHERE vm.deleted_at IS NULL
             ORDER BY vm.id DESC, vl.id ASC'
        );
        $rows = [];
        $seen = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int) $row['id'];
            if (isset($seen[$id])) {
                throw new RuntimeException('Ambiguous current License for Vessel ' . $id . '.');
            }
            $seen[$id] = true;
            unset($row['license_id']);
            $rows[] = $row;
        }
        return $rows;
    }

    public static function createWorkbook(string $template, array $rows, string $directory): string
    {
        if (!is_dir($directory) && !mkdir($directory, 0770, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create Vessel export directory.');
        }
        if (!is_writable($directory)) {
            throw new RuntimeException('Vessel export directory is not writable.');
        }
        $temporary = tempnam($directory, 'urans-vessels-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to create temporary Vessel export.');
        }
        $path = $temporary . '.zip';
        try {
            if (!rename($temporary, $path)) {
                throw new RuntimeException('Unable to create Vessel export file.');
            }
            $archive = new PharData($template, 0, null, Phar::ZIP);
            $document = new DOMDocument();
            if (!$document->loadXML($archive['xl/worksheets/sheet1.xml']->getContent(), LIBXML_NONET)) {
                throw new RuntimeException('Unable to read Vessel export worksheet.');
            }
            $namespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('s', $namespace);
            $sheetData = $xpath->query('/s:worksheet/s:sheetData')->item(0);
            $headers = [];
            foreach ($xpath->query('s:row[@r="1"]/s:c/s:is/s:t', $sheetData) as $header) {
                $headers[] = $header->textContent;
            }
            $expected = ['id', 'vessel_name', 'owner_name', 'license_no', 'flag_country',
                'vessel_type', 'registry_id', 'length_m', 'width_m', 'gross_tonnage_gt', 'license_expiry_date'];
            if ($headers !== $expected || $xpath->query('s:row', $sheetData)->length !== 1) {
                throw new RuntimeException('Unexpected Vessel export template headers or data rows.');
            }
            $styles = [];
            foreach ($xpath->query('/s:worksheet/s:cols/s:col') as $column) {
                for ($index = (int) $column->getAttribute('min'); $index <= (int) $column->getAttribute('max'); $index++) {
                    $styles[$index] = $column->getAttribute('style');
                }
            }
            foreach ($rows as $index => $values) {
                $rowNumber = $index + 2;
                $row = $document->createElementNS($namespace, 'row');
                $row->setAttribute('r', (string) $rowNumber);
                foreach ($headers as $column => $field) {
                    $cell = $document->createElementNS($namespace, 'c');
                    $cell->setAttribute('r', chr(65 + $column) . $rowNumber);
                    if (($styles[$column + 1] ?? '') !== '') {
                        $cell->setAttribute('s', $styles[$column + 1]);
                    }
                    $value = $values[$field] ?? null;
                    if ($value !== null && $value !== '') {
                        if ($field === 'license_expiry_date') {
                            $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value, new DateTimeZone('UTC'));
                            if (!$date || $date->format('Y-m-d') !== $value) {
                                throw new RuntimeException('Invalid License expiry for Vessel ' . $values['id'] . '.');
                            }
                            $base = new DateTimeImmutable('1899-12-30', new DateTimeZone('UTC'));
                            $value = (string) $base->diff($date)->format('%r%a');
                            if ($date < new DateTimeImmutable('1900-03-01', new DateTimeZone('UTC'))) {
                                $value = (string) ((int) $value - 1);
                            }
                            $node = $document->createElementNS($namespace, 'v');
                        } elseif (in_array($field, ['length_m', 'width_m', 'gross_tonnage_gt'], true)) {
                            if (!is_numeric($value)) {
                                throw new RuntimeException('Invalid ' . $field . ' for Vessel ' . $values['id'] . '.');
                            }
                            $node = $document->createElementNS($namespace, 'v');
                        } else {
                            $cell->setAttribute('t', 'inlineStr');
                            $inline = $document->createElementNS($namespace, 'is');
                            $node = $document->createElementNS($namespace, 't');
                            $node->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
                            $inline->appendChild($node);
                            $cell->appendChild($inline);
                        }
                        $node->appendChild($document->createTextNode((string) $value));
                        if ($node->parentNode === null) {
                            $cell->appendChild($node);
                        }
                    }
                    $row->appendChild($cell);
                }
                $sheetData->appendChild($row);
            }
            $xpath->query('/s:worksheet/s:dimension')->item(0)->setAttribute('ref', 'A1:K' . (count($rows) + 1));
            $package = self::createZipPackage($archive, $document->saveXML());
            unset($archive);
            if (file_put_contents($path, $package) !== strlen($package)) {
                throw new RuntimeException('Unable to write Vessel export file.');
            }
            return $path;
        } catch (Throwable $exception) {
            unset($archive);
            if (is_file($path)) {
                unlink($path);
            }
            if (is_file($temporary)) {
                unlink($temporary);
            }
            throw $exception;
        }
    }

    private static function createZipPackage(PharData $template, string $worksheet): string
    {
        $body = '';
        $central = '';
        $count = 0;
        $prefix = 'phar://' . str_replace('\\', '/', $template->getPath()) . '/';
        foreach (new RecursiveIteratorIterator($template) as $entry) {
            $entryPath = str_replace('\\', '/', $entry->getPathname());
            if (!str_starts_with($entryPath, $prefix)) {
                throw new RuntimeException('Unexpected Vessel template ZIP entry path.');
            }
            $name = substr($entryPath, strlen($prefix));
            $content = $name === 'xl/worksheets/sheet1.xml' ? $worksheet : $entry->getContent();
            $compressed = gzdeflate($content);
            if ($compressed === false) {
                throw new RuntimeException('Unable to compress Vessel export ZIP entry.');
            }
            $offset = strlen($body);
            $crc = crc32($content);
            $size = strlen($content);
            $compressedSize = strlen($compressed);
            // PharData writes ZIP version fields as zero; Excel requires valid ZIP headers.
            $body .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0, 8, 0, 33, $crc, $compressedSize, $size, strlen($name), 0)
                . $name . $compressed;
            $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0, 8, 0, 33, $crc, $compressedSize, $size, strlen($name), 0, 0, 0, 0, 0, $offset)
                . $name;
            $count++;
        }
        return $body . $central
            . pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($body), 0);
    }
}
