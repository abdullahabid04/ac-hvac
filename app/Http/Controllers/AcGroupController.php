<?php

namespace App\Http\Controllers;

use App\Models\AcGroup;
use App\Models\AcUnit;
use App\Services\AcGroupService;
use Illuminate\Http\Request;

class AcGroupController extends Controller
{
    public function __construct(private AcGroupService $groups) {}

    public function index(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('viewAny', AcGroup::class);

        $search = trim((string) $request->query('q', ''));

        $groups = AcGroup::query()
            ->where('organization_id', $organization->id)
            ->withCount('members')
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('operations.groups.index', [
            'organization' => $organization,
            'groups' => $groups,
            'search' => $search,
            'acs' => $this->candidates($organization->id),
            'statusOptions' => [AcGroup::STATUS_ACTIVE => 'Active', AcGroup::STATUS_INACTIVE => 'Inactive'],
        ]);
    }

    public function store(Request $request)
    {
        $organization = $request->attributes->get('organization');
        $this->authorize('create', AcGroup::class);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'ac_unit_ids' => ['nullable', 'array'],
            'ac_unit_ids.*' => ['integer'],
        ]);

        $group = $this->groups->create($organization, $request->user(), $data);

        return redirect()
            ->route('operations.groups.show', $group)
            ->with('success', 'Group created.');
    }

    public function show(Request $request, AcGroup $group)
    {
        $this->authorize('view', $group);
        $organization = $request->attributes->get('organization');

        if ($group->organization_id !== $organization->id) {
            abort(404);
        }

        $group->load([
            'acUnits' => fn ($query) => $query->with(['space.floor.building.site', 'stateSnapshot', 'currentAssignment.device'])->orderBy('asset_code'),
            'events' => fn ($query) => $query->with('actor')->limit(30),
        ]);

        $memberIds = $group->acUnits->pluck('id')->all();

        return view('operations.groups.show', [
            'organization' => $organization,
            'group' => $group,
            'acs' => $this->candidates($organization->id, $memberIds),
            'memberIds' => $memberIds,
        ]);
    }

    public function update(Request $request, AcGroup $group)
    {
        $this->authorize('update', $group);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $this->groups->update($group, $request->user(), $data);

        return back()->with('success', 'Group updated.');
    }

    public function destroy(Request $request, AcGroup $group)
    {
        $this->authorize('delete', $group);
        $this->groups->delete($group, $request->user());

        return redirect()->route('operations.groups.index')->with('success', 'Group deleted.');
    }

    public function updateStatus(Request $request, AcGroup $group)
    {
        $this->authorize('update', $group);

        $data = $request->validate([
            'status' => ['required', 'in:active,inactive,archived'],
        ]);

        $this->groups->setStatus($group, $data['status'], $request->user());

        return back()->with('success', 'Group status updated to '.$group->fresh()->statusLabel().'.');
    }

    public function addMembers(Request $request, AcGroup $group)
    {
        $this->authorize('update', $group);

        $data = $request->validate([
            'ac_unit_ids' => ['required', 'array', 'min:1'],
            'ac_unit_ids.*' => ['integer'],
        ]);

        $result = $this->groups->addMembers($group, $data['ac_unit_ids'], $request->user());

        $message = "{$result['added']} air conditioner(s) added to the group.";
        if ($result['ignored'] > 0) {
            $message .= " {$result['ignored']} selection(s) were ignored because they do not belong to this organization.";
        }

        return back()->with('success', $message);
    }

    public function removeMember(Request $request, AcGroup $group, AcUnit $ac)
    {
        $this->authorize('update', $group);

        if ($ac->organization_id !== $group->organization_id) {
            abort(404);
        }

        $removed = $this->groups->removeMember($group, $ac->id, $request->user());

        return back()->with('success', $removed ? 'Air conditioner removed from the group.' : 'That AC was not a member of this group.');
    }

    public function removeMembers(Request $request, AcGroup $group)
    {
        $this->authorize('update', $group);

        $data = $request->validate([
            'ac_unit_ids' => ['required', 'array', 'min:1'],
            'ac_unit_ids.*' => ['integer'],
        ]);

        $removed = $this->groups->removeMembers($group, $data['ac_unit_ids'], $request->user());

        return back()->with('success', "{$removed} air conditioner(s) removed from the group.");
    }

    /**
     * @return \Illuminate\Support\Collection<int, AcUnit>
     */
    private function candidates(int $organizationId, array $excludeIds = [])
    {
        return AcUnit::query()
            ->where('organization_id', $organizationId)
            ->whereNotIn('id', $excludeIds)
            ->with(['space.floor.building.site', 'stateSnapshot'])
            ->orderBy('asset_code')
            ->get();
    }
}
