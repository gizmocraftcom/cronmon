<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTemplate;
use App\Http\Requests\UpdateTemplate;
use App\Models\Template;
use App\Models\User;
use Illuminate\Http\Request;

class TemplateController extends Controller
{
    public function index()
    {
        return view('template.index');
    }

    public function show(Template $template)
    {
        return view('template.show', [
            'template' => $template,
        ]);
    }

    public function create()
    {
        return view('template.create', [
            'template' => new Template,
            'users' => User::orderBy('username')->get(),
        ]);
    }

    public function store(StoreTemplate $request)
    {
        $request->user()->addNewTemplate($request->validated());

        return redirect(route('template.index'));
    }

    public function edit(Template $template)
    {
        $this->authorize('view', $template);

        return view('template.edit', [
            'template' => $template,
            'users' => User::orderBy('username')->get(),
        ]);
    }

    public function update(Template $template, UpdateTemplate $request)
    {
        $this->authorize('update', $template);

        $data = $request->validated();
        // The form's "None" option posts -1.
        if (array_key_exists('team_id', $data) && (int) $data['team_id'] === -1) {
            $data['team_id'] = null;
        }
        $template->update($data);
        $template->updateSlug();

        return redirect(route('template.index'));
    }
}
