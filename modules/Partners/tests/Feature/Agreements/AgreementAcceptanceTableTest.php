<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Media\Media;
use Modules\Partners\Models\Agreement;
use Modules\Partners\Models\AgreementAcceptance;
use Modules\Partners\Models\Partner;

function acceptanceAgreement(string $version = '1.0'): Agreement
{
    $agreement = new Agreement;
    $agreement->forceFill([
        'type' => 'partner',
        'version' => $version,
        'summary' => ['en' => str_repeat('A plain summary of the terms. ', 3)],
        'body' => ['en' => 'The full terms.'],
        'effective_at' => CarbonImmutable::now(),
        'published_at' => CarbonImmutable::now(),
    ])->save();

    return $agreement;
}

function acceptanceRow(Agreement $agreement, Partner $partner): AgreementAcceptance
{
    $acceptance = new AgreementAcceptance;
    $acceptance->forceFill([
        'agreement_id' => $agreement->id,
        'acceptor_type' => $partner->getMorphClass(),
        'acceptor_id' => $partner->id,
        'user_id' => test()->partnerUser($partner)->id,
        'signed_name' => 'Adebayo Okafor',
        'locale' => 'en',
        'summary_hash' => hash('sha256', 'summary'),
        'ip' => '102.89.1.10',
        'ua' => 'Mozilla/5.0',
    ])->save();

    return $acceptance->refresh();
}

function acceptanceMedia(): Media
{
    $media = new Media;
    $media->forceFill(['ulid' => strtolower((string) Str::ulid()), 'disk' => 'local', 'path' => 'agreement_copy/x.pdf', 'mime' => 'application/pdf',
        'size' => 10, 'purpose' => 'agreement_copy', 'visibility' => 'private'])->save();

    return $media;
}

it('keeps acceptances append only: no delete, no change', function () {
    $acceptance = acceptanceRow(acceptanceAgreement(), $this->partner());

    expect(fn () => DB::transaction(fn () => DB::delete('DELETE FROM agreement_acceptances WHERE id = ?', [$acceptance->id])))
        ->toThrow(QueryException::class, 'append-only')
        ->and(fn () => DB::transaction(fn () => DB::update("UPDATE agreement_acceptances SET signed_name = 'Someone Else' WHERE id = ?", [$acceptance->id])))
        ->toThrow(QueryException::class, 'append-only');
    expect($acceptance->refresh()->signed_name)->toBe('Adebayo Okafor')
        ->and($acceptance->created_at)->not->toBeNull();
});

it('lets the PDF copy be set once, from empty', function () {
    $acceptance = acceptanceRow(acceptanceAgreement(), $this->partner());
    $first = acceptanceMedia();
    $second = acceptanceMedia();

    expect(DB::update('UPDATE agreement_acceptances SET pdf_media_id = ? WHERE id = ?', [$first->id, $acceptance->id]))->toBe(1);
    expect(fn () => DB::transaction(fn () => DB::update('UPDATE agreement_acceptances SET pdf_media_id = ? WHERE id = ?', [$second->id, $acceptance->id])))
        ->toThrow(QueryException::class, 'append-only')
        ->and(fn () => DB::transaction(fn () => DB::update('UPDATE agreement_acceptances SET pdf_media_id = NULL WHERE id = ?', [$acceptance->id])))
        ->toThrow(QueryException::class, 'append-only');
    expect($acceptance->refresh()->pdf_media_id)->toBe($first->id);
});

it('keeps one acceptance per agreement and acceptor', function () {
    $agreement = acceptanceAgreement();
    $partner = $this->partner();
    acceptanceRow($agreement, $partner);

    expect(fn () => DB::transaction(fn () => acceptanceRow($agreement, $partner)))->toThrow(QueryException::class);
    expect(acceptanceRow(acceptanceAgreement('2.0'), $partner)->id)->not->toBeNull()
        ->and(acceptanceRow($agreement, $this->partner(['trading_name' => 'Another Shop']))->id)->not->toBeNull()
        ->and(AgreementAcceptance::query()->count())->toBe(3);
});
