<?php

namespace App\Http\Controllers;

use App\AnswerBank\AnswerBankBuilder;
use App\Models\ProfileSnapshot;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

class AnswerBankController extends Controller
{
    public function index(AnswerBankBuilder $builder): Response
    {
        $profile = ProfileSnapshot::current();

        return Inertia::render('AnswerBank/Index', [
            'importedAt' => ProfileSnapshot::latestImportedAtLabel(),
            'categories' => $profile === null
                ? null
                : $builder->build($profile, CarbonImmutable::now(config('lamaran.timezone'))),
        ]);
    }
}
