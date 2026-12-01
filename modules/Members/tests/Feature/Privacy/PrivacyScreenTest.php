<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Modules\Core\Actions\UpdateSetting;
use Modules\Members\Models\DataRequest;
use Modules\Members\Support\MemberReauth;

beforeEach(function () {
    Storage::fake('local');
    $this->fakeSms();
    $this->member = $this->asJoinedMember();
});

it('shows the rows, the delete card and the questions line', function () {
    $this->get('/app/me/data')->assertOk()
        ->assertSee('Your data')
        ->assertSeeInOrder(['Download my data', 'We make a file for you, usually within a few minutes', 'Who can see my data',
            'You, your union and us. Shops see your first name only.', 'Ask us to correct something'])
        ->assertSee('action="'.route('members.privacy.export').'"', false)
        ->assertSee('href="'.route('members.privacy.who').'"', false)
        ->assertSee('href="'.route('members.privacy.correct').'"', false)
        ->assertSee('Delete my account')
        ->assertSee('We delete your details within 30 days. By law we keep payment records for 6 years, without your name.')
        ->assertSee('href="'.url('/app/me/data/delete').'"', false)
        ->assertSee('Questions about your data? Write to our data protection officer from')
        ->assertSee('href="'.route('members.contact').'"', false)
        ->assertSee('data-help="members.privacy"', false)
        ->assertDontSee('Your file is ready');
});

it('links the ready file until it expires', function () {
    $this->withSession([MemberReauth::SESSION_KEY => now()->timestamp])->post('/app/me/data/export');
    $request = DataRequest::query()->sole();

    $this->get('/app/me/data')->assertOk()
        ->assertSee('Your file is ready until '.now('Africa/Lagos')->addDays(7)->format('j M Y'))
        ->assertSee('href="'.route('members.privacy.download', $request->ulid).'"', false);

    $this->travel(8)->days();
    $this->get('/app/me/data')->assertOk()->assertDontSee('Your file is ready');
});

it('explains who can see the data with the values from settings', function () {
    app(UpdateSetting::class)->handle('system', 'members.verification.payslip_retention_days', 21);

    $this->get('/app/me/data/who')->assertOk()
        ->assertSee('Who can see my data')
        ->assertSee('What we hold')
        ->assertSee('payslip photo, until 21 days after your union decides')
        ->assertSee('Who sees it')
        ->assertSee('Shops: your first name only')
        ->assertSee('How long we keep it')
        ->assertSee('data-help="members.privacy.who"', false);
});

it('shows the Your data row on Me', function () {
    $this->get('/app/me')->assertOk()
        ->assertSee('data-me="data"', false)
        ->assertSee('Download or delete')
        ->assertSee('href="'.route('members.privacy').'"', false);
});

it('works for people without a member record', function () {
    $this->asMember($this->member(['phone_e164' => '+2348034127701']));

    $this->get('/app/me/data')->assertOk();
    $this->get('/app/me/messages')->assertOk();
    $this->get('/app/me/data/who')->assertOk();
});
