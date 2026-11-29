<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers\Union;

use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidationValidator;
use Modules\Identity\Models\User;
use Modules\Members\Actions\UploadMemberList;
use Modules\Members\Lists\ListFormat;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\MapMemberList;
use Modules\Members\Panels\Union\Resources\MemberListResource\Pages\UploadMemberList as UploadPage;
use Modules\Members\Policies\MemberListPolicy;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\OrgAccess;

/**
 * Receives the upload page's native multipart form (ADR-033: no Livewire or
 * Filament upload, works without JavaScript). The size limit is the setting
 * members.lists.max_upload_mb; the type is sniffed from the contents.
 */
final class MemberListUploadController
{
    public function store(Request $request, UploadMemberList $upload): RedirectResponse
    {
        $user = $request->user();
        $org = Filament::getTenant();
        abort_unless($user instanceof User && $org instanceof Organisation, 404);
        abort_unless(OrgAccess::allows($user, MemberListPolicy::MANAGE, $org), 403);

        $mb = self::maxMb();
        $validator = Validator::make($request->all(), [
            'file' => ['required', 'file', 'max:'.($mb * 1024)],
            'has_header' => ['nullable', 'in:1'],
        ], [
            'file.required' => __('members.lists.errors.file_required'),
            'file.uploaded' => __('members.lists.errors.too_large', ['mb' => $mb]),
            'file.file' => __('members.lists.errors.file_required'),
            'file.max' => __('members.lists.errors.too_large', ['mb' => $mb]),
            'has_header.in' => __('members.lists.errors.file_required'),
        ]);
        $validator->after(function (ValidationValidator $validator) use ($request): void {
            $file = $request->file('file');
            if (! $file instanceof UploadedFile || ! $file->isValid() || $validator->errors()->has('file')) {
                return;
            }
            if ($file->getSize() === 0) {
                $validator->errors()->add('file', __('members.lists.errors.empty'));
            } elseif (ListFormat::fromMime(ListFormat::sniff((string) $file->getRealPath())) === null) {
                // Sniffed from the contents with finfo: the name and the browser's type are not trusted.
                $validator->errors()->add('file', __('members.lists.errors.not_csv'));
            }
        });

        if ($validator->fails()) {
            return redirect()->to(UploadPage::getUrl(tenant: $org))->withErrors($validator)->withInput($request->only('has_header'));
        }

        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);

        $list = $upload->handle($user, $org, $file, $request->boolean('has_header'));

        return redirect()->to(MapMemberList::getUrl(['record' => $list], tenant: $org));
    }

    /**
     * members.lists.max_upload_mb, but never more than PHP accepts (upload_max_filesize and
     * post_max_size), so the hint and the error message tell the truth.
     */
    public static function maxMb(): int
    {
        $mb = setting('members.lists.max_upload_mb');
        $mb = is_int($mb) && $mb > 0 ? $mb : 10;
        $php = (int) floor(UploadedFile::getMaxFilesize() / 1048576);

        return max(1, min($mb, $php));
    }
}
