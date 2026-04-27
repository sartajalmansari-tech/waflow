<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TeamController extends Controller
{
    private const ROLES = ['owner', 'admin', 'agent', 'billing', 'viewer'];

    public function index(Request $request): Response
    {
        $tenant = $this->tenant($request);

        $members = User::where('tenant_id', $tenant->id)
            ->orderByRaw("case role when 'owner' then 1 when 'admin' then 2 when 'agent' then 3 when 'billing' then 4 else 5 end")
            ->orderBy('name')
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'created_at' => optional($user->created_at)->toDateTimeString(),
                'updated_at' => optional($user->updated_at)->toDateTimeString(),
            ]);

        return Inertia::render('Team/Index', [
            'members' => $members,
            'roleCounts' => $members->countBy('role'),
            'roles' => self::ROLES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'role' => ['required', Rule::in(self::ROLES)],
            'password' => 'required|string|min:8|max:255',
        ]);

        User::create([
            'tenant_id' => $tenant->id,
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'password' => $data['password'],
        ]);

        return back()->with('success', 'Team member created.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($user->tenant_id !== $tenant->id, 404);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'role' => ['required', Rule::in(self::ROLES)],
            'password' => 'nullable|string|min:8|max:255',
        ]);

        $updates = [
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
        ];

        if (filled($data['password'] ?? null)) {
            $updates['password'] = $data['password'];
        }

        $user->update($updates);

        return back()->with('success', 'Team member updated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $tenant = $this->tenant($request);
        abort_if($user->tenant_id !== $tenant->id, 404);

        $ownerCount = User::where('tenant_id', $tenant->id)
            ->where('role', 'owner')
            ->count();

        if ($user->role === 'owner' && $ownerCount <= 1) {
            return back()->withErrors(['team' => 'At least one owner is required.']);
        }

        if ($request->user()?->id === $user->id) {
            return back()->withErrors(['team' => 'You cannot remove your own account.']);
        }

        $user->delete();

        return back()->with('success', 'Team member removed.');
    }

    private function tenant(Request $request): Tenant
    {
        return $request->attributes->get('tenant');
    }
}
