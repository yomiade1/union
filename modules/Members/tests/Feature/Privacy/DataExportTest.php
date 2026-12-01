<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Media\Media;
use Modules\Identity\Models\Device;
use Modules\Members\Actions\BuildDataExport;
use Modules\Members\Actions\RecordConsent;
use Modules\Members\Actions\RequestDataExport;
use Modules\Members\Enums\ConsentPurpose;
use Modules\Members\Enums\ConsentSource;
use Modules\Members\Enums\DataRequestStatus;
use Modules\Members\Enums\DataRequestType;
use Modules\Members\Jobs\BuildDataExportJob;
use Modules\Members\Models\DataRequest;
use Modules\Members\Models\Dependant;
use Modules\Members\Support\MemberReauth;

beforeEach(function () {
    Storage::fake('local');
    $this->fakeSms();
    $this->member = $this->asJoinedMember();
    $this->member->forceFill(['staff_no' => 'LS-48121', 'member_no' => 'ITU-LA-100777', 'card_no' => 'ABCDEFGHJKMNPQRS'])->save();
    $this->user = $this->member->user()->firstOrFail();
    $this->fresh = [MemberReauth::SESSION_KEY => now()->timestamp];
});

it('records the request with a due date, audits it and queues the job', function () {
    Queue::fake();

    $this->withSession($this->fresh)->post('/app/me/data/export')->assertRedirect('/app/me/data')
        ->assertSessionHas('toast');

    $request = DataRequest::query()->sole();
    expect($request->user_id)->toBe($this->user->id)
        ->and($request->type)->toBe(DataRequestType::Export)
        ->and($request->status)->toBe(DataRequestStatus::Received)
        ->and($request->due_at->toDateString())->toBe(now()->addDays(30)->toDateString());
    $audit = AuditEntry::query()->where('action', 'members.data_request.created')->sole();
    expect($audit->meta)->toEqual(['type' => 'export']);
    Queue::assertPushedOn('bulk', BuildDataExportJob::class);
});

it('builds the JSON file with each section, the full staff number and no device addresses', function () {
    app(RecordConsent::class)->handle($this->user, ConsentPurpose::Deals, true, ConsentSource::Joining, '10.1.2.3');
    Dependant::factory()->create(['member_id' => $this->member->id, 'name' => 'Kemi Okafor', 'relation' => 'child']);
    // Someone else's data never appears.
    $other = $this->joinedMember('verified', null, ['member_no' => 'ITU-LA-100888']);
    Dependant::factory()->create(['member_id' => $other->id, 'name' => 'Other Person']);

    $this->withSession($this->fresh)->post('/app/me/data/export');

    $request = DataRequest::query()->sole()->refresh();
    $media = Media::query()->findOrFail($request->file_media_id);
    $json = json_decode($media->contents(), true, flags: JSON_THROW_ON_ERROR);

    expect($request->status)->toBe(DataRequestStatus::Completed)
        ->and($request->completed_at)->not->toBeNull()
        ->and(array_keys($json))->toBe(['account', 'membership', 'verifications', 'consents', 'devices', 'family', 'referrals', 'data_requests'])
        ->and($json['account']['phone'])->toBe($this->user->phone()?->national())
        ->and($json['membership']['staff_number'])->toBe('LS-48121')
        ->and($json['membership']['member_id'])->toBe('ITU-LA-100777')
        ->and($json['consents'][0]['purpose'])->toBe('deals')
        ->and($json['family'][0]['name'])->toBe('Kemi Okafor')
        ->and($json['devices'])->not->toBeEmpty()
        ->and($media->purpose)->toBe('data_export')
        ->and($media->mime)->toBe('application/json')
        ->and($media->expires_at->toDateString())->toBe(now()->addDays(7)->toDateString());

    $text = $media->contents();
    $device = Device::query()->where('user_id', $this->user->id)->firstOrFail();
    expect($text)->not->toContain('10.1.2.3')
        ->and($text)->not->toContain((string) $device->last_ip)
        ->and($text)->not->toContain('Other Person')
        ->and($text)->not->toContain('ITU-LA-100888');

    expect(AuditEntry::query()->where('action', 'members.data_request.completed')->count())->toBe(1);
    $this->fakeSms()->assertSentTo((string) $this->user->phone_e164, fn ($m) => str_contains($m->text, 'your data file is ready') && str_contains($m->text, '7 days'));
});

it('refuses a second request within a day', function () {
    $this->withSession($this->fresh)->post('/app/me/data/export');
    $this->withSession($this->fresh)->post('/app/me/data/export')->assertRedirect('/app/me/data')
        ->assertSessionHas('toast', 'You asked for your data in the last day. Your file is on this page when it\'s ready.');

    expect(DataRequest::query()->count())->toBe(1);

    $this->travel(25)->hours();
    $this->withSession([MemberReauth::SESSION_KEY => now()->timestamp])->post('/app/me/data/export');
    expect(DataRequest::query()->count())->toBe(2);
});

it('downloads only with the check, only your own, as an attachment with no-store', function () {
    $this->withSession($this->fresh)->post('/app/me/data/export');
    $request = DataRequest::query()->sole();
    $url = '/app/me/data/exports/'.$request->ulid;

    $this->withSession([MemberReauth::SESSION_KEY => now()->subHour()->timestamp])->get($url)->assertRedirect('/app/me/confirm?back='.urlencode($url));

    $response = $this->withSession($this->fresh)->get($url)->assertOk();
    expect($response->headers->get('Content-Disposition'))->toBe('attachment; filename=my-data.json')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Content-Type'))->toContain('application/json');
    expect(json_decode($response->streamedContent(), true)['membership']['staff_number'])->toBe('LS-48121');

    $other = $this->asJoinedMember();
    $this->withSession($this->fresh)->get($url)->assertNotFound();
    expect($other->id)->not->toBe($this->member->id);
});

it('404s after the file expires', function () {
    $this->withSession($this->fresh)->post('/app/me/data/export');
    $request = DataRequest::query()->sole();

    $this->travel(8)->days();
    $this->withSession([MemberReauth::SESSION_KEY => now()->timestamp])->get('/app/me/data/exports/'.$request->ulid)->assertNotFound();
});

it('builds nothing twice', function () {
    $this->withSession($this->fresh)->post('/app/me/data/export');
    $request = DataRequest::query()->sole();

    app(BuildDataExport::class)->handle($request->refresh());

    expect(Media::query()->count())->toBe(1);
    expect(fn () => app(RequestDataExport::class)->handle($this->user))->toThrow(Modules\Members\Exceptions\DataRequestRefused::class);
});

it('gives a family member only their own data, nothing of the member who added them', function () {
    $familyUser = Modules\Identity\Models\User::factory()->create(['name' => 'Kemi Okafor']);
    Dependant::factory()->create(['member_id' => $this->member->id, 'user_id' => $familyUser->id, 'name' => 'Kemi Okafor', 'status' => 'active', 'activated_at' => now()]);
    $this->user->forceFill(['name' => 'Amina Okafor'])->save();

    $document = BuildDataExport::document($familyUser);
    $json = json_encode($document, JSON_THROW_ON_ERROR);

    expect($document['account']['name'])->toBe('Kemi Okafor')
        ->and($document['membership'])->toBeNull()
        ->and($document['verifications'])->toBe([])
        ->and($document['family'])->toBe([])
        ->and($document['referrals']['invited'])->toBe([]);
    foreach (['Amina', 'LS-48121', 'ITU-LA-100777', 'ABCDEFGHJKMNPQRS'] as $needle) {
        expect($json)->not->toContain($needle);
    }
});
