<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\DemoDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TestDataController extends Controller
{
    public function install(Request $request, DemoDataService $demoData): RedirectResponse
    {
        /** @var Tenant $tenant */
        $tenant = $request->attributes->get('tenant');

        $demoData->install($tenant);

        return back()->with('success', 'Demo company data, contact, inbox thread, template, and flow are ready.');
    }
}
