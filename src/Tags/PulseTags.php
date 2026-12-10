<?php

namespace Ciphera\StatamicPulseAnalytics\Tags;

use Ciphera\StatamicPulseAnalytics\TagBuilder;
use Statamic\Facades\Addon;
use Statamic\Tags\Tags;

/**
 * The {{ pulse:tracker }} tag — the SEO Pro pattern.
 *
 * Add it inside <head> in the site's layout, same as {{ seo_pro:meta }}:
 *
 *     {{ pulse:tracker }}
 *
 * By default it reads the Control Panel settings (Tools -> Addons -> Pulse
 * Analytics). Each value can be overridden per call, which is useful on a
 * multi-site install where one site needs a different domain or proxy than
 * whatever is saved:
 *
 *     {{ pulse:tracker domain="example.com" }}
 *
 * The self-hosted server (Pulse Community Edition) can be set per call too:
 *
 *     {{ pulse:tracker server="https://analytics.example.com" }}
 *
 * A server that is not an https origin, from a hand-edited settings file or a
 * tag parameter, renders nothing at all: falling back to Pulse Cloud would
 * send the visits somewhere the site owner did not choose. The settings page
 * refuses such a value (Rules\SelfHostedServer).
 *
 * A template that still passes companion="true" from an older version keeps
 * rendering: the parameter is ignored.
 */
class PulseTags extends Tags
{
    protected static $handle = 'pulse';

    /**
     * Must match composer.json's "name" exactly — it is the key Statamic
     * indexes addon settings under. ServiceProviderTest asserts the two never
     * drift apart.
     */
    public const ADDON_ID = 'ciphera/statamic-pulse-analytics';

    /**
     * The {{ pulse:tracker }} tag.
     */
    public function tracker(): string
    {
        $settings = $this->settings();

        $domain = (string) $this->params->get('domain', $settings->get('domain', ''));
        $domain = TagBuilder::normalizeDomain($domain);

        $api = (string) $this->params->get('api', $settings->get('api', ''));
        $api = rtrim(trim($api), '/');

        $server = TagBuilder::normalizeServer((string) $this->params->get('server', $settings->get('server', '')));

        if ($server === null) {
            return '';
        }

        return TagBuilder::buildTag($domain, $api, $server);
    }

    /**
     * {{ pulse }} on its own is the tracker — there is only one thing this
     * addon's tag does, so there is no reason to make the method name
     * mandatory.
     */
    public function index(): string
    {
        return $this->tracker();
    }

    /**
     * The addon's saved settings, or an empty bag if the addon record has not
     * been discovered yet (seen in some test harnesses; never in a real
     * install, where Statamic always knows about an installed addon).
     */
    protected function settings(): \Statamic\Contracts\Addons\Settings
    {
        $addon = Addon::get(self::ADDON_ID);

        if (! $addon) {
            throw new \RuntimeException(
                'The ciphera/statamic-pulse-analytics addon is not registered with Statamic. '
                .'Run `composer dump-autoload` after installing it.'
            );
        }

        return $addon->settings();
    }
}
