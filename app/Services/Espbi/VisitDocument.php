<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * E025 ambulatorinio apsilankymo aprašymas.
 * Dokumentas kuriamas būsena final, nes preliminary ESPBI pasirašyti atmeta.
 * Diagnozė kuriama tame pačiame pakete. Atskirai siųsta Condition anksčiau nepraeidavo.
 */
class VisitDocument
{
    public function __construct(
        private readonly EspbiClient $client,
        private readonly ContextFactory $context,
        private readonly EspbiCatalog $catalog,
    ) {
    }

    /**
     * @param array{complaint: string, anamnesis: string, objective: string, plan?: string, tests?: string, treatment: string, recommendations: string, remarks?: string} $visit
     * @param array{code: string, type: string, status: string, verification: string, severity?: string, date: string, notes?: string, circumstances?: string} $diagnosis
     */
    public function create(string $personalCode, string $requestorId, array $visit, array $diagnosis): EspbiResponse
    {
        $visit = [
            'complaint' => EspbiXml::clip((string) ($visit['complaint'] ?? '')),
            'anamnesis' => EspbiXml::clip((string) ($visit['anamnesis'] ?? '')),
            'objective' => EspbiXml::clip((string) ($visit['objective'] ?? '')),
            'plan' => EspbiXml::clip((string) ($visit['plan'] ?? '')),
            'tests' => EspbiXml::clip((string) ($visit['tests'] ?? '')),
            'treatment' => EspbiXml::clip((string) ($visit['treatment'] ?? '')),
            'recommendations' => EspbiXml::clip((string) ($visit['recommendations'] ?? '')),
            'remarks' => EspbiXml::clip((string) ($visit['remarks'] ?? '')),
        ];
        $missing = [];
        foreach (['complaint' => 'nusiskundimus', 'anamnesis' => 'anamnezę', 'objective' => 'būklės įvertinimą', 'treatment' => 'taikytą gydymą', 'recommendations' => 'rekomendacijas'] as $key => $label) {
            if ($visit[$key] === '') {
                $missing[] = $label;
            }
        }
        if ($missing !== []) {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Užpildykite ' . implode(', ', $missing) . '.');
        }

        $code = (string) $diagnosis['code'];
        $type = (string) $diagnosis['type'];
        $status = (string) $diagnosis['status'];
        $verification = (string) ($diagnosis['verification'] ?? 'confirmed');
        $severity = (string) ($diagnosis['severity'] ?? '');
        $date = (string) $diagnosis['date'];
        $notes = EspbiXml::clip((string) ($diagnosis['notes'] ?? ''));
        $circumstances = EspbiXml::clip((string) ($diagnosis['circumstances'] ?? ''));
        $titles = $this->catalog->diagnosisCodes();
        if (!isset($titles[$code], $this->catalog->diagnosisTypes()[$type], $this->catalog->clinicalStatuses()[$status], $this->catalog->verificationStatuses()[$verification])) {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Diagnozės kodas arba būsena netinka.');
        }
        if ($severity !== '' && !isset($this->catalog->severities()[$severity])) {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Diagnozės sunkumas netinka.');
        }
        if (in_array($status, $this->catalog->closedStatuses(), true) && $circumstances === '') {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Šiai diagnozės būsenai užpildykite sprendimo aplinkybes.');
        }

        $ctx = $this->context->open($personalCode, $requestorId, true, false);
        $now = date('c');
        $onset = $date === date('Y-m-d') ? $now : $date . 'T08:00:00' . date('P');
        $period = '<start value="' . EspbiXml::escape($onset) . '"/>';
        if (in_array($status, $this->catalog->closedStatuses(), true)) {
            $period .= '<end value="' . EspbiXml::escape($onset) . '"/>';
        }
        // Lėtinė būsena ESPBI priima tik kaip patvirtintą.
        if ($status === '90734009') {
            $verification = 'confirmed';
        }
        $legacy = match ($verification) {
            'confirmed' => 'confirmed',
            'refuted', 'entered-in-error' => 'refuted',
            default => 'working',
        };
        $circumstancesXml = $circumstances === '' ? '' : '<extension url="http://esveikata.lt/Profile/ltnhr-condition#decisionCircumstances"><valueString value="' . EspbiXml::escape($circumstances) . '"/></extension>';
        $severityXml = $severity === '' ? '' : '<severity><coding><system value="http://snomed.info/sct"/><code value="' . EspbiXml::escape($severity) . '"/><display value="' . EspbiXml::escape($this->catalog->severities()[$severity]) . '"/></coding></severity>';
        $notesXml = $notes === '' ? '' : '<notes value="' . EspbiXml::escape($notes) . '"/>';
        $planSection = $visit['plan'] === '' ? '' : '<section><code><coding><system value="http://loinc.org"/><code value="56851-9"/></coding></code><section><code><coding><system value="http://loinc.org"/><code value="56447-6"/></coding></code><content><reference value="cid:5"/></content></section></section>';
        $extra = '';
        if ($visit['tests'] !== '') {
            $extra .= '<section><code><coding><system value="http://loinc.org"/><code value="34075-2"/></coding></code><section><code><coding><system value="http://loinc.org"/><code value="30954-2"/></coding></code><content><reference value="cid:23"/></content></section></section>';
        }
        if ($visit['remarks'] !== '') {
            $extra .= '<section><code><coding><system value="http://loinc.org"/><code value="48767-8"/></coding></code><content><reference value="cid:39"/></content></section>';
        }
        $qualificationCode = EspbiXml::escape($ctx->qualificationCode);
        $qualificationName = EspbiXml::escape($ctx->qualificationName);
        $typeCode = EspbiXml::escape($type);
        $typeName = EspbiXml::escape($this->catalog->diagnosisTypes()[$type]);
        $statusCode = EspbiXml::escape($status);
        $statusName = EspbiXml::escape($this->catalog->clinicalStatuses()[$status]);
        $verificationName = EspbiXml::escape($this->catalog->verificationStatuses()[$verification]);
        $diagnosisCode = EspbiXml::escape($code);
        $diagnosisTitle = EspbiXml::escape($titles[$code]);
        $day = EspbiXml::escape($date);
        $patient = $ctx->patientRef;
        $feed = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">
    <entry><id>cid:1</id><content type="text/xml">
        <Provenance xmlns="http://hl7.org/fhir">
            <target><reference value="cid:2"/></target>
            <recorded value="{$now}"/>
            <reason><coding><system value="http://esveikata.lt/classifiers/EventType"/><code value="2"/><display value="Ambulatorinės gydymo paslaugos suteikimas (apsilankymas)"/></coding></reason>
            <agent>
                <role><system value="http://hl7.org/fhir/provenance-participant-role"/><code value="author"/></role>
                <type><system value="http://hl7.org/fhir/provenance-participant-type"/><code value="practitioner"/></type>
                <reference value="{$ctx->practitionerRef}"/>
            </agent>
        </Provenance>
    </content></entry>
    <entry><id>cid:2</id><content type="text/xml">
        <Composition xmlns="http://hl7.org/fhir">
            <extension url="http://esveikata.lt/Profile/ltnhr-core#meta"><extension url="http://esveikata.lt/Profile/ltnhr-core#meta.profile"><valueString value="http://esveikata.lt/Profile/Composition/v29"/></extension></extension>
            <extension url="http://esveikata.lt/Profile/ltnhr-composition#authorDepartment"><valueResource><reference value="{$ctx->organizationRef}"/></valueResource></extension>
            <extension url="http://esveikata.lt/Profile/ltnhr-composition#authorQualification"><valueCodeableConcept><coding><system value="http://esveikata.lt/classifiers/QualificationCode"/><code value="{$qualificationCode}"/><display value="{$qualificationName}"/></coding></valueCodeableConcept></extension>
            <date value="{$now}"/>
            <type><coding><system value="http://loinc.org"/><code value="34108-1"/></coding><text value="Ambulatorinio apsilankymo aprašymas"/></type>
            <status value="final"/>
            <confidentiality><system value="http://esveikata.lt/classifiers/Confidentiality"/><code value="N"/></confidentiality>
            <subject><reference value="{$patient}"/></subject>
            <author><reference value="{$ctx->practitionerRef}"/></author>
            <custodian><reference value="{$ctx->organizationRef}"/></custodian>
            <event><code><coding><system value="http://esveikata.lt/classifiers/EventType"/><code value="2"/><display value="Ambulatorinės gydymo paslaugos suteikimas (apsilankymas)"/></coding></code><detail><reference value="cid:1"/></detail></event>
            <encounter><reference value="{$ctx->encounterRef}"/></encounter>
            <section><code><coding><system value="http://loinc.org"/><code value="55752-0"/></coding></code>
                <section><code><coding><system value="http://loinc.org"/><code value="75322-8"/></coding></code><content><reference value="cid:50"/></content></section>
                <section><code><coding><system value="http://loinc.org"/><code value="11348-0"/></coding></code><content><reference value="cid:3"/></content></section>
                <section><code><coding><system value="http://loinc.org"/><code value="8716-3"/></coding></code><content><reference value="cid:4"/></content></section>
                {$planSection}
                <section><code><coding><system value="http://loinc.org"/><code value="11535-2"/></coding></code><content><reference value="cid:161"/></content></section>
                <section><code><coding><system value="http://loinc.org"/><code value="55753-8"/></coding></code><section><code><coding><system value="http://loinc.org"/><code value="62387-6"/></coding></code><content><reference value="cid:15"/></content></section></section>
                <section><code><coding><system value="http://loinc.org"/><code value="39221-7"/></coding></code><section><code><coding><system value="http://loinc.org"/><code value="39223-3"/></coding></code><content><reference value="cid:16"/></content></section></section>
                {$extra}
            </section>
        </Composition>
    </content></entry>
XML;
        $feed .= EspbiXml::observation('cid:50', '75322-8', $visit['complaint'], $patient) . "\n";
        $feed .= EspbiXml::observation('cid:3', '11348-0', $visit['anamnesis'], $patient) . "\n";
        $feed .= EspbiXml::observation('cid:4', '8716-3', $visit['objective'], $patient) . "\n";
        if ($visit['plan'] !== '') {
            $feed .= EspbiXml::observation('cid:5', '56447-6', $visit['plan'], $patient) . "\n";
        }
        $feed .= EspbiXml::observation('cid:15', '62387-6', $visit['treatment'], $patient) . "\n";
        $feed .= EspbiXml::observation('cid:16', '39223-3', $visit['recommendations'], $patient) . "\n";
        if ($visit['tests'] !== '') {
            $feed .= EspbiXml::observation('cid:23', '30954-2', $visit['tests'], $patient) . "\n";
        }
        if ($visit['remarks'] !== '') {
            $feed .= EspbiXml::observation('cid:39', '48767-8', $visit['remarks'], $patient) . "\n";
        }
        $feed .= <<<XML
    <entry><id>cid:30</id><content type="text/xml">
        <Condition xmlns="http://hl7.org/fhir">
            <extension url="http://esveikata.lt/Profile/ltnhr-condition#diagnosisType"><valueCodeableConcept><coding><system value="http://esveikata.lt/classifiers/Condition/DiagnosisType"/><code value="{$typeCode}"/><display value="{$typeName}"/></coding></valueCodeableConcept></extension>
            <extension url="http://esveikata.lt/Profile/ltnhr-condition#onsetPeriod"><valuePeriod>{$period}</valuePeriod></extension>
            <extension url="http://esveikata.lt/Profile/ltnhr-condition#clinicalStatus"><valueCodeableConcept><coding><system value="http://snomed.info/sct"/><code value="{$statusCode}"/><display value="{$statusName}"/></coding></valueCodeableConcept></extension>
            <extension url="http://esveikata.lt/Profile/ltnhr-condition#verificationStatus"><valueCodeableConcept><coding><system value="http://terminology.hl7.org/CodeSystem/allergyintolerance-verification"/><code value="{$verification}"/><display value="{$verificationName}"/></coding></valueCodeableConcept></extension>
            {$circumstancesXml}
            <extension url="http://esveikata.lt/Profile/ltnhr-condition#recordedDate"><valueDateTime value="{$onset}"/></extension>
            <subject><reference value="{$patient}"/></subject>
            <encounter><reference value="{$ctx->encounterRef}"/></encounter>
            <asserter><reference value="{$ctx->practitionerRef}"/></asserter>
            <dateAsserted value="{$day}"/>
            <code><coding><system value="http://esveikata.lt/classifiers/TLK-10-AM"/><code value="{$diagnosisCode}"/><display value="{$diagnosisTitle}"/></coding></code>
            <category><coding><system value="http://esveikata.lt/classifiers/Condition/Category"/><code value="1"/><display value="ESI kontekstas"/></coding></category>
            <status value="{$legacy}"/>
            {$severityXml}
            {$notesXml}
        </Condition>
    </content></entry>
    <entry><id>cid:161</id><content type="text/xml">
        <List xmlns="http://hl7.org/fhir">
            <code><coding><system value="http://loinc.org"/><code value="11535-2"/></coding></code>
            <mode value="working"/>
            <entry><flag><coding><system value="http://esveikata.lt/classifiers/Condition/DiagnosisType"/><code value="{$typeCode}"/><display value="{$typeName}"/></coding></flag><item><reference value="cid:30"/></item></entry>
        </List>
    </content></entry>
</feed>
XML;

        return $this->client->post('', $requestorId, $feed);
    }
}
