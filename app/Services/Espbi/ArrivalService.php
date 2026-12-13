<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * Atvykimas. Vienas Encounter be Provenance įvykio ESPBI atmeta,
 * todėl atvykimas siunčiamas Atom paketu: įvykis nurodo į susitikimą.
 */
class ArrivalService
{
    /**
     * @var array<string, string>
     */
    public const HELP_TYPES = [
        'planned' => 'Planinė pagalba',
        'emergency_assistance' => 'Būtinoji pagalba',
        'other' => 'Kita',
    ];

    /**
     * @var array<string, string>
     */
    public const EVENT_CLASSES = [
        'ambulatory' => 'Ambulatorinis apsilankymas',
        'home' => 'Paslaugos paciento namuose',
        'virtual' => 'Virtualus apsilankymas',
        'inpatient' => 'Stacionarinis apsilankymas',
        'field' => 'Apsilankymas vaistinėje',
    ];

    /**
     * @var array<string, array{0: string, 1: string}>
     */
    public const EVENT_CODES = [
        'ambulatory' => ['1', 'Atvykimas į SPĮ gauti ambulatorinių paslaugų'],
        'home' => ['1', 'Atvykimas į SPĮ gauti ambulatorinių paslaugų'],
        'inpatient' => ['7', 'Atvykimas į stacionarą'],
        'virtual' => ['24', 'Paslaugų teikimas pacientui neatvykus į SPĮ'],
        'field' => ['6', 'Vaistinio preparato ir (ar) kompensuojamosios medicinos pagalbos priemonės išdavimas (pardavimas)'],
    ];

    /**
     * @var array<string, string>
     */
    public const ENCOUNTER_TYPES = [
        'by_order' => 'Pagal siuntimą',
        'by_paper_order' => 'Pagal sistemoje neregistruotą siuntimą',
        'pharmacy' => 'Kreipimasis dėl vaistų ar MPP',
        'bus' => 'Kreipimasis dėl MPP prekybos vietoje',
        'audit' => 'Medicininės dokumentacijos auditas',
    ];

    /**
     * @var array<string, string>
     */
    public const SERVICE_REASONS = [
        'remote_consultation' => 'Nuotolinė konsultacija pacientui',
        'doctor2doctor' => 'Nuotolinė konsultacija gydytojas-gydytojui',
        'test_performance' => 'Tyrimo atlikimas',
        'documentation' => 'Dokumentų tvarkymas',
        'treatment' => 'Gydymo paslaugų teikimas paciento namuose',
        'care' => 'Slauga paciento namuose',
    ];

    public const DENTAL_HELP_TYPE = 'planned';

    public const DENTAL_EVENT_CLASS = 'ambulatory';

    public function __construct(
        private readonly EspbiClient $client,
        private readonly ContextFactory $context,
    ) {}

