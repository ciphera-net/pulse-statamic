# Releasing statamic-pulse-analytics

## Status: on Packagist since 14-10-2026 — not yet on the Statamic Marketplace

`v1.0.0` was the first release and Packagist serves `v1.0.1` (measured
09-11-2026): `composer require ciphera/statamic-pulse-analytics` resolves from
Packagist (account `ciphera`; a GitHub push hook keeps the listing current, so a
new tag needs no manual step). The Statamic Marketplace
product (step 3 below) still needs a statamic.com seller account. The steps
below were written before the first release and are kept as the record.

## Platform version targeted

**Statamic 6** (`statamic/cms: ^6.0`), PHP 8.2+. Verified live on Packagist
and GitHub on 14-10-2026: `packagist.org/packages/statamic/cms` serves
**v6.35.1** (2026-10-06) as the newest stable tag, and `statamic/seo-pro`'s
own `composer.json` — Statamic's own first-party addon — already requires
`statamic/cms: ^v6.0.0`. Statamic 5 still receives maintenance releases
(`v5.74.x`) but is not the current major; this addon does not attempt to
support it. The full-site starter metapackage, `statamic/statamic`, pins
`php: ^8.3`, but that is the SITE's floor, not the addon's — `statamic/cms`
itself (what an addon actually depends on) declares `^8.2`, so that is what
`composer.json` here requires.

## Local verification, 14-10-2026 (PHP 8.5.10, Composer 2.10.3)

