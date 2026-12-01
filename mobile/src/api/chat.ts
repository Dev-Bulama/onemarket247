import apiClient from './client';
import { ApiResponse, ChatMessage, Conversation, Pagination, PaginatedResponse } from '../types';

export interface ConversationThreadResponse {
  data: { conversation: Conversation; messages: ChatMessage[] };
  meta: { pagination: Pagination };
}

export const chatApi = {
  list: (page = 1) => apiClient.get<PaginatedResponse<Conversation>>('/conversations', { params: { page } }),

  start: (data: { vendor_id?: number; product_id?: number; message?: string }) =>
    apiClient.post<ApiResponse<Conversation>>('/conversations', data),

  show: (id: number, page = 1) =>
    apiClient.get<ConversationThreadResponse>(`/conversations/${id}`, { params: { page } }),

  sendMessage: (id: number, body: string) =>
    apiClient.post<ApiResponse<ChatMessage>>(`/conversations/${id}/messages`, { body }),

  // Total unread count across ALL of the user's conversations — not
  // bounded by list()'s pagination, so a global badge built from this
  // can't undercount once there's more than one page of chats. Shared by
  // both the customer and vendor sides (see ConversationController's
  // doc comment: one endpoint behind a single auth:sanctum gate).
  unreadCount: () => apiClient.get<ApiResponse<{ unread_count: number }>>('/conversations/unread-count'),
};
