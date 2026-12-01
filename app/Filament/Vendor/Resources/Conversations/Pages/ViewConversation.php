<?php

namespace App\Filament\Vendor\Resources\Conversations\Pages;

use App\Actions\Chat\MarkConversationReadAction;
use App\Filament\Vendor\Resources\Conversations\ConversationResource;
use App\Models\Conversation;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ViewConversation extends ViewRecord
{
    protected static string $resource = ConversationResource::class;

    /**
     * Opening a conversation here is the vendor-side equivalent of the
     * API's ConversationController@show — it marks the customer's
     * messages read, which is what makes the sidebar nav badge and the
     * Dashboard's NewMessagesWidget count go back down after the vendor
     * has actually seen the message.
     */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $vendorUser = Auth::guard('vendor')->user();

        if ($vendorUser) {
            app(MarkConversationReadAction::class)->handle($this->getRecord(), $vendorUser);
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('close')
                ->label('Close conversation')
                ->icon(Heroicon::OutlinedLockClosed)
                ->color('danger')
                ->requiresConfirmation()
                ->visible(fn (Conversation $record) => ! $record->isClosed())
                ->action(function (Conversation $record) {
                    $record->update(['closed_at' => now(), 'closed_by' => auth()->id()]);
                    Notification::make()->title('Conversation closed')->success()->send();
                }),
            Action::make('reopen')
                ->label('Reopen conversation')
                ->icon(Heroicon::OutlinedLockOpen)
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (Conversation $record) => $record->isClosed())
                ->action(function (Conversation $record) {
                    $record->update(['closed_at' => null, 'closed_by' => null]);
                    Notification::make()->title('Conversation reopened')->success()->send();
                }),
        ];
    }
}
