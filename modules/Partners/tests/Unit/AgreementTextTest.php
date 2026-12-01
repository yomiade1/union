<?php

declare(strict_types=1);

use Modules\Partners\Agreements\AgreementText;
use Modules\Partners\Models\Agreement;

it('escapes HTML, scripts and attributes', function () {
    $html = (string) AgreementText::render("<script>alert(1)</script>\n<a href=\"javascript:x\" onclick=\"y\">link</a> & more");

    expect($html)->not->toContain('<script>')
        ->and($html)->not->toContain('<a ')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and($html)->toContain('&lt;a href=&quot;javascript:x&quot; onclick=&quot;y&quot;&gt;link&lt;/a&gt; &amp; more');
});

it('makes paragraphs, lists and headings', function () {
    $text = "## What you agree to\nYou honour your deals.\nEvery time.\n\n- Show the deal\n- Accept the card\n\nThat is all.";

    expect((string) AgreementText::render($text))->toBe(
        '<h3>What you agree to</h3><p>You honour your deals.<br>Every time.</p><ul><li>Show the deal</li><li>Accept the card</li></ul><p>That is all.</p>'
    )->and((string) AgreementText::render("## <b>Fees</b>\n- <i>none</i>"))->toBe('<h3>&lt;b&gt;Fees&lt;/b&gt;</h3><ul><li>&lt;i&gt;none&lt;/i&gt;</li></ul>')
        ->and((string) AgreementText::render(''))->toBe('');
});

it('falls back to English for a language with no text', function () {
    $agreement = new Agreement;
    $agreement->forceFill([
        'summary' => ['en' => 'English summary', 'yo' => 'Yoruba summary'],
        'body' => ['en' => 'English terms', 'yo' => '  '],
        'changes' => ['en' => 'English changes'],
    ]);

    expect(AgreementText::summaryFor($agreement, 'yo'))->toBe('Yoruba summary')
        ->and(AgreementText::summaryFor($agreement, 'ha'))->toBe('English summary')
        ->and(AgreementText::bodyFor($agreement, 'yo'))->toBe('English terms')
        ->and(AgreementText::changesFor($agreement, 'pcm'))->toBe('English changes');
});
