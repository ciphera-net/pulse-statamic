<?php

namespace Ciphera\StatamicPulseAnalytics\Rules;

use Ciphera\StatamicPulseAnalytics\TagBuilder;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The "Self-hosted server" setting: empty, or an https origin.
 *
 * Named in the settings blueprint as `new Ciphera\...\Rules\SelfHostedServer`,
 * the syntax Statamic's own field validator turns into an instance. Its
 * message is what the settings page shows under the field.
 */
class SelfHostedServer implements ValidationRule
{
    public const MESSAGE = 'Enter an https address such as https://analytics.example.com. Only a port may follow the host name.';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (TagBuilder::normalizeServer((string) $value) === null) {
            $fail(self::MESSAGE);
        }
    }
}
