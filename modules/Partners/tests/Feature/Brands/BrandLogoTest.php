<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Core\Audit\AuditEntry;
use Modules\Core\Media\Media;
use Modules\Core\Media\PurgeExpiredMedia;
use Modules\Partners\Actions\SyncPartnerRequirements;
use Modules\Partners\Actions\UploadBrandLogo;
use Modules\Partners\Models\Partner;
use Modules\Partners\Models\PartnerBrand;
use Modules\Partners\Panels\Partner\Resources\BrandResource;
use Modules\Partners\Support\PartnerRoles;

function logoPartner(): Partner
{
    $partner = test()->partner(['trading_name' => 'Adebayo Stores']);
    app(SyncPartnerRequirements::class)->handle($partner);

    return $partner->refresh();
}

function logoBrand(Partner $partner): PartnerBrand
{
    return PartnerBrand::query()->where('partner_id', $partner->id)->where('is_primary', true)->sole();
}

function refusedLogo(callable $upload): string
{
    try {
        $upload();
    } catch (ValidationException $e) {
        return (string) ($e->errors()['logo'][0] ?? '');
    }

    return 'not refused';
}

beforeEach(function () {
    Storage::fake('public');
});

it('turns a JPEG into square 128 and 256 px WebP files', function () {
    $partner = logoPartner();
    $brand = logoBrand($partner);

    $media = app(UploadBrandLogo::class)->handle($this->partnerUser($partner), $brand, UploadedFile::fake()->image('Shop front.jpg', 900, 600));

    expect($brand->refresh()->logo_media_id)->toBe($media->id)
        ->and($media->visibility)->toBe('public')
        ->and($media->purpose)->toBe('brand_logo')
        ->and($media->owner_type)->toBe(PartnerBrand::class)
        ->and($media->owner_id)->toBe($brand->id)
        ->and($media->path)->not->toContain('Shop');
    foreach (['256' => 256, '128' => 128] as $name => $size) {
        $info = getimagesizefromstring((string) Storage::disk('public')->get($media->variants[$name]));
        expect([$info[0], $info[1], $info['mime']])->toBe([$size, $size, 'image/webp']);
    }
});

it('refuses SVG, too large and too small logos with messages', function () {
    $partner = logoPartner();
    $user = $this->partnerUser($partner);
    $brand = logoBrand($partner);
    $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="300"><rect width="300" height="300"/></svg>');
    $pdf = UploadedFile::fake()->createWithContent('logo.png', "%PDF-1.4\n%%EOF\n");

    expect(refusedLogo(fn () => app(UploadBrandLogo::class)->handle($user, $brand, $svg)))->toBe('Upload a JPG, PNG or WebP logo.')
        ->and(refusedLogo(fn () => app(UploadBrandLogo::class)->handle($user, $brand, $pdf)))->toBe('Upload a JPG, PNG or WebP logo.')
        ->and(refusedLogo(fn () => app(UploadBrandLogo::class)->handle($user, $brand, UploadedFile::fake()->image('logo.png', 400, 400)->size(3 * 1024))))
        ->toBe('The logo is too large. Upload one under 2 MB.')
        ->and(refusedLogo(fn () => app(UploadBrandLogo::class)->handle($user, $brand, UploadedFile::fake()->image('logo.png', 100, 300))))
        ->toBe('The logo is too small. Upload one at least 128 pixels on each side.');
    expect(Media::query()->count())->toBe(0)
        ->and($brand->refresh()->logo_media_id)->toBeNull();
});

it('expires the old logo, and the purge removes its files', function () {
    $partner = logoPartner();
    $user = $this->partnerUser($partner);
    $brand = logoBrand($partner);

    $old = app(UploadBrandLogo::class)->handle($user, $brand, UploadedFile::fake()->image('a.png', 400, 400));
    $new = app(UploadBrandLogo::class)->handle($user, $brand->refresh(), UploadedFile::fake()->image('b.png', 400, 400));

    expect($old->refresh()->expires_at)->not->toBeNull()
        ->and($new->refresh()->expires_at)->toBeNull()
        ->and($brand->refresh()->logo_media_id)->toBe($new->id);

    $this->travelTo(CarbonImmutable::now()->addMinute());
    (new PurgeExpiredMedia)->handle();
    Storage::disk('public')->assertMissing($old->variants['128']);
    Storage::disk('public')->assertMissing($old->variants['256']);
    Storage::disk('public')->assertExists($new->variants['128']);
});