`composer install` resolves clean on this machine's PHP 8.5 — `statamic/cms`
and `orchestra/testbench` both installed with no conflicts and no PHP-version
warning, unlike some PHP 8.5 fixture issues measured elsewhere in this queue
(Drupal 10's SQLite driver deprecations). Installed: Laravel **v12.70.0**,
`orchestra/testbench` **v10.12.0**, `phpunit/phpunit` **v11.5.57**,
`statamic/cms` **v6.35.1**.

```
$ vendor/bin/phpunit
.........................                                         25 / 25 (100%)
OK (25 tests, 50 assertions)
```

Two suites:

- **Unit** (13 tests) — `TagBuilder` alone, zero Statamic bootstrap. Runs on
  any PHP toolchain with just `phpunit/phpunit` installed.
- **Feature** (12 tests) — `Statamic\Testing\AddonTestCase` (Orchestra
  Testbench underneath), the same base class Statamic's own addons use.
  Boots a real, headless Statamic app, renders `{{ pulse:tracker }}` through
  the actual Antlers engine, and round-trips settings through the real
  `FileSettingsRepository` (a real YAML file under
  `resources/addons/statamic-pulse-analytics.yaml`, in the testbench
  skeleton app's own directory — never this repository).

Repeated under `--order-by=random` twice with the same result, because the
settings file is a real file on disk that outlives any one test's in-memory
app: `setUp()`/`tearDown()` delete it explicitly so no test can inherit
another's state.

## 🔑 `Antlers::parse()` defaults to a mode where tags do not run

Found while writing `tests/Feature/TrackerTagTest.php`, and worth recording
because it looks exactly like a broken tag. `Statamic\Facades\Antlers::parse(
$str, $variables = [], $trusted = false)` sets
`GlobalRuntimeState::$isEvaluatingUserData = !$trusted` — **the default is
untrusted**, which is the mode Statamic uses for content that came from a
visitor or an entry field, and tags do not execute in it. Calling
`Antlers::parse('{{ pulse:tracker }}')` with no third argument renders as
nothing: no exception, no log line, an empty string, in every manual probe
that preceded finding this (direct tag registration lookup
`app('statamic.extensions')`, direct method invocation on a constructed
`PulseTags` instance — both worked). The fix is the third argument:
`Antlers::parse($str, [], true)`.

This is not a defect in the addon or a workaround for a defect in Statamic —
`{{ pulse:tracker }}` inside a real layout file is compiled and rendered as a
**trusted template**, the same path every other tag in that file runs
through, and never hits the untrusted branch at all. It only matters here
because `Antlers::parse()` is the facade method used to test a tag's output
directly, and its default argument is the one mode a real layout never uses.
`render()` in the test file wraps this with an explanation so the next
person does not have to re-discover it.

## 🔑 A multi-line tag return comes back through Antlers with `\r\n`, not `\n`

Before 1.1.0, `TagBuilder::buildTag()` joined the tracker tag and a companion tag
with a bare `"\n"`. Measured with `bin2hex()` on the rendered output: Antlers handed
it back with the join rewritten to `\r\n`. The addon emits one tag now, so the
`render()` helper's normalisation is kept only as a guard. Confirmed harmless — two sibling
`<script>` elements parse identically regardless of the byte between them,
and nothing in this addon's contract depends on it — but it is exactly the
shape of finding this queue has paid for before (Docusaurus re-serialising
`defer` to `defer="defer"` through its HTML minifier): **the same PHP string,
a different byte sequence once the platform has touched it.** The test
suite's `render()` helper normalises `\r\n` back to `\n` before asserting,
with a comment explaining why that normalisation is safe here and would not
be if the difference were in an attribute's own serialisation rather than
inter-tag whitespace.

## 1.2.0, the "Self-hosted server" setting: verified 10-12-2026

`vendor/bin/phpunit` on PHP 8.5.12 (statamic/cms v6.44.2): **OK (38 tests, 88
assertions)**. `scripts/verify.sh` on a fresh `statamic/statamic` v6.5.5 site
(statamic/cms v6.44.2, Laravel v13.46.0, `php:8.3-cli`): **16 of 16**, and
`--mutate` still turns the invalid-domain case red. The new cases: an empty server
gives the same tag byte for byte; a server gives `<server>/script.js` with
`data-api="<server>"`; a server wins over the custom API origin; a settings file
holding a server that is not an https origin renders no tag; and saves the way the
settings page saves (`scripts/settings-check.php`: `PublishForm::submit()` with the
blueprint's rules, then the settings file), where http and a path are refused with
the field's message and a valid address is saved and reaches the page.

🔑 The field's rule is `new Rules\SelfHostedServer`, which only Statamic's own field
validator understands (`Statamic\Fields\Validator::parse()` builds the object). A plain
Laravel `Validator::make()` over `$field->rules()`, as the older feature tests do for
the domain, would read it as an unknown rule, so the new feature tests go through
`PublishForm::submit()`, the call the settings page makes.

## `scripts/verify.sh` — run for real against Docker, 14-10-2026: GREEN

Run against a real `statamic/statamic` site (`statamic/cms v6.5.2` the first
time, `v6.35.1` on later runs — `^6.0` floats, both are within it) built with
`composer create-project` inside `php:8.3-cli`, exactly as the script
describes. **It needed two fixes on first run, both in the harness, neither
in the addon** — each confirmed with a standalone control before anything
was changed, per this file's own practice elsewhere:

1. **The addon source was copied to `/site-addon`, outside the persisted
   `$VOLUME` mounted at `/site`.** Composer's path-repository install
   symlinks `vendor/ciphera/statamic-pulse-analytics` back to that path by
   default; the symlink is dangling the instant the `--rm` build container
   exits, so the separate serving container fatals in the autoloader on the
   very first request. `readlink vendor/ciphera/statamic-pulse-analytics`
   showed the dangling absolute path before the fix. Fixed by copying the
   addon source to `/site/.pulse-addon-src`, inside the volume.
2. **`check()`'s single-tag assertions anchor with `$`, and
   `grep -oE ... | tr '\n' ' '` leaves a trailing space after the LAST match,
   not just between matches** — `printf '<script…></script>\n' | grep -oE … |
   tr '\n' ' ' | od -c` showed the trailing `0x20` on a single known line
   before anything was touched. That byte was never in the real HTML; it
   broke the "no domain configured" and "invalid domain dropped" cases even
   though both were shipping correctly. Fixed by trimming the one trailing
   separator `tr` adds.

With both fixed:

```bash
./scripts/verify.sh
# ...
# Statamic ^6.0: ALL CHECKS PASSED

./scripts/verify.sh --mutate
# ...
# MUTATION PROVED THE GUARD IS REAL (2 check(s) went red, as expected)
```

`--mutate` also confirmed the SECOND guard holds on its own: with
`isValidDomain()` patched to accept everything, the malicious domain is
injected but `htmlspecialchars()` still escapes it
(`data-domain="bad&quot; onload=&quot;x"` — no live `onload=` attribute), so
a validation-guard bypass alone does not become script injection. A plain
normal run afterward confirmed teardown is not one-shot: the harness is
green again with no state left over from the mutated run.

Independently (not using the harness) a fresh `composer install` at the
addon's stated PHP floor (`php:8.2-cli`, clean container, no reused `vendor/`)
resolves `statamic/cms v6.35.1` / `orchestra/testbench v10.12.0` /
`laravel/framework v12.70.0` — the same versions this file's "Local
verification" section above measured on the host's PHP 8.5 — and both
suites pass: **25 tests, 50 assertions**. (Reusing the HOST's already-built
`vendor/` inside an older PHP container instead throws Composer's own
`platform_check.php` error, because the host's resolution picked up Symfony
components requiring PHP ≥8.4.1 — expected behaviour of a lock file built on
a newer interpreter, not a defect: `composer.lock` is gitignored and not
shipped, so a real clone always resolves against whatever PHP is actually
running it.)

Every container, volume and network it creates is named
`pulse-verify-statamic-*`; teardown removes exactly those four resources by
name and never prunes, confirmed empty (`docker ps -a` / `volume ls` /
`network ls --filter name=pulse-verify-statamic`) after every run above.

## Licence: Apache-2.0 — unforced, unlike three siblings in this queue

Verified from Statamic's own addon, not assumed: `statamic/seo-pro`'s
`composer.json` declares no required licence at all, and neither the official
"Building an Addon" guide nor the Marketplace publishing section mandates
one. That is the opposite constraint from Drupal (GPL-2.0-or-later, hosting
requirement), Joomla (GPL, JED requirement) and TYPO3 (GPL-2.0-only or
-or-later, "single combined program" position) — none of which apply to a
Composer package consumed by a Laravel application. **Apache-2.0**, matching
every other public Pulse integration except those three.

## Publishing — three surfaces, three accounts

### 1. Packagist — the composer.json name is the only unclaimed-name risk

```bash
composer validate --no-check-publish
git tag v1.0.0 && git push origin v1.0.0
```

Then, on <https://packagist.org>, **Submit** the GitHub repository URL once a
`ciphera-net/pulse-statamic` GitHub remote exists (this repo currently has
none — it was built with no remote, per this task's constraints). Packagist
needs:

- A packagist.org account (GitHub OAuth is the normal path),
  same account every other public Pulse package publishes under.
- A GitHub webhook on the repo (Packagist can install this itself once the
  account is linked), so a future tag auto-updates the listing with no manual
  re-submit step.

`composer require ciphera/statamic-pulse-analytics` resolves from Packagist
the moment this is done; nothing about it is reviewed.

### 2. GitHub — the source of truth for Packagist and for the Marketplace link

`ciphera-net/pulse-statamic`, created empty, this repository pushed to
`main`. No branch protection decision has been made yet — follow the
convention the rest of this queue's public repos use (`main` protected, PR
required, 0 approvals) once a CI pipeline is wired up. **CI since 09-11-2026:
Woodpecker runs the security scan, `composer install` and PHPUnit (Unit and
Feature) on every pull request and push to `main`.** The reasoning that led
there, kept for history: Given `pulse-drupal`'s GitLab-native and
`pulse-joomla`/`pulse-typo3`'s "local harness only" precedents, and that
`composer.json`'s own test suite (`vendor/bin/phpunit`) is the natural gate
here, a CI job running `composer install && vendor/bin/phpunit --testsuite
Unit` (the Feature suite needs the same heavier Statamic+Testbench install
this file already measured as working, so there is no reason to leave it out
of CI too) was the obvious next step before a real release.

### 3. Statamic Marketplace — statamic.com/marketplace

Per `statamic.dev/addons/building-an-addon` → "Publishing to the Marketplace":

1. A packagist.org listing must exist first (step 1 above) — the Marketplace
   product links to it, it does not host the package itself.
2. A **statamic.com seller account**, created at
   `statamic.com/creator/begin` (**not yet created**).
3. In the seller dashboard, create a product: link the Packagist package,
   set the price (**free**, per this addon's whole premise — Pulse Analytics
   itself has a free plan), write the listing copy (`LISTING.md` carries it),
   attach screenshots.
4. The product starts as a **draft** — previewable and editable before
   anything is public.
5. Publish when ready. The addon then appears both on the public Marketplace
   page and inside every site's own Control Panel → Addons browser.

Statamic's docs describe no review gate beyond the seller account itself
(contrast with Drupal's DrupalCode-access gate or the JED's 60-day
flag-and-requeue window) — this is recorded as read from the docs, not
re-measured against a live submission, since no seller account exists yet to
test it against.

## What a bump touches

1. `composer.json`'s `require.statamic/cms` constraint, if the floor moves
   (e.g. Statamic 7 becomes current — re-run the same Packagist/GitHub check
   this file's "Platform version targeted" section describes, against
   `statamic/seo-pro` or another first-party addon, not against this file's
   memory of today's date).
2. `vendor/bin/phpunit` — both suites — before tagging.
3. `scripts/verify.sh` against the new major, once it has been run for the
   first time at all.
4. A git tag (`vN.N.N`, no `v`-prefix ambiguity the way Drupal's packaging
   script forced — plain semver, Packagist reads tags directly).

## Notes for the next person

- 🔴 **`PulseTags::ADDON_ID` is a literal string**
  (`ciphera/statamic-pulse-analytics`), not derived from `composer.json` at
  runtime. `AddonServiceProvider::getAddon()` can resolve "which addon am I"
  by matching the calling class's namespace against the registered manifest,
  but that method is `protected` on the service provider — a `Tags` class has
  no equivalent. `test_composer_json_name_matches_the_hardcoded_addon_id` is
  the drift guard: rename the package without updating the constant, and this
  fails instead of the tag silently finding no settings.
- The settings blueprint's `validate` rules are plain Laravel rule arrays
  (`['nullable', 'regex:' . TagBuilder::DOMAIN_PATTERN]`), not a custom `Rule`
  object. A `Rule` instance was considered and rejected: addon settings
  blueprints are plain PHP arrays sent to the Control Panel's Vue frontend as
  part of the field's config, and an unserializable object in that array is
  an unnecessary risk for no benefit a regex string does not already give.
- Statamic's own `statamic/seo-pro` was read for the real shape of
  `extends AddonServiceProvider` / `bootAddon()`, and
  `oliweb/statamic-privacy-analytics` (a real, published, privacy-analytics
  Statamic addon) for `"type": "statamic-addon"` and the `require` shape —
  both confirmed live from their GitHub source, not from documentation
  alone, per this queue's "read the ecosystem's own accepted artefacts" rule.
