<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class KnowledgeDocumentController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', KnowledgeDocument::class);

        return view('panel.knowledge.index', ['documents' => KnowledgeDocument::orderBy('title')->get()]);
    }

    public function create(): View
    {
        Gate::authorize('create', KnowledgeDocument::class);

        return view('panel.knowledge.form', ['document' => new KnowledgeDocument]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', KnowledgeDocument::class);
        KnowledgeDocument::create($this->validated($request));

        return redirect()->route('panel.knowledge.index')->with('success', 'Documento creado.');
    }

    public function edit(KnowledgeDocument $knowledge): View
    {
        Gate::authorize('update', $knowledge);

        return view('panel.knowledge.form', ['document' => $knowledge]);
    }

    public function update(Request $request, KnowledgeDocument $knowledge): RedirectResponse
    {
        Gate::authorize('update', $knowledge);
        $knowledge->update($this->validated($request));

        return redirect()->route('panel.knowledge.index')->with('success', 'Cambios guardados.');
    }

    public function destroy(KnowledgeDocument $knowledge): RedirectResponse
    {
        Gate::authorize('delete', $knowledge);
        $knowledge->delete();

        return redirect()->route('panel.knowledge.index')->with('success', 'Documento eliminado.');
    }

    /** @return array<string, string> */
    private function validated(Request $request): array
    {
        return $request->validate(['title' => ['required', 'string', 'max:160'], 'content' => ['required', 'string', 'max:20000']]);
    }
}
