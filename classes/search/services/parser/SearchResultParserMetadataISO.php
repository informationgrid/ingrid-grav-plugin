<?php

namespace Grav\Plugin;
use Grav\Common\Grav;
use Grav\Common\Utils;
use Grav\Plugin\InGridGravUtils\Hit\Models\Core\Reference;
use Grav\Plugin\InGridGravUtils\Hit\Models\HitMetadata;
use Grav\Plugin\InGridGravUtils\Hit\Models\Metadata\CrossReference;
use Grav\Plugin\InGridGravUtils\Hit\Models\Metadata\Licenses;
use RocketTheme\Toolbox\Event\Event;

class SearchResultParserMetadataISO
{

    public static function parseHits(HitMetadata $hit, string $lang): ?SearchResultHit
    {
        $uuid = null;
        $type = '"null"';
        $type_name = null;
        $title = null;
        $time = null;
        $serviceTypes = [];
        // TODO:
        $datatypes = ['metadata'];

        if (in_array("address", $datatypes)) {
            $uuid = ElasticsearchHelper::getValue($hit, "t02_address.adr_id");
            $type = ElasticsearchHelper::getValue($hit, "t02_address.typ");
            $type_name = isset($type) ? CodelistHelper::getCodelistEntry(["505"], $type, $lang) : "";
            $title = $hit->title;
        } else if (in_array("metadata", $datatypes)) {
            $uuid = $hit->id;
            $type = '1';
            $type_name = isset($type) ? CodelistHelper::getCodelistEntry(["8000"], $type, $lang) : "";
            $title = $hit->title;
            // TODO: time
            //$time = self::getTime($hit);
        } else if (in_array("www", $datatypes)) {
            $title = $hit->title;
        }
        $searchTerms = array_map(fn($obj) => $obj->term, $hit->keywords);
        // TODO: check if this is the right way to get the inspire flag
        $isInspire = $hit->metadata;
        if (empty($isInspire)) {
            $isInspire = "N";
        }
        if ($isInspire == "N") {
            if (in_array("inspire", $searchTerms) || in_array("inspireidentifiziert", $searchTerms)) {
                $isInspire = "Y";
            }
        }
        // TODO: check if this is the right way to get the opendata flag
        $isOpendata = $hit->metadata;
        if (empty($isOpendata)) {
            $isOpendata = "N";
        }
        if ($isOpendata == "N") {
            if (in_array("opendata", $searchTerms) || in_array("opendataident", $searchTerms)) {
                $isOpendata = "Y";
            }
        }
        // TODO: check if this is the right way to get the access constraint flag
        $hasAccessConstraint = $hit->metadata;
        if (empty($hasAccessConstraint)) {
            $hasAccessConstraint = "N";
        }
        // TODO: check if this is the right way to get the service type
        //$servType = ElasticsearchHelper::getFirstValue($hit, "t011_obj_serv.type");
        $servType = null;
        if (!$servType) {
            //$servType = ElasticsearchHelper::getFirstValue($hit, "refering.object_reference.type");
        }
        // TODO: check if this is the right way to get the service type version
        // $servTypeVersion = ElasticsearchHelper::getFirstValue($hit, "t011_obj_serv_version.version_value");
        $servTypeVersion = null;
        if (!$servTypeVersion) {
            // $servTypeVersion = ElasticsearchHelper::getFirstValue($hit, "refering.object_reference.version");
        }
        $obj_serv_type = $servType;
        // TODO: check if this is the right way to get the capabilities_url
        // $capUrl = ElasticsearchHelper::getFirstValue($hit, "capabilities_url");
        // TODO: check if this is the right way to get the datasource_uuid
        // $datasource_uuid = ElasticsearchHelper::getValue($hit, "t011_obj_geo.datasource_uuid");

        if ($title) {
            $metadata_hit = new SearchResultHit($title);
            $metadata_hit->uuid = $uuid;
            $metadata_hit->type = $type;
            $metadata_hit->type_name = $type_name;
            $metadata_hit->url = in_array("www", $datatypes) ? ElasticsearchHelper::getValue($hit, "url") : null;
            $metadata_hit->time = $time;
            $metadata_hit->summary = $hit->description;
            $metadata_hit->datatypes = $datatypes;
            $metadata_hit->partners = [$hit->metadata->partner];
            $metadata_hit->providers = array_map(function ($provider) use ($lang) {
                return CodelistHelper::getCodelistEntryByIdent('111', $provider, $lang);
            },
                [$hit->metadata->provider ?? '']
            );
            $metadata_hit->data_source = $hit->metadata->datasource->name;
            $metadata_hit->searchterms = $searchTerms;
            $metadata_hit->map_bboxes = self::filterBboxes($hit->spatials);
            $metadata_hit->license = self::filterLicencesByTypes($hit->licenses, ['9900']);
            $metadata_hit->links = isset($type) ? self::getLinks($hit, $type, $servType, $servTypeVersion, $serviceTypes) : [];
            $metadata_hit->serviceTypes = $serviceTypes;
            $metadata_hit->additional_html_1 = self::filterRefsByValues($hit->references, ["graphicOverview"]);
            $metadata_hit->isInspire = !($isInspire == "N");
            $metadata_hit->isOpendata = !($isOpendata == "N");
            $metadata_hit->hasAccessConstraint = !($hasAccessConstraint == "N");
            //$metadata_hit->isHVD = ElasticsearchHelper::getValue($hit, "is_hvd") ?? false;
            $metadata_hit->obj_serv_type = $obj_serv_type ? CodelistHelper::getCodelistEntryByIso('5100', $obj_serv_type, $lang) : null;
            //$metadata_hit->mapUrl = $capUrl ? CapabilitiesHelper::getMapUrl($capUrl, $servTypeVersion, $servType, $datasource_uuid) : null;
            //$metadata_hit->mapUrlClient = ElasticsearchHelper::getFirstValue($hit, "capabilities_url_with_client");
            $metadata_hit->wkts = self::filterWkts($hit->spatials);
            //$metadata_hit->y1 = ElasticsearchHelper::getValueArray($hit, "y1");
            //$metadata_hit->x1 = ElasticsearchHelper::getValueArray($hit, "x1");
            //$metadata_hit->y2 = ElasticsearchHelper::getValueArray($hit, "y2");
            //$metadata_hit->x2 = ElasticsearchHelper::getValueArray($hit, "x2");

            if (in_array("metadata", $datatypes)) {
                $event = new Event([
                    'hit' => $metadata_hit,
                    'content' => $metadata_hit,
                    'lang' => $lang,
                ]);
                Grav::instance()->fireEvent('onThemeSearchHitMetadataEvent', $event);
            }
            return $metadata_hit;
        }
        return null;
    }

