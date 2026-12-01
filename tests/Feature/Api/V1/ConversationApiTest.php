<?php

use App\Enums\StoreStaffStatus;
use App\Models\ChatMessage;
use App\Models\Conversation;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreStaff;
use App\Models\User;
use App\Models\Vendor;
use Spatie\Permission\Models\Permission;

test('a customer can start a conversation with a vendor', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $customer = User::factory()->create();
    $token = $customer->createToken('t', ['customer:*'])->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/conversations', ['vendor_id' => $vendor->id, 'message' => 'Hi there!']);

    $response->assertCreated()
        ->assertJsonPath('data.vendor.id', $vendor->id)
        ->assertJsonPath('data.last_message.body', 'Hi there!');

    expect(Conversation::count())->toBe(1);
});

test('a customer can start a conversation directly from a product', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->create(['vendor_id' => $vendor->id]);
    $customer = User::factory()->create();
    $token = $customer->createToken('t', ['customer:*'])->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/conversations', ['product_id' => $product->id]);

    $response->assertCreated()->assertJsonPath('data.product.id', $product->id);
});

test('starting a conversation about a product whose vendor was soft-deleted is rejected without crashing', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $product = Product::factory()->create(['vendor_id' => $vendor->id]);
    $customer = User::factory()->create();
    $token = $customer->createToken('t', ['customer:*'])->plainTextToken;

    // Vendor is soft-deletable (see CompleteCheckoutAction's note on the
    // same issue) — the product stays viewable, leaving ->vendor null.
    // StartConversationAction's Vendor parameter isn't nullable, so this
    // used to 500 instead of rejecting with a friendly message.
    $vendor->delete();

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/conversations', ['product_id' => $product->id]);

    $response->assertStatus(422)->assertJsonPath('error_code', 'VENDOR_UNAVAILABLE');
    expect(Conversation::count())->toBe(0);
});

test('a vendor cannot start a new conversation', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $otherVendor = Vendor::factory()->create();
    Store::factory()->for($otherVendor)->create();
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/v1/conversations', ['vendor_id' => $otherVendor->id])
        ->assertForbidden();
});

test('a customer sees only their own conversations in the index', function () {
    $customer = User::factory()->create();
    $mine = Conversation::factory()->create(['user_id' => $customer->id]);
    Conversation::factory()->create();
    $token = $customer->createToken('t', ['customer:*'])->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/conversations');

    $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
});

test('a vendor sees only conversations about their own store in the index', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $mine = Conversation::factory()->create(['vendor_id' => $vendor->id]);
    Conversation::factory()->create();
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/conversations');

    $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->id);
});

test('viewing a conversation returns its messages and marks the other sides messages read', function () {
    $customer = User::factory()->create();
    $conversation = Conversation::factory()->create(['user_id' => $customer->id]);
    $vendorMessage = ChatMessage::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $conversation->vendor->user->id]);
    $token = $customer->createToken('t', ['customer:*'])->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/v1/conversations/{$conversation->id}");

    $response->assertOk()->assertJsonCount(1, 'data.messages');
    expect($vendorMessage->fresh()->read_at)->not->toBeNull();
});

test('a stranger cannot view someone elses conversation', function () {
    $conversation = Conversation::factory()->create();
    $stranger = User::factory()->create();
    $token = $stranger->createToken('t', ['customer:*'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/v1/conversations/{$conversation->id}")
        ->assertForbidden();
});

test('the customer can send a message and the vendor can reply', function () {
    $customer = User::factory()->create();
    $conversation = Conversation::factory()->create(['user_id' => $customer->id]);
    $customerToken = $customer->createToken('t', ['customer:*'])->plainTextToken;
    $vendorToken = $conversation->vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$customerToken}")
        ->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => 'Do you ship to Kano?'])
        ->assertCreated()
        ->assertJsonPath('data.body', 'Do you ship to Kano?');

    $this->withHeader('Authorization', "Bearer {$vendorToken}")
        ->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => 'Yes, we do!'])
        ->assertCreated();

    expect($conversation->messages()->count())->toBe(2);
});

