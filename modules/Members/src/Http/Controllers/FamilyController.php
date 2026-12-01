<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers;

use App\Support\Phone\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Members\Actions\AddFamilyMember;
use Modules\Members\Actions\RemoveFamilyMember;
use Modules\Members\Data\FamilyInvite;
use Modules\Members\Enums\DependantRelation;
use Modules\Members\Enums\DependantRemoval;
use Modules\Members\Exceptions\FamilyRefused;
use Modules\Members\Http\Requests\FamilyRequest;
use Modules\Members\Models\Dependant;
use Modules\Members\Models\Member;
use Modules\Members\Support\MemberAccess;

/**
 * Family members (MEM-05, S3.18): a confirmed member's list, the add form and
 * removal. Every route has `member.verified`, so a family member gets 403. A row
 * is looked up among the member's own rows only: anyone else's is 404.
 */
final class FamilyController
{
    /** Marks the screen for the help system. */
    public const string HELP_KEY = 'members.family';

    public function index(Request $request): View
    {
        $member = self::member($request);
        $dependants = Dependant::query()->where('member_id', $member->id)->live()->orderBy('invited_at')->orderBy('id')->get();
        $max = AddFamilyMember::max($member);

        return view('members::family.index', [
            'dependants' => $dependants,
            'max' => $max,
            'full' => $max > 0 && $dependants->count() >= $max,
            'relations' => DependantRelation::options(),
            'prefix' => PhoneNumber::callingCode(),
        ]);
    }

    public function store(FamilyRequest $request, AddFamilyMember $add): RedirectResponse
    {
        $member = self::member($request);
        $name = trim($request->string('name')->toString());

        try {
            $add->handle($member, new FamilyInvite(
                $name,
                PhoneNumber::parse($request->string('phone')->toString()),
                DependantRelation::from($request->string('relation')->toString()),
            ));
        } catch (FamilyRefused $e) {
            return redirect()->route('members.family')
                ->withErrors([$e->field() => __('members.family.refused.'.$e->reason)])
                ->withInput($request->only('name', 'relation'));
        }

        return redirect()->route('members.family')->with('toast', __('members.family.added', ['name' => $name]));
    }

    public function remove(Request $request, RemoveFamilyMember $remove, string $dependant): RedirectResponse
    {
        $member = self::member($request);
        $row = Dependant::query()->where('member_id', $member->id)->where('ulid', $dependant)->live()->first();
        abort_if($row === null || Gate::denies('remove', $row), 404);

        $remove->handle($member, $row, DependantRemoval::ByMember);

        return redirect()->route('members.family')->with('toast', __('members.family.removed', ['name' => $row->name]));
    }

    private static function member(Request $request): Member
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $member = MemberAccess::member($user);
        abort_unless($member instanceof Member, 403);

        return $member;
    }
}
