<x-filament-widgets::widget>
    @php
        $unreadCount = $this->getUnreadCount();
    @endphp

    <a
        href="{{ $this->getConversationsUrl() }}"
        wire:navigate
        class="flex items-center justify-between gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm transition hover:border-primary-300 dark:border-gray-700 dark:bg-gray-900"
    >
        <div class="flex items-center gap-4">
            <div class="flex h-11 w-11 items-center justify-center rounded-lg {{ $unreadCount > 0 ? 'bg-danger-50 dark:bg-danger-500/10' : 'bg-gray-100 dark:bg-gray-800' }}">
                <x-filament::icon
                    icon="heroicon-o-chat-bubble-left-right"
                    class="h-6 w-6 {{ $unreadCount > 0 ? 'text-danger-600 dark:text-danger-400' : 'text-gray-500 dark:text-gray-400' }}"
                />
            </div>

            <div>
                <p class="text-sm font-medium text-gray-500 dark:text-gray-400">New Messages</p>
                <p class="text-2xl font-semibold tabular-nums text-gray-950 dark:text-white">
                    {{ $unreadCount }}
                </p>
            </div>
        </div>

        @if ($unreadCount > 0)
            <x-filament::badge color="danger" size="lg">
                {{ $unreadCount === 1 ? '1 unread' : "{$unreadCount} unread" }}
            </x-filament::badge>
        @else
            <span class="text-sm text-gray-400 dark:text-gray-500">All caught up</span>
        @endif
    </a>
</x-filament-widgets::widget>
