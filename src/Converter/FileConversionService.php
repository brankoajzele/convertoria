<?php

declare(strict_types=1);

namespace App\Converter;

use App\Entity\ConversionJob;
use App\Enum\InputFileFormat;
use App\Enum\OutputFileFormat;

final readonly class FileConversionService implements FileConversionServiceInterface
{
    public function __construct(
        private int $delayMilliseconds,
    ) {
    }

    public function convert(ConversionJob $job, string $absoluteInputPath): string
    {
        if ($this->delayMilliseconds > 0) {
            \usleep($this->delayMilliseconds * 1000);
        }

        $records = $this->readRecords($job->getInputFormat(), $absoluteInputPath);

        return match ($job->getOutputFormat()) {
            OutputFileFormat::Json => $this->toJson($records),
            OutputFileFormat::Xml => $this->toXml($records),
        };
    }

    /**
     * @return iterable<array<string, string>>
     */
    private function readRecords(InputFileFormat $format, string $absoluteInputPath): iterable
    {
        return match ($format) {
            InputFileFormat::Csv => $this->parseCsv($absoluteInputPath),
            InputFileFormat::Json => $this->parseJson($absoluteInputPath),
            InputFileFormat::Xlsx => $this->parseXlsx($absoluteInputPath),
            InputFileFormat::Ods => $this->parseOds($absoluteInputPath),
        };
    }

    /**
     * @param iterable<array<string, string>> $records
     */
    private function toJson(iterable $records): string
    {
        $handle = \fopen('php://temp', 'w+b');
        if ($handle === false) {
            throw new \RuntimeException('Unable to open an in-memory stream for JSON conversion.');
        }

        \fwrite($handle, "[\n");

        $first = true;
        foreach ($records as $record) {
            if (!$first) {
                \fwrite($handle, ",\n");
            }

            \fwrite($handle, '  ' . \json_encode($record, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES));
            $first = false;
        }

        \fwrite($handle, $first ? "]\n" : "\n]\n");

        return $this->readStream($handle);
    }

    /**
     * @param iterable<array<string, string>> $records
     */
    private function toXml(iterable $records): string
    {
        $handle = \fopen('php://temp', 'w+b');
        if ($handle === false) {
            throw new \RuntimeException('Unable to open an in-memory stream for XML conversion.');
        }

        \fwrite($handle, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<customers>\n");

        foreach ($records as $record) {
            \fwrite($handle, "  <customer>\n");

            foreach ($record as $field => $value) {
                \fwrite($handle, \sprintf(
                    "    <%s>%s</%s>\n",
                    $field,
                    $this->xml((string) $value),
                    $field,
                ));
            }

            \fwrite($handle, "  </customer>\n");
        }

        \fwrite($handle, "</customers>\n");

        return $this->readStream($handle);
    }

    /**
     * @return \Generator<int, array<string, string>>
     */
    private function parseCsv(string $absoluteInputPath): \Generator
    {
        $file = new \SplFileObject($absoluteInputPath, 'rb');
        $file->setFlags(\SplFileObject::READ_CSV | \SplFileObject::DROP_NEW_LINE | \SplFileObject::SKIP_EMPTY);
        $file->setCsvControl(',', '"', '\\');

        $headers = null;

        foreach ($file as $row) {
            if (!\is_array($row)) {
                continue;
            }

            $values = \array_map(
                static fn (mixed $value): string => $value === null ? '' : (string) $value,
                $row,
            );

            if ($this->isEffectivelyEmptyRow($values)) {
                continue;
            }

            if ($headers === null) {
                $headers = \array_map(fn (string $value): string => $this->stripBom($value), $values);
                continue;
            }

            yield $this->combineHeaderRow($headers, $values);
        }
    }

    /**
     * @return \Generator<int, array<string, string>>
     */
    private function parseJson(string $absoluteInputPath): \Generator
    {
        $handle = \fopen($absoluteInputPath, 'rb');
        if ($handle === false) {
            throw new \RuntimeException(\sprintf('Unable to open JSON input "%s".', $absoluteInputPath));
        }

        try {
            $yieldedCount = 0;

            while (($line = \fgets($handle)) !== false) {
                $candidate = \trim($line);
                if ($candidate === '' || $candidate === '[' || $candidate === ']') {
                    continue;
                }

                $candidate = \rtrim($candidate, ',');
                if ($candidate === '' || $candidate === '{' || $candidate === '}') {
                    continue;
                }

                try {
                    $decoded = \json_decode($candidate, true, 512, \JSON_THROW_ON_ERROR);
                } catch (\JsonException) {
                    if ($yieldedCount === 0) {
                        yield from $this->parseJsonFallback($absoluteInputPath);

                        return;
                    }

                    throw new \RuntimeException('JSON input must be a top-level array of customer objects.');
                }

                foreach ($this->yieldDecodedJson($decoded) as $record) {
                    $yieldedCount++;
                    yield $record;
                }
            }

            if ($yieldedCount === 0) {
                yield from $this->parseJsonFallback($absoluteInputPath);
            }
        } finally {
            \fclose($handle);
        }
    }

    /**
     * @return \Generator<int, array<string, string>>
     */
    private function parseJsonFallback(string $absoluteInputPath): \Generator
    {
        $contents = \file_get_contents($absoluteInputPath);
        if ($contents === false) {
            throw new \RuntimeException(\sprintf('Unable to read JSON input "%s".', $absoluteInputPath));
        }

        $decoded = \json_decode($contents, true, 512, \JSON_THROW_ON_ERROR);

        yield from $this->yieldDecodedJson($decoded);
    }

    /**
     * @return \Generator<int, array<string, string>>
     */
    private function yieldDecodedJson(mixed $decoded): \Generator
    {
        if (!\is_array($decoded)) {
            throw new \RuntimeException('JSON input must decode to an object or array.');
        }

        if (\array_is_list($decoded)) {
            foreach ($decoded as $record) {
                if (!\is_array($record)) {
                    throw new \RuntimeException('JSON input array must contain customer objects.');
                }

                yield $this->normalizeRecord($record);
            }

            return;
        }

        if (isset($decoded['items']) && \is_array($decoded['items']) && \array_is_list($decoded['items'])) {
            foreach ($decoded['items'] as $record) {
                if (!\is_array($record)) {
                    throw new \RuntimeException('JSON input items must contain customer objects.');
                }

                yield $this->normalizeRecord($record);
            }

            return;
        }

        yield $this->normalizeRecord($decoded);
    }

    /**
     * @return \Generator<int, array<string, string>>
     */
    private function parseXlsx(string $absoluteInputPath): \Generator
    {
        $sharedStrings = $this->loadXlsxSharedStrings($absoluteInputPath);
        $reader = new \XMLReader();
        $opened = $reader->open(
            $this->zipEntryUri($absoluteInputPath, 'xl/worksheets/sheet1.xml'),
            null,
            \LIBXML_COMPACT | \LIBXML_NONET,
        );

        if ($opened !== true) {
            throw new \RuntimeException(\sprintf('Unable to open XLSX worksheet from "%s".', $absoluteInputPath));
        }

        try {
            $headers = null;

            while ($reader->read()) {
                if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== 'row') {
                    continue;
                }

                $rowElement = $this->expandCurrentElement($reader);
                if ($rowElement === null) {
                    continue;
                }

                $values = $this->extractXlsxRowValues($rowElement, $sharedStrings);
                if ($this->isEffectivelyEmptyRow($values)) {
                    continue;
                }

                if ($headers === null) {
                    $headers = \array_map(fn (string $value): string => $this->stripBom($value), $values);
                    continue;
                }

                yield $this->combineHeaderRow($headers, $values);
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * @return \Generator<int, array<string, string>>
     */
    private function parseOds(string $absoluteInputPath): \Generator
    {
        $reader = new \XMLReader();
        $opened = $reader->open(
            $this->zipEntryUri($absoluteInputPath, 'content.xml'),
            null,
            \LIBXML_COMPACT | \LIBXML_NONET,
        );

        if ($opened !== true) {
            throw new \RuntimeException(\sprintf('Unable to open ODS content from "%s".', $absoluteInputPath));
        }

        try {
            $headers = null;

            while ($reader->read()) {
                if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== 'table-row') {
                    continue;
                }

                $rowElement = $this->expandCurrentElement($reader);
                if ($rowElement === null) {
                    continue;
                }

                $values = $this->extractOdsRowValues($rowElement);
                if ($this->isEffectivelyEmptyRow($values)) {
                    continue;
                }

                if ($headers === null) {
                    $headers = \array_map(fn (string $value): string => $this->stripBom($value), $values);
                    continue;
                }

                yield $this->combineHeaderRow($headers, $values);
            }
        } finally {
            $reader->close();
        }
    }

    /**
     * @return list<string>
     */
    private function loadXlsxSharedStrings(string $absoluteInputPath): array
    {
        $zip = new \ZipArchive();
        $opened = $zip->open($absoluteInputPath);
        if ($opened !== true) {
            throw new \RuntimeException(\sprintf('Unable to open XLSX archive "%s".', $absoluteInputPath));
        }

        $sharedStringsEntry = $zip->locateName('xl/sharedStrings.xml');
        $zip->close();

        if ($sharedStringsEntry === false) {
            return [];
        }

        $reader = new \XMLReader();
        $opened = $reader->open(
            $this->zipEntryUri($absoluteInputPath, 'xl/sharedStrings.xml'),
            null,
            \LIBXML_COMPACT | \LIBXML_NONET,
        );

        if ($opened !== true) {
            throw new \RuntimeException(\sprintf('Unable to open XLSX shared strings from "%s".', $absoluteInputPath));
        }

        try {
            $sharedStrings = [];

            while ($reader->read()) {
                if ($reader->nodeType !== \XMLReader::ELEMENT || $reader->localName !== 'si') {
                    continue;
                }

                $itemElement = $this->expandCurrentElement($reader);
                if ($itemElement === null) {
                    continue;
                }

                $xpath = new \DOMXPath($itemElement->ownerDocument);
                $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

                $parts = [];
                foreach ($xpath->query('.//s:t', $itemElement) ?: [] as $textNode) {
                    $parts[] = $textNode->textContent;
                }

                $sharedStrings[] = \implode('', $parts);
            }

            return $sharedStrings;
        } finally {
            $reader->close();
        }
    }

    /**
     * @param list<string> $sharedStrings
     * @return list<string>
     */
    private function extractXlsxRowValues(\DOMElement $rowElement, array $sharedStrings): array
    {
        $xpath = new \DOMXPath($rowElement->ownerDocument);
        $xpath->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $values = [];
        $cells = $xpath->query('./s:c', $rowElement);
        if ($cells === false) {
            return $values;
        }

        foreach ($cells as $cell) {
            if (!$cell instanceof \DOMElement) {
                continue;
            }

            $reference = $cell->getAttribute('r');
            $columnIndex = $reference !== ''
                ? $this->xlsxColumnIndexFromReference($reference)
                : \count($values) + 1;

            while (\count($values) < $columnIndex - 1) {
                $values[] = '';
            }

            $type = $cell->getAttribute('t');
            $value = match ($type) {
                'inlineStr' => $this->xpathString($xpath, 'string(.//s:is//s:t)', $cell),
                's' => $sharedStrings[(int) $this->xpathString($xpath, 'string(./s:v)', $cell)] ?? '',
                default => $this->xpathString($xpath, 'string(./s:v)', $cell),
            };

            $values[] = $value;
        }

        return $this->trimTrailingEmptyValues($values);
    }

    /**
     * @return list<string>
     */
    private function extractOdsRowValues(\DOMElement $rowElement): array
    {
        $xpath = new \DOMXPath($rowElement->ownerDocument);
        $xpath->registerNamespace('table', 'urn:oasis:names:tc:opendocument:xmlns:table:1.0');
        $xpath->registerNamespace('text', 'urn:oasis:names:tc:opendocument:xmlns:text:1.0');

        $values = [];
        $cells = $xpath->query('./table:table-cell|./table:covered-table-cell', $rowElement);
        if ($cells === false) {
            return $values;
        }

        foreach ($cells as $cell) {
            if (!$cell instanceof \DOMElement) {
                continue;
            }

            $repeat = (int) ($cell->getAttributeNS('urn:oasis:names:tc:opendocument:xmlns:table:1.0', 'number-columns-repeated') ?: '1');
            $repeat = \max(1, $repeat);

            $paragraphs = [];
            foreach ($xpath->query('.//text:p', $cell) ?: [] as $paragraph) {
                $paragraphs[] = $paragraph->textContent;
            }

            $value = \implode("\n", $paragraphs);
            for ($iteration = 0; $iteration < $repeat; $iteration++) {
                $values[] = $value;
            }
        }

        return $this->trimTrailingEmptyValues($values);
    }

    /**
     * @param array<mixed> $record
     * @return array<string, string>
     */
    private function normalizeRecord(array $record): array
    {
        $normalized = [];

        foreach ($record as $field => $value) {
            $normalized[$this->stripBom((string) $field)] = $this->stringifyValue($value);
        }

        return $normalized;
    }

    /**
     * @param list<string> $headers
     * @param list<string> $values
     * @return array<string, string>
     */
    private function combineHeaderRow(array $headers, array $values): array
    {
        if ($headers === []) {
            throw new \RuntimeException('Input file is missing a header row.');
        }

        $values = \array_slice($values, 0, \count($headers));
        while (\count($values) < \count($headers)) {
            $values[] = '';
        }

        $combined = \array_combine($headers, $values);
        if ($combined === false) {
            throw new \RuntimeException('Unable to combine header and row values during conversion.');
        }

        return $combined;
    }

    private function xlsxColumnIndexFromReference(string $cellReference): int
    {
        $letters = \preg_replace('/[^A-Z]/', '', \strtoupper($cellReference));
        if ($letters === null || $letters === '') {
            return 1;
        }

        $index = 0;
        foreach (\str_split($letters) as $letter) {
            $index = ($index * 26) + (\ord($letter) - 64);
        }

        return \max(1, $index);
    }

    private function zipEntryUri(string $absoluteInputPath, string $entryPath): string
    {
        return \sprintf('zip://%s#%s', $absoluteInputPath, $entryPath);
    }

    private function expandCurrentElement(\XMLReader $reader): ?\DOMElement
    {
        $node = $reader->expand();
        if (!$node instanceof \DOMElement) {
            return null;
        }

        $document = new \DOMDocument('1.0', 'UTF-8');
        $imported = $document->importNode($node, true);
        if (!$imported instanceof \DOMElement) {
            return null;
        }

        $document->appendChild($imported);

        return $imported;
    }

    private function xpathString(\DOMXPath $xpath, string $expression, \DOMNode $contextNode): string
    {
        return \trim((string) $xpath->evaluate($expression, $contextNode));
    }

    /**
     * @param list<string> $values
     */
    private function isEffectivelyEmptyRow(array $values): bool
    {
        foreach ($values as $value) {
            if ($value !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $values
     * @return list<string>
     */
    private function trimTrailingEmptyValues(array $values): array
    {
        while ($values !== [] && \end($values) === '') {
            \array_pop($values);
        }

        return \array_values($values);
    }

    private function stripBom(string $value): string
    {
        return \preg_replace('/^\xEF\xBB\xBF/u', '', $value) ?? $value;
    }

    private function stringifyValue(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            \is_bool($value) => $value ? 'true' : 'false',
            \is_scalar($value) => (string) $value,
            default => \json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES),
        };
    }

    /**
     * @param resource $handle
     */
    private function readStream($handle): string
    {
        \rewind($handle);
        $contents = \stream_get_contents($handle);
        \fclose($handle);

        if ($contents === false) {
            throw new \RuntimeException('Unable to read converted output from the in-memory stream.');
        }

        return $contents;
    }

    private function xml(string $value): string
    {
        return \htmlspecialchars($value, \ENT_XML1 | \ENT_QUOTES, 'UTF-8');
    }
}
