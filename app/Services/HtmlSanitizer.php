<?php

namespace App\Services;

use HTMLPurifier;
use HTMLPurifier_Config;

final class HtmlSanitizer
{
    private const ALLOWED = 'p,br,strong,b,em,i,u,s,strike,a[href|target|rel],ul,ol,li,'
        .'blockquote,h1,h2,h3,code,pre,span,hr,table,thead,tbody,tr,th,td';

    private HTMLPurifier $purifier;

    public function __construct()
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', self::ALLOWED);
        $config->set('HTML.TargetBlank', true);
        $config->set('HTML.Nofollow', true);
        $config->set('URI.DisableExternalResources', false);
        $config->set('AutoFormat.RemoveEmpty', true);

        $cachePath = storage_path('framework/cache/htmlpurifier');
        if (! is_dir($cachePath)) {
            @mkdir($cachePath, 0775, true);
        }

        if (is_dir($cachePath) && is_writable($cachePath)) {
            $config->set('Cache.SerializerPath', $cachePath);
        } else {
            $config->set('Cache.DefinitionImpl', null);
        }

        $this->purifier = new HTMLPurifier($config);
    }

    public function clean(string $html): string
    {
        return $this->purifier->purify($html);
    }

    public function toText(string $html): string
    {
        $spaced = preg_replace('/<br\s*\/?>/i', ' ', $html) ?? $html;
        $spaced = preg_replace('/<\/(p|div|li|h[1-6]|blockquote|tr|td|th|pre)>/i', ' ', $spaced) ?? $spaced;

        $text = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }
}
