<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

class ReleaseNotesController extends Controller
{
    public function __invoke(): View
    {
        return view('release-notes', ['releases' => config('strediskova.release_notes')]);
    }
}
