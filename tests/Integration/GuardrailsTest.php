<?php

declare(strict_types=1);

namespace Plugins\SchoolAiPlanner\Tests\Integration;

use PHPUnit\Framework\TestCase;
use Plugins\SchoolAiPlanner\Tests\Support\PhpSource;

/**
 * Architectural rules as source sweeps. Every sweep reads comment-stripped code
 * (PhpSource::codeOf), because the docblocks quote the legacy on purpose.
 */
final class GuardrailsTest extends TestCase
{
    /** @return list<string> */
    private function src(): array
    {
        return array_values(array_filter(
            array_merge(
                PhpSource::filesUnder('Domain'),
                PhpSource::filesUnder('Application'),
                PhpSource::filesUnder('Infrastructure'),
                PhpSource::filesUnder('API'),
                ['Provider.php'],
            ),
            static fn (string $f): bool => str_ends_with($f, '.php'),
        ));
    }

    /** @return list<string> */
    private function tests(): array
    {
        // These two files name the forbidden words as literals: the rules themselves, and the
        // legacy needle that proves the old HTTP call. They are excluded from the test sweeps.
        return array_values(array_filter(
            array_merge(PhpSource::filesUnder('tests/Unit'), PhpSource::filesUnder('tests/Integration'), PhpSource::filesUnder('tests/Support')),
            static fn (string $f): bool => !in_array($f, ['tests/Integration/GuardrailsTest.php', 'tests/Integration/LegacyClaimsTest.php'], true),
        ));
    }

    private function code(string $relative): string
    {
        return PhpSource::codeOf(PhpSource::root() . '/' . $relative);
    }

    /** @return list<string> the fully qualified names this file imports */
    private function imports(string $relative): array
    {
        preg_match_all('/^use\s+([A-Za-z\\\\]+)[;{,]/m', $this->code($relative), $m);
        return $m[1];
    }

    public function test_the_domain_imports_nothing_outside_itself(): void
    {
        foreach (PhpSource::filesUnder('Domain') as $file) {
            foreach ($this->imports($file) as $import) {
                self::assertStringStartsWith('Plugins\\SchoolAiPlanner\\Domain\\', $import, $file);
            }
        }
    }

    public function test_application_never_imports_infrastructure(): void
    {
        foreach (PhpSource::filesUnder('Application') as $file) {
            foreach ($this->imports($file) as $import) {
                self::assertStringNotContainsString('\\Infrastructure\\', $import, $file);
            }
        }
    }

    public function test_the_api_never_imports_infrastructure_or_application(): void
    {
        foreach (PhpSource::filesUnder('API') as $file) {
            foreach ($this->imports($file) as $import) {
                self::assertDoesNotMatchRegularExpression('/\\\\(Infrastructure|Application)\\\\/', $import, $file);
            }
        }
    }

    public function test_no_source_reads_a_superglobal(): void
    {
        foreach ($this->src() as $file) {
            self::assertDoesNotMatchRegularExpression('/\$_(GET|POST|SERVER|SESSION|ENV|COOKIE|REQUEST|FILES)\b/', $this->code($file), $file);
        }
    }

    public function test_no_source_reads_the_environment_through_getenv(): void
    {
        foreach ($this->src() as $file) {
            self::assertDoesNotMatchRegularExpression('/\bgetenv\s*\(/', $this->code($file), $file);
        }
    }

    public function test_only_the_provider_reads_configuration(): void
    {
        foreach ($this->src() as $file) {
            if ($file === 'Provider.php') {
                continue;
            }
            self::assertDoesNotMatchRegularExpression('/\benv\s*\(/', $this->code($file), $file);
        }
    }

    public function test_no_source_carries_a_school_or_tenant_column_name(): void
    {
        foreach ($this->src() as $file) {
            self::assertDoesNotMatchRegularExpression("/'(school_id|tenant_id)'|`school_id`|\\bschool_id\\b/", $this->code($file), $file);
        }
    }

    public function test_no_source_holds_a_static_property(): void
    {
        foreach ($this->src() as $file) {
            self::assertDoesNotMatchRegularExpression('/\b(public|protected|private)\s+static\s+\$/', $this->code($file), $file);
        }
    }

    public function test_no_source_uses_a_raw_driver_only_statement(): void
    {
        foreach ($this->src() as $file) {
            $code = $this->code($file);
            self::assertDoesNotMatchRegularExpression('/ON\s+DUPLICATE\s+KEY|ON\s+CONFLICT/i', $code, $file);
            self::assertDoesNotMatchRegularExpression('/\bCONCAT\s*\(|\bSUBSTRING\s*\(/i', $code, $file);
            self::assertDoesNotMatchRegularExpression('/DELETE\s+FROM[^;]*\bLIMIT\b/i', $code, $file);
            self::assertDoesNotMatchRegularExpression('/DELETE\s+[a-z]+\s+FROM/i', $code, $file);
        }
    }

