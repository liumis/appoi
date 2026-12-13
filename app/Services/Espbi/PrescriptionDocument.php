<?php

declare(strict_types=1);

namespace App\Services\Espbi;

/**
 * EREC01 receptas. Tipo kodas imamas iš EspbiCatalog::prescriptionTypes().
 * Būsena kuriama final. Recepto būsena active turi būti modifierExtension, ne plikas valueCode.
 * Kas pasirašo būseną, nurodomas Practitioner numeriu be istorijos versijos.
 */
class PrescriptionDocument
{
    public function __construct(
        private readonly EspbiClient $client,
        private readonly ContextFactory $context,
        private readonly EspbiCatalog $catalog,
    ) {}

    /**
     * @param  array{name: string, dosage: string, medicationId?: string, activeSubstance?: string, strength?: string, form?: string, making?: string}  $product
     */
    public function create(
        string $personalCode,
        string $requestorId,
        string $type,
        string $diagnosisCode,
        array $product,
    ): EspbiResponse {
        $types = $this->catalog->prescriptionTypes();
        $titles = $this->catalog->diagnosisCodes();
        $name = EspbiXml::clip((string) ($product['name'] ?? ''));
        $dosage = EspbiXml::clip((string) ($product['dosage'] ?? ''));
        $substance = EspbiXml::clip((string) ($product['activeSubstance'] ?? ''));
        $strength = EspbiXml::clip((string) ($product['strength'] ?? ''));
        $form = EspbiXml::clip((string) ($product['form'] ?? ''));
        $making = EspbiXml::clip((string) ($product['making'] ?? ''));
        $medicationId = trim((string) ($product['medicationId'] ?? ''));
        if (! isset($types[$type], $titles[$diagnosisCode]) || $name === '' || $dosage === '') {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Receptui reikia tipo, pavadinimo, vartojimo ir TLK kodo.');
        }
        if ($type === 'va' && preg_match('/^\d+$/', $medicationId) !== 1) {
            throw new EspbiException(new EspbiResponse(0, '', ''), 'Pasirinkite vaistą iš registro.');
        }

        $otherXml = '';
        $contained = '';
        $medicationRef = '';
        if ($type === 'va') {
            $medication = $this->client->get('/Medication/'.$medicationId, $requestorId);
            if (! $medication->successful()) {
                throw new EspbiException($medication, 'Vaisto registre nepavyko rasti.');
            }
            $medicationRef = '<medication><reference value="'.EspbiXml::escape(EspbiXml::versioned($medication, 'Medication', $medicationId)).'"/></medication>';
        } else {
            $otherXml = '<extension url="http://esveikata.lt/Profile/lt-med-prescription#other"><extension url="http://esveikata.lt/Profile/lt-med-prescription#otherName"><valueString value="'.EspbiXml::escape($name).'"/></extension></extension>';
            $productBits = '';
            if ($type === 'ev' && $making !== '') {
                $productBits .= '<extension url="http://esveikata.lt/Profile/ltnhr-medication#extemporaneous"><extension url="http://esveikata.lt/Profile/ltnhr-medication#extemporaneousDescription"><valueString value="'.EspbiXml::escape($making).'"/></extension></extension>';
            }
            if ($substance !== '') {
                $productBits .= '<extension url="http://esveikata.lt/Profile/ltnhr-medication#activeSubstances"><valueString value="'.EspbiXml::escape($substance).'"/></extension>';
            }
            if ($strength !== '') {
                $productBits .= '<extension url="http://esveikata.lt/Profile/ltnhr-medication#strength"><valueString value="'.EspbiXml::escape($strength).'"/></extension>';
            }
            if ($form !== '') {
                $productBits .= '<extension url="http://esveikata.lt/Profile/ltnhr-medication#form"><valueString value="'.EspbiXml::escape($form).'"/></extension>';
            }
            $contained = $productBits === '' ? '' : '<contained><Medication id="1" xmlns="http://hl7.org/fhir"><name value="'.EspbiXml::escape($name).'"/><product>'.$productBits.'</product></Medication></contained>';
            $medicationRef = $productBits === '' ? '' : '<medication><reference value="#1"/></medication>';
        }

        $ctx = $this->context->open($personalCode, $requestorId, true, false);
        $now = date('c');
        $start = date('Y-m-d');
        $end = date('Y-m-d', strtotime('+10 days'));
        $qualificationCode = EspbiXml::escape($ctx->qualificationCode);
        $qualificationName = EspbiXml::escape($ctx->qualificationName);
        $typeCode = EspbiXml::escape($type);
        $code = EspbiXml::escape($diagnosisCode);
        $title = EspbiXml::escape($titles[$diagnosisCode]);
        $requestor = EspbiXml::escape($requestorId);
        $writtenDosage = EspbiXml::escape($dosage);
        $feed = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">
    <entry><id>cid:1</id><content type="text/xml">
        <Provenance xmlns="http://hl7.org/fhir">
            <target><reference value="cid:2"/></target>
            <recorded value="{$now}"/>
            <reason><coding><system value="http://esveikata.lt/classifiers/EventType"/><code value="5"/><display value="Recepto išrašymas"/></coding></reason>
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
            <type><coding><system value="http://loinc.org"/><code value="57833-6"/></coding><text value="EREC01 Vaisto ar MPP skyrimas"/></type>
            <status value="final"/>
            <confidentiality><system value="http://esveikata.lt/classifiers/Confidentiality"/><code value="N"/></confidentiality>
            <subject><reference value="{$ctx->patientRef}"/></subject>
            <author><reference value="{$ctx->practitionerRef}"/></author>
            <custodian><reference value="{$ctx->organizationRef}"/></custodian>
            <event><code><coding><system value="http://esveikata.lt/classifiers/EventType"/><code value="5"/><display value="Recepto išrašymas"/></coding></code><detail><reference value="cid:1"/></detail></event>
            <encounter><reference value="{$ctx->encounterRef}"/></encounter>
            <section><code><coding><system value="http://loinc.org"/><code value="57833-6"/></coding></code><content><reference value="cid:3"/></content></section>
        </Composition>
    </content></entry>
    <entry><id>cid:3</id><content type="text/xml">
        <MedicationPrescription xmlns="http://hl7.org/fhir">
            <extension url="http://esveikata.lt/Profile/lt-med-prescription#prescriptionType"><valueCode value="{$typeCode}"/></extension>
            {$otherXml}
            <modifierExtension url="http://esveikata.lt/Profile/lt-med-prescription#prescriptionStatus">
                <extension url="http://esveikata.lt/Profile/lt-med-prescription#prescriptionStatusCode"><valueCode value="active"/></extension>
                <extension url="http://esveikata.lt/Profile/lt-med-prescription#prescriptionStatusWho"><valueResource><reference value="Practitioner/{$requestor}"/></valueResource></extension>
                <extension url="http://esveikata.lt/Profile/lt-med-prescription#prescriptionStatusWhen"><valueDateTime value="{$now}"/></extension>
            </modifierExtension>
            {$contained}
            <dateWritten value="{$now}"/>
            <status value="active"/>
            <patient><reference value="{$ctx->patientRef}"/></patient>
            <prescriber><reference value="{$ctx->practitionerRef}"/></prescriber>
            <encounter><reference value="{$ctx->encounterRef}"/></encounter>
            <reasonCodeableConcept><coding><system value="http://esveikata.lt/classifiers/TLK-10-AM"/><code value="{$code}"/><display value="{$title}"/></coding></reasonCodeableConcept>
            {$medicationRef}
            <dosageInstruction><additionalInstructions><text value="{$writtenDosage}"/></additionalInstructions></dosageInstruction>
            <dispense>
                <validityPeriod><start value="{$start}"/><end value="{$end}"/></validityPeriod>
                <expectedSupplyDuration><value value="7"/><units value="dienos"/><system value="UnitsOfTime"/><code value="d"/></expectedSupplyDuration>
            </dispense>
        </MedicationPrescription>
    </content></entry>
</feed>
XML;

        return $this->client->post('', $requestorId, $feed);
    }
}
