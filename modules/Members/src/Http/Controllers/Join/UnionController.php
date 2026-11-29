<?php

declare(strict_types=1);

namespace Modules\Members\Http\Controllers\Join;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Identity\Models\User;
use Modules\Members\Actions\SuggestUnion;
use Modules\Members\Enums\MemberStanding;
use Modules\Members\Support\JoinSession;
use Modules\Members\Support\MemberAccess;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\NigerianStates;
use Modules\Orgs\Support\UnionSearch;

/**
 * Prototype "Find your union" (S3.01): search for a union (typos allowed), choose
 * it, then choose a branch. Plain GET and POST forms, so it works without
 * JavaScript. The choice is kept in JoinSession for the proof step.
 */
final class UnionController
{
    public const string HELP_KEY = 'members.join.union';

    /** Where Continue goes (the proof step, S3.10). */
    public const string NEXT = '/app/join/prove';

    public const int MISSING_NAME_MAX = 150;

    public function __construct(private readonly UnionSearch $search, private readonly JoinSession $join) {}

    public function show(Request $request): View|RedirectResponse
    {
        if (self::alreadyJoined($request)) {
            return redirect()->route('members.home');
        }

        if ($request->boolean('change')) {
            $this->join->forget($request);

            return redirect()->route('members.join.union');
        }

        $union = $this->join->union($request);
        $query = trim($request->string('q')->toString());
        $results = $union === null && $query !== '' ? $this->search->search($query) : new Collection;

        return view('members::join.union', [
            'union' => $union,
            'unionLabel' => $union !== null ? $this->search->label($union) : null,
            'branches' => $union !== null ? $this->search->branchesOf($union) : new Collection,
            'branch' => $this->join->get($request)['branch'],
            'query' => $query,
            'results' => $results,
            'labels' => $results->mapWithKeys(fn (Organisation $o): array => [$o->id => $this->search->label($o)])->all(),
            'states' => NigerianStates::options(),
            'missingMax' => self::MISSING_NAME_MAX,
        ]);
    }

    public function choose(Request $request): RedirectResponse
    {
        if (self::alreadyJoined($request)) {
            return redirect()->route('members.home');
        }

        $ulid = $request->string('union')->toString();
        $union = $this->search->find($ulid);

        if ($union === null) {
            $query = trim($request->string('q')->toString());

            return redirect()->route('members.join.union', $query !== '' ? ['q' => $query] : [])
                ->withErrors(['union' => __('members.union.errors.pick')]);
        }

        $this->join->chooseUnion($request, $union);

        return redirect()->route('members.join.union');
    }

    public function branch(Request $request): RedirectResponse
    {
        if (self::alreadyJoined($request)) {
            return redirect()->route('members.home');
        }

        $union = $this->join->union($request);
        if ($union === null) {
            return redirect()->route('members.join.union');
        }

        $branches = $this->search->branchesOf($union);
        if ($branches->isNotEmpty()) {
            $branch = $branches->firstWhere('ulid', $request->string('branch')->toString());
            if (! $branch instanceof Organisation) {
                return redirect()->route('members.join.union')->withErrors(['branch' => __('members.union.errors.branch')]);
            }
            $this->join->chooseBranch($request, $branch);
        }

        return redirect(self::NEXT);
    }

    /**
     * A person whose union is checking them, or who is already confirmed, does not join again.
     */
    private static function alreadyJoined(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User
            && in_array(MemberAccess::standing($user), [MemberStanding::Pending, MemberStanding::Verified], true);
    }

    public function missing(Request $request, SuggestUnion $suggest): RedirectResponse
    {
        $valid = $request->validate([
            'missing_name' => ['required', 'string', 'min:2', 'max:'.self::MISSING_NAME_MAX],
            'missing_state' => ['nullable', 'string', Rule::in(NigerianStates::CODES)],
        ], [
            'missing_name.max' => __('members.union.errors.missing_name_long', ['max' => self::MISSING_NAME_MAX]),
            'missing_name.*' => __('members.union.errors.missing_name'),
            'missing_state.*' => __('members.union.errors.missing_state'),
        ]);

        $state = $valid['missing_state'] ?? null;
        $suggest->handle(trim((string) $valid['missing_name']), is_string($state) && $state !== '' ? $state : null);

        return redirect()->route('members.join.union')->with('toast', __('members.union.missing_thanks'));
    }
}