    private static function getSummary(\stdClass $hit): ?string
    {
        $summary = ElasticsearchHelper::getValue($hit, 'summary') ?? ElasticsearchHelper::getValue($hit, 'abstract');
        if (!empty($summary) && str_contains($summary, '<')) {
            $doc = new \DomDocument();
            $summary = \mb_convert_encoding($summary, 'HTML-ENTITIES', 'UTF-8');
            libxml_use_internal_errors(true);
            $doc->loadHTML($summary, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
            foreach (libxml_get_errors() as $error) {
                DebugHelper::error('Error on load HTML: ' . $error->code . ':' . $error->message);
            }
            libxml_clear_errors();
            $summary = $doc->saveHTML();
            while (str_starts_with($summary, '<p>')) {
                $replace = '';
                $find = '<p>';
                $summary = preg_replace("@$find@", $replace, $summary, 1);
                $find = '</p>';
                $summary = preg_replace(strrev("@$find@"), strrev($replace), strrev($summary), 1);
                $summary = strrev($summary);
            }
        }
        return $summary;
    }

    private static function getPreviews(HitMetadata $hit, string $type): array
    {
        $array = [];

        $previews = ElasticsearchHelper::getValueArray($hit, $type);
        foreach ($previews as $preview) {
            $url = preg_replace("/.* src='/i", "", $preview);
            $url = preg_replace("/'.*/i", "", $url);

            $title = preg_replace("/.* alt='/i", "", $preview);
            $title = preg_replace("/'.*/i", "", $title);

            $img = $preview;
            $array[] = [
                "url" => $url,
                "title" => $title,
                "img" => $img,
            ];
        }

        return $array;
    }

    private static function getAddressTitle(\stdClass $hit, string $type): string
    {
        $title = ElasticsearchHelper::getValue($hit, "title");
        if ($type == "2" or $type == "3") {
            $title = "";
            $title = $title . (ElasticsearchHelper::getValue($hit, "t02_address.firstname") ?? "");
            if (!empty($title)) {
                $title .= " ";
            }
            $title = $title . (ElasticsearchHelper::getValue($hit, "t02_address.lastname") ?? "");
        }
        if ($type !== "0") {
            $parents = ElasticsearchHelper::getValueArray($hit, "t02_address.parents.title");
            if (!empty($parents)) {
                foreach ($parents as $parent) {
                    if (!empty($parent)) {
                        $title = $parent . ', ' . $title;
                    }
                }
            }
        }
        return $title . ' ';
    }

    /** @var Licenses[] $licenses */
    private static function getLicense(array $licenses, string $lang): mixed
    {
        foreach ($licenses as $license) {
            if ($license->type == 'useConstraint') {
                foreach ($license->items as $item) {
                    $licenseKey = $item->key;
                    $licenseValue = $item->value;
                    if ($licenseKey || $licenseValue) {
                        if ($licenseKey) {
                            $item = json_decode(CodelistHelper::getCodelistEntryData(["6500"], $licenseKey));
                            if ($item) {
                                return $item;
                            }
                            $item = CodelistHelper::getCodelistEntry(["6500"], $licenseKey, $lang);
                            if ($item) {
                                return array(
                                    "name" => $item
                                );
                            }
                        }
                        if ($licenseValue) {
                            if (str_starts_with($licenseValue, '{')) {
                                return json_decode($licenseValue);
                            } else {
                                return array(
                                    "name" => $licenseValue
                                );
                            }
                        }
                    }
                }
                break;
            }
        }




        return null;
    }

    private static function filterRefsByKeys(array $refs, array $keys, bool $include = true): array
    {
        $output = [];
        if ($refs) {
            $output = array_filter(
                $refs,
                function($ref) use ($keys, $include) {
                    return isset($ref->type->key) && (in_array($ref->type->key, $keys, true) == $include);
                }
            );
        }
        return $output;
    }

    private static function filterRefsByValues(array $refs, array $values): array
    {
        $output = [];
        if ($refs) {
            $output = array_filter(
                $refs,
                function($ref) use ($values) {
                    return isset($ref->type->value) && in_array($ref->type->value, $values, true);
                }
            );
        }
        return $output;
    }

    private static function filterLicencesByTypes(array $licences, array $values): array
    {
        $output = [];
        if ($licences) {
            $output = array_filter(
                $licences,
                function($licence) use ($values) {
                    return isset($licence->type) && in_array($licence->type, $values, true);
                }
            );
        }
        return $output;
    }

    private static function filterBboxes(array $spatials): array
    {
        $output = [];
        if ($spatials) {
            $output = array_filter($spatials, function($spatial) {
                return (isset($spatial->bbox) and !empty($spatial->bbox) and isset($spatial->wkt) and empty($spatial->wkt));
            });
        }
        return $output;
    }

    private static function filterWkts(array $spatials): array
    {
        $output = [];
        if ($spatials) {
            $output = array_filter($spatials, function($spatial) {
                return (isset($spatial->wkt) and !empty($spatial->wkt));
            });
        }
        return $output;
    }

    private static function getLinks(HitMetadata $hit, string $type, ?string $serviceTyp, ?string $serviceTypeVersion, array &$serviceTypes): array
    {

        $references_download = self::filterRefsByKeys($hit->references, ["9990"]);
        /** @var Reference $reference */
        foreach ($references_download as $reference) {
            $array[] = [
                "url" => $reference->url,
                "title" => $reference->title ?? $reference->url,
                "serviceType" => "",
                "type" => $reference->type->key == "3600" ? "1" : null,
                "typeName" => $reference->type->key == "3600" ? CodelistHelper::getCodelistEntry('8000', '1', 'de') : null,
                "kind" => 'download',
            ];
        }

        $references_others = self::filterRefsByKeys($hit->references, ["9990", "9980"], false);
        /** @var Reference $reference */
        foreach ($references_others as $reference) {
            $array[] = [
                "url" => $reference->url,
                "title" => $reference->title ?? $reference->url,
                "serviceType" => "",
                "type" => $reference->type->key == "3600" ? "1" : null,
                "typeName" => $reference->type->key == "3600" ? CodelistHelper::getCodelistEntry('8000', '1', 'de') : null,
                "kind" => 'other',
            ];
        }

        $references_regulation = self::filterRefsByKeys($hit->references, ["9980"]);
        /** @var Reference $reference */
        foreach ($references_regulation as $reference) {
            $array[] = [
                "url" => $reference->url,
                "title" => $reference->title ?? $reference->url,
                "serviceType" => "",
                "type" => $reference->type->key == "3600" ? "1" : null,
                "typeName" => $reference->type->key == "3600" ? CodelistHelper::getCodelistEntry('8000', '1', 'de') : null,
                "kind" => 'other',
            ];
        }

        $references_cross = $hit->cross_references;
        /** @var CrossReference $reference */
        foreach ($references_cross as $reference) {
            $array[] = [
                "uuid" => $reference->uuid,
                "title" => $reference->name,
                "type" => $reference->document_type,
                "typeName" => CodelistHelper::getCodelistEntry('8000', $reference->document_type, 'de'),
                "serviceType" => "",
                "kind" => 'regulation',
            ];
        }

        // TODO: URL des Zugangs kind 'access'

        $config = Grav::instance()['config'];
        $theme = $config->get('system.pages.theme');
        $sortLinksASC = $config->get('themes.' . $theme . '.hit_search.link_sort_asc') ?? true;
        if ($sortLinksASC) {
            return Utils::sortArrayByKey($array, "title", SORT_ASC);
        }
        return $array;
    }

    private static function getTime($hit): array
    {
        return [
            "type" => ElasticsearchHelper::getValue($hit, "t01_object.time_type"),
            "t0" => ElasticsearchHelper::getValueTime($hit, "t0"),
            "t1" => ElasticsearchHelper::getValueTime($hit, "t1"),
            "t2" => ElasticsearchHelper::getValueTime($hit, "t2"),
        ];
    }
}