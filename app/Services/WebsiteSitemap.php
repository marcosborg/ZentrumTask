<?php

namespace App\Services;

use App\Models\BlogPost;
use App\Models\CmsPage;
use App\Models\RentalVan;
use App\Models\Vehicle;
use App\Support\WebsiteUrl;
use DateTimeInterface;
use XMLWriter;

class WebsiteSitemap
{
    public function render(): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElement('urlset');
        $xml->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xml->writeAttribute('xmlns:image', 'http://www.google.com/schemas/sitemap-image/1.1');

        $this->entry($xml, '/');
        foreach (['vehicle.index', 'ads.index', 'slot.show', 'blog.index', 'van-rentals.index'] as $name) {
            $this->entry($xml, route($name));
        }

        foreach (CmsPage::query()->where('is_active', true)->get(['id', 'title', 'updated_at']) as $page) {
            $this->entry($xml, $page->publicUrl(), $page->updated_at);
        }

        foreach (BlogPost::query()->published()->get(['id', 'slug', 'updated_at']) as $post) {
            $this->entry($xml, route('blog.show', [$post, $post->slug]), $post->updated_at);
        }

        foreach (Vehicle::query()->websiteCatalog()->with('websitePhotos')->get() as $vehicle) {
            $modified = $vehicle->websitePhotos->pluck('updated_at')->push($vehicle->updated_at)->max();
            $this->entry($xml, $vehicle->publicUrl(), $modified, $vehicle->galleryImageUrls());
        }

        foreach (RentalVan::query()->where('status', 'published')->get() as $van) {
            $this->entry($xml, $van->publicUrl(), $van->updated_at, array_filter([$van->imageUrl()]));
        }

        $xml->endElement();
        $xml->endDocument();

        return $xml->outputMemory();
    }

    /** @param  list<string>  $images */
    private function entry(XMLWriter $xml, string $url, ?DateTimeInterface $modified = null, array $images = []): void
    {
        $xml->startElement('url');
        $xml->writeElement('loc', WebsiteUrl::canonical($url));

        if ($modified !== null) {
            $xml->writeElement('lastmod', $modified->format(DateTimeInterface::ATOM));
        }

        foreach (array_unique($images) as $image) {
            if (! str_starts_with($image, 'https://') || str_starts_with($image, 'https://zentrum-tvde.com/storage/')) {
                continue;
            }

            $xml->startElement('image:image');
            $xml->writeElement('image:loc', $image);
            $xml->endElement();
        }

        $xml->endElement();
    }
}
