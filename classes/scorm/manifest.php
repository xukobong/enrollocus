<?php
// This file is part of Moodle - http://moodle.org/
//
// Enrollocus - SCORM manifest reader.

namespace local_enrollocus\scorm;

defined('MOODLE_INTERNAL') || die();

/**
 * Reads the launchable items out of an imsmanifest.xml.
 *
 * Elements are matched by local name because packages in the wild use
 * different namespace prefixes (adlcp:scormtype vs adlcp:scormType, ...).
 */
class manifest {

    /** @var string '1.2' or '2004' */
    public $version;

    /** @var string Course title, may be empty. */
    public $title = '';

    /** @var \stdClass[] identifier, title, launch, scormtype, launchdata, masteryscore */
    public $scos = [];

    /**
     * @param string $xml Contents of imsmanifest.xml.
     * @throws \moodle_exception When it is not a usable SCORM manifest.
     */
    public function __construct(string $xml) {
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $xml !== '' && $doc->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || $doc->documentElement->localName !== 'manifest') {
            throw new \moodle_exception('scorm_error_badmanifest', 'local_enrollocus');
        }
        $xpath = new \DOMXPath($doc);

        $schemaversion = trim($xpath->evaluate('string(//*[local-name()="schemaversion"][1])'));
        // SCORM 1.2 says "1.2"; 2004 editions say "2004 4th Edition" or "CAM 1.3".
        // When it is missing, the adlcp namespace tells the two apart.
        if ($schemaversion !== '') {
            $is12 = strpos($schemaversion, '1.2') === 0;
        } else {
            $is12 = strpos($xml, 'adlcp_v1p3') === false;
        }
        $this->version = $is12 ? '1.2' : '2004';

        $resources = [];
        foreach ($xpath->query('/*/*[local-name()="resources"]/*[local-name()="resource"]') as $node) {
            $resources[$node->getAttribute('identifier')] = $node;
        }

        $organizations = $xpath->query('/*/*[local-name()="organizations"]')->item(0);
        $organization = null;
        if ($organizations) {
            $default = $organizations->getAttribute('default');
            foreach ($xpath->query('*[local-name()="organization"]', $organizations) as $node) {
                if ($organization === null || $node->getAttribute('identifier') === $default) {
                    $organization = $node;
                }
            }
        }

        if ($organization) {
            $this->title = $this->child_text($xpath, $organization, 'title');
            foreach ($xpath->query('.//*[local-name()="item"][@identifierref]', $organization) as $item) {
                $resource = $resources[$item->getAttribute('identifierref')] ?? null;
                if (!$resource || $resource->getAttribute('href') === '') {
                    continue;
                }
                $this->scos[] = $this->make_sco($xpath, $resource, $item);
            }
        }

        // Some minimal packages list a resource but no organization items.
        if (!$this->scos) {
            foreach ($resources as $resource) {
                if ($resource->getAttribute('href') !== '') {
                    $this->scos[] = $this->make_sco($xpath, $resource, null);
                    break;
                }
            }
        }
        if (!$this->scos) {
            throw new \moodle_exception('scorm_error_nolaunch', 'local_enrollocus');
        }
    }

    /**
     * @param \DOMXPath $xpath
     * @param \DOMElement $resource
     * @param \DOMElement|null $item
     * @return \stdClass
     */
    private function make_sco(\DOMXPath $xpath, \DOMElement $resource, ?\DOMElement $item): \stdClass {
        $base = '';
        foreach ([$resource->parentNode->parentNode, $resource->parentNode, $resource] as $node) {
            $base .= $node->getAttributeNS('http://www.w3.org/XML/1998/namespace', 'base');
        }

        $launch = $base . $resource->getAttribute('href');
        $parameters = $item ? ltrim(trim($item->getAttribute('parameters')), '?&') : '';
        if ($parameters !== '') {
            if ($parameters[0] === '#') {
                $launch .= $parameters;
            } else {
                $launch .= (strpos($launch, '?') === false ? '?' : '&') . $parameters;
            }
        }

        $type = $xpath->evaluate(
            'string(@*[translate(local-name(), "T", "t")="scormtype"])',
            $resource
        );

        $mastery = $item ? $this->child_text($xpath, $item, 'masteryscore') : '';
        if ($mastery === '' && $item) {
            $mastery = trim($xpath->evaluate(
                'string(*[local-name()="sequencing"]/*[local-name()="objectives"]' .
                '/*[local-name()="primaryObjective"][@satisfiedByMeasure="true"]/*[local-name()="minNormalizedMeasure"])',
                $item
            ));
        }

        $title = $item ? $this->child_text($xpath, $item, 'title') : '';
        $launchdata = $item ? $this->child_text($xpath, $item, 'dataFromLMS') : '';
        if ($launchdata === '' && $item) {
            $launchdata = $this->child_text($xpath, $item, 'datafromlms');
        }

        return (object) [
            'identifier'   => \core_text::substr(($item ?: $resource)->getAttribute('identifier'), 0, 255),
            'title'        => \core_text::substr($title !== '' ? $title : $this->title, 0, 255),
            'launch'       => $launch,
            'scormtype'    => strtolower($type) === 'asset' ? 'asset' : 'sco',
            'launchdata'   => $launchdata,
            'masteryscore' => is_numeric($mastery) ? (float) $mastery : null,
        ];
    }

    /**
     * Trimmed text of a direct child element, or ''.
     */
    private function child_text(\DOMXPath $xpath, \DOMElement $node, string $name): string {
        return trim($xpath->evaluate('string(*[local-name()="' . $name . '"][1])', $node));
    }
}