    /**
     * @param  string  $helpType  planned, emergency_assistance arba other
     * @param  string  $eventClass  ambulatory, home, virtual, inpatient arba field
     * @param  string  $encounterType  neprivalomas atvykimo tipas. by_paper_order čia negalimas. by_order reikalauja pasirinkto siuntimo
     * @param  string  $serviceReason  neprivalomas aptarnavimo būdas
     * @param  string  $orderRef  Order/123 arba Order/123/_history/1, tik tipui by_order
     */
    public function create(
        string $personalCode,
        string $requestorId,
        string $helpType,
        string $eventClass,
        string $encounterType = '',
        string $serviceReason = '',
        string $orderRef = '',
    ): EspbiResponse {
        $help = self::HELP_TYPES;
        $events = self::EVENT_CODES;
        $types = self::ENCOUNTER_TYPES;
        $reasons = self::SERVICE_REASONS;
        if (! isset($help[$helpType], $events[$eventClass]) || ($encounterType !== '' && ! isset($types[$encounterType])) || ($serviceReason !== '' && ! isset($reasons[$serviceReason]))) {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Atvykimo pasirinkimas netinka.');
        }
        if ($encounterType === 'by_paper_order') {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Popierinis siuntimas šioje formoje nekuriamas.');
        }
        if ($encounterType === 'by_order' && preg_match('#^Order/\d+(?:/_history/\d+)?$#', $orderRef) !== 1) {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Pasirinkite siuntimą.');
        }

        $ctx = $this->context->open($personalCode, $requestorId, false, false);
        $now = date('c');
        $emi = 'PUB-TEST-'.date('Ymd-His');
        $serviceXml = $serviceReason === '' ? '' : '<extension url="http://esveikata.lt/Profile/ltnhr-encounter#reasonCode"><valueCodeableConcept><coding><system value="http://esveikata.lt/classifiers/Encounter/ReasonCode"/><code value="'.EspbiXml::escape($serviceReason).'"/><display value="'.EspbiXml::escape($reasons[$serviceReason]).'"/></coding></valueCodeableConcept></extension>';
        $typeXml = $encounterType === '' ? '' : '<type><coding><system value="http://esveikata.lt/classifiers/Encounter/Type"/><code value="'.EspbiXml::escape($encounterType).'"/><display value="'.EspbiXml::escape($types[$encounterType]).'"/></coding></type>';
        $orderXml = $encounterType === 'by_order' ? '<indication><reference value="'.EspbiXml::escape($orderRef).'"/></indication>' : '';
        [$eventCode, $eventName] = $events[$eventClass];
        $feed = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">
    <entry><id>cid:1</id><content type="text/xml">
        <Provenance xmlns="http://hl7.org/fhir">
            <target><reference value="cid:2"/></target>
            <recorded value="{$now}"/>
            <reason><coding><system value="http://esveikata.lt/classifiers/EventType"/><code value="{$eventCode}"/><display value="{$eventName}"/></coding></reason>
            <agent>
                <role><system value="http://hl7.org/fhir/provenance-participant-role"/><code value="author"/></role>
                <type><system value="http://hl7.org/fhir/provenance-participant-type"/><code value="practitioner"/></type>
                <reference value="{$ctx->practitionerRef}"/>
            </agent>
        </Provenance>
    </content></entry>
    <entry><id>cid:2</id><content type="text/xml">
<Encounter xmlns="http://hl7.org/fhir">
    <extension url="http://esveikata.lt/Profile/ltnhr-encounter#insurance">
        <extension url="http://esveikata.lt/Profile/ltnhr-encounter#insurance.insured"><valueBoolean value="true"/></extension>
        <extension url="http://esveikata.lt/Profile/ltnhr-encounter#insurance.insuranceAssertedAt"><valueDateTime value="{$now}"/></extension>
    </extension>
    <extension url="http://esveikata.lt/Profile/ltnhr-encounter#emiNumber"><valueString value="{$emi}"/></extension>
    <extension url="http://esveikata.lt/Profile/ltnhr-encounter#serviceType">
        <valueCodeableConcept><coding><system value="http://esveikata.lt/classifiers/Encounter/ServiceType"/><code value="{$helpType}"/><display value="{$help[$helpType]}"/></coding></valueCodeableConcept>
    </extension>
    {$serviceXml}
    <status value="in progress"/>
    <class value="{$eventClass}"/>
    {$typeXml}
    {$orderXml}
    <subject><reference value="{$ctx->patientRef}"/></subject>
    <participant>
        <type><coding><system value="http://hl7.org/fhir/participant-type"/><code value="ADM"/><display value="admitter"/></coding></type>
        <individual><reference value="{$ctx->practitionerRef}"/></individual>
    </participant>
    <period><start value="{$now}"/></period>
    <serviceProvider><reference value="{$ctx->organizationRef}"/></serviceProvider>
</Encounter>
    </content></entry>
</feed>
XML;

        return $this->client->post('', $requestorId, $feed);
    }
}
