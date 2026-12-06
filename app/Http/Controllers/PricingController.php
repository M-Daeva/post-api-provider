<?php

namespace App\Http\Controllers;

use App\Enums\Plan;
use Illuminate\View\View;

class PricingController extends Controller
{
    /**
     * Show the pricing page.
     */
    public function index(): View
    {
        return view('pricing', [
            'plans' => Plan::cases(),
        ]);
    }
}
