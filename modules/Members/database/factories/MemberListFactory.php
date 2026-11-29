<?php

declare(strict_types=1);

namespace Modules\Members\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Members\Models\MemberList;

/**
 * Tests pass organisation_id (and uploaded_by when it matters).
 *
 * @extends Factory<MemberList>
 */
final class MemberListFactory extends Factory
{
    protected $model = MemberList::class;

    public function definition(): array
    {
        return [
            'file_name' => 'members.csv',
            'format' => 'csv',
            'has_header' => true,
            'status' => 'uploaded',
        ];
    }
}
