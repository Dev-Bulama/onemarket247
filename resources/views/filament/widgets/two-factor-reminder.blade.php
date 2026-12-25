<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex items-center justify-between gap-4">
            <div>
                <p class="font-medium text-gray-950 dark:text-white">Two-factor authentication is not set up</p>
                <p class="text-sm text-gray-500 dark:text-gray-400">Add an extra layer of protection to your admin account. This is optional, but recommended.</p>
            </div>
            <x-filament::button :href="$this->getTwoFactorUrl()" tag="a">
                Set up now
            </x-filament::button>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
