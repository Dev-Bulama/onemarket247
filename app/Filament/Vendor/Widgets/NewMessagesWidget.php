<?php

namespace App\Filament\Vendor\Widgets;

use App\Filament\Vendor\Resources\Conversations\ConversationResource;
use App\Models\ChatMessage;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

/**
 * "Vendor should be able to see message on dashboard card immediately
 * after login" — a small card on the Vendor panel's Dashboard (auto-
 * discovered by VendorPanelProvider's discoverWidgets(), same as
 * StoreOverview) showing the vendor's total unread-chat-message count
 * and linking straight to the Conversations list. Mirrors
 * ConversationResource::getNavigationBadge()'s unread definition, kept
 * as its own query here rather than a shared helper since each call site
 * already has its own small, cheap COUNT query and no other code reuses
 * it yet.
 */
class NewMessagesWidget extends Widget
{
    protected string $view = 'filament.vendor.widgets.new-messages';

    // Sorts ahead of StoreOverview (sort null => -1) so unread messages
    // are the first thing a vendor sees after logging in.
    protected static ?int $sort = -2;

    protected int|string|array $columnSpan = 'full';

    public function getUnreadCount(): int
    {
        $vendorUser = Auth::guard('vendor')->user();

        if (! $vendorUser) {
            return 0;
        }

        return ChatMessage::query()
            ->whereNull('read_at')
            ->where('sender_id', '!=', $vendorUser->id)
            ->whereHas('conversation')
            ->count();
    }

    public function getConversationsUrl(): string
    {
        return ConversationResource::getUrl('index');
    }
}
