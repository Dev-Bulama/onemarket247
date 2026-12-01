import apiClient from './client';
import { ApiResponse, PaginatedResponse } from '../types';
import {
  VendorApplicationReceipt,
  VendorAttribute,
  VendorDocumentItem,
  VendorEarningsSummary,
  VendorInventoryItem,
  VendorOrder,
  VendorProductItem,
  VendorProductVariation,
  VendorStaffMember,
  VendorStoreProfile,
  VendorSubscriptionItem,
  VendorSubscriptionPlanItem,
  VendorWalletTransaction,
  VendorWithdrawal,
  VendorWithdrawalMethod,
} from '../types/vendor';

export type PickedFile = { uri: string; name: string; type: string };

function appendFile(form: FormData, key: string, file?: PickedFile) {
  if (file) form.append(key, file as unknown as Blob);
}

// Same {uri, name, type} → FormData shape React Native accepts directly,
// see api/products.ts's storeReview().
function appendFields(form: FormData, data: object, skip: string[] = []) {
  Object.entries(data).forEach(([key, value]) => {
    if (skip.includes(key) || value === undefined || value === null) return;
    if (Array.isArray(value)) {
      value.forEach(v => form.append(`${key}[]`, String(v)));
      return;
    }
    if (typeof value === 'boolean') {
      form.append(key, value ? '1' : '0');
      return;
    }
    form.append(key, String(value));
  });
}

export interface VendorApplicationPayload {
  full_name: string;
  email: string;
  phone?: string;
  business_name: string;
  registration_number?: string;
  tax_identification_number?: string;
  agent_id?: number;
  agent_id_number?: string;
  agent_full_name?: string;
  agent_phone?: string;
  store_name: string;
  store_category?: string;
  store_description?: string;
  country_id?: number;
  state_id?: number;
  city_id?: number;
  postal_code?: string;
  address?: string;
  website?: string;
  bank_name: string;
  bank_account_name: string;
  bank_account_number: string;
  identity_document: PickedFile;
  business_registration_document: PickedFile;
  tax_certificate_document?: PickedFile;
  terms: boolean;
  guest_id?: string;
}

const APPLICATION_FILE_KEYS = ['identity_document', 'business_registration_document', 'tax_certificate_document'];

