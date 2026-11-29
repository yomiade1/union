<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Notification;
use Modules\Core\Actions\UpdateSetting;
use Modules\Core\Notifications\TestEmail;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * PLT-07 and CONFIGURATION.md §4: the sender name and the mail layout read
 * brand.name at send time, not APP_NAME.
 */
function sentEmails(): array
{
    /** @var Illuminate\Mail\Transport\ArrayTransport $transport */
    $transport = app('mailer')->getSymfonyTransport();

    return $transport->messages()->map(fn ($sent): Email => $sent->getOriginalMessage())->all();
}

beforeEach(function () {
    config(['mail.default' => 'array', 'app.name' => 'Platform', 'mail.from.name' => 'Platform']);
});

it('sends mail with the brand name as sender, header, title and signature', function () {
    app(UpdateSetting::class)->handle('installer', 'brand.name', 'Ikeja Traders Union');

    Notification::route('mail', 'owner@example.test')->notifyNow(new TestEmail);

    $emails = sentEmails();
    expect($emails)->toHaveCount(1);

    $email = $emails[0];
    $from = $email->getFrom();
    $html = (string) $email->getHtmlBody();
    $text = (string) $email->getTextBody();

    expect($from)->toHaveCount(1)
        ->and($from[0])->toBeInstanceOf(Address::class)
        ->and($from[0]->getName())->toBe('Ikeja Traders Union')
        ->and($from[0]->getAddress())->toBe(config('mail.from.address'))
        ->and($html)->toContain('<title>Ikeja Traders Union</title>')
        ->and($html)->not->toContain('Platform')
        ->and($text)->toContain('Ikeja Traders Union')
        ->and($text)->not->toContain('Platform');
});

it('uses the new brand name on the next send with no restart', function () {
    app(UpdateSetting::class)->handle('installer', 'brand.name', 'First Name');
    Notification::route('mail', 'owner@example.test')->notifyNow(new TestEmail);

    app(UpdateSetting::class)->handle('installer', 'brand.name', 'Second Name');
    Notification::route('mail', 'owner@example.test')->notifyNow(new TestEmail);

    $emails = sentEmails();

    expect($emails[0]->getFrom()[0]->getName())->toBe('First Name')
        ->and($emails[1]->getFrom()[0]->getName())->toBe('Second Name')
        ->and((string) $emails[1]->getHtmlBody())->toContain('Second Name')
        ->and((string) $emails[1]->getHtmlBody())->not->toContain('First Name');
});

it('keeps each copied mail view equal to the framework view apart from the brand name', function (string $copy, string $upstream) {
    $framework = base_path('vendor/laravel/framework/src/Illuminate/'.$upstream);

    expect(file_get_contents(resource_path('views/vendor/'.$copy)))
        ->toBe(str_replace("config('app.name')", "brand('name')", (string) file_get_contents($framework)));
})->with([
    ['notifications/email.blade.php', 'Notifications/resources/views/email.blade.php'],
    ['mail/html/layout.blade.php', 'Mail/resources/views/html/layout.blade.php'],
    ['mail/html/message.blade.php', 'Mail/resources/views/html/message.blade.php'],
    ['mail/text/message.blade.php', 'Mail/resources/views/text/message.blade.php'],
]);
