<?php

/**
 * Kogent_OPENEMR_DEMO_1_AC_3Test.php
 *
 * AC-3: Procedures section with templateId root 2.16.840.1.113883.10.20.22.2.7
 * (entries optional) must be imported, not skipped.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

use OpenEMR\Services\Cda\CdaTemplateParse;
use OpenEMR\Services\CodeTypesService;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

final class Kogent_OPENEMR_DEMO_1_AC_3Test extends TestCase
{
    /** @var ReflectionClass<CdaTemplateParse> */
    private ReflectionClass $reflection;
    private CdaTemplateParse $parser;

    protected function setUp(): void
    {
        $this->reflection = new ReflectionClass(CdaTemplateParse::class);
        $this->parser = $this->reflection->newInstanceWithoutConstructor();

        $codeService = $this->createMock(CodeTypesService::class);
        $codeService->method('resolveCode')
            ->willReturnCallback(fn(?string $code, ?string $codeType, ?string $codeText): array => [
                'code' => $code ?? '',
                'formatted_code' => ($code ?? '') . ':' . ($codeType ?? ''),
                'formatted_code_type' => $codeType ?? '',
                'code_text' => $codeText ?? '',
                'system_oid' => '',
                'valueset' => '',
                'valueset_name' => '',
            ]);

        $ed = $this->createMock(EventDispatcherInterface::class);

        $this->setProperty('templateData', []);
        $this->setProperty('codeService', $codeService);
        $this->setProperty('ed', $ed);
        $this->setProperty('is_qrda_import', false);
        $this->setProperty('currentOid', '');
    }

    /**
     * When the Procedures section uses the "entries optional" templateId
     * (2.16.840.1.113883.10.20.22.2.7 — without the .1 suffix), the importer
     * must process the section and save the procedure rows, not skip them.
     */
    public function testProceduresWithEntriesOptionalTemplateIdAreSaved(): void
    {
        // A single procedure entry using the standard CCDA Procedure Activity Procedure structure.
        $procedureEntry = [
            'procedure' => [
                'id' => ['extension' => 'proc-eo-ext', 'root' => 'proc-eo-root'],
                'code' => [
                    'code' => '71388002',
                    'displayName' => 'Procedure',
                    'codeSystemName' => 'SNOMED-CT',
                ],
                'statusCode' => ['code' => 'completed'],
                'effectiveTime' => ['value' => '20200601'],
            ],
        ];

        // The "entries optional" templateId — the one NOT currently in the OID map.
        $component = [
            'section' => [
                'templateId' => ['root' => '2.16.840.1.113883.10.20.22.2.7'],
                'entry' => $procedureEntry,
            ],
        ];

        $result = $this->parser->parseCDAEntryComponents([$component]);

        // The section must have been processed: at least one procedure row saved.
        $this->assertArrayHasKey(
            'field_name_value_array',
            $result,
            'parseCDAEntryComponents must return templateData with field_name_value_array when the section is processed'
        );
        $this->assertArrayHasKey(
            'procedure',
            $result['field_name_value_array'],
            'Procedures section with templateId 2.16.840.1.113883.10.20.22.2.7 must be imported (not skipped); ' .
            'field_name_value_array[procedure] must be populated'
        );
        $this->assertNotEmpty(
            $result['field_name_value_array']['procedure'],
            'At least one procedure row must be saved when the entries-optional Procedures section is imported'
        );
    }

    /**
     * The entries-optional templateId (2.16.840.1.113883.10.20.22.2.7) must behave
     * identically to the entries-required templateId (2.16.840.1.113883.10.20.22.2.7.1):
     * the same procedure entry produces the same saved row count.
     */
    public function testEntriesOptionalProducesSameResultAsEntriesRequired(): void
    {
        $procedureEntry = [
            'procedure' => [
                'id' => ['extension' => 'proc-eq-ext', 'root' => 'proc-eq-root'],
                'code' => [
                    'code' => '41976001',
                    'displayName' => 'Cardiac catheterization',
                    'codeSystemName' => 'SNOMED-CT',
                ],
                'statusCode' => ['code' => 'completed'],
                'effectiveTime' => ['value' => '20210315'],
            ],
        ];

        // Run with entries-required OID (.7.1).
        $componentRequired = [
            'section' => [
                'templateId' => ['root' => '2.16.840.1.113883.10.20.22.2.7.1'],
                'entry' => $procedureEntry,
            ],
        ];
        $resultRequired = $this->parser->parseCDAEntryComponents([$componentRequired]);

        // Reset template data between the two calls.
        $this->setProperty('templateData', []);

        // Run with entries-optional OID (.7).
        $componentOptional = [
            'section' => [
                'templateId' => ['root' => '2.16.840.1.113883.10.20.22.2.7'],
                'entry' => $procedureEntry,
            ],
        ];
        $resultOptional = $this->parser->parseCDAEntryComponents([$componentOptional]);

        $rowsRequired = count($resultRequired['field_name_value_array']['procedure'] ?? []);
        $rowsOptional = count($resultOptional['field_name_value_array']['procedure'] ?? []);

        $this->assertGreaterThan(0, $rowsRequired, 'Entries-required OID must produce procedure rows');
        $this->assertSame(
            $rowsRequired,
            $rowsOptional,
            'Entries-optional OID must produce the same number of procedure rows as entries-required OID'
        );
    }

    private function setProperty(string $name, mixed $value): void
    {
        $prop = $this->reflection->getProperty($name);
        $prop->setValue($this->parser, $value);
    }
}
