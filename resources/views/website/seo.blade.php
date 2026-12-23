@php
    $canonical = \App\Support\WebsiteUrl::forPage(request());
    $home = \App\Support\WebsiteUrl::canonical('/');
    $pageName = trim(html_entity_decode($__env->yieldContent('title', 'Zentrum TVDE'), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    $page = [
        '@type' => 'WebPage',
        '@id' => $canonical.'#webpage',
        'url' => $canonical,
        'name' => $pageName,
        'inLanguage' => 'pt-PT',
        'isPartOf' => ['@id' => $home.'#website'],
    ];
    $graph = [
        ['@type' => 'Organization', '@id' => $home.'#organization', 'name' => 'Zentrum TVDE', 'url' => $home],
        [
            '@type' => 'WebSite', '@id' => $home.'#website', 'name' => 'Zentrum TVDE', 'url' => $home,
            'publisher' => ['@id' => $home.'#organization'], 'inLanguage' => 'pt-PT',
        ],
    ];
    if ($canonical !== $home) {
        $trail = [$home => 'Início'];
        if (request()->routeIs('vehicle.show')) {
            $trail[$home.'frota'] = 'Frota';
        } elseif (request()->routeIs('blog.show')) {
            $trail[$home.'blog'] = 'Blog';
        } elseif (request()->routeIs('van-rentals.show')) {
            $trail[$home.'aluguer-carrinhas'] = 'Aluguer de carrinhas';
        }
        $trail[$canonical] = $pageName;
        $items = [];
        foreach ($trail as $url => $label) {
            $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'name' => $label, 'item' => $url];
        }
        $page['breadcrumb'] = ['@id' => $canonical.'#breadcrumb'];
        $graph[] = ['@type' => 'BreadcrumbList', '@id' => $canonical.'#breadcrumb', 'itemListElement' => $items];
    }
    $graph[] = $page;
    $schema = ['@context' => 'https://schema.org', '@graph' => $graph];
@endphp
<link rel="canonical" href="{{ $canonical }}">
<meta property="og:url" content="{{ $canonical }}" />
<script type="application/ld+json">{!! \Illuminate\Support\Js::encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
