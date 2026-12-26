<x-filament-panels::page>
    @if ($this->isEnabled())
        <div class="max-w-md space-y-6">
            <p class="text-sm text-gray-600 dark:text-gray-400">Your account is protected with an authenticator app.</p>

            @if ($recoveryCodes)
                <div class="rounded-md bg-amber-50 border border-amber-200 px-4 py-3 dark:bg-amber-500/10 dark:border-amber-500/30">
                    <p class="text-sm font-medium text-amber-800 dark:text-amber-400 mb-2">
                        Save these recovery codes somewhere safe. Each can be used once if you lose
                        access to your authenticator app. They won't be shown again.
                    </p>
                    <ul class="grid grid-cols-2 gap-1 font-mono text-sm text-amber-900 dark:text-amber-300">
                        @foreach ($recoveryCodes as $recoveryCode)
                            <li>{{ $recoveryCode }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form wire:submit="disable" class="space-y-4">
                <div>
                    <label for="password" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Confirm your password to disable</label>
                    <input wire:model="password" id="password" type="password" required
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:bg-gray-900 dark:border-gray-700">
                    @error('password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <x-filament::button type="submit" color="danger">
                    Disable two-factor authentication
                </x-filament::button>
            </form>
        </div>
    @else
        <div class="max-w-md space-y-6">
            <p class="text-sm text-gray-600 dark:text-gray-400">
                Scan this QR code with an authenticator app (Google Authenticator, Authy, 1Password, etc.),
                then enter the 6-digit code it generates to confirm setup. Two-factor authentication is
                off by default — turning it on is entirely up to you.
            </p>

            <div class="bg-white border border-gray-200 rounded-md p-4 flex justify-center">
                {!! $qrCodeSvg !!}
            </div>

            <p class="text-xs text-gray-500 dark:text-gray-400">Can't scan? Enter this code manually: <span class="font-mono">{{ $secret }}</span></p>

            <form wire:submit="confirm" class="space-y-4">
                <div>
                    <label for="code" class="block text-sm font-medium text-gray-700 dark:text-gray-300">Verification code</label>
                    <input wire:model="code" id="code" type="text" inputmode="numeric" autocomplete="one-time-code" required autofocus
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-amber-500 focus:ring-amber-500 dark:bg-gray-900 dark:border-gray-700">
                    @error('code') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <x-filament::button type="submit">
                    Confirm and enable
                </x-filament::button>
            </form>
        </div>
    @endif
</x-filament-panels::page>
