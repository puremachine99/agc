<?php

namespace App\Http\Controllers;

use App\Models\Package;
use App\Services\WebsiteContent;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('landing/Home', [
            'site' => WebsiteContent::forDisplay(),
            // Free (Rp 0) packages are internal, e.g. for staff; not for sale.
            'packages' => Package::query()
                ->where('is_active', true)
                ->where('price', '>', 0)
                ->whereNotIn('id', WebsiteContent::hiddenPackageIds())
                ->orderBy('price')
                ->get(['id', 'name', 'speed_mbps', 'description', 'price']),
        ]);
    }
}
