<?php

/**
 * Kogent_OPENEMR_DEMO_1_AC_2Test.php
 *
 * AC-2: Allergies section with templateId root 2.16.840.1.113883.10.20.22.2.6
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

final class Kogent_OPENEMR_DEMO_1_AC_2Test extends TestCase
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
     * When the Allergies section uses the "entries optional" templateId
     * (2.16.840.1.113883.10.20.22.2.6 — without the .1 suffix), the importer
     * must process the section and save the allergy rows, not skip them.
     */
    public function testAllergiesWithEntriesOptionalTemplateIdAreSaved(): void
    {
        // A single allergy entry using the act path (the standard CCDA structure).
        $allergyEntry = [
            'act' => [
                'id' => ['extension' => 'allergy-eo-ext'],
                'effectiveTime' => [
                    'low' => ['value' => '20190601'],
                    'high' => ['value' => '20190701'],
                ],
                'entryRelationship' => [
                    'observation' => [
                        'participant' => [
                            'participantRole' => [
                                'playingEntity' => [
                                    'code' => [
                                        'code' => '7980',
                                        'displayName' => 'Penicillin',
                                        'codeSystemName' => 'RXNORM',
                                    ],
                                ],
                            ],
                        ],
                        'entryRelationship' => [
                            0 => ['observation' => ['value' => ['displayName' => 'Active']]],
                            1 => ['observation' => ['value' => ['code' => '247472004', 'displayName' => 'Hives']]],
                            2 => ['observation' => ['value' => ['code' => '24484000']]],
                        ],
                        'performer' => ['assignedEntity' => ['time' => ['value' => '20190605']]],
                    ],
                ],
            ],
        ];

        // The "entries optional" templateId — the one NOT currently in the OID map.
        $component = [
            'section' => [
                'templateId' => ['root' => '2.16.840.1.113883.10.20.22.2.6'],
                'entry' => $allergyEntry,
            ],
        ];

        $result = $this->parser->parseCDAEntryComponents([$component]);

        // The section must have been processed: at least one allergy row saved.
        $this->assertArrayHasKey(
            'field_name_value_array',
            $result,
            'parseCDAEntryComponents must return templateData with field_name_value_array when the section is processed'
        );
        $this->assertArrayHasKey(
            'lists2',
            $result['field_name_value_array'],
            'Allergies section with templateId 2.16.840.1.113883.10.20.22.2.6 must be imported (not skipped); ' .
            'field_name_value_array[lists2] must be populated'
        );
        $this->assertNotEmpty(
            $result['field_name_value_array']['lists2'],
            'At least one allergy row must be saved when the entries-optional Allergies section is imported'
        );
    }

    /**
     * The entries-optional templateId (2.16.840.1.113883.10.20.22.2.6) must behave
     * identically to the entries-required templateId (2.16.840.1.113883.10.20.22.2.6.1):
     * the same allergy entry produces the same saved row count.
     */
    public function testEntriesOptionalProducesSameResultAsEntriesRequired(): void
    {
        $allergyEntry = [
            'act' => [
                'id' => ['extension' => 'allergy-eq-ext'],
                'effectiveTime' => [
                    'low' => ['value' => '20200101'],
                ],
                'entryRelationship' => [
                    'observation' => [
                        'participant' => [
                            'participantRole' => [
                                'playingEntity' => [
                                    'code' => [
                                        'code' => '2670',
                                        'displayName' => 'Codeine',
                                        'codeSystemName' => 'RXNORM',
                                    ],
                                ],
                            ],
                        ],
                        'entryRelationship' => [
                            0 => ['observation' => ['value' => ['displayName' => 'Inactive']]],
                            1 => ['observation' => ['value' => ['code' => 'R-CODE', 'displayName' => 'Nausea']]],
                            2 => ['observation' => ['value' => ['code' => 'S-CODE']]],
                        ],
                        'performer' => [],
                    ],
                ],
            ],
        ];

        // Run with entries-required OID (.6.1).
        $componentRequired = [
            'section' => [
                'templateId' => ['root' => '2.16.840.1.113883.10.20.22.2.6.1'],
                'entry' => $allergyEntry,
            ],
        ];
        $resultRequired = $this->parser->parseCDAEntryComponents([$componentRequired]);

        // Reset template data between the two calls.
        $this->setProperty('templateData', []);

        // Run with entries-optional OID (.6).
        $componentOptional = [
            'section' => [
                'templateId' => ['root' => '2.16.840.1.113883.10.20.22.2.6'],
                'entry' => $allergyEntry,
            ],
        ];
        $resultOptional = $this->parser->parseCDAEntryComponents([$componentOptional]);

        $rowsRequired = count($resultRequired['field_name_value_array']['lists2'] ?? []);
        $rowsOptional = count($resultOptional['field_name_value_array']['lists2'] ?? []);

        $this->assertGreaterThan(0, $rowsRequired, 'Entries-required OID must produce allergy rows');
        $this->assertSame(
            $rowsRequired,
            $rowsOptional,
            'Entries-optional OID must produce the same number of allergy rows as entries-required OID'
        );
    }

    private function setProperty(string $name, mixed $value): void
    {
        $prop = $this->reflection->getProperty($name);
        $prop->setValue($this->parser, $value);
    }
}
