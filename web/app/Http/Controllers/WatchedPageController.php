<?php

namespace App\Http\Controllers;

use App\Http\Requests\WatchedPageRequest;
use App\Models\WatchedPage;
use Illuminate\Http\RedirectResponse;

class WatchedPageController extends Controller
{
    public function store(WatchedPageRequest $request): RedirectResponse
    {
        WatchedPage::create([
            'url' => $request->normalizedUrl(),
            'company' => $request->validated('company'),
            'active' => $request->boolean('active', true),
        ]);

        return redirect('/pengaturan')->with('flash.success', 'Perusahaan pantauan ditambahkan.');
    }

    public function update(WatchedPageRequest $request, WatchedPage $page): RedirectResponse
    {
        $page->update([
            'url' => $request->normalizedUrl(),
            'company' => $request->validated('company'),
            'active' => $request->has('active') ? $request->boolean('active') : $page->active,
        ]);

        return back()->with('flash.success', 'Perusahaan pantauan disimpan.');
    }

    /** Lowongan dari halaman ini tetap ada; tautannya menjadi kosong (nullOnDelete). */
    public function destroy(WatchedPage $page): RedirectResponse
    {
        $page->delete();

        return back()->with('flash.success', 'Perusahaan pantauan dihapus.');
    }
}
