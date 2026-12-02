<?php

namespace App\Http\Controllers\Zonal;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::with('school');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhereHas('school', fn($sq) => $sq->where('name', 'like', "%{$search}%"));
            });
        }

        if ($role = $request->input('role')) {
            $query->where('role', $role);
        }

        $users = $query->orderBy('createdAt', 'desc')->paginate(20)->withQueryString();
        $schools = School::where('isActive', true)->orderBy('name')->get(['id', 'name']);

        return view('dashboard.zonal.users.index', compact('users', 'schools'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:191',
            'email' => 'required|email|max:191|unique:user,email',
            'password' => 'required|string|min:6',
            'role' => 'required|in:SUPER_ADMIN,ZONAL_ADMIN,SCHOOL_ADMIN,TEACHER',
            'schoolId' => 'nullable|string',
        ]);

        if ($validated['role'] === User::ROLE_SUPER_ADMIN && !auth()->user()->isSuperAdmin()) {
            return back()->withErrors(['error' => 'Only a Super Administrator can create Super Admin accounts.']);
        }

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'schoolId' => $validated['schoolId'] ?? null,
        ]);

        AuditLog::create([
            'userId' => auth()->id(),
            'userEmail' => auth()->user()->email,
            'action' => 'CREATE_USER',
            'resourceType' => 'user',
            'resourceId' => $user->id,
            'details' => ['email' => $user->email, 'role' => $user->role],
        ]);

        return back()
            ->with('success', 'User created successfully!')
            ->with('password_reset_result', [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role_label,
                'password' => $validated['password'],
                'action_label' => 'New Account Created',
            ]);
    }

    public function update(Request $request, string $id)
    {
        $user = User::findOrFail($id);

        if (!$user->canBeManagedBy(auth()->user())) {
            return back()->withErrors(['error' => 'Only a Super Administrator can modify Super Admin accounts.']);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:191',
            'email' => 'required|email|max:191|unique:user,email,' . $user->id,
            'password' => 'nullable|string|min:6',
            'role' => 'required|in:SUPER_ADMIN,ZONAL_ADMIN,SCHOOL_ADMIN,TEACHER',
            'schoolId' => 'nullable|string',
            'isActive' => 'boolean',
        ]);

        if ($validated['role'] === User::ROLE_SUPER_ADMIN && !auth()->user()->isSuperAdmin()) {
            return back()->withErrors(['error' => 'Only a Super Administrator can assign the Super Admin role.']);
        }

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'schoolId' => $validated['schoolId'] ?? null,
            'isActive' => $request->has('isActive') ? (bool) $validated['isActive'] : false,
        ];

        $passwordChanged = !empty($validated['password']);
        if ($passwordChanged) {
            $data['password'] = Hash::make($validated['password']);
        }

        $user->update($data);

        AuditLog::create([
            'userId' => auth()->id(),
            'userEmail' => auth()->user()->email,
            'action' => 'UPDATE_USER',
            'resourceType' => 'user',
            'resourceId' => $user->id,
            'details' => [
                'email' => $user->email,
                'role' => $user->role,
                'isActive' => $user->isActive,
                'passwordChanged' => $passwordChanged,
            ],
        ]);

        $redirect = back()->with('success', 'User updated successfully!');
        if ($passwordChanged) {
            $redirect->with('password_reset_result', [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role_label,
                'password' => $validated['password'],
                'action_label' => 'Password Updated',
            ]);
        }

        return $redirect;
    }

    public function resetPassword(Request $request, string $id)
    {
        $user = User::findOrFail($id);

        if (!$user->canBeManagedBy(auth()->user())) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Only a Super Administrator can reset Super Admin passwords.',
                ], 403);
            }
            return back()->withErrors(['error' => 'Only a Super Administrator can reset Super Admin passwords.']);
        }

        $validated = $request->validate([
            'mode' => 'nullable|in:manual,generate',
            'password' => 'required_if:mode,manual|nullable|string|min:6|max:128',
        ]);

        $mode = $validated['mode'] ?? (empty($validated['password']) ? 'generate' : 'manual');
        $plainPassword = ($mode === 'generate' || empty($validated['password']))
            ? User::generateSecurePassword(12)
            : $validated['password'];

        $user->update([
            'password' => Hash::make($plainPassword),
        ]);

        AuditLog::create([
            'userId' => auth()->id(),
            'userEmail' => auth()->user()->email,
            'action' => 'RESET_USER_PASSWORD',
            'resourceType' => 'user',
            'resourceId' => $user->id,
            'details' => [
                'email' => $user->email,
                'role' => $user->role,
                'mode' => $mode,
            ],
        ]);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Password reset for {$user->name}.",
                'password' => $plainPassword,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role_label,
                ],
            ]);
        }

        return back()
            ->with('success', "Password reset successfully for {$user->name} ({$user->email}).")
            ->with('password_reset_result', [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role_label,
                'password' => $plainPassword,
                'action_label' => $mode === 'generate' ? 'Generated Password' : 'Password Reset',
            ]);
    }

    public function destroy(string $id)
    {
        $user = User::findOrFail($id);

        if (!$user->canBeManagedBy(auth()->user())) {
            return back()->withErrors(['error' => 'Only a Super Administrator can delete Super Admin accounts.']);
        }

        if ($user->id === auth()->id()) {
            return back()->withErrors(['error' => 'Cannot delete your own account.']);
        }

        AuditLog::create([
            'userId' => auth()->id(),
            'userEmail' => auth()->user()->email,
            'action' => 'DELETE_USER',
            'resourceType' => 'user',
            'resourceId' => $user->id,
            'details' => ['email' => $user->email, 'role' => $user->role],
        ]);

        $user->delete();
        return back()->with('success', 'User deleted successfully.');
    }
}
