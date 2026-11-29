<?php

declare(strict_types=1);

namespace Modules\Members\Support;

use Illuminate\Http\Request;
use InvalidArgumentException;
use Modules\Orgs\Models\Organisation;
use Modules\Orgs\Support\UnionSearch;

/**
 * The union and branch a person chose while joining, kept in the session for the
 * proof step (S3.01). Holds organisation ids only.
 */
final class JoinSession
{
    public const string KEY = 'members.join';

    public function __construct(private readonly UnionSearch $search) {}

    /**
     * @return array{union: ?int, branch: ?int}
     */
    public function get(Request $request): array
    {
        $value = $request->session()->get(self::KEY);
        $union = is_array($value) && is_int($value['union'] ?? null) ? $value['union'] : null;
        $branch = is_array($value) && is_int($value['branch'] ?? null) ? $value['branch'] : null;

        return ['union' => $union, 'branch' => $union === null ? null : $branch];
    }

    public function chooseUnion(Request $request, Organisation $union): void
    {
        $request->session()->put(self::KEY, ['union' => $union->id, 'branch' => null]);
    }

    /**
     * @throws InvalidArgumentException when no union is chosen or the branch is not one of its branches
     */
    public function chooseBranch(Request $request, Organisation $branch): void
    {
        $union = $this->union($request);
        if ($union === null || ! $this->search->branchesOf($union)->contains('id', $branch->id)) {
            throw new InvalidArgumentException('The branch is not a branch of the chosen union.');
        }

        $request->session()->put(self::KEY, ['union' => $union->id, 'branch' => $branch->id]);
    }

    /**
     * The chosen union while it can still be joined; a union that cannot is forgotten.
     */
    public function union(Request $request): ?Organisation
    {
        $id = $this->get($request)['union'];
        if ($id === null) {
            return null;
        }

        $union = $this->search->findById($id);
        if ($union === null) {
            $this->forget($request);
        }

        return $union;
    }

    public function forget(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
