<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchKeywordRequest;
use App\Models\SearchKeyword;
use Illuminate\Http\RedirectResponse;

class SearchKeywordController extends Controller
{
    public function store(SearchKeywordRequest $request): RedirectResponse
    {
        SearchKeyword::create(['query' => $request->validated('query'), 'active' => $request->boolean('active', true)]);

        return back()->with('flash.success', 'Kata kunci ditambahkan.');
    }

    public function update(SearchKeywordRequest $request, SearchKeyword $keyword): RedirectResponse
    {
        $keyword->update([
            'query' => $request->validated('query'),
            'active' => $request->has('active') ? $request->boolean('active') : $keyword->active,
        ]);

        return back()->with('flash.success', 'Kata kunci disimpan.');
    }

    public function destroy(SearchKeyword $keyword): RedirectResponse
    {
        $keyword->delete();

        return back()->with('flash.success', 'Kata kunci dihapus.');
    }
}
