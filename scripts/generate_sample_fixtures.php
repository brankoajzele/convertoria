<?php

declare(strict_types=1);

set_time_limit(0);

$autoloadPath = getenv('FAKER_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';
if (!is_file($autoloadPath)) {
    throw new RuntimeException(sprintf(
        'Faker autoload file not found at "%s". Set FAKER_AUTOLOAD or install fakerphp/faker before running this script.',
        $autoloadPath,
    ));
}

require $autoloadPath;

if (!class_exists(\Faker\Factory::class)) {
    throw new RuntimeException('fakerphp/faker is required to generate the sample fixture sets.');
}

$root = dirname(__DIR__);
$fixturesRoot = $root . '/fixtures/customers';
$sizes = [
    'small' => 1_000,
    'medium' => 10_000,
    'large' => 100_000,
];

$headers = [
    'entity_id',
    'firstname',
    'lastname',
    'email',
    'default_billing_street_1',
    'default_billing_street_2',
    'default_billing_city',
    'default_billing_postcode',
    'default_billing_country_id',
    'is_active',
];

$countryCodes = ['AT', 'BE', 'DE', 'DK', 'ES', 'FR', 'GB', 'HR', 'IT', 'NL', 'PT', 'SE', 'US'];

foreach ($sizes as $label => $count) {
    $targetDir = sprintf('%s/%s', $fixturesRoot, $label);
    createDirectory($targetDir);

    $tempDir = sys_get_temp_dir() . '/convertoria-fixtures-' . $label . '-' . uniqid('', true);
    createDirectory($tempDir);

    echo sprintf("Generating %s customer fixtures (%d rows)\n", $label, $count);

    $csvPath = $targetDir . '/customers.csv';
    $jsonPath = $targetDir . '/customers.json';
    $xlsxPath = $targetDir . '/customers.xlsx';
    $odsPath = $targetDir . '/customers.ods';

    $csvHandle = fopen($csvPath, 'wb');
    $jsonHandle = fopen($jsonPath, 'wb');
    $xlsxSheetPath = $tempDir . '/sheet1.xml';
    $xlsxSheetHandle = fopen($xlsxSheetPath, 'wb');
    $odsContentPath = $tempDir . '/content.xml';
    $odsContentHandle = fopen($odsContentPath, 'wb');

    if ($csvHandle === false || $jsonHandle === false || $xlsxSheetHandle === false || $odsContentHandle === false) {
        throw new RuntimeException('Unable to open one or more fixture output files.');
    }

    fwrite($xlsxSheetHandle, xlsxSheetPrefixXml());
    fwrite($odsContentHandle, odsContentPrefixXml('Customers'));

    writeCsvRow($csvHandle, $headers);
    writeXlsxRow($xlsxSheetHandle, 1, $headers);
    writeOdsRow($odsContentHandle, $headers);

    fwrite($jsonHandle, "[\n");

    $faker = \Faker\Factory::create('en_US');
    $faker->seed(20260320);

    for ($index = 1; $index <= $count; $index++) {
        $record = buildCustomerRecord($faker, $headers, $countryCodes, $index);

        writeCsvRow($csvHandle, array_values($record));
        fwrite($jsonHandle, '    ' . json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
        fwrite($jsonHandle, $index === $count ? "\n" : ",\n");

        writeXlsxRow($xlsxSheetHandle, $index + 1, array_values($record));
        writeOdsRow($odsContentHandle, array_values($record));

        if ($index % 5_000 === 0 || $index === $count) {
            echo sprintf("  %s: %d/%d\n", $label, $index, $count);
        }
    }

    fwrite($jsonHandle, "]\n");
    fwrite($xlsxSheetHandle, xlsxSheetSuffixXml());
    fwrite($odsContentHandle, odsContentSuffixXml());

    fclose($csvHandle);
    fclose($jsonHandle);
    fclose($xlsxSheetHandle);
    fclose($odsContentHandle);

    buildXlsxArchive($xlsxPath, $xlsxSheetPath);
    buildOdsArchive($odsPath, $odsContentPath);

    cleanupDirectory($tempDir);
}

echo sprintf("Generated customer fixture sets in %s\n", $fixturesRoot);

/**
 * @param list<string> $headers
 * @param list<string> $countryCodes
 * @return array<string, string>
 */
function buildCustomerRecord(\Faker\Generator $faker, array $headers, array $countryCodes, int $index): array
{
    $entityId = 100000 + $index;
    $firstName = $faker->firstName();
    $lastName = $faker->lastName();
    $street1 = trim(sprintf('%s %s', $faker->buildingNumber(), $faker->streetName()));
    $street2 = $faker->boolean(35) ? (string) $faker->secondaryAddress() : '';
    $city = $faker->city();
    $postcode = strtoupper(str_replace(' ', '', (string) $faker->postcode()));
    $countryId = $countryCodes[$index % count($countryCodes)];
    $isActive = $faker->boolean(82) ? 'enabled' : 'disabled';

    $email = sprintf(
        '%s.%s.%d@example.com',
        slugFragment($firstName),
        slugFragment($lastName),
        $entityId,
    );

    return array_combine($headers, [
        (string) $entityId,
        $firstName,
        $lastName,
        $email,
        $street1,
        $street2,
        $city,
        $postcode,
        $countryId,
        $isActive,
    ]);
}

function slugFragment(string $value): string
{
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    $ascii = $ascii !== false ? $ascii : $value;
    $normalized = strtolower($ascii);
    $slug = (string) preg_replace('/[^a-z0-9]+/', '.', $normalized);
    $slug = trim($slug, '.');

    return $slug !== '' ? $slug : 'customer';
}

function createDirectory(string $path): void
{
    if (!is_dir($path) && !mkdir($path, 0777, true) && !is_dir($path)) {
        throw new RuntimeException(sprintf('Unable to create directory "%s".', $path));
    }
}

function cleanupDirectory(string $path): void
{
    if (!is_dir($path)) {
        return;
    }

    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );

    foreach ($items as $item) {
        if ($item->isDir()) {
            rmdir($item->getPathname());
            continue;
        }

        unlink($item->getPathname());
    }

    rmdir($path);
}

/**
 * @param list<string> $values
 */
function writeCsvRow($handle, array $values): void
{
    fputcsv($handle, $values, ',', '"', '\\');
}

/**
 * @param list<string> $values
 */
function writeXlsxRow($handle, int $rowIndex, array $values): void
{
    $cells = [];

    foreach ($values as $columnIndex => $value) {
        $cellReference = xlsxColumnName($columnIndex + 1) . $rowIndex;
        $cells[] = sprintf(
            '<c r="%s" t="inlineStr"><is><t>%s</t></is></c>',
            $cellReference,
            xml((string) $value),
        );
    }

    fwrite($handle, sprintf('<row r="%d">%s</row>', $rowIndex, implode('', $cells)));
}

function xlsxColumnName(int $index): string
{
    $name = '';

    while ($index > 0) {
        $index--;
        $name = chr(65 + ($index % 26)) . $name;
        $index = intdiv($index, 26);
    }

    return $name;
}

function xlsxSheetPrefixXml(): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <sheetData>
XML;
}

