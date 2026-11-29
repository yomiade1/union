<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;

it('accepts a report and logs a warning', function () {
    Log::spy();

    $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], json_encode([
        'csp-report' => [
            'document-uri' => 'https://example.com/deals?phone=08034127756',
            'violated-directive' => 'script-src-elem',
            'blocked-uri' => 'https://evil.example/x.js',
        ],
    ]))->assertNoContent();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $message === 'csp.violation'
        && $context['violated_directive'] === 'script-src-elem'
        && $context['document_uri'] === 'https://example.com/deals'
        && $context['blocked_uri'] === 'https://evil.example/x.js');
});

it('rejects a body over 10 KB', function () {
    Log::spy();

    $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], json_encode([
        'csp-report' => ['violated-directive' => str_repeat('a', 11 * 1024)],
    ]))->assertStatus(413);

    Log::shouldNotHaveReceived('warning');
});
