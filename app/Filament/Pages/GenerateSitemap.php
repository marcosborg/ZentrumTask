<?php

namespace App\Filament\Pages;

use App\Support\WebsiteUrl;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class GenerateSitemap extends Page
{
    protected static ?string $navigationLabel = 'Sitemap';

    protected static ?string $title = 'Sitemap';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static UnitEnum|string|null $navigationGroup = 'Website';

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'website/sitemap';

    protected string $view = 'filament.pages.generate-sitemap';

    public string $sitemapUrl;

    public function mount(): void
    {
        $this->sitemapUrl = WebsiteUrl::canonical(route('sitemap'));
    }
}
