<?php

// SPDX-License-Identifier: AGPL-3.0-only

namespace App\Http\Controllers\Panel;

use App\Enums\HandoffStatus;
use App\Http\Controllers\Controller;
use App\Models\Handoff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final class HandoffController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', Handoff::class);

        return view('panel.handoffs.index', ['handoffs' => Handoff::with('contact')->orderBy('status')->orderByDesc('created_at')->paginate(20)]);
    }

    public function resolve(Handoff $handoff): RedirectResponse
    {
        Gate::authorize('update', $handoff);
        $handoff->update(['status' => HandoffStatus::Resolved]);

        return back()->with('success', 'Caso resuelto.');
    }
}
