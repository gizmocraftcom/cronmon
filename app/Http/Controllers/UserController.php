<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function index()
    {
        $users = User::orderBy('username')->get();

        return view('user.index', compact('users'));
    }

    public function show($id)
    {
        $user = User::findOrFail($id);

        return view('user.show', compact('user'));
    }

    public function create()
    {
        $user = new User;

        return view('user.create', compact('user'));
    }

    public function store(Request $request)
    {
        $data = $this->validate($request, [
            'username' => 'required|max:255|unique:users',
            'email' => 'required|email|max:255|unique:users',
            'is_admin' => 'sometimes|boolean',
            'is_silenced' => 'sometimes|boolean',
            'new_api_key' => 'sometimes|boolean',
        ]);
        $user = User::register([
            'username' => $data['username'],
            'email' => $data['email'],
            'is_admin' => $request->boolean('is_admin'),
            'is_silenced' => $request->boolean('is_silenced'),
        ]);
        if ($request->boolean('new_api_key')) {
            $user->generateNewApiKey();
            $user->save();
        }

        return redirect()->route('user.index');
    }

    public function edit($id)
    {
        $user = User::findOrFail($id);

        return view('user.edit', compact('user'));
    }

    public function update($id, Request $request)
    {
        $user = User::findOrFail($id);
        $data = $this->validate($request, [
            'username' => ['required', 'max:255', Rule::unique('users')->ignore($id)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($id)],
            'is_admin' => 'sometimes|boolean',
            'is_silenced' => 'sometimes|boolean',
            'new_api_key' => 'sometimes|boolean',
            'reset_password' => 'sometimes|boolean',
        ]);
        if ($user->is($request->user()) && $request->has('is_admin') && ! $request->boolean('is_admin')) {
            throw ValidationException::withMessages(['is_admin' => 'You cannot remove your own admin rights.']);
        }

        // Only the fields on the form; never mass-assign the raw request.
        $user->username = $data['username'];
        $user->email = $data['email'];
        if ($request->has('is_admin')) {
            $user->is_admin = $request->boolean('is_admin');
        }
        if ($request->has('is_silenced')) {
            $user->is_silenced = $request->boolean('is_silenced');
        }
        if ($request->boolean('new_api_key')) {
            // Revokes the old key; the user sees the new one on their own profile.
            $user->generateNewApiKey();
        }
        $user->save();
        if ($request->boolean('reset_password')) {
            $user->sendResetLink();
        }

        return redirect()->route('user.index');
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);
        $user->removeFromSystem();

        return redirect()->route('user.index');
    }
}
