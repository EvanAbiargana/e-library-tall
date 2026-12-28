<?php

namespace App\Http\Controllers\Admin;

use App\DataTables\UsersDataTable;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Throwable;

class UserController extends Controller
{
    public function index(UsersDataTable $dataTable)
    {
        return $dataTable->render('admin.users.index');
    }

    public function create()
    {
        return view('admin.users.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'member_no' => ['nullable', 'string', 'max:30', 'unique:users,member_no'],
            'class_name' => ['nullable', 'string', 'max:30'],
            'member_type' => ['sometimes', 'required', 'in:siswa,guru'],
            'role' => ['required', Rule::in(['admin', 'petugas', 'user'])],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:500'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $data['is_active'] = $request->boolean('is_active');

        try {
            DB::transaction(function () use ($data) {
                $user = User::create($data);
                ActivityLog::record('create_user', "Menambahkan user {$user->name} ({$user->role})");
            });
        } catch (Throwable $e) {
            Log::error('user.store_failed', ['email' => $data['email'], 'by' => auth()->id(), 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', __('Gagal menambahkan user. Silakan coba lagi.'));
        }

        Log::info('user.created', ['email' => $data['email'], 'role' => $data['role'], 'by' => auth()->id()]);

        return redirect()->route('admin.users.index')->with('success', __('User ditambahkan.'));
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'member_no' => ['nullable', 'string', 'max:30', Rule::unique('users', 'member_no')->ignore($user)],
            'class_name' => ['nullable', 'string', 'max:30'],
            'member_type' => ['sometimes', 'required', 'in:siswa,guru'],
            'role' => ['required', Rule::in(['admin', 'petugas', 'user'])],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:500'],
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ]);
        $data['is_active'] = $request->boolean('is_active');

        if (empty($data['password'])) {
            unset($data['password']);
        }

        // Admin tidak boleh menurunkan role atau menonaktifkan akunnya sendiri
        if ($user->is(auth()->user())) {
            $data['role'] = $user->role;
            $data['is_active'] = true;
        }

        try {
            DB::transaction(function () use ($user, $data) {
                $user->update($data);
                ActivityLog::record('update_user', "Mengubah akun: {$user->name} ({$user->role})");
            });
        } catch (Throwable $e) {
            Log::error('user.update_failed', ['user_id' => $user->id, 'by' => auth()->id(), 'error' => $e->getMessage()]);

            return back()->withInput()->with('error', __('Gagal mengubah user. Silakan coba lagi.'));
        }

        Log::info('user.updated', ['user_id' => $user->id, 'by' => auth()->id()]);

        return redirect()->route('admin.users.index')->with('success', __('User diperbarui.'));
    }

    public function destroy(User $user)
    {
        if ($user->is(auth()->user())) {
            return back()->with('error', __('Anda tidak bisa menghapus akun sendiri.'));
        }

        if ($user->loans()->whereIn('status', ['pending', 'aktif'])->exists()) {
            return back()->with('error', __('User ini masih memiliki peminjaman pending/aktif.'));
        }

        try {
            DB::transaction(function () use ($user) {
                ActivityLog::record('delete_user', "Menghapus user {$user->name} ({$user->role})");
                $user->delete();
            });
        } catch (Throwable $e) {
            Log::error('user.delete_failed', ['user_id' => $user->id, 'by' => auth()->id(), 'error' => $e->getMessage()]);

            return back()->with('error', __('Gagal menghapus user. Silakan coba lagi.'));
        }

        Log::info('user.deleted', ['user_id' => $user->id, 'by' => auth()->id()]);

        return back()->with('success', __('User dihapus.'));
    }

    public function restore(User $user): RedirectResponse
    {
        DB::transaction(function () use ($user) {
            $user->restore();
            ActivityLog::record('restore_user', "Memulihkan user {$user->name} ({$user->role})");
        });

        return back()->with('success', __('User dipulihkan.'));
    }

    public function toggle(User $user)
    {
        if ($user->is(auth()->user())) {
            return back()->with('error', __('Anda tidak bisa menonaktifkan akun sendiri.'));
        }

        try {
            DB::transaction(function () use ($user) {
                $user->update(['is_active' => ! $user->is_active]);
                ActivityLog::record(
                    $user->is_active ? 'activate_user' : 'deactivate_user',
                    ($user->is_active ? 'Mengaktifkan' : 'Menonaktifkan')." akun {$user->name}"
                );
            });
        } catch (Throwable $e) {
            Log::error('user.toggle_failed', ['user_id' => $user->id, 'by' => auth()->id(), 'error' => $e->getMessage()]);

            return back()->with('error', __('Gagal mengubah status user. Silakan coba lagi.'));
        }

        Log::info('user.toggled', ['user_id' => $user->id, 'is_active' => $user->is_active, 'by' => auth()->id()]);

        return back()->with('success', $user->is_active ? __('Akun diaktifkan.') : __('Akun dinonaktifkan.'));
    }
}