export const vendorApplicationApi = {
  apply: (data: VendorApplicationPayload) => {
    const form = new FormData();
    appendFields(form, data, APPLICATION_FILE_KEYS);
    appendFile(form, 'identity_document', data.identity_document);
    appendFile(form, 'business_registration_document', data.business_registration_document);
    appendFile(form, 'tax_certificate_document', data.tax_certificate_document);
    return apiClient.post<ApiResponse<VendorApplicationReceipt>>('/vendor/apply', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
  },
};

export interface VendorStoreUpdatePayload {
  name: string;
  description?: string;
  email?: string;
  phone?: string;
  address?: string;
  status: 'active' | 'vacation';
  vacation_message?: string;
  seo_title?: string;
  seo_description?: string;
}

export const vendorStoreApi = {
  show: () => apiClient.get<ApiResponse<VendorStoreProfile>>('/vendor/store'),
  update: (data: VendorStoreUpdatePayload) => apiClient.patch<ApiResponse<VendorStoreProfile>>('/vendor/store', data),
};

export interface VendorProductListFilters {
  status?: string;
  page?: number;
}

export interface VendorProductCreatePayload {
  name: string;
  slug?: string;
  sku?: string;
  type?: 'simple' | 'digital' | 'variable';
  brand_id?: number;
  categories?: number[];
  short_description?: string;
  description?: string;
  price?: number;
  compare_at_price?: number;
  manage_stock?: boolean;
  stock_quantity?: number;
  stock_status?: 'in_stock' | 'out_of_stock' | 'on_backorder';
  low_stock_threshold?: number;
  weight?: number;
  length?: number;
  width?: number;
  height?: number;
  seo_title?: string;
  seo_description?: string;
  images?: PickedFile[];
  video?: PickedFile;
}

export interface VendorProductUpdatePayload {
  short_description?: string;
  description?: string;
  // Omitted (not just absent-if-falsy) for a Variable product — its price
  // and stock live on each variation (see VendorProductVariationsScreen),
  // and the API rejects these fields outright for that type.
  price?: number;
  compare_at_price?: number;
  manage_stock?: boolean;
  stock_quantity?: number;
  stock_status?: 'in_stock' | 'out_of_stock' | 'on_backorder';
  low_stock_threshold?: number;
}

export const vendorProductsApi = {
  list: (filters: VendorProductListFilters = {}) =>
    apiClient.get<PaginatedResponse<VendorProductItem>>('/vendor/products', { params: filters }),

  show: (id: number) => apiClient.get<ApiResponse<VendorProductItem>>(`/vendor/products/${id}`),

  create: (data: VendorProductCreatePayload) => {
    const form = new FormData();
    appendFields(form, data, ['images', 'video']);
    (data.images ?? []).forEach(image => form.append('images[]', image as unknown as Blob));
    if (data.video) appendFile(form, 'video', data.video);
    return apiClient.post<ApiResponse<VendorProductItem>>('/vendor/products', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
  },

  update: (id: number, data: VendorProductUpdatePayload) =>
    apiClient.patch<ApiResponse<VendorProductItem>>(`/vendor/products/${id}`, data),

  destroy: (id: number) => apiClient.delete<ApiResponse<null>>(`/vendor/products/${id}`),

  submit: (id: number) => apiClient.post<ApiResponse<VendorProductItem>>(`/vendor/products/${id}/submit`),
};

export interface VendorProductVariationPayload {
  sku: string;
  price: number;
  compare_at_price?: number;
  stock_quantity?: number;
  is_active?: boolean;
  attribute_value_ids?: number[];
  image?: PickedFile;
}

export const vendorProductVariationsApi = {
  list: (productId: number) => apiClient.get<ApiResponse<VendorProductVariation[]>>(`/vendor/products/${productId}/variations`),

  create: (productId: number, data: VendorProductVariationPayload) => {
    const form = new FormData();
    appendFields(form, data, ['attribute_value_ids', 'image']);
    (data.attribute_value_ids ?? []).forEach(id => form.append('attribute_value_ids[]', String(id)));
    if (data.image) appendFile(form, 'image', data.image);
    return apiClient.post<ApiResponse<VendorProductVariation>>(`/vendor/products/${productId}/variations`, form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
  },

  update: (productId: number, variationId: number, data: VendorProductVariationPayload) => {
    const form = new FormData();
    appendFields(form, data, ['attribute_value_ids', 'image']);
    (data.attribute_value_ids ?? []).forEach(id => form.append('attribute_value_ids[]', String(id)));
    if (data.image) appendFile(form, 'image', data.image);
    form.append('_method', 'PATCH');
    return apiClient.post<ApiResponse<VendorProductVariation>>(`/vendor/products/${productId}/variations/${variationId}`, form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
  },

  destroy: (productId: number, variationId: number) =>
    apiClient.delete<ApiResponse<null>>(`/vendor/products/${productId}/variations/${variationId}`),
};

export const vendorAttributesApi = {
  list: () => apiClient.get<ApiResponse<VendorAttribute[]>>('/vendor/attributes'),

  // Lets a vendor add a value the preset list doesn't have (e.g. "750g"
  // under Weight) — see AttributeController::storeValue() on the backend.
  // Attribute values are a shared, marketplace-wide catalog, not per-vendor,
  // so a value another vendor already added under the same name is reused.
  addValue: (attributeId: number, value: string) =>
    apiClient.post<ApiResponse<{ id: number; value: string; color_code: string | null }>>(
      `/vendor/attributes/${attributeId}/values`,
      { value },
    ),
};

export const vendorInventoryApi = {
  list: (page = 1) => apiClient.get<PaginatedResponse<VendorInventoryItem>>('/vendor/inventory', { params: { page } }),

  // delta is a relative adjustment (+/-), not an absolute new value.
  adjust: (id: number, delta: number, reason: string) =>
    apiClient.patch<ApiResponse<VendorInventoryItem>>(`/vendor/inventory/${id}`, { delta, reason }),
};

export const vendorOrdersApi = {
  list: (status?: string, page = 1) =>
    apiClient.get<PaginatedResponse<VendorOrder>>('/vendor/orders', { params: { status, page } }),

  show: (id: number) => apiClient.get<ApiResponse<VendorOrder>>(`/vendor/orders/${id}`),

  updateStatus: (id: number, status: string, note?: string) =>
    apiClient.patch<ApiResponse<VendorOrder>>(`/vendor/orders/${id}/status`, { status, note }),

  cancel: (id: number, reason: string) =>
    apiClient.post<ApiResponse<VendorOrder>>(`/vendor/orders/${id}/cancel`, { reason }),
};

export const vendorEarningsApi = {
  summary: () => apiClient.get<ApiResponse<VendorEarningsSummary>>('/vendor/earnings'),

  transactions: (page = 1) =>
    apiClient.get<PaginatedResponse<VendorWalletTransaction>>('/vendor/earnings/transactions', { params: { page } }),
};

export const vendorWithdrawalsApi = {
  list: (page = 1) => apiClient.get<PaginatedResponse<VendorWithdrawal>>('/vendor/withdrawals', { params: { page } }),

  methods: () => apiClient.get<ApiResponse<VendorWithdrawalMethod[]>>('/vendor/withdrawals/methods'),

  addMethod: (data: { bank_name: string; account_name: string; account_number: string; is_default?: boolean }) =>
    apiClient.post<ApiResponse<VendorWithdrawalMethod>>('/vendor/withdrawals/methods', data),

  request: (withdrawalMethodId: number, amount: number) =>
    apiClient.post<ApiResponse<VendorWithdrawal>>('/vendor/withdrawals', { withdrawal_method_id: withdrawalMethodId, amount }),

  cancel: (id: number) => apiClient.post<ApiResponse<VendorWithdrawal>>(`/vendor/withdrawals/${id}/cancel`),
};

export const vendorStaffApi = {
  list: (page = 1) => apiClient.get<PaginatedResponse<VendorStaffMember>>('/vendor/staff', { params: { page } }),

  invite: (data: { name: string; email: string; permissions: string[] }) =>
    apiClient.post<ApiResponse<VendorStaffMember>>('/vendor/staff', data),

  update: (id: number, data: { status: 'active' | 'suspended'; permissions: string[] }) =>
    apiClient.patch<ApiResponse<VendorStaffMember>>(`/vendor/staff/${id}`, data),

  destroy: (id: number) => apiClient.delete<ApiResponse<null>>(`/vendor/staff/${id}`),
};

export const vendorSubscriptionApi = {
  index: () =>
    apiClient.get<ApiResponse<{ plans: VendorSubscriptionPlanItem[]; current: VendorSubscriptionItem | null }>>('/vendor/subscription'),

  switchTo: (planId: number) =>
    apiClient.post<ApiResponse<{ switched: boolean; requires_contact_support?: boolean }>>('/vendor/subscription/switch', { plan_id: planId }),
};

export const vendorDocumentsApi = {
  list: (page = 1) => apiClient.get<PaginatedResponse<VendorDocumentItem>>('/vendor/documents', { params: { page } }),

  upload: (type: string, file: PickedFile) => {
    const form = new FormData();
    form.append('type', type);
    form.append('file', file as unknown as Blob);
    return apiClient.post<ApiResponse<VendorDocumentItem>>('/vendor/documents', form, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
  },
};
