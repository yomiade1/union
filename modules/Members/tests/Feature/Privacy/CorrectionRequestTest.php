<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Core\Audit\AuditEntry;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Models\DataRequest;
use Modules\Members\Support\MemberReauth;

beforeEach(function () {
    $this->member = $this->asJoinedMember();
    $this->user = $this->member->user()->firstOrFail();
    $this->fresh = [MemberReauth::SESSION_KEY => now()->timestamp];
});

it('shows the form with the help key', function () {
    $this->withSession($this->fresh)->get('/app/me/data/correct')->assertOk()
        ->assertSee('Ask us to correct something')
        ->assertSee('<textarea', false)
        ->assertSee('maxlength="1000"', false)
        ->assertSee('data-help="members.privacy.correct"', false);
});

it('stores the details encrypted with a due date', function () {
    $this->withSession($this->fresh)->post('/app/me/data/correct', ['details' => 'My surname is Okafor, not Okafo.'])
        ->assertRedirect('/app/me/data')
        ->assertSessionHas('toast', 'We\'ve got your request. We\'ll reply by text within 30 days.');

    $request = DataRequest::query()->sole();
    expect($request->type)->toBe(DataRequestType::Correct)
        ->and($request->status)->toBe(DataRequestStatus::Received)
        ->and($request->details)->toBe('My surname is Okafor, not Okafo.')
        ->and($request->due_at->toDateString())->toBe(now()->addDays(30)->toDateString());

    $raw = DB::table('data_requests')->value('details');
    expect($raw)->not->toContain('Okafor');
});

it('needs details of at most 1,000 characters', function () {
    $this->withSession($this->fresh)->post('/app/me/data/correct', ['details' => ''])->assertSessionHasErrors('details');
    $this->withSession($this->fresh)->post('/app/me/data/correct', ['details' => str_repeat('a', 1001)])->assertSessionHasErrors('details');

    expect(DataRequest::query()->count())->toBe(0);
});

it('allows at most 3 open correction requests', function () {
    foreach (range(1, 3) as $i) {
        $this->withSession($this->fresh)->post('/app/me/data/correct', ['details' => 'Fix number '.$i])->assertRedirect('/app/me/data');
    }

    $this->withSession($this->fresh)->post('/app/me/data/correct', ['details' => 'Fix number 4'])
        ->assertSessionHasErrors(['details' => 'You have 3 requests waiting for an answer. We\'ll reply to those first.']);
    expect(DataRequest::query()->count())->toBe(3);

    DataRequest::query()->first()?->forceFill(['status' => DataRequestStatus::Completed, 'completed_at' => now()])->save();
    $this->withSession($this->fresh)->post('/app/me/data/correct', ['details' => 'Fix number 4'])->assertRedirect('/app/me/data');
});

it('is audited without the details', function () {
    $this->withSession($this->fresh)->post('/app/me/data/correct', ['details' => 'Private words here']);

    $audit = AuditEntry::query()->where('action', 'members.data_request.created')->sole();
    expect($audit->meta)->toEqual(['type' => 'correct'])
        ->and(json_encode($audit->toArray()))->not->toContain('Private words');
});
