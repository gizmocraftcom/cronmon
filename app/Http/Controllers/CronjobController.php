<?php

namespace App\Http\Controllers;

use App\Models\Cronjob;
use App\Http\Requests\StoreCronjob;
use App\Http\Requests\UpdateCronjob;
use App\Models\User;
use Illuminate\Http\Request;

class CronjobController extends Controller
{
    public function show($id)
    {
        $job = Cronjob::findOrFail($id);
        $this->authorize('edit-job', $job);

        return view('job.show', compact('job'));
    }

    public function index()
    {
        return view('job.admin.index');
    }

    public function create()
    {
        $job = Cronjob::newDefault();

        return view('job.create', compact('job'));
    }

    public function store(StoreCronjob $request)
    {
        // Only validated form fields; the owner is always the current user.
        $request->user()->addNewJob($request->safe()->except(['user_id']));

        return redirect()->route('home');
    }

    public function edit($id)
    {
        $job = Cronjob::findOrFail($id);
        $this->authorize('edit-job', $job);
        $users = User::orderBy('username')->get();

        return view('job.edit', compact('job', 'users'));
    }

    public function update(UpdateCronjob $request, $id)
    {
        $job = Cronjob::findOrFail($id);
        $this->authorize('edit-job', $job);
        $data = $request->safe()->except(['user_id', 'regenerate_uuid']);
        // Only admins can hand a job to another user (the owner select is admin-only).
        if ($request->user()->is_admin && $request->has('user_id')) {
            $data['user_id'] = (int) $request->validated('user_id');
        }
        if ($request->boolean('regenerate_uuid')) {
            $data['regenerate_uuid'] = true;
        }
        $job->updateFromForm($data);

        return redirect()->route('home');
    }

    public function destroy($id)
    {
        $job = Cronjob::findOrFail($id);
        $this->authorize('edit-job', $job);
        $job->pings()->delete();
        $job->delete();

        return redirect()->route('home');
    }
}
