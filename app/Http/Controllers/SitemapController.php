<?php

namespace App\Http\Controllers;

use App\Services\WebsiteSitemap;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(WebsiteSitemap $sitemap): Response
    {
        return response($sitemap->render(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
