<?php

namespace App\Support;

use Illuminate\Http\Request;

final class WebsiteUrl
{
    public static function canonical(string $url): string
    {
        $path = trim((string) parse_url($url, PHP_URL_PATH), '/');

        return 'https://zentrum-tvde.com/'.$path;
    }

    public static function forPage(Request $request): string
    {
        if ($request->routeIs('ads.kit')) {
            return self::canonical(route('ads.index'));
        }

        $url = self::canonical($request->url());
        if ($request->routeIs('blog.index') && $request->integer('page') > 1) {
            return $url.'?page='.$request->integer('page');
        }

        return $url;
    }
}
