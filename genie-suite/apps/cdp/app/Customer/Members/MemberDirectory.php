<?php

namespace App\Customer\Members;

/**
 * Who Members are, for the rest of the CDP: one of the Customer API's two read classes for it (slice 8b), with
 * ProgrammeTiers. Segments find Member IDs in the warehouse, which holds no personal data, and read names here.
 * Only for staff who may see personal data.
 */
final class MemberDirectory
{
    /**
     * Each of the current Tenant's Members among the IDs, in the order given. IDs of other Tenants' Members, or of
     * Members who no longer exist, are left out.
     *
     * @param  list<string>  $ids
     * @return list<array{id: string, name: string|null, phone: string}>
     */
    public function summaries(array $ids): array
    {
        $members = Member::query()->whereIn('id', $ids)->get(['id', 'first_name', 'last_name', 'phone'])->keyBy('id');

        return array_values(array_map(
            fn (string $id): array => ['id' => $id, 'name' => $members[$id]->name, 'phone' => $members[$id]->phone],
            array_filter($ids, fn (string $id): bool => $members->has($id)),
        ));
    }

    /**
     * The IDs of the current Tenant's Members found by a search, as All Members searches: by name or email, or by a
     * phone in any common format. At most `$limit`, in ID order.
     *
     * @return list<string>
     */
    public function search(string $term, int $limit): array
    {
        return Member::query()->search($term)->orderBy('id')->limit($limit)->pluck('id')->all();
    }
}