test('an active store staff member with store.conversations.manage can reply on the vendors behalf', function () {
    $permission = Permission::findOrCreate('store.conversations.manage', 'vendor');
    $vendor = Vendor::factory()->create();
    $store = Store::factory()->for($vendor)->create();
    $conversation = Conversation::factory()->create(['vendor_id' => $vendor->id]);

    $staffUser = User::factory()->create();
    $staffUser->givePermissionTo($permission);
    StoreStaff::factory()->create(['store_id' => $store->id, 'user_id' => $staffUser->id, 'status' => StoreStaffStatus::Active]);
    $token = $staffUser->createToken('t', ['vendor:*'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => 'On it!'])
        ->assertCreated();
});

test('nobody can send a message on a closed conversation', function () {
    $conversation = Conversation::factory()->closed()->create();
    $token = $conversation->user->createToken('t', ['customer:*'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => 'Still there?'])
        ->assertForbidden();
});

test('an empty message body is rejected', function () {
    $conversation = Conversation::factory()->create();
    $token = $conversation->user->createToken('t', ['customer:*'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson("/api/v1/conversations/{$conversation->id}/messages", ['body' => ''])
        ->assertStatus(422);
});

test('a customer sees the total unread count across all of their conversations, unbounded by pagination', function () {
    $customer = User::factory()->create();
    $token = $customer->createToken('t', ['customer:*'])->plainTextToken;

    // Two conversations, each with one unread message from the vendor
    // side, plus one message the customer themselves sent (not unread
    // for them) and one already-read message — none of those two should
    // be counted.
    foreach (range(1, 2) as $i) {
        $conversation = Conversation::factory()->create(['user_id' => $customer->id]);
        ChatMessage::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $conversation->vendor->user->id]);
        ChatMessage::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $customer->id]);
        ChatMessage::factory()->create([
            'conversation_id' => $conversation->id,
            'sender_id' => $conversation->vendor->user->id,
            'read_at' => now(),
        ]);
    }

    // A conversation that isn't the customer's own shouldn't contribute.
    $otherConversation = Conversation::factory()->create();
    ChatMessage::factory()->create(['conversation_id' => $otherConversation->id, 'sender_id' => $otherConversation->vendor->user->id]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/conversations/unread-count');

    $response->assertOk()->assertJsonPath('data.unread_count', 2);
});

test('the unread count is not limited to the first page of conversations', function () {
    $customer = User::factory()->create();
    $token = $customer->createToken('t', ['customer:*'])->plainTextToken;

    // index() paginates at 20 per page — 21 conversations with one
    // unread message each proves the dedicated endpoint isn't just
    // summing page 1 of the list response.
    foreach (range(1, 21) as $i) {
        $conversation = Conversation::factory()->create(['user_id' => $customer->id]);
        ChatMessage::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $conversation->vendor->user->id]);
    }

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/conversations/unread-count');

    $response->assertOk()->assertJsonPath('data.unread_count', 21);
});

test('a vendor sees the total unread count across their stores conversations', function () {
    $vendor = Vendor::factory()->create();
    Store::factory()->for($vendor)->create();
    $conversation = Conversation::factory()->create(['vendor_id' => $vendor->id]);
    ChatMessage::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $conversation->user_id]);
    $token = $vendor->user->createToken('t', ['vendor:*'])->plainTextToken;

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/conversations/unread-count');

    $response->assertOk()->assertJsonPath('data.unread_count', 1);
});

test('viewing a conversation marks it read and the unread count drops', function () {
    $customer = User::factory()->create();
    $conversation = Conversation::factory()->create(['user_id' => $customer->id]);
    ChatMessage::factory()->create(['conversation_id' => $conversation->id, 'sender_id' => $conversation->vendor->user->id]);
    $token = $customer->createToken('t', ['customer:*'])->plainTextToken;

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/conversations/unread-count')
        ->assertJsonPath('data.unread_count', 1);

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/v1/conversations/{$conversation->id}")
        ->assertOk();

    $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/v1/conversations/unread-count')
        ->assertJsonPath('data.unread_count', 0);
});