it('works as a plain multipart post without JavaScript, and shows the logo', function () {
    $partner = logoPartner();
    $this->asPartnerUser($partner);
    $brand = logoBrand($partner);
    $edit = BrandResource::getUrl('edit', ['record' => $brand]);

    $this->get($edit)->assertOk()
        ->assertSee('Choose a logo')
        ->assertSee('Square works best. JPG, PNG or WebP, up to 2 MB.')
        ->assertSee('enctype="multipart/form-data"', false)
        ->assertSee('>AS</span>', false);

    $this->post(route('filament.partner.partners.brands.logo', ['tenant' => $partner->ulid, 'brand' => $brand->ulid]), [
        'logo' => UploadedFile::fake()->image('logo.png', 400, 400),
    ])->assertRedirect($edit);

    $media = Media::query()->sole();
    $this->get($edit)->assertOk()->assertSee('/m/'.$media->ulid.'/128', false)->assertSee('alt=""', false);
    $this->get('/m/'.$media->ulid.'/128')->assertOk()->assertHeader('Content-Type', 'image/webp');

    $this->followingRedirects()->post(route('filament.partner.partners.brands.logo', ['tenant' => $partner->ulid, 'brand' => $brand->ulid]), [
        'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'),
    ])->assertOk()->assertSee('Upload a JPG, PNG or WebP logo.')->assertSee('aria-invalid="true"', false);
});

it('refuses the upload to people without partners.brands.manage', function () {
    $partner = logoPartner();
    $this->asPartnerUser($partner, PartnerRoles::CASHIER);

    $this->post(route('filament.partner.partners.brands.logo', ['tenant' => $partner->ulid, 'brand' => logoBrand($partner)->ulid]), [
        'logo' => UploadedFile::fake()->image('logo.png', 400, 400),
    ])->assertForbidden();
    expect(Media::query()->count())->toBe(0);
});

it('audits the logo change by ulids only', function () {
    $partner = logoPartner();
    $brand = logoBrand($partner);

    $media = app(UploadBrandLogo::class)->handle($this->partnerUser($partner), $brand, UploadedFile::fake()->image('logo.png', 400, 400));

    $entry = AuditEntry::query()->where('action', 'partners.brand.logo_changed')->sole();
    expect($entry->meta)->toEqual(['partner' => $partner->ulid, 'brand' => $brand->ulid, 'media' => $media->ulid]);
});

it('caches a logo for a year only once the partner is live, and stops serving a replaced one', function () {
    $partner = logoPartner();
    $user = $this->partnerUser($partner);
    $old = app(UploadBrandLogo::class)->handle($user, logoBrand($partner), UploadedFile::fake()->image('a.png', 400, 400));

    $draft = $this->get('/m/'.$old->ulid.'/128')->assertOk();
    expect($draft->headers->get('Cache-Control'))->toContain('max-age=3600')->not->toContain('immutable');

    app(Modules\Core\Actions\UpdateSetting::class)->handle('system', 'partners.brands.logo_cache_seconds', 600);
    expect($this->get('/m/'.$old->ulid.'/128')->headers->get('Cache-Control'))->toContain('max-age=600');

    $new = app(UploadBrandLogo::class)->handle($user, logoBrand($partner)->refresh(), UploadedFile::fake()->image('b.png', 400, 400));
    $this->get('/m/'.$old->ulid.'/128')->assertNotFound();

    $partner->forceFill(['status' => 'live'])->save();
    expect($this->get('/m/'.$new->ulid.'/128')->assertOk()->headers->get('Cache-Control'))->toContain('max-age=31536000')->toContain('immutable');
});