function xlsxSheetSuffixXml(): string
{
    return <<<XML
  </sheetData>
</worksheet>
XML;
}

function buildXlsxArchive(string $path, string $sheetXmlPath): void
{
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException(sprintf('Unable to open XLSX output "%s".', $path));
    }

    $zip->addFromString('[Content_Types].xml', xlsxContentTypesXml());
    $zip->addFromString('_rels/.rels', xlsxRootRelsXml());
    $zip->addFromString('docProps/app.xml', xlsxAppXml());
    $zip->addFromString('docProps/core.xml', xlsxCoreXml());
    $zip->addFromString('xl/workbook.xml', xlsxWorkbookXml('Customers'));
    $zip->addFromString('xl/_rels/workbook.xml.rels', xlsxWorkbookRelsXml());
    $zip->addFromString('xl/styles.xml', xlsxStylesXml());
    $zip->addFile($sheetXmlPath, 'xl/worksheets/sheet1.xml');

    $zip->close();
}

function xlsxContentTypesXml(): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
  <Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>
  <Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>
</Types>
XML;
}

function xlsxRootRelsXml(): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>
  <Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>
</Relationships>
XML;
}

function xlsxAppXml(): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">
  <Application>Convertoria</Application>
</Properties>
XML;
}

function xlsxCoreXml(): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:dcmitype="http://purl.org/dc/dcmitype/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <dc:creator>Convertoria</dc:creator>
  <cp:lastModifiedBy>Convertoria</cp:lastModifiedBy>
  <dcterms:created xsi:type="dcterms:W3CDTF">2026-03-20T00:00:00Z</dcterms:created>
  <dcterms:modified xsi:type="dcterms:W3CDTF">2026-03-20T00:00:00Z</dcterms:modified>
