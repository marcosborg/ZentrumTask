<?php

use App\Models\BlogPost;
use App\Models\CmsPage;
use App\Models\RentalVan;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('serves a live XML sitemap with unique canonical public URLs', function () {
    expect(is_file(public_path('sitemap.xml')))->toBeFalse();
    expect(file_get_contents(public_path('robots.txt')))->toContain('Sitemap: https://zentrum-tvde.com/sitemap.xml');

    $page = CmsPage::factory()->create(['title' => 'Sobre a Zentrum TVDE', 'is_active' => true]);
    $inactive = CmsPage::factory()->create(['is_active' => false]);
    $post = BlogPost::factory()->create(['slug' => 'um-artigo']);
    $draft = BlogPost::factory()->create(['is_published' => false]);
    $future = BlogPost::factory()->create(['published_at' => now()->addDay()]);
    $van = RentalVan::factory()->published()->create(['name' => 'Ford Transit']);
    $unpublished = RentalVan::factory()->create();

    $response = $this->get('/sitemap.xml')->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertDontSee('/admin', false)
        ->assertDontSee('/publicidade/media-kit', false)
        ->assertDontSee('/publicidade/obrigado', false)
        ->assertDontSee('/cms/'.$inactive->id.'/', false)
        ->assertDontSee('/blog/'.$draft->id.'/', false)
        ->assertDontSee('/blog/'.$future->id.'/', false)
        ->assertDontSee('/aluguer-carrinhas/'.$unpublished->id.'/', false);

    $xml = simplexml_load_string($response->getContent());
    $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $urls = array_map('strval', $xml->xpath('/s:urlset/s:url/s:loc'));
    expect($urls)->toBe(array_values(array_unique($urls)))
        ->toContain(
            'https://zentrum-tvde.com/',
            'https://zentrum-tvde.com/frota',
            'https://zentrum-tvde.com/slot',
            'https://zentrum-tvde.com/blog',
            'https://zentrum-tvde.com/publicidade',
            'https://zentrum-tvde.com/aluguer-carrinhas',
            'https://zentrum-tvde.com/cms/'.$page->id.'/sobre-a-zentrum-tvde',
            'https://zentrum-tvde.com/blog/'.$post->id.'/um-artigo',
            'https://zentrum-tvde.com/aluguer-carrinhas/'.$van->id.'/ford-transit',
        );
    expect($urls)->each->toStartWith('https://zentrum-tvde.com/');

    $page->update(['is_active' => false]);
    $van->update(['status' => 'draft']);
    $this->get('/sitemap.xml')->assertOk()
        ->assertDontSee('/cms/'.$page->id.'/', false)
        ->assertDontSee('/aluguer-carrinhas/'.$van->id.'/', false);
});

it('uses public fleet photos and their modification dates without listing private vehicles', function () {
    config(['filesystems.disks.public.url' => 'https://cdn.example.com']);
    $vehicle = Vehicle::factory()->create([
        'source' => 'tvde', 'operation' => 'rental', 'make' => 'Polestar', 'model' => '2', 'trim' => null,
    ]);
    $private = Vehicle::factory()->create(['source' => 'private']);
    $this->travel(1)->day();
    $photo = $vehicle->websitePhotos()->create(['photo_path' => 'fleet/car.png', 'sort_order' => 0]);

    $response = $this->get('/sitemap.xml')->assertOk()
        ->assertDontSee('/frota/'.$private->id.'/', false);

    $xml = simplexml_load_string($response->getContent());
    $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $entry = $xml->xpath('//s:url[s:loc="https://zentrum-tvde.com/frota/'.$vehicle->id.'/polestar-2"]')[0];
    expect((string) $entry->lastmod)->toBe($photo->updated_at->toAtomString());
    expect((string) $entry->children('image', true)->image->loc)->toBe('https://cdn.example.com/fleet/car.png');
});
