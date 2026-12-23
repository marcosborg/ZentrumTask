<x-filament-panels::page>
    <div class="space-y-6">
        <div class="rounded-xl border border-gray-200/60 dark:border-gray-700/60 bg-white/70 dark:bg-white/5 p-6 shadow-sm space-y-6">
            <div class="space-y-1">
                <h2 class="text-lg font-semibold leading-6 text-gray-900 dark:text-gray-100">Sitemap</h2>
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    O sitemap é atualizado automaticamente a cada consulta. Inclui as páginas ativas,
                    os artigos publicados e as viaturas disponíveis no catálogo público.
                </p>
            </div>

            <div class="grid gap-4">
                <div class="space-y-2">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Endereço para o Google Search Console</p>
                    <a
                        href="{{ $this->sitemapUrl }}"
                        class="inline-flex items-center gap-2 text-sm font-semibold text-primary-600 dark:text-primary-400 break-all"
                        target="_blank"
                        rel="noreferrer"
                    >
                        <x-filament::icon icon="heroicon-o-link" class="w-4 h-4" />
                        <span>{{ $this->sitemapUrl }}</span>
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>
