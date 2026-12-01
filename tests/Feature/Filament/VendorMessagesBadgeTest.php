<?php

use App\Filament\Vendor\Resources\Conversations\ConversationResource;
use App\Filament\Vendor\Widgets\NewMessagesWidget;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\Store;
use App\Models\User;
use App\Models\Vendor;
use Database\Seeders\RolePermissionSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    (new RolePermissionSeeder)->run();
    Filament::setCurrentPanel('vendor');
});

test('the conversations nav item has no badge when the vendor has no unread messages', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    Conversation::factory()->create(['vendor_id' => $vendor->id]);

    $this->actingAs($vendor->user, 'vendor');

    expect(ConversationResource::getNavigationBadge())->toBeNull();
});

test('the conversations nav item badges the vendors total unread message count', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();

    $conversationOne = Conversation::factory()->create(['vendor_id' => $vendor->id]);
    ChatMessage::factory()->create(['conversation_id' => $conversationOne->id, 'sender_id' => $conversationOne->user_id]);

    $conversationTwo = Conversation::factory()->create(['vendor_id' => $vendor->id]);
    ChatMessage::factory()->create(['conversation_id' => $conversationTwo->id, 'sender_id' => $conversationTwo->user_id]);
    // A message the vendor themselves sent should never count as unread.
    ChatMessage::factory()->create(['conversation_id' => $conversationTwo->id, 'sender_id' => $vendor->user->id]);

    // Another vendor's unread message must never leak into this count.
    $otherVendor = Vendor::factory()->create();
    Store::factory()->for($otherVendor)->create();
    $otherConversation = Conversation::factory()->create(['vendor_id' => $otherVendor->id]);
    ChatMessage::factory()->create(['conversation_id' => $otherConversation->id, 'sender_id' => $otherConversation->user_id]);

    $this->actingAs($vendor->user, 'vendor');

    expect(ConversationResource::getNavigationBadge())->toBe('2')
        ->and(ConversationResource::getNavigationBadgeColor())->toBe('danger');
});

test('the dashboards new messages widget shows the unread count and links to the conversations list', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $conversation = Conversation::factory()->create(['vendor_id' => $vendor->id]);
    ChatMessage::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $conversation->user_id]);

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(NewMessagesWidget::class)
        ->assertSee('1 unread')
        ->assertSee(ConversationResource::getUrl('index'), escape: false);
});

test('the new messages widget count drops back to zero once the vendor opens the conversation', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $customer = User::factory()->create();
    $conversation = Conversation::factory()->create(['vendor_id' => $vendor->id, 'user_id' => $customer->id]);
    ChatMessage::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $customer->id]);

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(NewMessagesWidget::class)
        ->assertSee('1 unread');

    $this->actingAs($vendor->user, 'vendor')
        ->get("/vendor/conversations/{$conversation->id}")
        ->assertOk();

    expect(ConversationResource::getNavigationBadge())->toBeNull();

    Livewire::actingAs($vendor->user, 'vendor')
        ->test(NewMessagesWidget::class)
        ->assertSee('All caught up');
});
