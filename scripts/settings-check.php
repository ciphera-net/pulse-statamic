<?php

/*
 * Save the "Self-hosted server" setting the way the Control Panel's addon
 * settings page does, for verify.sh, and print what Statamic answered.
 *
 * AddonSettingsController::update() runs
 * PublishForm::make($addon->settingsBlueprint())->submit($request->all()) and
 * saves what comes back with $addon->settings()->set($values)->save(). This
 * script makes the same two calls in a booted copy of the real site, so the
 * blueprint's rules (Rules\SelfHostedServer among them, built by Statamic's own
 * field validator) and the settings file all run inside Statamic, without a
 * browser or a sign-in.
 *
 *   php scripts/settings-check.php <server-value>
 *
 * Run from the site root. Prints one JSON object:
 * {"saved": bool, "errors": [...], "stored": "..."}
 */

use Ciphera\StatamicPulseAnalytics\Tags\PulseTags;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;
use Statamic\CP\PublishForm;
use Statamic\Facades\Addon;

if ($argc !== 2) {
    fwrite(STDERR, "usage: settings-check.php <server-value>\n");
    exit(2);
}

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$addon = Addon::get(PulseTags::ADDON_ID);
$current = $addon->settings();

// The page posts every field, so the other two go along unchanged.
$submitted = [
    'domain' => (string) $current->get('domain', ''),
    'api' => (string) $current->get('api', ''),
    'server' => $argv[1],
];

$saved = false;
$errors = [];

try {
    $values = PublishForm::make($addon->settingsBlueprint())->submit($submitted);
    $saved = (bool) $addon->settings()->set($values)->save();
} catch (ValidationException $e) {
    $errors = $e->errors()['server'] ?? $e->errors();
}

echo json_encode([
    'saved' => $saved,
    'errors' => array_values($errors),
    'stored' => (string) Addon::get(PulseTags::ADDON_ID)->settings()->get('server', ''),
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n";
