<?php

use App\Models\CmsPage;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
});

it('preserves SEO on each main public landing page', function (string $path, string $title): void {
    $canonical = 'https://zentrum-tvde.com'.$path;
    $response = $this->get($path.'?utm_source=campaign&gclid=example')->assertOk();
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
    $xpath = new DOMXPath($document);

    expect($xpath->query('//head/link[@rel="canonical"]'))->toHaveLength(1)
        ->and($xpath->evaluate('string(//head/link[@rel="canonical"]/@href)'))->toBe($canonical)
        ->and($xpath->evaluate('string(//head/meta[@property="og:url"]/@content)'))->toBe($canonical)
        ->and($xpath->evaluate('string(//head/title)'))->toBe($title)
        ->and(trim($xpath->evaluate('string(//head/meta[@name="description"]/@content)')))->not->toBeEmpty()
        ->and($xpath->query('//h1'))->toHaveLength(1)
        ->and(trim($xpath->evaluate('string(//h1)')))->not->toBeEmpty()
        ->and($xpath->query('//meta[@name="robots" and contains(@content, "noindex")]'))->toHaveLength(0);

    $nodes = [];
    foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
        $schema = json_decode($script->textContent, true, flags: JSON_THROW_ON_ERROR);
        foreach ($schema['@graph'] ?? [] as $node) {
            $nodes[$node['@type']] = $node;
        }
    }

    expect($nodes['WebPage']['url'])->toBe($canonical)
        ->and($nodes['WebPage']['name'])->toBe($title)
        ->and($nodes['WebSite']['url'])->toBe('https://zentrum-tvde.com/')
        ->and($nodes['Organization']['name'])->toBe('Zentrum TVDE');

    if ($path === '/') {
        foreach (['vehicle.index', 'slot.show', 'ads.index', 'van-rentals.index'] as $name) {
            $response->assertSee('href="'.route($name).'"', false);
        }
    } else {
        $items = $nodes['BreadcrumbList']['itemListElement'];
        expect(end($items)['item'])->toBe($canonical);
    }
})->with([
    ['/', 'Aluguer de carros TVDE e SLOT | Zentrum TVDE'],
    ['/frota', 'Aluguer de carros para TVDE | Zentrum TVDE'],
    ['/slot', 'SLOT TVDE com viatura própria | Zentrum TVDE'],
    ['/publicidade', 'Publicidade em carros TVDE | Zentrum Ads'],
    ['/aluguer-carrinhas', 'Aluguer de carrinhas para mudanças | Zentrum TVDE'],
    ['/blog', 'Notícias e dicas para motoristas TVDE | Zentrum TVDE'],
]);

it('keeps the CMS banner as the only H1 without changing stored content', function (): void {
    $body = '<h1 class="intro"><strong>Contactos</strong></h1><p>Texto</p>';
    $page = CmsPage::factory()->create([
        'title' => 'Contactos', 'meta_title' => 'Contactos | Zentrum TVDE', 'body' => $body, 'is_active' => true,
    ]);

    $response = $this->get('/cms/'.$page->id.'/contactos')->assertOk()
        ->assertSee('<title>Contactos | Zentrum TVDE</title>', false)
        ->assertSee('<h2 class="intro"><strong>Contactos</strong></h2>', false);

    expect(substr_count($response->getContent(), '<h1'))->toBe(1)
        ->and($page->fresh()->body)->toBe($body);
});

it('consolidates the media kit but retains blog pagination', function (): void {
    $this->get('/publicidade/media-kit')->assertOk()
        ->assertSee('<link rel="canonical" href="https://zentrum-tvde.com/publicidade">', false);
    $this->get('/blog?utm_source=example&page=2')->assertOk()
        ->assertSee('<link rel="canonical" href="https://zentrum-tvde.com/blog?page=2">', false);
});
