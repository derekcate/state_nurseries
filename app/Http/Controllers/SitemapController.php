<?php

namespace App\Http\Controllers;

use App\Models\Nursery;
use App\Models\Species;
use App\Models\State;
use Illuminate\Http\Response;

/** /sitemap.xml: every public page, so search engines find the plant pages. */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $urls = collect([route('home'), route('plants.index'), route('privacy')])
            ->merge(State::orderBy('name')->get()->map(fn ($s) => route('states.show', $s)))
            ->merge(Nursery::orderBy('slug')->get()->map(fn ($n) => route('nurseries.show', $n)))
            ->merge(Species::whereHas('offerings')->orderBy('slug')->get()->map(fn ($s) => route('plants.show', $s)));

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
            .$urls->map(fn ($u) => '  <url><loc>'.e($u).'</loc></url>')->implode("\n")."\n"
            .'</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