    public function test_each_controller_action_is_at_most_three_statements(): void
    {
        foreach (PhpSource::filesUnder('Infrastructure/Http/Controllers') as $file) {
            $code = $this->code($file);
            preg_match_all('/public function \w+\([^)]*\)[^{]*\{(.*?)\n    \}/s', $code, $m);
            self::assertNotEmpty($m[1], $file);
            foreach ($m[1] as $body) {
                self::assertLessThanOrEqual(3, substr_count($body, ';'), $file . ' :: ' . trim(substr($body, 0, 60)));
            }
        }
    }

    public function test_no_static_closure_in_the_provider_refers_to_this(): void
    {
        $tokens = token_get_all((string) file_get_contents(PhpSource::root() . '/Provider.php'));
        $n = count($tokens);
        for ($i = 0; $i < $n; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_STATIC) {
                continue;
            }
            // Walk the closure: from `static fn` to the matching end of its expression.
            $depth = 0;
            $sawThis = false;
            for ($j = $i + 1; $j < $n; $j++) {
                $t = $tokens[$j];
                if (is_string($t)) {
                    if ($t === '(' || $t === '[' || $t === '{') {
                        $depth++;
                    } elseif ($t === ')' || $t === ']' || $t === '}') {
                        if ($depth === 0) {
                            break;
                        }
                        $depth--;
                    } elseif (($t === ',' || $t === ';') && $depth === 0) {
                        break;
                    }
                    continue;
                }
                if ($t[0] === T_VARIABLE && $t[1] === '$this') {
                    $sawThis = true;
                }
            }
            self::assertFalse($sawThis, 'a static closure in Provider.php refers to $this at token ' . $i);
        }
    }

    public function test_the_api_key_only_reaches_the_authorization_header(): void
    {
        $gateway = $this->code('Infrastructure/Gateway/OpenAiChatGateway.php');
        foreach (explode("\n", $gateway) as $line) {
            if (!str_contains($line, 'apiKey')) {
                continue;
            }
            $allowed = str_contains($line, 'Bearer')
                || str_contains($line, 'trim($apiKey)')
                || str_contains($line, 'SensitiveParameter')
                || str_contains($line, 'private string $apiKey');
            self::assertTrue($allowed, 'the API key appears on an unexpected line: ' . trim($line));
        }
    }

    public function test_the_gateway_never_hands_the_key_or_a_vendor_body_to_the_log_or_an_exception(): void
    {
        $gateway = $this->code('Infrastructure/Gateway/OpenAiChatGateway.php');
        preg_match_all('/(logger\?->warning|new GatewayException)\((.*?)\);/s', $gateway, $m);
        self::assertNotEmpty($m[0]);
        foreach ($m[0] as $call) {
            self::assertStringNotContainsString('apiKey', $call);
            self::assertStringNotContainsString('getMessage', $call, 'a vendor message is never copied');
        }
    }

    public function test_no_source_names_a_real_model_host_except_the_single_default_constant(): void
    {
        foreach ($this->src() as $file) {
            if ($file === 'Infrastructure/Gateway/OpenAiChatGateway.php') {
                continue;
            }
            self::assertStringNotContainsString('api.openai.com', $this->code($file), $file);
        }
    }

    public function test_no_source_opens_a_socket_or_a_raw_curl_handle(): void
    {
        foreach ($this->src() as $file) {
            self::assertDoesNotMatchRegularExpression('/\bcurl_(init|exec|setopt)\b|fsockopen|stream_socket_client|file_get_contents\s*\(\s*[\'"]https?:/', $this->code($file), $file);
        }
    }

    public function test_no_test_can_reach_the_network(): void
    {
        foreach ($this->tests() as $file) {
            $code = $this->code($file);
            self::assertDoesNotMatchRegularExpression('/\bcurl_(init|exec)\b|fsockopen|stream_socket_client/', $code, $file);
            if ($file !== 'tests/Integration/GatewayTest.php') {
                self::assertStringNotContainsString('https://', $code, $file . ' names a real URL');
            }
        }
    }

    public function test_the_only_http_client_a_test_uses_is_the_fake(): void
    {
        foreach ($this->tests() as $file) {
            preg_match_all('/\b(\w*HttpClient\w*)\b/', $this->code($file), $m);
            foreach (array_unique($m[1]) as $name) {
                self::assertContains($name, ['FakeHttpClient', 'HttpClientPort', 'HttpClientResponse'], $file . ' names ' . $name);
            }
        }
    }

    public function test_no_test_catches_throwable_around_an_assertion(): void
    {
        foreach ($this->tests() as $file) {
            self::assertDoesNotMatchRegularExpression('/catch\s*\(\s*\\\\?Throwable\b/', $this->code($file), $file);
        }
    }

    public function test_no_test_contains_a_vacuous_or_true_assertion(): void
    {
        foreach ($this->tests() as $file) {
            self::assertDoesNotMatchRegularExpression('/\|\|\s*true\b|assertTrue\s*\(\s*true\s*\)/', $this->code($file), $file);
        }
    }

    public function test_no_committed_file_carries_a_claude_attribution(): void
    {
        $root = PhpSource::root();
        $files = array_merge(
            glob($root . '/*.md') ?: [],
            glob($root . '/docs/*.md') ?: [],
            glob($root . '/docs/**/*.md') ?: [],
            [$root . '/module.json'],
        );
        foreach ($files as $file) {
            if (basename($file) === 'CLAUDE.md') {
                continue; // gitignored, local context: not a commit, not a release note
            }
            $text = (string) file_get_contents($file);
            self::assertStringNotContainsString('Generated with', $text, basename($file));
            self::assertStringNotContainsString('Co-Authored-By', $text, basename($file));
        }
    }

    public function test_the_domain_has_no_framework_facade_or_orm_vocabulary(): void
    {
        foreach (PhpSource::filesUnder('Domain') as $file) {
            self::assertDoesNotMatchRegularExpression('/\bIlluminate\b|\bSymfony\b|\bEloquent\b|\bDoctrine\b/', $this->code($file), $file);
        }
    }
    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return json_decode((string) file_get_contents(PhpSource::root() . '/module.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_the_provider_requires_exactly_what_the_manifest_declares(): void
    {
        $provider = new \Plugins\SchoolAiPlanner\Provider();
        $manifest = $this->manifest();
        self::assertSame($manifest['requires'], $provider->requires());
        self::assertSame('school.ai_planner', $manifest['solves']);
        self::assertSame($provider->solves(), $manifest['solves']);
    }

    public function test_every_environment_key_the_provider_reads_is_declared_in_the_manifest(): void
    {
        $declared = array_map(static fn (array $c): string => (string) $c['key'], $this->manifest()['config']);
        preg_match_all("/env\('([A-Z_]+)'/", $this->code('Provider.php'), $m);
        self::assertNotEmpty($m[1]);
        foreach ($m[1] as $key) {
            self::assertContains($key, $declared, "{$key} is read but not declared in module.json config[]");
        }
    }

    public function test_the_api_key_is_required_with_no_default(): void
    {
        foreach ($this->manifest()['config'] as $c) {
            if ($c['key'] === 'SCHOOL_AI_API_KEY') {
                self::assertTrue($c['required']);
                self::assertArrayNotHasKey('default', $c);
            }
        }
    }

    /**
     * Every route the manifest declares, flattened out of its groups. The JSON API
     * and the teacher pages are two groups; a route's own prefix lives on its group.
     *
     * @return list<array<string, mixed>>
     */
    private function allRoutes(): array
    {
        $collect = function (array $node) use (&$collect): array {
            $out = $node['routes'] ?? [];
            foreach ($node['groups'] ?? [] as $group) {
                $out = array_merge($out, $collect($group));
            }
            return $out;
        };
        return $collect($this->manifest());
    }

    public function test_every_route_handler_is_a_public_method_of_a_real_controller(): void
    {
        self::assertNotEmpty($this->allRoutes());
        foreach ($this->allRoutes() as $route) {
            [$class, $method] = explode('@', (string) $route['handler']);
            self::assertTrue(class_exists($class), $class);
            self::assertTrue((new \ReflectionMethod($class, $method))->isPublic(), $route['handler']);
        }
    }

    public function test_the_api_keeps_twelve_routes_under_its_prefix_and_the_pages_sit_on_their_own_group(): void
    {
        $m      = $this->manifest();
        $groups = [];
        foreach ($m['groups'] as $group) {
            $groups[$group['prefix']] = $group;
        }

        self::assertArrayNotHasKey('routePrefix', $m, 'a module-wide routePrefix would prefix the page group too');
        self::assertCount(12, $groups['/api/school-ai']['routes']);
        self::assertArrayNotHasKey('requires', $groups['/api/school-ai'], 'the JSON API must not pull Pageflow into its graph');
        self::assertSame(['http.pageflow'], $groups['/school-ai']['requires']);
        self::assertCount(4, $groups['/school-ai']['routes']);
        self::assertContains('auth', $m['routeFilters']);
    }

    public function test_the_two_draft_routes_are_throttled(): void
    {
        $byName = [];
        foreach ($this->allRoutes() as $route) {
            $byName[$route['name']] = $route;
        }
        self::assertContains('throttle:10,1', $byName['school_ai.fiches.draft']['filters'] ?? []);
        self::assertContains('throttle:10,1', $byName['school_ai.evaluations.draft']['filters'] ?? []);
    }
}
