<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The staff phone scanner. Its lookup/stamp/redeem calls go to the same ScanController actions as
 * the API, but over the session (web guard + CSRF), so both return identical JSON and errors.
 */
class ScannerController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $business = $request->user()->business();

        return Inertia::render('Scanner/Index', [
            'business' => ['name' => $business?->name],
            'canSearchCustomers' => Gate::allows('manage-customers'),
            'customersUrl' => route('customers.index'),
        ]);
    }
}
