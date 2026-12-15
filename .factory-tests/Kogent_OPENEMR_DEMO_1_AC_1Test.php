<?php

/**
 * Kogent_OPENEMR_DEMO_1_AC_1Test.php
 *
 * AC-1: Vital Signs section with templateId root 2.16.840.1.113883.10.20.22.2.4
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

final class Kogent_OPENEMR_DEMO_1_AC_1Test extends TestCase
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
     * When the Vital Signs section uses the "entries optional" templateId
     * (2.16.840.1.113883.10.20.22.2.4 — without the .1 suffix), the importer
     * must process the section and save the vital sign rows, not skip them.
     */
    public function testVitalSignsWithEntriesOptionalTemplateIdAreSaved(): void
    {
        // A single vital-sign organizer entry: temperature reading with a known LOINC code.
        $vitalSignEntry = [
            'organizer' => [
                'id' => ['extension' => 'vs-test-ext', 'root' => 'vs-test-root'],
                'component' => [
                    0 => [
                        'observation' => [
                            'effectiveTime' => ['value' => '202201011200'],
                            'code' => ['code' => '8310-5'],
                            'value' => ['value' => '98.6'],
                        ],
                    ],
                ],
            ],
        ];

        // The "entries optional" templateId — the one NOT currently in the OID map.
        $component = [
            'section' => [
                'templateId' => ['root' => '2.16.840.1.113883.10.20.22.2.4'],
                'entry' => $vitalSignEntry,
            ],
        ];

        $result = $this->parser->parseCDAEntryComponents([$component]);

        // The section must have been processed: at least one vital-sign row saved.
        $this->assertArrayHasKey(
            'field_name_value_array',
            $result,
            'parseCDAEntryComponents must return templateData with field_name_value_array when the section is processed'
        );
        $this->assertArrayHasKey(
            'vital_sign',
            $result['field_name_value_array'],
            'Vital Signs section with templateId 2.16.840.1.113883.10.20.22.2.4 must be imported (not skipped); ' .
            'field_name_value_array[vital_sign] must be populated'
        );
        $this->assertNotEmpty(
            $result['field_name_value_array']['vital_sign'],
            'At least one vital-sign row must be saved when the entries-optional Vital Signs section is imported'
        );
    }

    /**
     * The entries-optional templateId (2.16.840.1.113883.10.20.22.2.4) must behave
     * identically to the entries-required templateId (2.16.840.1.113883.10.20.22.2.4.1):
     * the same vital-sign entry produces the same saved row count.
     */
    public function testEntriesOptionalProducesSameResultAsEntriesRequired(): void
    {
        $vitalSignEntry = [
            'organizer' => [
                'id' => ['extension' => 'vs-eq-ext', 'root' => 'vs-eq-root'],
                'component' => [
                    0 => [
                        'observation' => [
                            'effectiveTime' => ['value' => '202206151000'],
                            'code' => ['code' => '8302-2'],
                            'value' => ['value' => '170'],
                        ],
                    ],
                ],
            ],
        ];

        // Run with entries-required OID (.4.1).
        $componentRequired = [
            'section' => [
                'templateId' => ['root' => '2.16.840.1.113883.10.20.22.2.4.1'],
                'entry' => $vitalSignEntry,
            ],
        ];
        $resultRequired = $this->parser->parseCDAEntryComponents([$componentRequired]);

        // Reset template data between the two calls.
        $this->setProperty('templateData', []);

        // Run with entries-optional OID (.4).
        $componentOptional = [
            'section' => [
                'templateId' => ['root' => '2.16.840.1.113883.10.20.22.2.4'],
                'entry' => $vitalSignEntry,
            ],
        ];
        $resultOptional = $this->parser->parseCDAEntryComponents([$componentOptional]);

        $rowsRequired = count($resultRequired['field_name_value_array']['vital_sign'] ?? []);
        $rowsOptional = count($resultOptional['field_name_value_array']['vital_sign'] ?? []);

        $this->assertGreaterThan(0, $rowsRequired, 'Entries-required OID must produce vital-sign rows');
        $this->assertSame(
            $rowsRequired,
            $rowsOptional,
            'Entries-optional OID must produce the same number of vital-sign rows as entries-required OID'
        );
    }

    private function setProperty(string $name, mixed $value): void
    {
        $prop = $this->reflection->getProperty($name);
        $prop->setValue($this->parser, $value);
    }
}
