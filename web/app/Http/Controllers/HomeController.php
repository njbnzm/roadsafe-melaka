<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    public const DISTRICTS = ['Melaka Tengah', 'Alor Gajah', 'Jasin'];

    /** The landing page has one job: get a person to report an accident or sign in. */
    public function __invoke(Request $request): View|RedirectResponse
    {
        // Signed in already: go straight to the portal dashboard.
        if ($request->user()) {
            return redirect()->route($request->user()->homeRoute());
        }

        return view('home');
    }
}