</cp:coreProperties>
XML;
}

function xlsxWorkbookXml(string $sheetName): string
{
    return sprintf(<<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="%s" sheetId="1" r:id="rId1"/>
  </sheets>
</workbook>
XML, xml($sheetName));
}

function xlsxWorkbookRelsXml(): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>
XML;
}

function xlsxStylesXml(): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="1">
    <font>
      <sz val="11"/>
      <name val="Calibri"/>
    </font>
  </fonts>
  <fills count="1">
    <fill>
      <patternFill patternType="none"/>
    </fill>
  </fills>
  <borders count="1">
    <border/>
  </borders>
  <cellStyleXfs count="1">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
  </cellStyleXfs>
  <cellXfs count="1">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
  </cellXfs>
</styleSheet>
XML;
}

/**
 * @param list<string> $values
 */
function writeOdsRow($handle, array $values): void
{
    $cells = [];

    foreach ($values as $value) {
        $cells[] = sprintf(
            '<table:table-cell office:value-type="string"><text:p>%s</text:p></table:table-cell>',
            xml((string) $value),
        );
    }

    fwrite($handle, sprintf('<table:table-row>%s</table:table-row>', implode('', $cells)));
}

function odsContentPrefixXml(string $tableName): string
{
    return sprintf(<<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<office:document-content
  xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"
  xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0"
  xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"
  office:version="1.2">
  <office:body>
    <office:spreadsheet>
      <table:table table:name="%s">
XML, xml($tableName));
}

function odsContentSuffixXml(): string
{
    return <<<XML
      </table:table>
    </office:spreadsheet>
  </office:body>
</office:document-content>
XML;
}

function buildOdsArchive(string $path, string $contentXmlPath): void
{
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException(sprintf('Unable to open ODS output "%s".', $path));
    }

    $zip->addFromString('mimetype', 'application/vnd.oasis.opendocument.spreadsheet');
    $zip->setCompressionName('mimetype', ZipArchive::CM_STORE);
    $zip->addFromString('META-INF/manifest.xml', odsManifestXml());
    $zip->addFile($contentXmlPath, 'content.xml');
    $zip->addFromString('styles.xml', odsStylesXml());
    $zip->addFromString('meta.xml', odsMetaXml());
    $zip->addFromString('settings.xml', odsSettingsXml());

    $zip->close();
}

function odsStylesXml(): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<office:document-styles
  xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"
  xmlns:style="urn:oasis:names:tc:opendocument:xmlns:style:1.0"
  xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"
  xmlns:table="urn:oasis:names:tc:opendocument:xmlns:table:1.0"
  office:version="1.2">
  <office:styles/>
  <office:automatic-styles/>
  <office:master-styles/>
</office:document-styles>
XML;
}

function odsMetaXml(): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<office:document-meta
  xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"
  xmlns:meta="urn:oasis:names:tc:opendocument:xmlns:meta:1.0"
  office:version="1.2">
  <office:meta>
    <meta:generator>Convertoria</meta:generator>
  </office:meta>
</office:document-meta>
XML;
}

function odsSettingsXml(): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<office:document-settings
  xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"
  office:version="1.2">
  <office:settings/>
</office:document-settings>
XML;
}

function odsManifestXml(): string
{
    return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<manifest:manifest
  xmlns:manifest="urn:oasis:names:tc:opendocument:xmlns:manifest:1.0"
  manifest:version="1.2">
  <manifest:file-entry manifest:media-type="application/vnd.oasis.opendocument.spreadsheet" manifest:full-path="/"/>
  <manifest:file-entry manifest:media-type="text/xml" manifest:full-path="content.xml"/>
  <manifest:file-entry manifest:media-type="text/xml" manifest:full-path="styles.xml"/>
  <manifest:file-entry manifest:media-type="text/xml" manifest:full-path="meta.xml"/>
  <manifest:file-entry manifest:media-type="text/xml" manifest:full-path="settings.xml"/>
</manifest:manifest>
XML;
}

function xml(string $value): string
{
    return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}
