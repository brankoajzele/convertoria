<?php

declare(strict_types=1);

namespace App\Tests\Converter;

use App\Converter\FileConversionService;
use App\Entity\ConversionJob;
use App\Enum\InputFileFormat;
use App\Enum\OutputFileFormat;
use PHPUnit\Framework\TestCase;

final class FileConversionServiceTest extends TestCase
{
    /**
     * @dataProvider fixtureInputProvider
     */
    public function testFixtureInputsAreConvertedToPlainJsonArrays(
        InputFileFormat $inputFormat,
        string $fixtureRelativePath,
    ): void {
        $job = new ConversionJob(
            '123e4567-e89b-12d3-a456-426614174003',
            basename($fixtureRelativePath),
            'input/source.' . $inputFormat->value,
            $inputFormat,
            OutputFileFormat::Json,
        );

        $service = new FileConversionService(0);
        $output = $service->convert($job, $this->projectPath($fixtureRelativePath));
        $payload = json_decode($output, true, 512, \JSON_THROW_ON_ERROR);

        self::assertIsArray($payload);
        self::assertTrue(array_is_list($payload));
        self::assertCount(1000, $payload);
        self::assertSame('100001', $payload[0]['entity_id']);
        self::assertSame('Marjolaine', $payload[0]['firstname']);
        self::assertSame('marjolaine.langosh.100001@example.com', $payload[0]['email']);
    }

    public function testJsonInputIsConvertedToXmlCustomersDocument(): void
    {
        $inputPath = tempnam(sys_get_temp_dir(), 'convertoria-converter-json-');
        self::assertNotFalse($inputPath);
        file_put_contents($inputPath, <<<'JSON'
[
  {"entity_id":"1","firstname":"Ada","lastname":"Lovelace","email":"ada@example.com","default_billing_street_1":"1 Example Street","default_billing_street_2":"","default_billing_city":"London","default_billing_postcode":"SW1A1AA","default_billing_country_id":"GB","is_active":"enabled"}
]
JSON);

        $job = new ConversionJob(
            '123e4567-e89b-12d3-a456-426614174004',
            'input.json',
            'input/source.json',
            InputFileFormat::Json,
            OutputFileFormat::Xml,
        );

        $service = new FileConversionService(0);
        $output = $service->convert($job, $inputPath);

        $document = new \DOMDocument();
        self::assertTrue($document->loadXML($output));
        self::assertSame('customers', $document->documentElement?->tagName);
        self::assertSame('Ada', $document->getElementsByTagName('firstname')->item(0)?->textContent);
        self::assertSame('ada@example.com', $document->getElementsByTagName('email')->item(0)?->textContent);

        unlink($inputPath);
    }

    /**
     * @return iterable<string, array{0: InputFileFormat, 1: string}>
     */
    public static function fixtureInputProvider(): iterable
    {
        yield 'csv fixture' => [InputFileFormat::Csv, 'fixtures/customers/small/customers.csv'];
        yield 'json fixture' => [InputFileFormat::Json, 'fixtures/customers/small/customers.json'];
        yield 'xlsx fixture' => [InputFileFormat::Xlsx, 'fixtures/customers/small/customers.xlsx'];
        yield 'ods fixture' => [InputFileFormat::Ods, 'fixtures/customers/small/customers.ods'];
    }

    private function projectPath(string $relativePath): string
    {
        return dirname(__DIR__, 2) . '/' . ltrim($relativePath, '/');
    }
}
