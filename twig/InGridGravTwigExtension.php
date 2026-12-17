<?php
namespace Grav\Plugin;

use Grav\Common\Twig\Extension\GravExtension;

class InGridGravTwigExtension extends GravExtension
{
    public function getName()
    {
        return 'InGridGravTwigExtension';
    }

    // Functions
    public function getFunctions(): array
    {
        return [
            new \Twig_SimpleFunction('addKeyValue', [$this, 'addKeyValueToMap']),
            new \Twig_SimpleFunction('removeKey', [$this, 'removeKeyValueFromMap']),
            new \Twig_SimpleFunction('convertUrlInText', [$this, 'convertUrlInText']),
            new \Twig_SimpleFunction('getValueFromCodelist', [$this, 'getValueFromCodelist']),
            new \Twig_SimpleFunction('getActionLinkFromFacets', [$this, 'getActionLinkFromFacets']),
            new \Twig_SimpleFunction('removeHashLocale', [$this, 'removeHashLocale']),
            new \Twig_SimpleFunction('getMimeByContentType', [$this, 'getMimeByContentType']),
            new \Twig_SimpleFunction('urlDecode', [$this, 'urlDecode']),
            new \Twig_SimpleFunction('hasFacets', [$this, 'hasFacets']),
            new \Twig_SimpleFunction('signatureUrl', [$this, 'signatureUrl']),
            new \Twig_SimpleFunction('rdfLink', [$this, 'rdfLink']),
        ];
    }

    /**
     * Builds the RDF link from the configured URL (plugins.ingrid-grav.rdf.url).
     * Supported placeholders: $catalogId / {catalogId} and $uuid / {uuid}.
     *
     * The {uuid} placeholder is filled with the index document id ($recordId), which the
     * InGrid-API uses to find the record. For ISO records it equals the UUID, for opendata
     * records it differs from the displayed id. URLs without placeholder get $uuid appended
     * as before.
     */
    public function rdfLink(?string $uuid, ?string $catalogId = null, ?string $recordId = null): ?string
    {
        $url = $this->grav['config']->get('plugins.ingrid-grav.rdf.url');
        $id = UrlPlaceholderHelper::hasPlaceholder($url, 'uuid') && !empty($recordId) ? $recordId : $uuid;
        return UrlPlaceholderHelper::resolve($url, ['catalogId' => $catalogId, 'uuid' => $id], 'uuid');
    }

    public function hasFacets(FacetResult $facet): bool
    {
        if ($facet->id == 'bbox') {
            return true;
        }

        if ($facet->items && count($facet->items) > 0) {
            foreach ($facet->items as $item) {
                if ($item->docCount > 0 || $item->displayOnEmpty) {
                    return true;
                }
            }
        }
        return false;
    }

    public function urlDecode(string $text): string
    {
        return urldecode($text);
    }

    public function addKeyValueToMap($map, $key, $value)
    {
        if ($key && $value) {
            $map[$key] = $value;
        }
        return $map;
    }

    public function removeKeyValueFromMap($map, $key)
    {
        if ($key) {
            unset($map[$key]);
        }
        return $map;
    }

    public function convertUrlInText(string $text): string
    {
        return StringHelper::convertUrlInText($text);
    }

    public function signatureUrl(string $data, bool $appendParams = true): string
    {
        $stamp = time() + 300;
        $sig = hash_hmac('sha256', $data . '|' . $stamp, $this->grav['config']->get('security.salt'));
        if ($appendParams) {
            return $data . '&signature=' . $sig . '&expires=' . $stamp;
        } else {
            return $sig;
        }
    }

    public function getValueFromCodelist(string $codelistId, string $codelistValue, string $lang = 'de'): string {
        $value = CodelistHelper::getCodelistEntryByIso([$codelistId], $codelistValue, $lang);
        if ($value) {
            return $value;
        }
        return $codelistValue;
    }

    public function removeHashLocale(string $text): string
    {
        $check = '#locale-';
        if (str_contains($text, $check)) {
            return explode($check, $text)[0];
        }
        return $text;
    }

    public function getMimeByContentType(string $text): string
    {
        $mime = MimeTypeHelper::getMimetypeExtension($text);
        if ($mime) {
            return $mime;
        }
        return $text;
    }

    // Filters
    public function getFilters(): array
    {
        return [
            new \Twig_SimpleFilter('filterLinks', [$this, 'filterLinksByKind']),
            new \Twig_SimpleFilter('filterByKey', [$this, 'filterArrayByKey']),
            new \Twig_SimpleFilter('sortContacts', [$this, 'sortContactsByRole']),
            new \Twig_SimpleFilter('inArrayLowerCase', [$this, 'inArrayLowerCase']),
            new \Twig_SimpleFilter('sortIgnoreCase', [$this, 'sortIgnoreCase']),
        ];
    }

    public function sortIgnoreCase(array $array): array
    {
        sort($array,SORT_NATURAL | SORT_FLAG_CASE);
        return $array;
    }

    public function inArrayLowerCase(array $links, string $filter): bool
    {
        return in_array(strtolower($filter), array_map("strtolower", $links));
    }

    public function filterLinksByKind(array $links, string $kind): array
    {
        $output = [];
        if ($links) {
            $output = array_filter($links, function($v) use ($kind) {
                return $v["kind"] == $kind;
            });
        }
        return $output;
    }

    public function filterArrayByKey(array $array, string $key, string $kind): array
    {
        $output = [];
        if ($array) {
            $output = array_filter($array, function($v) use ($key, $kind) {
                return $v->$key == $kind;
            });
        }
        return $output;
    }

    public function sortContactsByRole(array $contacts, ?array $sortList): array
    {
        $array = [];
        if ($contacts && $sortList) {
            foreach ($sortList as $sort) {
                foreach ($contacts as $contact) {
                    $tmpRole = ($contact instanceof SearchHitOpendataContact) ? $contact->role : $contact["role"];
                    if ($tmpRole) {
                        if ($sort == $tmpRole) {
                            $array[] = $contact;
                        }
                    }
                }
            }
            foreach ($contacts as $contact) {
                $tmpRole = ($contact instanceof SearchHitOpendataContact) ? $contact->role : $contact["role"];
                if ($tmpRole) {
                    $pos = in_array($tmpRole, $sortList);
                    if ($pos === false) {
                        $array[] = $contact;
                    }
                }
            }
        } else {
            return $contacts;
        }
        return $array;
    }

    public function getActionLinkFromFacets($facets, $facetId, $facetValue): string|null {
        for ($i=0; $i < count($facets); $i++) {
            if ($facets[$i]->id == $facetId) {
                for ($j = 0; $j < count($facets[$i]->items); $j++) {
                    if ($facets[$i]->items[$j]->value == $facetValue) {
                        return $facets[$i]->items[$j]->actionLink;
                    }
                }
            }
        }
        return null;
    }
}
