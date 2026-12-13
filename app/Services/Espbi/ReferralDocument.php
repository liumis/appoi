<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * E027 siuntimas. Gavėjo kvalifikacija imama iš EspbiCatalog::referralTypes().
 * Order.type yra fiksuotas kodas 1. Dokumentas kuriamas final, todėl jį galima iškart pasirašyti.
 */
class ReferralDocument
{
    public function __construct(
        private readonly EspbiClient $client,
        private readonly ContextFactory $context,
        private readonly EspbiCatalog $catalog,
    ) {
    }

    /**
     * @param array{complaint: string, anamnesis: string, objective: string, treatment: string} $visit
     * @param string $targetQualification EspbiCatalog::referralTypes() raktas
     * @param string $diagnosisType primary arba secondary, imama iš jau sukurtos diagnozės
     */
    public function create(
        string $personalCode,
        string $requestorId,
        array $visit,
        string $targetQualification,
        string $note,
        string $diagnosisType = 'primary',
    ): EspbiResponse {
        $targets = $this->catalog->referralTypes();
        $types = $this->catalog->diagnosisTypes();
        $note = EspbiXml::clip($note);
        $complaint = EspbiXml::clip((string) ($visit['complaint'] ?? ''));
        $anamnesis = EspbiXml::clip((string) ($visit['anamnesis'] ?? ''));
        $objective = EspbiXml::clip((string) ($visit['objective'] ?? ''));
        $treatment = EspbiXml::clip((string) ($visit['treatment'] ?? ''));
        if (!isset($targets[$targetQualification], $types[$diagnosisType]) || $note === '' || $complaint === '' || $anamnesis === '' || $objective === '' || $treatment === '') {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Siuntimui reikia kvalifikacijos, aprašymo ir vizito tekstų.');
        }

        $ctx = $this->context->open($personalCode, $requestorId, true, true);
        $now = date('c');
        $qualificationCode = EspbiXml::escape($ctx->qualificationCode);
        $qualificationName = EspbiXml::escape($ctx->qualificationName);
        $targetCode = EspbiXml::escape($targetQualification);
        $targetName = EspbiXml::escape($targets[$targetQualification]);
        $typeCode = EspbiXml::escape($diagnosisType);
        $typeName = EspbiXml::escape($types[$diagnosisType]);
        $writtenNote = EspbiXml::escape($note);
        $patient = $ctx->patientRef;
        $feed = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">
    <entry><id>cid:1</id><content type="text/xml">
        <Provenance xmlns="http://hl7.org/fhir">
            <target><reference value="cid:2"/></target>
            <recorded value="{$now}"/>
            <reason><coding><system value="http://esveikata.lt/classifiers/EventType"/><code value="15"/><display value="Siuntimo konsultuoti, gydyti, tirti sukūrimas"/></coding></reason>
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
            <type><coding><system value="http://loinc.org"/><code value="57133-1"/></coding><text value="Medicinos dokumentų išrašas / siuntimas"/></type>
            <status value="final"/>
            <confidentiality><system value="http://esveikata.lt/classifiers/Confidentiality"/><code value="N"/></confidentiality>
            <subject><reference value="{$patient}"/></subject>
            <author><reference value="{$ctx->practitionerRef}"/></author>
            <custodian><reference value="{$ctx->organizationRef}"/></custodian>
            <event><code><coding><system value="http://esveikata.lt/classifiers/EventType"/><code value="15"/><display value="Siuntimo konsultuoti, gydyti, tirti sukūrimas"/></coding></code><detail><reference value="cid:1"/></detail></event>
            <encounter><reference value="{$ctx->encounterRef}"/></encounter>
            <section><code><coding><system value="http://loinc.org"/><code value="57133-1"/></coding></code><section><code><coding><system value="http://loinc.org"/><code value="57139-8"/></coding></code><content><reference value="cid:2000"/></content></section></section>
            <section><code><coding><system value="http://loinc.org"/><code value="55752-0"/></coding></code>
                <section><code><coding><system value="http://loinc.org"/><code value="75322-8"/></coding></code><content><reference value="cid:50"/></content></section>
                <section><code><coding><system value="http://loinc.org"/><code value="11348-0"/></coding></code><content><reference value="cid:3"/></content></section>
                <section><code><coding><system value="http://loinc.org"/><code value="8716-3"/></coding></code><content><reference value="cid:4"/></content></section>
                <section><code><coding><system value="http://loinc.org"/><code value="11535-2"/></coding></code><content><reference value="cid:161"/></content></section>
                <section><code><coding><system value="http://loinc.org"/><code value="55753-8"/></coding></code><section><code><coding><system value="http://loinc.org"/><code value="62387-6"/></coding></code><content><reference value="cid:15"/></content></section></section>
            </section>
            <section><code><coding><system value="http://loinc.org"/><code value="65842-7"/></coding></code><content><reference value="cid:19"/></content></section>
        </Composition>
    </content></entry>
XML;
        $feed .= EspbiXml::observation('cid:50', '75322-8', $complaint, $patient) . "\n";
        $feed .= EspbiXml::observation('cid:3', '11348-0', $anamnesis, $patient) . "\n";
        $feed .= EspbiXml::observation('cid:4', '8716-3', $objective, $patient) . "\n";
        $feed .= EspbiXml::observation('cid:15', '62387-6', $treatment, $patient) . "\n";
        $feed .= <<<XML
    <entry><id>cid:2000</id><content type="text/xml">
        <Order xmlns="http://hl7.org/fhir">
            <extension url="http://esveikata.lt/Profile/ltnhr-order#type"><valueCodeableConcept><coding><system value="http://esveikata.lt/classifiers/OrderType"/><code value="1"/><display value="Siuntimo konsultuoti, tirti ir gydyti skyrimas"/></coding></valueCodeableConcept></extension>
            <extension url="http://esveikata.lt/Profile/ltnhr-order#sourceQualification"><valueCodeableConcept><coding><system value="http://esveikata.lt/classifiers/QualificationCode"/><code value="{$qualificationCode}"/><display value="{$qualificationName}"/></coding></valueCodeableConcept></extension>
            <extension url="http://esveikata.lt/Profile/ltnhr-order#targetQualification"><valueCodeableConcept><coding><system value="http://esveikata.lt/classifiers/QualificationCode"/><code value="{$targetCode}"/><display value="{$targetName}"/></coding></valueCodeableConcept></extension>
            <date value="{$now}"/>
            <subject><reference value="{$patient}"/></subject>
            <source><reference value="{$ctx->practitionerRef}"/></source>
            <reasonResource><reference value="cid:241"/></reasonResource>
            <detail><reference value="{$ctx->encounterRef}"/></detail>
            <detail><reference value="cid:2001"/></detail>
        </Order>
    </content></entry>
    <entry><id>cid:241</id><content type="text/xml"><List xmlns="http://hl7.org/fhir"><code><coding><system value="http://loinc.org"/><code value="42347-5"/></coding></code><mode value="working"/><entry><item><reference value="{$ctx->conditionRef}"/></item></entry></List></content></entry>
    <entry><id>cid:2001</id><content type="text/xml"><DiagnosticOrder xmlns="http://hl7.org/fhir"><subject><reference value="{$patient}"/></subject><clinicalNotes value="{$writtenNote}"/><status value="requested"/><priority value="routine"/></DiagnosticOrder></content></entry>
    <entry><id>cid:161</id><content type="text/xml"><List xmlns="http://hl7.org/fhir"><code><coding><system value="http://loinc.org"/><code value="11535-2"/></coding></code><mode value="working"/><entry><flag><coding><system value="http://esveikata.lt/classifiers/Condition/DiagnosisType"/><code value="{$typeCode}"/><display value="{$typeName}"/></coding></flag><item><reference value="{$ctx->conditionRef}"/></item></entry></List></content></entry>
    <entry><id>cid:19</id><content type="text/xml"><List xmlns="http://hl7.org/fhir"><code><coding><system value="http://loinc.org"/><code value="65842-7"/></coding></code><mode value="working"/><entry><item><reference value="cid:20"/></item></entry></List></content></entry>
    <entry><id>cid:20</id><content type="text/xml"><OrderResponse xmlns="http://hl7.org/fhir"><request><reference value="cid:2000"/></request><date value="{$now}"/><who><reference value="{$ctx->practitionerRef}"/></who><code value="pending"/></OrderResponse></content></entry>
</feed>
XML;

        return $this->client->post('', $requestorId, $feed);
    }
}
