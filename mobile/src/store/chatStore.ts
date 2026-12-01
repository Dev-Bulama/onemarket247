import { create } from 'zustand';
import { chatApi } from '../api/chat';

// Cross-screen "do I have unread chat messages" state — deliberately
// separate from notificationStore.ts, which tracks the unrelated
// general-notifications feature (order updates, etc. via /notifications).
// This one is backed by the dedicated, pagination-safe
// GET /conversations/unread-count endpoint (see ConversationController
// @unreadCount on the backend) rather than summing a page of /conversations,
// since a user can have more unread conversations than fit on page 1.
// Shared by both the customer app (ProfileScreen, MainNavigator's Profile
// tab) and the vendor app (VendorMoreScreen, VendorDashboardScreen).
interface ChatState {
  unreadCount: number;
  fetchUnreadCount: () => Promise<void>;
}

export const useChatStore = create<ChatState>(set => ({
  unreadCount: 0,

  fetchUnreadCount: async () => {
    try {
      const res = await chatApi.unreadCount();
      set({ unreadCount: res.data.data.unread_count });
    } catch {
      // ignore — keep whatever was already loaded
    }
  },
}));
