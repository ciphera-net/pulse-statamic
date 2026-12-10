<?php

namespace Ciphera\StatamicPulseAnalytics;

/**
 * Builds the Pulse Analytics tag.
 *
 * Pure PHP: no Statamic facade, no Laravel container, no addon settings —
 * everything comes in as arguments and an HTML string comes out. That is
 * deliberate, so the part that decides what the tag says is unit-testable
 * without booting Statamic, and so it can be read side by side with the same
 * decisions in the Drupal, Joomla and TYPO3 integrations.
 *
 * The URLs and the domain grammar are copied from those integrations rather than re-derived.
 * Pulse integrations disagreeing about what the tag looks like is a drift bug
 * waiting to happen.
 */
final class TagBuilder
{
    /**
     * The Pulse tracker.
     */
    public const SCRIPT_URL = 'https://js.ciphera.net/script.js';

    /**
     * A registrable hostname.
     *
     * Labels of letters, digits and hyphens, at least one dot, a letter-only
     * TLD. Deliberately strict — the value lands inside an HTML attribute, and
     * this shape cannot carry a quote, a space or a bracket. The attribute is
     * still escaped on the way out, so this is the first of two guards rather
     * than the only one; it is kept anyway because a domain that cannot be a
     * hostname is a typo, and a typo is an install that reports nothing and
     * looks fine.
     */
    public const DOMAIN_PATTERN = '/^(?=.{1,253}$)(?!-)[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*\.[a-z]{2,63}$/';

    /**
     * The host of a self-hosted Pulse server: dot-separated labels of letters,
     * digits and hyphens.
     *
     * Looser than DOMAIN_PATTERN on purpose: a server may sit on an internal
     * name or an IPv4 address, and it does not have to be a site registered in
     * Pulse. It still cannot carry a quote, a space, a bracket or a slash.
     */
    public const SERVER_HOST_PATTERN = '/^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)*$/';

    /**
     * Lower-cases a domain and strips a scheme, path, port and trailing dot.
     *
     * Keeps "www." — the Pulse site may be registered either way and whoever
     * fills the setting in can edit it either way.
     */
    public static function normalizeDomain(string $input): string
    {
        $value = mb_strtolower(trim($input));
        $value = preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $value);
        $value = preg_replace('#[/?\#].*$#', '', $value);
        $value = preg_replace('/:.*$/', '', $value);

        return rtrim($value, '.');
    }

    /**
     * Whether a normalised domain is a registrable hostname.
     */
    public static function isValidDomain(string $domain): bool
    {
        return (bool) preg_match(self::DOMAIN_PATTERN, $domain);
    }

    /**
     * Normalises the address of a self-hosted Pulse server (Community Edition).
     *
     * Accepts an https origin only: the scheme, a host and an optional port.
     * One trailing slash is dropped, and the scheme and host are lower-cased,
     * since both are case-insensitive. Anything else (http, a user name, a
     * path, a query, a fragment, a port outside 1 to 65535) is refused.
     *
     * @return string|null  '' when the setting is empty (Pulse Cloud), the
     *     origin when it is valid, null when it is not.
     */
    public static function normalizeServer(string $input): ?string
    {
        $value = trim($input);

        if ($value === '') {
            return '';
        }

        if (str_ends_with($value, '/')) {
            $value = substr($value, 0, -1);
        }

        if (! preg_match('#^https://([^/?\#@:\s]+)(?::([0-9]{1,5}))?$#i', $value, $matches)) {
            return null;
        }

        $host = strtolower($matches[1]);

        if (strlen($host) > 253 || ! preg_match(self::SERVER_HOST_PATTERN, $host)) {
            return null;
        }

        $origin = 'https://'.$host;

        if (isset($matches[2]) && $matches[2] !== '') {
            $port = (int) $matches[2];

            if ($port < 1 || $port > 65535) {
                return null;
            }

            $origin .= ':'.$port;
        }

        return $origin;
    }

    /**
     * Builds the literal HTML for the tag, ready to echo in a layout.
     *
     * @param  string  $domain  The domain the site is registered under in
     *     Pulse, or '' to let the tracker auto-detect the browser's hostname.
     *     An invalid non-empty domain is dropped rather than injected, and the
     *     tag falls back to auto-detection — the same working install, one
     *     attribute short. Callers are expected to have already run this
     *     through normalizeDomain(), but an unnormalised value that still
     *     validates will render as given.
     * @param  string  $api  A custom API origin, or '' for the default.
     *     Trailing slashes are not stripped here — callers do that, the same
     *     place they decide the value came from a trusted setting. Not used
     *     when a self-hosted server is set, because that server receives the
     *     events.
     * @param  string  $server  A self-hosted Pulse server already through
     *     normalizeServer(), or '' for Pulse Cloud. When set, the tag loads
     *     <server>/script.js and carries data-api="<server>".
     * @return string  One <script> tag. Never a
     *     self-closing tag: a self-closed <script> swallows the rest of the
     *     head in every browser, which is why this always writes an explicit
     *     closing tag rather than leaning on a templating engine's attribute
     *     renderer to decide.
     */
    public static function buildTag(string $domain = '', string $api = '', string $server = ''): string
    {
        $html = '<script defer';

        if ($domain !== '' && self::isValidDomain($domain)) {
            $html .= ' data-domain="'.htmlspecialchars($domain, ENT_QUOTES, 'UTF-8').'"';
        }

        if ($server !== '') {
            $api = $server;
        }

        if ($api !== '') {
            $html .= ' data-api="'.htmlspecialchars($api, ENT_QUOTES, 'UTF-8').'"';
        }

        $src = $server !== '' ? $server.'/script.js' : self::SCRIPT_URL;
        $html .= ' src="'.htmlspecialchars($src, ENT_QUOTES, 'UTF-8').'"></script>';

        return $html;
    }
}
